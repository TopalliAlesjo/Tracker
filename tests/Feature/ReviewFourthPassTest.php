<?php

use App\Models\Attachment;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\TicketRelation;
use App\Models\User;
use App\Support\CustomFields\CustomFields;
use App\Support\Projects\ProjectPermissions;
use App\Support\Rss;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\IssueList;
use App\Support\Tickets\Summary;
use App\Support\Tickets\TicketService;
use App\Support\Ui\RecentlyVisited;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
 * Quarta revisione: ogni test copre un difetto trovato e corretto. I moduli si
 * provano con valori di testo, come li manda il browser.
 */

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->service = app(TicketService::class);
    Storage::fake('local');
});

function fourthStatus(string $key): Status
{
    return Status::query()->where('key', $key)->sole();
}

function fourthField(Project $project, array $attributes): CustomField
{
    $field = CustomField::query()->create($attributes + ['name' => 'Causa', 'type' => 'string']);
    $field->projects()->attach($project, ['sequence' => 0]);
    ProjectPermissions::flush();

    return $field;
}

function fourthApi(User $user, string $method, string $uri, array $data = [])
{
    app('auth')->forgetGuards();

    return test()->json($method, '/api/rest/'.$uri, $data, ['Authorization' => $user->createToken('api', ['mcp', 'api'])->plainTextToken]);
}

function fourthMcp(User $user, string $name, array $arguments): array
{
    app('auth')->forgetGuards();
    $response = test()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]],
        ['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer '.$user->createToken('ai', ['mcp'])->plainTextToken])->assertOk();

    return [(bool) $response->json('result.isError'), (string) $response->json('result.content.0.text')];
}

/** Modulo di modifica completo, con i valori di testo che invia il browser. */
function fourthForm(Ticket $ticket, array $changes = []): array
{
    return array_map('strval', array_merge([
        'category_id' => 0, 'handler_id' => $ticket->handler_id ?? 0, 'priority' => $ticket->priority, 'severity' => $ticket->severity,
        'reproducibility' => $ticket->reproducibility, 'status' => $ticket->status_id, 'resolution' => $ticket->resolution,
        'version' => 0, 'target_version' => 0, 'fixed_in_version' => 0, 'summary' => $ticket->summary, 'description' => $ticket->description,
    ], $changes));
}

function fourthMail(string $headers, string $body = 'Testo'): string
{
    return $headers."From: <cliente@example.com>\r\nTo: tracker@example.com\r\nSubject: Prova\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n$body\r\n";
}

it('crea, modifica e cambia stato con l\'assegnatario inviato come testo', function () {
    $version = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '1.0']);
    $this->actingAs($this->dev)->post('/tickets', [
        'project_id' => (string) $this->project->id, 'category_id' => '0', 'reproducibility' => '10', 'severity' => '50', 'priority' => '30',
        'product_version' => (string) $version->id, 'target_version' => (string) $version->id, 'handler_id' => (string) $this->dev->id, 'summary' => 'Dal modulo', 'description' => 'x',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $ticket = Ticket::query()->where('summary', 'Dal modulo')->sole();
    expect($ticket->handler_id)->toBe($this->dev->id)->and($ticket->version_id)->toBe($version->id)
        ->and($ticket->category_id)->toBeNull()->and($ticket->status->key)->toBe('assigned');

    $this->post("/tickets/{$ticket->id}", ['_method' => 'PUT'] + fourthForm($ticket, ['handler_id' => $this->admin->id, 'version' => $version->id, 'target_version' => $version->id]))
        ->assertSessionHasNoErrors()->assertRedirect("/tickets/{$ticket->id}");
    expect($ticket->refresh()->handler_id)->toBe($this->admin->id);

    $this->post("/tickets/{$ticket->id}/status", ['status' => (string) fourthStatus('feedback')->id, 'handler_id' => (string) $this->dev->id])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($ticket->refresh()->handler_id)->toBe($this->dev->id);

    // «0» vuol dire nessuno; senza modifiche la cronologia non cresce.
    $this->post("/tickets/{$ticket->id}", ['_method' => 'PUT'] + fourthForm($ticket, ['handler_id' => 0, 'version' => $version->id, 'target_version' => $version->id]))->assertSessionHasNoErrors();
    expect($ticket->refresh()->handler_id)->toBeNull();
    $rows = $ticket->history()->count();
    $this->post("/tickets/{$ticket->id}", ['_method' => 'PUT'] + fourthForm($ticket, ['version' => $version->id, 'target_version' => $version->id]))->assertSessionHasNoErrors();
    expect($ticket->history()->count())->toBe($rows);
});

it('non salva i file di chi non può allegarli, né dall\'API né dal modulo', function () {
    $ticket = openTicket($this->dev, $this->project);
    Ticket::query()->whereKey($ticket->id)->update(['status_id' => fourthStatus('closed')->id]);
    $file = ['name' => 'log.txt', 'content' => base64_encode('righe')];

    expect(fourthApi($this->dev, 'POST', "issues/{$ticket->id}/files", ['files' => [$file]])->getStatusCode())->toBeGreaterThanOrEqual(400);
    expect(Attachment::query()->count())->toBe(0)->and(Storage::disk('local')->allFiles('attachments'))->toBe([]);
});

it('annullando il salvataggio annulla anche nota, righe e file già scritti', function () {
    $ticket = openTicket($this->dev, $this->project);
    $file = UploadedFile::fake()->createWithContent('log.txt', 'righe');

    expect(fn () => $this->service->batch(function () use ($ticket, $file) {
        $this->service->addNote($this->dev, $ticket, 'con file');
        $this->service->attach($this->dev, $ticket, $file, app(AttachmentStore::class));
        throw new RuntimeException('interrotto');
    }))->toThrow(RuntimeException::class);
    expect($ticket->notes()->count())->toBe(0)->and(Attachment::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('attachments'))->toBe([]);

    // Al contrario, eliminando: se il salvataggio fallisce il file resta.
    $attachment = $this->service->attach($this->dev, $ticket->refresh(), UploadedFile::fake()->createWithContent('log.txt', 'righe'), app(AttachmentStore::class));
    expect(fn () => DB::transaction(function () use ($attachment) {
        app(AttachmentStore::class)->delete($attachment);
        throw new RuntimeException('interrotto');
    }))->toThrow(RuntimeException::class);
    expect(Attachment::query()->count())->toBe(1);
    Storage::disk('local')->assertExists($attachment->path);
    app(AttachmentStore::class)->delete(Attachment::query()->findOrFail($attachment->id));
    Storage::disk('local')->assertMissing($attachment->path);
});

it('nell\'API nota e allegati si salvano insieme o per niente', function () {
    $ticket = openTicket($this->dev, $this->project);
    $good = ['name' => 'log.txt', 'content' => base64_encode('righe')];
    fourthApi($this->dev, 'POST', "issues/{$ticket->id}/notes", ['text' => 'Con file', 'files' => [$good]])->assertCreated();
    expect($ticket->notes()->sole()->attachments()->count())->toBe(1);

    expect(fourthApi($this->dev, 'POST', "issues/{$ticket->id}/notes", ['text' => 'Vietato', 'files' => [$good, ['name' => 'virus.exe', 'content' => base64_encode('MZ')]]])->getStatusCode())->toBeGreaterThanOrEqual(400);
    expect($ticket->notes()->count())->toBe(1)->and(Attachment::query()->count())->toBe(1)->and(Storage::disk('local')->allFiles('attachments'))->toHaveCount(1);
});

it('pretende i campi obbligatori alla risoluzione da ogni via', function () {
    $field = fourthField($this->project, ['display_resolved' => true, 'require_resolved' => true]);
    $input = CustomFields::inputName($field);
    $resolved = fourthStatus('suspended');
    $ticket = openTicket($this->dev, $this->project);
    Ticket::query()->whereKey($ticket->id)->update(['status_id' => fourthStatus('work_in_progress')->id]);
    $ticket = $ticket->fresh();
    $status = fn (): string => $ticket->fresh()->status->key;

    expect(fn () => $this->service->changeStatus($this->dev, $ticket->fresh(), $resolved))->toThrow(ValidationException::class);
    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}", ['_method' => 'PUT'] + fourthForm($ticket, ['status' => $resolved->id]))->assertSessionHasErrors($input);
    $this->post('/tickets/bulk/apply', ['action' => 'RESOLVE', 'bug_arr' => [$ticket->id], 'resolution' => 20]);
    $this->post("/tickets/{$ticket->id}/quick", ['status' => (string) $resolved->id])->assertSessionHasErrors($input);
    expect($status())->toBe('work_in_progress');

    $this->post("/tickets/{$ticket->id}/status", ['status' => (string) $resolved->id, $input => ''])->assertSessionHasErrors($input);
    $this->post("/tickets/{$ticket->id}/status", ['status' => (string) $resolved->id, $input => 'Cavo'])->assertSessionHasNoErrors();
    expect($status())->toBe('suspended')->and(CustomFields::values($ticket->fresh()))->toBe([$field->id => 'Cavo']);
});

it('compila i campi obbligatori alla risoluzione dall\'API e dagli assistenti AI', function () {
    $field = fourthField($this->project, ['display_resolved' => true, 'require_resolved' => true]);
    [$a, $b] = [openTicket($this->dev, $this->project), openTicket($this->dev, $this->project)];
    Ticket::query()->whereKey([$a->id, $b->id])->update(['status_id' => fourthStatus('work_in_progress')->id]);

    fourthApi($this->dev, 'PATCH', "issues/{$a->id}", ['status' => ['name' => 'suspended']])->assertStatus(422);
    expect($a->fresh()->status->key)->toBe('work_in_progress');
    fourthApi($this->dev, 'PATCH', "issues/{$a->id}", ['status' => ['name' => 'suspended'], 'custom_fields' => [['field' => ['name' => 'Causa'], 'value' => 'Cavo']]])->assertSuccessful();
    expect($a->fresh()->status->key)->toBe('suspended')->and(CustomFields::values($a->fresh()))->toBe([$field->id => 'Cavo']);

    [$error, $text] = fourthMcp($this->dev, 'change-status', ['id' => $b->id, 'status' => 'suspended']);
    expect($error)->toBeTrue()->and($text)->toContain('Causa');
    [$error, $text] = fourthMcp($this->dev, 'change-status', ['id' => $b->id, 'status' => 'suspended', 'custom_fields' => [['name' => 'Causa', 'value' => 'Spina']]]);
    expect($error)->toBeFalse($text)->and($b->fresh()->status->key)->toBe('suspended')->and(CustomFields::values($b->fresh()))->toBe([$field->id => 'Spina']);
});

it('collega tutte le anomalie indicate o nessuna', function () {
    [$a, $b] = [openTicket($this->dev, $this->project), openTicket($this->dev, $this->project)];
    $this->actingAs($this->dev)->post("/tickets/{$a->id}/relations", ['rel_type' => '1', 'dest_bug_id' => $b->id.'|999999'])->assertSessionHasErrors('dest_bug_id');
    expect(TicketRelation::query()->count())->toBe(0)->and($b->history()->where('field', 'relation_added')->count())->toBe(0);
});

it('dal cambio di stato assegna al sostituto di chi è assente', function () {
    $substitute = User::factory()->role('developer')->create(['all_projects' => true]);
    $absent = User::factory()->role('developer')->create(['all_projects' => true, 'absent_until' => now()->addWeek(), 'substitute_id' => $substitute->id]);
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/status", ['status' => (string) fourthStatus('to_be_confirmed')->id, 'handler_id' => (string) $absent->id])
        ->assertSessionHasNoErrors()->assertSessionHas('status', fn (string $m): bool => str_contains($m, 'sostituto'));
    // Lo stato resta quello scelto, non passa ad «assegnata».
    expect($ticket->refresh()->handler_id)->toBe($substitute->id)->and($ticket->status->key)->toBe('to_be_confirmed')
        ->and($ticket->history()->where('field', 'absence_substitute')->count())->toBe(1);
});

it('spostando toglie assegnatario e collaboratori che nel nuovo progetto non lavorano', function () {
    $other = Project::query()->create(['name' => 'Altro']);
    $local = User::factory()->role('developer')->create(['all_projects' => false]);
    $local->projects()->attach($this->project);
    $ticket = openTicket($this->dev, $this->project);
    $this->service->assign($this->admin, $ticket, $local->id);
    $ticket->collaborators()->attach([$local->id, $this->dev->id]);

    $this->service->update($this->admin, $ticket->fresh(), ['project_id' => $other->id]);
    expect($ticket->refresh()->handler_id)->toBeNull()->and($ticket->collaborators()->pluck('users.id')->all())->toBe([$this->dev->id])
        ->and($ticket->history()->whereIn('field', ['handler_id', 'collaborator_removed'])->pluck('field')->countBy()->all())->toMatchArray(['collaborator_removed' => 1]);

    // Anche spostandone più di una insieme.
    $many = collect([1, 2])->map(fn () => $this->service->assign($this->admin, openTicket($this->dev, $this->project), $local->id)->id)->all();
    $this->actingAs($this->admin)->post('/tickets/bulk/apply', ['action' => 'MOVE', 'bug_arr' => array_map('strval', $many), 'project_id' => (string) $other->id])->assertRedirect('/tickets');
    expect(Ticket::query()->whereKey($many)->pluck('handler_id')->all())->toBe([null, null]);

    // Chi può lavorarci resta, anche se intanto è stato disattivato (è storia dell'anomalia).
    $ticket = openTicket($this->dev, $this->project);
    $this->service->assign($this->admin, $ticket, $this->dev->id);
    $this->dev->forceFill(['is_active' => false])->save();
    $this->service->update($this->admin, $ticket->fresh(), ['project_id' => $other->id]);
    expect($ticket->refresh()->handler_id)->toBe($this->dev->id);
});

it('accetta in Account la stessa lunghezza di email che accetta l\'amministratore', function () {
    $email = str_repeat('a', 60).'@example.com';
    $this->dev->forceFill(['email' => $email])->save();
    $this->actingAs($this->dev)->get('/account')->assertOk()->assertSee('maxlength="255"', false);
    $this->post('/account', ['_method' => 'PUT', 'email' => $email, 'realname' => 'Dev'])->assertSessionDoesntHaveErrors('email');
});

it('evidenzia il testo cercato senza rompere i caratteri speciali', function (string $q, string $expected) {
    openTicket($this->dev, $this->project, ['summary' => 'Tom & Jerry <b> amp']);
    $this->actingAs($this->dev)->get('/search?q='.urlencode($q))->assertOk()->assertSee($expected, false);
})->with([['amp', 'Tom &amp; Jerry &lt;b&gt; <mark>amp</mark>'], ['Tom & J', '<mark>Tom &amp; J</mark>erry']]);

it('copia note con le date originali e allegati, ma non quelli delle note che non si leggono', function () {
    $ticket = openTicket($this->admin, $this->project);
    $store = app(AttachmentStore::class);
    $file = fn (string $name) => UploadedFile::fake()->createWithContent($name, $name);
    $public = $this->service->addNote($this->admin, $ticket, 'Pubblica');
    $private = $this->service->addNote($this->admin, $ticket, 'Privata', true);
    TicketNote::query()->whereKey($public->id)->toBase()->update(['created_at' => '2024-03-01 10:00:00', 'updated_at' => '2024-03-02 10:00:00']);
    $this->service->attach($this->admin, $ticket, $file('anomalia.txt'), $store);
    $this->service->attach($this->admin, $ticket, $file('pubblica.txt'), $store, $public);
    $this->service->attach($this->admin, $ticket, $file('privata.txt'), $store, $private);
    $lost = $this->service->attach($this->admin, $ticket, $file('persa.txt'), $store);
    Storage::disk('local')->delete($lost->path);

    config(['tracker.roles.developer.can' => array_values(array_diff(config('tracker.roles.developer.can'), ['notes.private']))]);
    $copy = $this->service->copy($this->dev, $ticket->fresh(), $this->project, $store);
    $note = $copy->notes()->sole();
    expect($note->created_at->toDateTimeString())->toBe('2024-03-01 10:00:00')->and($note->updated_at->toDateTimeString())->toBe('2024-03-02 10:00:00')
        ->and($copy->attachments()->orderBy('id')->get()->map(fn ($a) => [$a->filename, $a->note_id])->all())->toBe([['anomalia.txt', null], ['pubblica.txt', $note->id]]);
    // Le immagini incollate nel testo puntano ai file della copia.
    [$old, $new] = [$ticket->attachments()->where('filename', 'anomalia.txt')->value('id'), $copy->attachments()->where('filename', 'anomalia.txt')->value('id')];
    $ticket->forceFill(['description' => "![a](/attachments/$old) ![b](/attachments/{$old}9)"])->save();
    TicketNote::query()->whereKey($public->id)->toBase()->update(['body' => "![a](/attachments/$old)"]);
    $second = $this->service->copy($this->dev, $ticket->fresh(), $this->project, $store);
    $target = $second->attachments()->where('filename', 'anomalia.txt')->value('id');
    expect($target)->not->toBe($new)->and($second->fresh()->description)->toBe("![a](/attachments/$target) ![b](/attachments/{$old}9)")
        ->and($second->notes()->sole()->body)->toBe("![a](/attachments/$target)")->and($second->notes()->sole()->updated_at->toDateTimeString())->toBe('2024-03-02 10:00:00');
    // File propri: eliminando l'originale la copia si legge ancora.
    $copied = $copy->attachments()->where('filename', 'anomalia.txt')->sole();
    $store->delete($ticket->attachments()->where('filename', 'anomalia.txt')->sole());
    expect(Storage::disk('local')->get($copied->path))->toBe('anomalia.txt');
});

it('importa due utenti con nomi lunghi uguali nei primi 50 caratteri', function () {
    legacyFixture();
    $long = str_repeat('x', 55);
    DB::connection('legacy')->table('legacy_user_table')->insert([
        ['id' => 21, 'username' => $long.'uno', 'realname' => 'Uno', 'email' => 'uno@example.com', 'password' => md5('a'), 'access_level' => 25, 'enabled' => true],
        ['id' => 22, 'username' => $long.'due', 'realname' => 'Due', 'email' => 'due@example.com', 'password' => md5('b'), 'access_level' => 25, 'enabled' => true],
    ]);
    foreach ([1, 2] as $run) {
        $this->artisan('tracker:import', ['--force' => true]);
        expect(User::query()->where('legacy_id', 21)->value('username'))->toBe(str_repeat('x', 50))
            ->and(User::query()->where('legacy_id', 22)->value('username'))->toBe(str_repeat('x', 47).'.22')
            ->and(User::query()->where('email', 'due@example.com')->count())->toBe(1);
    }
});

it('non perde le preferenze salvate da un\'altra pagina nello stesso momento', function () {
    $ticket = openTicket($this->dev, $this->project);
    $stale = User::query()->findOrFail($this->dev->id);
    IssueFilter::saveCurrent($this->dev, ['search' => 'stampa']);
    RecentlyVisited::add($stale, $ticket->id);
    Rss::reset(User::query()->findOrFail($this->dev->id));
    $saved = $this->dev->fresh()->preferences;
    expect($saved['filter']['search'])->toBe('stampa')->and($saved['recent'])->toBe([$ticket->id])->and($saved)->toHaveKey('rss_salt')
        ->and($stale->isDirty())->toBeFalse()->and($stale->preferences['filter']['search'])->toBe('stampa');
    // Anche la chiave RSS già mostrata resta valida.
    $old = User::query()->findOrFail($this->dev->id);
    expect(Rss::key($old))->toBe(Rss::key($this->dev->fresh()));
});

it('ignora le risposte automatiche e le ricevute', function (string $header) {
    config(['tracker.mail.project_id' => $this->project->id, 'tracker.mail.token' => 'segreto', 'tracker.mail.require_authentication' => false]);
    clientOf($this->project, [], ['email' => 'cliente@example.com']);
    $this->call('POST', '/mail/inbound', [], [], [], ['HTTP_X_TRACKER_TOKEN' => 'segreto'], fourthMail($header."\r\n"))->assertOk()->assertExactJson(['action' => 'ignored']);
    $path = tempnam(sys_get_temp_dir(), 'eml');
    file_put_contents($path, fourthMail($header."\r\n"));
    $this->artisan('tracker:mail-in', ['--file' => $path])->expectsOutputToContain('ignorato')->assertSuccessful();
    unlink($path);
    expect(Ticket::query()->count())->toBe(0);
})->with(['Auto-Submitted: auto-replied', 'Auto-Submitted: auto-generated (ferie)', 'Precedence: bulk', 'X-Autoreply: yes', 'Return-Path: <>']);

it('accetta le email scritte da persone anche con le intestazioni di automazione negative', function () {
    config(['tracker.mail.project_id' => $this->project->id, 'tracker.mail.token' => 'segreto', 'tracker.mail.require_authentication' => false]);
    clientOf($this->project, [], ['email' => 'cliente@example.com']);
    $this->call('POST', '/mail/inbound', [], [], [], ['HTTP_X_TRACKER_TOKEN' => 'segreto'], fourthMail("Auto-Submitted: no\r\nReturn-Path: <cliente@example.com>\r\n"))->assertCreated();
});

it('non si fa ingannare da risultati di autenticazione scritti dal mittente', function (string $auth, bool $accepted, string $id = 'mx.example.com') {
    config(['tracker.mail.project_id' => $this->project->id, 'tracker.mail.token' => 'segreto', 'tracker.mail.authserv_id' => $id]);
    clientOf($this->project, [], ['email' => 'cliente@example.com']);
    $response = $this->call('POST', '/mail/inbound', [], [], [], ['HTTP_X_TRACKER_TOKEN' => 'segreto'], fourthMail("Authentication-Results: $auth\r\n"));
    $accepted ? $response->assertCreated() : $response->assertUnprocessable();
})->with([
    'testo tra virgolette' => ['mx.example.com; spf=pass smtp.mailfrom="dkim=pass header.d=example.com x"@evil.test', false],
    'punto e virgola tra virgolette' => ['mx.example.com; spf=pass smtp.mailfrom="a; dkim=pass header.d=example.com; b"@evil.test', false],
    'virgolette con barra' => ['mx.example.com; spf=pass smtp.mailfrom="a\\"; dkim=pass header.d=example.com; b"@evil.test', false],
    'commento' => ['mx.example.com; spf=none (x; dkim=pass header.d=example.com)', false],
    'virgolette non chiuse' => ['mx.example.com; dkim=pass header.d=example.com; spf=none smtp.mailfrom="x', false],
    'motivo' => ['mx.example.com; dkim=fail reason="dkim=pass header.d=example.com"', false],
    'senza authserv_id' => ['mx.example.com; dkim=pass header.d=example.com', false, ''],
    'dominio diverso' => ['mx.example.com; dkim=pass header.d=notexample.com', false],
    'Gmail' => ['mx.example.com; dkim=pass header.i=@example.com header.s=s1 header.d=example.com header.b=abc; spf=pass (google.com: domain of x designates 1.2.3.4) smtp.mailfrom=x@example.com; dmarc=pass (p=NONE sp=NONE) header.from=example.com', true],
    'con versione e maiuscole' => ['MX.example.com 1; DKIM=pass (2048-bit key) header.d=Example.com', true],
    'sottodominio' => ['mx.example.com; spf=pass smtp.mailfrom=example.com', true],
]);

it('segnala in check-config le email in entrata senza authserv_id', function () {
    config(['tracker.mail.token' => 'segreto', 'tracker.mail.authserv_id' => '', 'tracker.mail.require_authentication' => true]);
    $this->artisan('tracker:check-config')->expectsOutputToContain('authserv_id')->assertSuccessful();
    config(['tracker.mail.authserv_id' => 'mx.example.com']);
    $this->artisan('tracker:check-config')->doesntExpectOutputToContain('authserv_id')->assertSuccessful();
});

it('segna le email inviate come automatiche', function () {
    config(['mail.default' => 'array']);
    Mail::raw('Prova', fn ($m) => $m->to('x@example.com')->subject('Prova'));
    $headers = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getHeaders();
    expect($headers->get('Auto-Submitted')->getBodyAsString())->toBe('auto-generated');
});

it('nel sommario conta come prima, con categorie omonime, risoluzioni e filtri', function () {
    $twin = Project::query()->create(['name' => 'Gemello']);
    $categories = array_map(fn (Project $p) => $p->categories()->create(['name' => 'Rete'])->id, [$this->project, $twin]);
    $this->travelTo('2026-12-01 09:00:00');
    $a = openTicket($this->dev, $this->project, ['category_id' => $categories[0], 'severity' => 80]);
    $b = openTicket($this->dev, $twin, ['category_id' => $categories[1], 'severity' => 50]);
    $c = openTicket($this->admin, $twin, ['severity' => 50]);
    $this->travelTo('2026-12-11 09:00:00');
    $this->service->update($this->admin, $a, ['resolution' => 20, 'handler_id' => $this->dev->id]);
    $release = function () use ($a) {
        Ticket::query()->whereKey($a->id)->update(['status_id' => fourthStatus('ready_to_release')->id]);
        $this->service->changeStatus($this->admin, $a->fresh(), fourthStatus('released'));
    };
    $release();
    // Riaperta e risolta di nuovo: conta la prima volta.
    $this->travelTo('2026-12-21 09:00:00');
    $this->service->changeStatus($this->admin, $a->fresh(), fourthStatus('reopened'));
    $release();

    $summary = new Summary($this->admin, IssueFilter::normalize(['status' => [IssueFilter::ANY]]));
    expect($summary->total())->toBe(3)
        ->and($summary->byCategory())->toBe([['label' => 'Rete', 'criteria' => ['category_id' => ['Rete']], 'open' => 1, 'resolved' => 1, 'closed' => 0, 'total' => 2]])
        ->and(array_column($summary->byProject(), 'total', 'label'))->toBe(['Gemello' => 2, 'Portale' => 1])
        ->and($summary->byHandler()[0])->toMatchArray(['user_id' => $this->dev->id, 'resolved' => 1, 'total' => 1])
        ->and($summary->byReporter()[0]['total'])->toBe(2)
        ->and($summary->timeStats())->toMatchArray(['max' => 20, 'average' => 20, 'total' => 20])
        ->and($summary->timeStats()['longest']->id)->toBe($a->id)
        ->and($summary->monthlyResolutionTime()[5])->toMatchArray(['label' => 'dic 26', 'days' => 10.0, 'count' => 1])
        ->and(array_sum(array_column($summary->weeklyTrend(), 'resolved')))->toBe(1)
        ->and(array_sum(array_column($summary->weeklyTrend(), 'opened')))->toBe(3)
        ->and($summary->byDate()[0])->toMatchArray(['days' => 1, 'opened' => 0, 'resolved' => 1])
        ->and($summary->longestOpen()[0])->toMatchArray(['days' => 20])
        ->and(array_map(fn ($r) => $r['ticket']->id, $summary->mostActive()))->toEqualCanonicalizing([$b->id, $c->id])
        ->and($summary->byResolution('handler_id', true)[0])->toMatchArray(['total' => 1, 'percent' => 0]);
    $this->actingAs($this->admin)->get('/summary')->assertOk();

    // Filtro vuoto: tutto a zero, nessun errore.
    $none = new Summary($this->admin, IssueFilter::normalize(['search' => 'inesistente']));
    expect($none->total())->toBe(0)->and($none->byDate()[0]['opened'])->toBe(0)->and($none->timeStats()['longest'])->toBeNull();
    $this->get('/summary?search=inesistente')->assertOk();
});

it('esporta oltre un blocco nell\'ordine dell\'elenco e limita la stampa', function () {
    $first = openTicket($this->dev, $this->project);
    $row = collect(DB::table('tickets')->find($first->id))->except(['id'])->all();
    foreach (array_chunk(array_map(fn (int $i): array => ['summary' => 'N'.$i] + $row, range(1, 620)), 20) as $rows) {
        DB::table('tickets')->insert($rows);
    }
    $lines = explode("\r\n", trim($this->actingAs($this->dev)->get('/tickets/export/csv')->assertOk()->streamedContent()));
    $filter = IssueFilter::current($this->dev);
    $ids = IssueList::ids($this->dev, $filter);
    expect($lines)->toHaveCount(622)->and($ids)->toHaveCount(621)
        ->and(IssueList::each($this->dev, $ids)->pluck('id')->all())->toBe($ids);

    config(['tracker.fields.print_max' => 600]);
    $this->get('/tickets/print')->assertRedirect('/tickets')->assertSessionHasErrors('print');
    $this->get('/tickets/export/word')->assertRedirect('/tickets')->assertSessionHasErrors('print');
    $this->post('/tickets/print', ['show_flag' => '1', 'bug_arr' => [(string) $first->id]])->assertOk()->assertSee('Problema di prova')->assertDontSee('N620');
    config(['tracker.fields.print_max' => 1000]);
    $this->get('/tickets/print')->assertOk()->assertSee('621');
});

it('nel registro modifiche conta tutto ma elenca un numero limitato di anomalie', function () {
    $version = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '2.0', 'is_released' => false]);
    $first = openTicket($this->dev, $this->project, ['target_version_id' => $version->id]);
    $row = collect(DB::table('tickets')->find($first->id))->except(['id'])->all();
    foreach (array_chunk(array_map(fn (int $i): array => ['summary' => 'N'.$i, 'fixed_in_version_id' => $version->id, 'status_id' => $i <= 505 ? fourthStatus('closed')->id : $row['status_id']] + $row, range(1, 509)), 20) as $rows) {
        DB::table('tickets')->insert($rows);
    }
    $this->actingAs($this->dev)->get('/changelog')->assertOk()->assertSee('505 anomalie')->assertSee('e altre 5:');
    $this->get('/roadmap')->assertOk()->assertSee('505 di 510 anomalie risolte')->assertSee('e altre 10:');
});

it('nel tempo impiegato somma per anomalia e utente senza le note che non si leggono', function () {
    config(['tracker.fields.time_tracking' => true, 'tracker.roles.manager.can' => array_values(array_diff(config('tracker.roles.manager.can'), ['notes.private']))]);
    $manager = User::factory()->role('manager')->create(['all_projects' => true]);
    [$a, $b] = [openTicket($this->dev, $this->project, ['summary' => 'Prima']), openTicket($this->dev, $this->project, ['summary' => 'Seconda'])];
    foreach ([[$a, $this->dev, 30, false], [$a, $this->dev, 15, false], [$a, $this->admin, 60, false], [$b, $this->dev, 5, false], [$b, $this->admin, 500, true]] as [$ticket, $user, $minutes, $private]) {
        TicketNote::query()->create(['ticket_id' => $ticket->id, 'user_id' => $user->id, 'body' => 'x', 'is_private' => $private, 'time_minutes' => $minutes]);
    }
    $page = $this->actingAs($manager)->get('/time')->assertOk()->assertViewHas('total', 110)->assertSeeInOrder(['Prima', '1:00', '0:45', 'Seconda', '0:05']);
    expect($page->viewData('byUser')->pluck('minutes', 'user_id')->map(fn ($m) => (int) $m)->all())->toEqualCanonicalizing([$this->dev->id => 50, $this->admin->id => 60]);
    expect(explode("\r\n", trim($this->get('/time?export=csv')->assertOk()->streamedContent())))->toHaveCount(5);
});

it('elimina in una volta tutti i caricamenti mai usati, anche più di mille', function () {
    $row = ['user_id' => $this->dev->id, 'ticket_id' => null, 'filename' => 'a.txt', 'size' => 1, 'mime' => 'text/plain', 'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)];
    foreach (array_chunk(range(1, 1500), 50) as $chunk) {
        DB::table('attachments')->insert(array_map(fn (int $i): array => ['path' => "attachments/$i.txt"] + $row, $chunk));
    }
    $this->artisan('tracker:prune-uploads')->assertSuccessful();
    expect(Attachment::query()->count())->toBe(0);
});
