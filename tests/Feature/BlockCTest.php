<?php

use App\Livewire\Admin\ProjectManager;
use App\Livewire\Admin\UserEditor;
use App\Models\NoteTemplate;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketAlert;
use App\Notifications\TicketNotification;
use App\Support\Auth\TwoFactor;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
});

it('suggerisce le anomalie simili visibili mentre si scrive il riassunto', function () {
    openTicket($this->dev, $this->project, ['summary' => 'Il salvataggio del carrello fallisce']);
    openTicket($this->dev, $this->project, ['summary' => 'Logo sfocato in intestazione']);
    $other = Project::query()->create(['name' => 'Altro']);
    openTicket($this->dev, $other, ['summary' => 'Salvataggio carrello lento']);
    $client = clientOf($this->project);

    $this->actingAs($this->dev)->get('/tickets/new?project_id='.$this->project->id)->assertSee('similar-tickets', false);
    $this->getJson('/tickets/similar?project_id='.$this->project->id.'&q=salvataggio carrello')->assertOk()
        ->assertJsonCount(1)->assertJsonPath('0.summary', 'Il salvataggio del carrello fallisce');

    // Un cliente che vede solo le proprie anomalie non scopre quelle degli altri.
    $this->project->members()->updateExistingPivot($client->id, ['only_own_tickets' => true]);
    ProjectPermissions::flush();
    $this->actingAs($client)->getJson('/tickets/similar?project_id='.$this->project->id.'&q=salvataggio carrello')->assertOk()->assertJsonCount(0);
    $this->actingAs($client)->getJson('/tickets/similar?project_id='.$other->id.'&q=salvataggio carrello')->assertOk()->assertJsonCount(0);
});

it('calcola i codici TOTP come lo standard RFC 6238', function () {
    // Vettore di prova dell'RFC 6238 (chiave ASCII «12345678901234567890», SHA1).
    $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
    expect(TwoFactor::code($secret, intdiv(59, 30)))->toBe('287082')
        ->and(TwoFactor::code($secret, intdiv(1111111109, 30)))->toBe('081804')
        ->and(TwoFactor::verify($secret, '081804', null, 1111111109))->toBe(intdiv(1111111109, 30))
        // Lo stesso codice non vale due volte.
        ->and(TwoFactor::verify($secret, '081804', intdiv(1111111109, 30), 1111111109))->toBeNull();
});

it('attiva la verifica in due passaggi e la chiede all\'accesso', function () {
    $user = User::factory()->create(['username' => 'mario', 'password' => 'password-sicura-1']);

    $this->actingAs($user)->get('/account/two-factor')->assertOk()->assertSee('<svg', false);
    $secret = session('two_factor.setup');
    $this->post('/account/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/account/two-factor', ['code' => TwoFactor::code($secret, TwoFactor::currentStep())])
        ->assertRedirect('/account/two-factor')->assertSessionHas('two_factor.codes');
    $codes = session('two_factor.codes');
    expect($user->fresh()->hasTwoFactor())->toBeTrue();

    auth()->logout();
    $this->flushSession();
    $this->post('/login', ['username' => 'mario', 'password' => 'password-sicura-1'])->assertRedirect('/login/two-factor');
    $this->assertGuest();
    $this->post('/login/two-factor', ['code' => '123456'])->assertSessionHasErrors('code');
    $this->assertGuest();
    // Un codice di recupero vale una volta sola.
    $this->post('/login/two-factor', ['code' => $codes[0]])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->two_factor_recovery_codes)->toHaveCount(7);
});

it('blocca i tentativi ripetuti sul codice di verifica', function () {
    $user = User::factory()->create(['username' => 'mario', 'password' => 'password-sicura-1']);
    $user->forceFill(['two_factor_secret' => 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 'two_factor_confirmed_at' => now()])->save();
    $login = fn () => $this->post('/login', ['username' => 'mario', 'password' => 'password-sicura-1'])->assertRedirect('/login/two-factor');
    $wrong = fn () => $this->post('/login/two-factor', ['code' => '000000']);

    // Dopo 5 codici errati si torna alla password.
    $login();
    foreach (range(1, 4) as $i) {
        $wrong()->assertSessionHasErrors('code');
    }
    $wrong()->assertRedirect('/login');
    $this->get('/login/two-factor')->assertRedirect('/login');

    // Oltre 20 errori in un giorno anche il codice giusto viene rifiutato.
    foreach (range(1, 3) as $round) {
        // Il limite per indirizzo IP della rotta (10 al minuto) non c'entra qui.
        $this->travel(2)->minutes();
        $login();
        foreach (range(1, 5) as $i) {
            $wrong();
        }
    }
    $this->travel(2)->minutes();
    $login();
    $this->post('/login/two-factor', ['code' => TwoFactor::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', TwoFactor::currentStep())])
        ->assertRedirect('/login')->assertSessionHasErrors('username');
    $this->assertGuest();
});

it('obbliga i ruoli configurati ad attivarla e l\'amministratore può azzerarla', function () {
    config(['tracker.users.two_factor_required_roles' => ['developer']]);
    $this->actingAs($this->dev)->get('/tickets')->assertRedirect('/account/two-factor');
    $this->actingAs($this->dev)->get('/account/two-factor')->assertOk()->assertSee('obbligatoria');

    $this->dev->forceFill(['two_factor_secret' => 'GEZDGNBVGY3TQOJQ', 'two_factor_confirmed_at' => now()])->save();
    $this->actingAs($this->dev)->get('/tickets')->assertOk();
    Livewire\Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $this->dev])->call('resetTwoFactor');
    expect($this->dev->fresh()->hasTwoFactor())->toBeFalse();
});

function rawMail(string $from, string $subject, string $body, bool $attachment = false, ?string $auth = null): string
{
    $domain = substr((string) strrchr($from, '@'), 1);
    $auth ??= "mx.example.com; spf=pass smtp.mailfrom=$from; dkim=pass header.d=$domain; dmarc=pass header.from=$domain";
    $headers = ($auth !== '' ? "Authentication-Results: $auth\r\n" : '')."From: <$from>\r\nTo: tracker@example.com\r\nSubject: $subject\r\nMIME-Version: 1.0\r\n";
    if (! $attachment) {
        return $headers."Content-Type: text/plain; charset=UTF-8\r\n\r\n$body\r\n";
    }

    return $headers."Content-Type: multipart/mixed; boundary=\"b\"\r\n\r\n--b\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n$body\r\n"
        ."--b\r\nContent-Type: text/plain; name=\"log.txt\"\r\nContent-Disposition: attachment; filename=\"log.txt\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".base64_encode('righe di log')."\r\n"
        ."--b\r\nContent-Type: application/octet-stream; name=\"virus.exe\"\r\nContent-Disposition: attachment; filename=\"virus.exe\"\r\n\r\nMZ\r\n--b--\r\n";
}

it('crea anomalie e note dalle email dei mittenti conosciuti', function () {
    Storage::fake('local');
    config(['tracker.mail.project_id' => $this->project->id, 'tracker.mail.token' => 'segreto-mail', 'tracker.mail.authserv_id' => 'mx.example.com']);
    $client = clientOf($this->project, [], ['email' => 'cliente@example.com']);

    $raw = rawMail('Cliente@Example.com', 'Stampa non funziona', "Non stampa.\n\n-- \nFirma", attachment: true);
    $this->call('POST', '/mail/inbound', [], [], [], ['HTTP_X_TRACKER_TOKEN' => 'sbagliato'], $raw)->assertNotFound();
    $id = $this->call('POST', '/mail/inbound', [], [], [], ['HTTP_X_TRACKER_TOKEN' => 'segreto-mail'], $raw)->assertCreated()->json('issue.id');

    $ticket = Ticket::query()->findOrFail($id);
    expect($ticket->reporter_id)->toBe($client->id)
        ->and($ticket->summary)->toBe('Stampa non funziona')
        ->and($ticket->description)->toBe('Non stampa.')
        // L'eseguibile viene scartato come nei caricamenti normali.
        ->and($ticket->attachments()->pluck('filename')->all())->toBe(['log.txt']);

    // Risposta alla notifica: diventa una nota, senza la parte citata.
    $reply = rawMail('cliente@example.com', 'Re: [Portale #'.$ticket->id.'] Stampa non funziona', "Ora va.\n\nIl giorno lun 1 ha scritto:\n> Non stampa.");
    $this->artisan('tracker:mail-in', ['--file' => tap(tempnam(sys_get_temp_dir(), 'eml'), fn ($f) => file_put_contents($f, $reply))])->assertSuccessful();
    expect($ticket->notes()->value('body'))->toBe('Ora va.');

    // Mittente sconosciuto: rifiutato.
    $this->call('POST', '/mail/inbound', [], [], [], ['HTTP_X_TRACKER_TOKEN' => 'segreto-mail'], rawMail('ignoto@example.com', 'Spam', 'x'))->assertUnprocessable();
    expect(Ticket::query()->count())->toBe(1);
});

it('rifiuta le email con il mittente non autenticato dal server di posta', function () {
    config(['tracker.mail.project_id' => $this->project->id, 'tracker.mail.token' => 'segreto-mail', 'tracker.mail.authserv_id' => 'mx.example.com']);
    clientOf($this->project, [], ['email' => 'cliente@example.com']);
    $send = fn (string $raw) => $this->call('POST', '/mail/inbound', [], [], [], ['HTTP_X_TRACKER_TOKEN' => 'segreto-mail'], $raw);

    // Nessun risultato di autenticazione, DMARC fallito, o firmato da un altro dominio.
    $send(rawMail('cliente@example.com', 'Falsa', 'x', auth: ''))->assertUnprocessable();
    $send(rawMail('cliente@example.com', 'Falsa', 'x', auth: 'mx.example.com; dmarc=fail header.from=example.com'))->assertUnprocessable();
    $send(rawMail('cliente@example.com', 'Falsa', 'x', auth: 'mx.example.com; dkim=pass header.d=attaccante.test'))->assertUnprocessable();
    // Un Authentication-Results scritto dal mittente, con un altro authserv-id, non conta.
    $send(rawMail('cliente@example.com', 'Falsa', 'x', auth: 'mx.attaccante.test; dmarc=pass header.from=example.com'))->assertUnprocessable();
    expect(Ticket::query()->count())->toBe(0);

    $send(rawMail('cliente@example.com', 'Vera', 'x', auth: 'mx.example.com; dkim=pass header.d=example.com'))->assertCreated();
    config(['tracker.mail.require_authentication' => false]);
    $send(rawMail('cliente@example.com', 'Senza controllo', 'x', auth: ''))->assertCreated();
    expect(Ticket::query()->count())->toBe(2);
});

it('mostra le notifiche nella campanella anche senza email', function () {
    Notification::fake();
    $reporter = clientOf($this->project, [], ['notification_settings' => ['note_added' => 'app', 'ticket_updated' => 'never']]);
    $ticket = openTicket($reporter, $this->project);
    app(TicketService::class)->addNote($this->dev, $ticket, 'Ci guardo io');
    app(TicketService::class)->update($this->dev, $ticket->fresh(), ['priority' => 50]);

    Notification::assertSentTo($reporter, TicketAlert::class, fn ($n) => $n->toArray($reporter)['event'] === 'note_added');
    Notification::assertNotSentTo($reporter, TicketNotification::class);
    Notification::assertSentToTimes($reporter, TicketAlert::class, 1);
});

it('apre una notifica segnandola come letta', function () {
    $ticket = openTicket($this->dev, $this->project, ['summary' => 'Da leggere']);
    $this->dev->notify(new TicketAlert($ticket, 'assigned', 'Ti hanno assegnato il ticket'));
    $id = $this->dev->notifications()->value('id');

    $this->actingAs($this->dev)->get('/tickets')->assertSee('1 da leggere');
    $this->get('/notifications')->assertOk()->assertSee('Da leggere')->assertSee('Ti hanno assegnato il ticket');
    $this->get('/notifications/'.$id)->assertRedirect('/tickets/'.$ticket->id);
    expect($this->dev->unreadNotifications()->count())->toBe(0);

    $other = User::factory()->create();
    $this->actingAs($other)->get('/notifications/'.$id)->assertNotFound();
});

it('registra il tempo sulle note e lo riassume nel resoconto', function () {
    $ticket = openTicket($this->dev, $this->project, ['summary' => 'Lavoro lungo']);
    $manager = User::factory()->role('manager')->create(['all_projects' => true]);
    $client = clientOf($this->project);

    $this->actingAs($this->dev)->get("/tickets/{$ticket->id}")->assertSee('name="time_tracking"', false);
    $this->post("/tickets/{$ticket->id}/notes", ['bugnote_text' => 'Analisi', 'time_tracking' => 'tanto'])->assertSessionHasErrors('time_tracking');
    $this->post("/tickets/{$ticket->id}/notes", ['bugnote_text' => 'Analisi', 'time_tracking' => '1:30']);
    $this->post("/tickets/{$ticket->id}/notes", ['bugnote_text' => 'Correzione', 'time_tracking' => '45']);
    expect($ticket->notes()->sum('time_minutes'))->toBe(135);
    $this->get("/tickets/{$ticket->id}")->assertSee('Tempo impiegato: 1:30')->assertSee('2:15');

    // Il cliente non vede né scrive il tempo.
    $this->actingAs($client)->get("/tickets/{$ticket->id}")->assertDontSee('name="time_tracking"', false)->assertDontSee('Tempo impiegato');
    $this->post("/tickets/{$ticket->id}/notes", ['bugnote_text' => 'Grazie', 'time_tracking' => '9:00']);
    expect($ticket->notes()->sum('time_minutes'))->toBe(135);

    $this->actingAs($this->dev)->get('/time')->assertForbidden();
    $this->actingAs($manager)->get('/time')->assertOk()->assertSee('Lavoro lungo')->assertSee('2:15');
    expect((string) $this->get('/time?export=csv')->streamedContent())->toContain('Lavoro lungo')->toContain('"90"');
});

it('imposta la scadenza dalla priorità se non indicata', function () {
    config(['tracker.fields.due_hours_by_priority' => [50 => 8]]);
    $this->travelTo(now()->startOfMinute());

    $urgent = openTicket($this->dev, $this->project, ['priority' => 50]);
    $normal = openTicket($this->dev, $this->project, ['priority' => 30]);
    // La scadenza scelta vale solo per chi può impostarla (due_date.update).
    $chosen = openTicket($this->admin, $this->project, ['priority' => 50, 'due_date' => now()->addDays(3)]);

    expect($urgent->due_date?->equalTo(now()->addHours(8)))->toBeTrue()
        ->and($normal->due_date)->toBeNull()
        ->and($chosen->due_date?->equalTo(now()->addDays(3)))->toBeTrue();
});

it('segnala le anomalie ferme nella mia vista e avvisa una volta l\'assegnatario', function () {
    Notification::fake();
    $ticket = openTicket($this->dev, $this->project, ['summary' => 'Dimenticata']);
    app(TicketService::class)->assign($this->admin, $ticket, $this->dev->id);
    Ticket::query()->whereKey($ticket->id)->update(['updated_at' => now()->subDays(20)]);

    $this->actingAs($this->dev)->get('/')->assertOk()->assertSee('Ferme da più di 14 giorni')->assertSee('Dimenticata');

    $this->artisan('tracker:notify-stale')->assertSuccessful();
    $this->artisan('tracker:notify-stale')->assertSuccessful();
    expect(Notification::sent($this->dev, TicketAlert::class)
        ->filter(fn ($n) => $n->toArray($this->dev)['event'] === 'stale'))->toHaveCount(1);
});

it('raccoglie i voti +1, uno per utente e non dal segnalatore', function () {
    $client = clientOf($this->project);
    $ticket = openTicket($client, $this->project);
    $this->dev->update(['preferences' => ['columns' => ['view' => ['id', 'votes', 'summary']]]]);

    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/vote")->assertRedirect();
    $this->get("/tickets/{$ticket->id}")->assertSee('Votata');
    $this->actingAs($client)->post("/tickets/{$ticket->id}/vote")->assertForbidden();
    expect($ticket->voters()->count())->toBe(1);
    $this->actingAs($this->dev)->get('/tickets')->assertOk()->assertSee('Voti');

    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/vote");
    expect($ticket->voters()->count())->toBe(0);
});

it('inserisce i testi predefiniti e propone le note private per ruolo', function () {
    config(['tracker.fields.private_notes_by_default_roles' => ['developer']]);
    $ticket = openTicket($this->dev, $this->project);
    $other = Project::query()->create(['name' => 'Altro']);

    $this->actingAs($this->dev)->post('/account/note-templates', ['name' => 'Saluto', 'body' => "Buongiorno,\r\nabbiamo preso in carico."])->assertRedirect();
    $this->post('/account/note-templates', ['name' => 'Altrove', 'body' => 'Solo altro progetto', 'project_id' => $other->id]);
    $this->post('/account/note-templates', ['name' => 'Di tutti', 'body' => 'x', 'shared' => 1]);
    expect(NoteTemplate::query()->where('name', 'Di tutti')->value('user_id'))->toBe($this->dev->id);

    $this->get("/tickets/{$ticket->id}")->assertSee('Saluto')->assertDontSee('Altrove')
        ->assertSee('id="bugnote_add_view_status" name="private" value="1" checked', false);

    $client = clientOf($this->project);
    $this->actingAs($client)->get('/account/note-templates')->assertDontSee('Saluto');
    $template = NoteTemplate::query()->where('name', 'Saluto')->firstOrFail();
    $this->delete('/account/note-templates/'.$template->id)->assertForbidden();
});

it('limita le etichette di un progetto a quel progetto', function () {
    $other = Project::query()->create(['name' => 'Altro']);
    $this->actingAs($this->admin)->post('/manage/tags', ['name' => 'solo-altro', 'project_id' => $other->id])->assertRedirect();
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->get("/tickets/{$ticket->id}")->assertDontSee('solo-altro');
    expect(fn () => app(TicketService::class)->attachTags($this->dev, $ticket, 'solo-altro'))
        ->toThrow(ValidationException::class);
    app(TicketService::class)->attachTags($this->dev, openTicket($this->dev, $other), 'solo-altro');
    expect(Tag::query()->where('name', 'solo-altro')->firstOrFail()->tickets()->count())->toBe(1);
});

it('non mostra il codice leggibile ma ci salta dal riquadro Anomalia #', function () {
    Livewire\Livewire::actingAs($this->admin)->test(ProjectManager::class)
        ->call('edit', $this->project->id)->set('code', 'p')->call('save')->assertHasErrors('code')
        ->set('code', 'prt')->call('save')->assertHasNoErrors();
    $ticket = openTicket($this->dev, $this->project);
    $other = openTicket($this->dev, Project::query()->create(['name' => 'Altro', 'code' => 'ALT']));

    $this->actingAs($this->dev)->get("/tickets/{$ticket->id}")->assertDontSee("PRT-{$ticket->id}");
    $this->post('/tickets/jump', ['bug_id' => 'prt-'.$ticket->id])->assertRedirect('/tickets/'.$ticket->id);
    $this->post('/tickets/jump', ['bug_id' => 'PRT-'.$other->id])->assertSessionHasErrors('bug_id');
});

it('aggiunge collaboratori che ricevono gli avvisi e compaiono nella mia vista', function () {
    Notification::fake();
    $helper = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'aiuto']);
    $client = clientOf($this->project);
    $ticket = openTicket($client, $this->project, ['summary' => 'Serve una mano']);

    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/collaborators", ['user_id' => $client->id])->assertSessionHasErrors('collaborator');
    $this->post("/tickets/{$ticket->id}/collaborators", ['user_id' => $helper->id])->assertRedirect();
    expect($ticket->collaborators()->pluck('username')->all())->toBe(['aiuto'])
        ->and($ticket->watchers()->whereKey($helper->id)->exists())->toBeTrue();
    Notification::assertSentTo($helper, TicketAlert::class, fn ($n) => $n->toArray($helper)['event'] === 'assigned');

    $this->actingAs($helper)->get('/')->assertSee('Collaboro (non risolte)')->assertSee('Serve una mano');
    $this->actingAs($client)->post("/tickets/{$ticket->id}/collaborators", ['user_id' => $helper->id])->assertForbidden();
    $this->actingAs($this->dev)->delete("/tickets/{$ticket->id}/collaborators/{$helper->id}")->assertRedirect();
    expect($ticket->collaborators()->count())->toBe(0);
});

it('mostra una sola volta l\'errore del codice di verifica', function () {
    $user = User::factory()->create(['username' => 'mario', 'password' => 'password-sicura-1']);
    $user->forceFill(['two_factor_secret' => 'GEZDGNBVGY3TQOJQ', 'two_factor_confirmed_at' => now()])->save();

    $this->post('/login', ['username' => 'mario', 'password' => 'password-sicura-1']);
    $this->post('/login/two-factor', ['code' => '000000']);
    expect(substr_count((string) $this->get('/login/two-factor')->getContent(), 'Codice non valido.'))->toBe(1);
});
