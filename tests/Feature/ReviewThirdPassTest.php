<?php

use App\Livewire\Account\ChangePassword;
use App\Livewire\Admin\UserEditor;
use App\Models\CustomField;
use App\Models\NoteTemplate;
use App\Models\Project;
use App\Models\Status;
use App\Models\TicketHistory;
use App\Models\TicketNote;
use App\Models\User;
use App\Models\Webhook;
use App\Notifications\TicketNotification;
use App\Support\CustomFields\CustomFields;
use App\Support\Tickets\HistoryLabels;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\Situation;
use App\Support\Tickets\Summary;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
 * Terza revisione: ogni test copre un difetto trovato e corretto. L'app è in
 * UTC, gli utenti nel fuso Europe/Rome.
 */

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->service = app(TicketService::class);
});

/** Stato della risposta dell'API per una chiave. */
function apiStatus(string $token): int
{
    app('auth')->forgetGuards();
    $status = test()->getJson('/api/rest/users/me', ['Authorization' => 'Bearer '.$token])->getStatusCode();
    app('auth')->forgetGuards();

    return $status;
}

it('nel tempo impiegato comprende l\'ultimo giorno e non sposta le date', function () {
    config(['tracker.fields.time_tracking' => true]);
    $manager = User::factory()->role('manager')->create(['all_projects' => true]);
    $ticket = openTicket($this->dev, $this->project);
    foreach (['2026-11-30 22:59:00' => 1, '2026-11-30 23:30:00' => 10, '2026-12-15 09:00:00' => 20, '2026-12-15 22:59:00' => 40, '2026-12-15 23:01:00' => 2] as $at => $minutes) {
        TicketNote::query()->create(['ticket_id' => $ticket->id, 'user_id' => $this->dev->id, 'body' => 'x', 'is_private' => false, 'time_minutes' => $minutes])
            ->forceFill(['created_at' => $at])->save();
    }

    $this->actingAs($manager)->get('/time?from=2026-12-01&to=2026-12-15')->assertOk()
        ->assertViewHas('total', 70)->assertViewHas('from', '2026-12-01')->assertViewHas('to', '2026-12-15');

    // Nel CSV l'ora è quella dell'utente.
    $csv = $this->get('/time?from=2026-12-01&to=2026-12-15&export=csv')->assertOk()->streamedContent();
    expect($csv)->toContain('2026-12-01 00:30')->toContain('2026-12-15 10:00')->not->toContain('2026-11-30');

    // Date predefinite: il mese in corso dell'utente. Valori assurdi non danno errore.
    $this->travelTo(Carbon::parse('2026-11-30 23:30:00'));
    $this->get('/time')->assertViewHas('from', '2026-12-01')->assertViewHas('to', '2026-12-01');
    $this->get('/time?from[]=x&to=boh')->assertOk()->assertViewHas('from', '2026-12-01');
});

it('mostra i testi condivisi solo dei progetti visibili', function () {
    $secret = Project::query()->create(['name' => 'Riservato']);
    foreach (['Segreto' => $secret->id, 'Del portale' => $this->project->id, 'Generale' => null] as $name => $projectId) {
        NoteTemplate::query()->create(['name' => $name, 'body' => 'Testo '.$name, 'project_id' => $projectId]);
    }

    $this->actingAs(clientOf($this->project))->get('/account/note-templates')->assertOk()
        ->assertSee('Del portale')->assertSee('Generale')->assertDontSee('Segreto')->assertDontSee('Riservato');
    $this->actingAs($this->dev)->get('/account/note-templates')->assertSee('Segreto');
});

it('revoca le chiavi AI e API quando la password viene recuperata', function () {
    $token = $this->dev->createToken('ai', ['mcp', 'api'])->plainTextToken;
    $other = $this->admin->createToken('ai', ['mcp', 'api'])->plainTextToken;
    expect(apiStatus($token))->toBe(200);

    $this->post('/reset-password', [
        'token' => Password::broker('users')->createToken($this->dev), 'email' => $this->dev->email,
        'password' => 'una-password-nuova', 'password_confirmation' => 'una-password-nuova',
    ])->assertRedirect('/login');

    expect(apiStatus($token))->toBe(401)->and(apiStatus($other))->toBe(200);
});

it('revoca le chiavi quando l\'amministratore cambia la password', function () {
    $token = $this->dev->createToken('ai', ['mcp', 'api'])->plainTextToken;
    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $this->dev])->call('resetPassword');
    expect(apiStatus($token))->toBe(401);

    $token = $this->dev->createToken('ai', ['mcp', 'api'])->plainTextToken;
    // Salvare senza toccare la password non revoca niente.
    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $this->dev->fresh()])->set('name', 'Dario')->call('save')->assertHasNoErrors();
    expect(apiStatus($token))->toBe(200);

    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $this->dev->fresh()])->set('password', 'scritta-a-mano-1')->call('save')->assertHasNoErrors();
    expect(apiStatus($token))->toBe(401);
});

it('revoca le chiavi quando l\'utente cambia la password e lo dice', function () {
    $this->dev->forceFill(['password' => 'vecchia-password'])->save();
    $this->dev->createToken('ai', ['mcp', 'api']);
    $data = ['email' => $this->dev->email, 'realname' => 'Dario'];

    $this->actingAs($this->dev)->post(route('account.update'), $data)->assertRedirect();
    expect($this->dev->tokens()->count())->toBe(1);

    $this->post(route('account.update'), $data + ['password_current' => 'vecchia-password', 'password' => 'nuova-password-1', 'password_confirm' => 'nuova-password-1'])
        ->assertRedirect()->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'sono state revocate'));
    expect($this->dev->tokens()->count())->toBe(0);

    $this->dev->createToken('ai', ['mcp', 'api']);
    $this->dev->fresh()->forceFill(['must_change_password' => true])->save();
    Livewire::actingAs($this->dev->fresh())->test(ChangePassword::class)
        ->set('newPassword', 'ancora-una-nuova')->set('newPasswordConfirmation', 'ancora-una-nuova')->call('save')->assertHasNoErrors();
    expect($this->dev->tokens()->count())->toBe(0);
});

it('usa il giorno dell\'utente poco dopo la mezzanotte', function () {
    // Lunedì 14 dicembre, 00:30 a Roma: in UTC è ancora domenica 13.
    $this->travelTo(Carbon::parse('2026-12-13 23:20:00'));
    $ticket = openTicket($this->dev, $this->project, ['summary' => 'Aperta di notte']);
    $this->travelTo(Carbon::parse('2026-12-13 23:30:00'));

    $boxes = $this->actingAs($this->dev)->get('/')->assertOk()->viewData('boxes');
    expect($boxes['recent_mod']['total'])->toBe(1);

    $trend = (new Situation($this->dev, [$this->project->id]))->trend();
    expect($trend[7])->toMatchArray(['label' => '14/12', 'opened' => 1])->and($trend[6]['opened'])->toBe(0);

    $summary = new Summary($this->dev, IssueFilter::normalize(['status' => [IssueFilter::ANY]]));
    $weeks = $summary->weeklyTrend();
    expect($weeks[11])->toMatchArray(['label' => '14/12', 'opened' => 1])
        ->and($summary->byDate()[0]['criteria'])->toMatchArray(['start_date' => '2026-12-13', 'end_date' => '2026-12-14']);

    // Risolta il primo del mese alle 00:30: conta nel mese nuovo.
    TicketHistory::query()->create(['ticket_id' => $ticket->id, 'user_id' => $this->dev->id, 'field' => 'status', 'old_value' => 'new', 'new_value' => 'closed', 'created_at' => '2026-12-31 23:30:00']);
    $this->travelTo(Carbon::parse('2027-01-10 12:00:00'));
    $months = $summary->monthlyResolutionTime();
    expect($months[5])->toMatchArray(['label' => 'gen 27', 'count' => 1])->and($months[4]['count'])->toBe(0);
});

it('l\'assenza finisce alla mezzanotte dell\'utente', function () {
    $this->dev->forceFill(['absent_until' => '2026-12-14'])->save();
    $this->travelTo(Carbon::parse('2026-12-14 22:59:00'));
    expect($this->dev->fresh()->isAbsent())->toBeTrue();
    $this->travelTo(Carbon::parse('2026-12-14 23:01:00'));
    expect($this->dev->fresh()->isAbsent())->toBeFalse();
    $this->actingAs($this->dev)->post(route('account.absence'), ['absent_until' => '2026-12-14'])->assertSessionHasErrors('absent_until');
    $this->post(route('account.absence'), ['absent_until' => '2026-12-15'])->assertSessionHasNoErrors();
});

it('scrive in cronologia la data di scadenza scelta, non il giorno prima', function () {
    $ticket = openTicket($this->dev, $this->project);
    $this->service->update($this->admin, $ticket, ['due_date' => Carbon::parse('2026-12-20', 'Europe/Rome')->utc()]);
    expect($ticket->history()->where('field', 'due_date')->value('new_value'))->toBe('2026-12-20');
});

it('non manda un promemoria senza testo', function () {
    $ticket = openTicket($this->dev, $this->project);
    foreach (['', "  \n "] as $text) {
        $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/reminder", ['to' => [$this->admin->id], 'bugnote_text' => $text])->assertSessionHasErrors('bugnote_text');
    }
    expect(fn () => $this->service->sendReminder($this->dev, $ticket, [$this->admin->id], ' '))->toThrow(ValidationException::class)
        ->and($ticket->notes()->count())->toBe(0);
});

it('scarta l\'email di un ticket eliminato prima dell\'invio', function () {
    config(['queue.default' => 'database']);
    $ticket = openTicket($this->dev, $this->project);
    DB::table('jobs')->delete();
    $this->dev->notify(new TicketNotification($ticket, 'ticket_updated', 'Modificata', 'Admin'));
    expect(DB::table('jobs')->count())->toBe(1);
    $ticket->delete();

    $this->artisan('queue:work', ['--once' => true, '--tries' => 1]);
    expect(DB::table('jobs')->count())->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(0);
});

it('spiega in italiano una data non valida nei campi personalizzati', function (string $value) {
    $field = CustomField::query()->create(['name' => 'Rilascio', 'type' => 'date']);
    expect(fn () => CustomFields::normalize($field, $value))->toThrow(InvalidArgumentException::class, 'Rilascio');
})->with(['ieri', '2026-02-30', '2026-13-01', '15/12/2026', '2026-1-5']);

it('pulisce il registro delle chiamate degli assistenti AI', function () {
    foreach ([100, 10] as $days) {
        DB::table('mcp_calls')->insert(['user_id' => $this->dev->id, 'method' => 'tools/call', 'created_at' => now()->subDays($days)]);
    }
    $this->artisan('tracker:cleanup')->assertSuccessful();
    expect(DB::table('mcp_calls')->count())->toBe(1);
});

it('gli assistenti AI non leggono la cronologia dei campi riservati', function () {
    $fields = [];
    foreach (['Aperto' => 'reporter', 'Riservato' => 'manager'] as $name => $role) {
        $fields[$name] = CustomField::query()->create(['name' => $name, 'type' => 'string', 'read_role' => $role]);
        $this->project->customFields()->attach($fields[$name]);
    }
    $ticket = openTicket($this->dev, $this->project);
    foreach ($fields as $name => $field) {
        TicketHistory::query()->create(['ticket_id' => $ticket->id, 'user_id' => $this->admin->id, 'field' => 'cf:'.$field->id, 'old_value' => null, 'new_value' => 'valore '.$name, 'created_at' => now()]);
    }

    app('auth')->forgetGuards();
    $history = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get-ticket', 'arguments' => ['id' => $ticket->id, 'include_history' => true]]],
        ['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer '.$this->dev->createToken('ai', ['mcp'])->plainTextToken])->assertOk()->getContent();
    expect($history)->toContain('valore Aperto')->not->toContain('valore Riservato');
});

it('dà un nome leggibile agli eventi importati dal vecchio tracker', function () {
    $row = fn (string $field, ?string $old, ?string $new): array => HistoryLabels::row(new TicketHistory(['field' => $field, 'old_value' => $old, 'new_value' => $new]));
    expect($row('legacy_27', 'ui', 'interfaccia'))->toBe(['Etichetta rinominata', 'ui => interfaccia'])
        ->and($row('legacy_99', null, null))->toBe(['Evento del vecchio tracker', ''])
        ->and($row('note_visibility', null, '~12: privato'))->toBe(['Visibilità della nota: 0000012: privato', '']);
});

it('salvando la modifica non toglie l\'assegnatario disattivato né le versioni indicate', function () {
    $released = $this->project->versions()->create(['name' => '1.0', 'is_released' => true]);
    $open = $this->project->versions()->create(['name' => '2.0']);
    $ticket = openTicket($this->admin, $this->project, ['handler_id' => $this->dev->id]);
    $ticket->forceFill(['target_version_id' => $released->id])->save();
    $this->dev->update(['is_active' => false]);

    $selected = fn (string $html, string $name): ?string => preg_match('/<select[^>]*name="'.$name.'".*?<\/select>/s', $html, $select)
        && preg_match('/<option value="(\d*)"[^>]*\sselected/', $select[0], $option) ? $option[1] : null;

    $edit = $this->actingAs($this->admin)->get("/tickets/{$ticket->id}/edit")->assertOk()->getContent();
    expect($selected($edit, 'handler_id'))->toBe((string) $this->dev->id)
        ->and($selected($edit, 'target_version'))->toBe((string) $released->id);

    $closed = Status::query()->where('type', 'closed')->firstOrFail();
    $form = $this->get("/tickets/{$ticket->id}/status?new_status={$closed->id}")->assertOk()->getContent();
    expect($selected($form, 'handler_id'))->toBe((string) $this->dev->id);

    // Un cliente limitato alla 2.0 vede comunque l'altra versione già indicata.
    $client = clientOf($this->project, ['version_id' => $open->id, 'role' => 'developer']);
    $ticket->forceFill(['version_id' => $open->id])->save();
    $edit = $this->actingAs($client)->get("/tickets/{$ticket->id}/edit")->assertOk()->getContent();
    expect($selected($edit, 'version'))->toBe((string) $open->id)->and($selected($edit, 'target_version'))->toBe((string) $released->id);
});

it('modificando un\'anomalia senza categoria non ne sceglie una da sola', function () {
    $this->project->categories()->create(['name' => 'Accesso']);
    $ticket = openTicket($this->admin, $this->project, ['category_id' => null]);
    $html = $this->actingAs($this->admin)->get("/tickets/{$ticket->id}/edit")->assertOk()->getContent();
    expect($html)->toMatch('/<option value="" disabled hidden\s+selected/');
});

it('dopo un errore il modulo conserva «privato»', function () {
    $ticket = openTicket($this->admin, $this->project);
    $html = $this->actingAs($this->admin)->withSession(['_old_input' => ['view_state' => '50', 'private' => '1']])->get("/tickets/{$ticket->id}/edit")->assertOk()->getContent();
    expect($html)->toMatch('/<option value="50"\s+selected[^>]*>privato/')->toMatch('/id="private"[^>]*checked/');
});

it('non va in errore con indirizzi rovinati', function (string $url, int $status) {
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get($url)->assertStatus($status);
})->with([['/tickets?filter[]=x', 200], ['/tickets?sort_add[a]=b', 200], ['/admin/users?q=%FF%FE', 400], ['/summary?filter[]=1', 200], ['/login?username[]=x', 302]]);

it('aggiunge gli osservatori tutti insieme o nessuno', function () {
    $ticket = openTicket($this->admin, $this->project);
    $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/monitor/others", ['user_to_add' => 'dev, nessuno'])->assertSessionHasErrors('user_to_add');
    expect($ticket->watchers()->whereKey($this->dev->id)->exists())->toBeFalse();
});

it('scarta la bozza nel browser solo dopo il salvataggio', function () {
    $data = ['project_id' => $this->project->id, 'summary' => 'Titolo', 'description' => 'Testo'];
    $this->actingAs($this->dev)->post('/tickets', ['summary' => ''] + $data)->assertSessionHasErrors('summary')->assertSessionMissing('drafts_clear');
    $this->followingRedirects()->post('/tickets', $data)->assertOk()->assertSee('data-clear-drafts', false)->assertSee("tracker:draft:report:{$this->dev->id}:{$this->project->id}", false);
});

it('regge un nome di etichetta malformato e una pagina enorme nell\'API', function () {
    $this->actingAs($this->admin)->post('/manage/tags', ['name' => ['a' => 'b']])->assertSessionHasErrors('name');
    $token = $this->admin->createToken('api', ['api'])->plainTextToken;
    app('auth')->forgetGuards();
    $this->getJson('/api/rest/issues?page=99999999999999999999', ['Authorization' => 'Bearer '.$token])->assertOk()->assertJsonCount(0, 'issues');
});

it('manda a Teams una scheda con il pulsante per aprire l\'anomalia', function () {
    Http::fake(['*' => Http::response('', 202)]);
    $hook = Webhook::query()->create(['name' => 'Teams', 'url' => 'https://flow.example.com/x', 'format' => 'teams', 'events' => ['ticket_created']]);
    $ticket = openTicket($this->dev, $this->project, ['summary' => 'Titolo [x](http://a.b)']);

    Http::assertSent(function ($request) use ($ticket) {
        $content = $request->data()['attachments'][0]['content'];

        return $request->data()['type'] === 'message'
            && str_ends_with($content['body'][0]['inlines'][0]['text'], 'Titolo [x](http://a.b)')
            && $content['actions'][0]['url'] === route('tickets.show', $ticket);
    });
    expect($hook->fresh()->last_status)->toBe(202);
});
