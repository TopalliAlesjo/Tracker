<?php

use App\Jobs\SendWebhook;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\Status;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\TicketRelation;
use App\Models\User;
use App\Models\Webhook;
use App\Notifications\TicketNotification;
use App\Support\Mail\InboundMail;
use App\Support\Rss;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\IssueList;
use App\Support\Tickets\TicketService;
use App\Support\Tickets\Timeline;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
 * Bug trovati nella revisione della gestione delle anomalie: ogni test falliva
 * prima della correzione.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale', 'code' => 'PRT']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->service = app(TicketService::class);
});

function reviewStatus(string $key): Status
{
    return Status::query()->where('key', $key)->sole();
}

/** Anomalia portata direttamente in uno stato, senza passare dal workflow. */
function reviewTicketIn(User $reporter, Project $project, string $status, array $data = []): Ticket
{
    $ticket = openTicket($reporter, $project, $data);
    Ticket::query()->whereKey($ticket->id)->update(['status_id' => reviewStatus($status)->id]);

    return $ticket->fresh();
}

function reviewMcp(User $user, string $name, array $arguments): array
{
    app('auth')->forgetGuards();
    $token = $user->createToken('ai', ['mcp'])->plainTextToken;
    $response = test()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]],
        ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer $token"])->assertOk();

    return [(bool) $response->json('result.isError'), (string) $response->json('result.content.0.text')];
}

it('lo sviluppatore risolve dalla pagina «Cambia stato» con motivazione, assegnatario, duplicato e nota', function () {
    $ticket = reviewTicketIn($this->dev, $this->project, 'work_in_progress');
    $original = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/status", [
        'status' => reviewStatus('suspended')->id, 'resolution' => 60, 'handler_id' => $this->dev->id,
        'duplicate_id' => $original->id, 'bugnote_text' => 'Già segnalata',
    ])->assertRedirect("/tickets/{$ticket->id}");

    $ticket->refresh();
    expect($ticket->status->key)->toBe('suspended')
        ->and($ticket->resolution)->toBe(60)
        ->and($ticket->handler_id)->toBe($this->dev->id)
        ->and($ticket->notes()->value('body'))->toBe('Già segnalata');
});

it('lo sviluppatore risolve con i campi personalizzati richiesti alla risoluzione', function () {
    $field = CustomField::query()->create(['name' => 'Causa', 'type' => 'string', 'read_role' => 'reporter', 'write_role' => 'developer', 'display_resolved' => true, 'require_resolved' => true]);
    $this->project->customFields()->attach($field);
    $ticket = reviewTicketIn($this->dev, $this->project, 'work_in_progress');

    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/status", ['status' => reviewStatus('suspended')->id, 'custom_field_'.$field->id => 'Rete'])
        ->assertRedirect("/tickets/{$ticket->id}");
    expect($ticket->fresh()->status->key)->toBe('suspended')
        ->and($ticket->customValues()->value('value'))->toBe('Rete');

    $second = reviewTicketIn($this->dev, $this->project, 'work_in_progress');
    $field->update(['display_update' => true]);
    app('auth')->forgetGuards();
    $this->json('PATCH', "/api/rest/issues/{$second->id}", ['status' => ['name' => 'suspended'], 'custom_fields' => [['field' => ['id' => $field->id], 'value' => 'Disco']]],
        ['Authorization' => $this->dev->createToken('api', ['api'])->plainTextToken])->assertOk();
    expect($second->customValues()->value('value'))->toBe('Disco');
});

it('lo sviluppatore risolve in blocco, dal modulo di modifica con una nota e via MCP con la motivazione', function () {
    $bulk = reviewTicketIn($this->dev, $this->project, 'work_in_progress');
    Status::query()->where('key', 'released')->update(['is_active' => false]);
    $this->actingAs($this->dev)->post('/tickets/bulk/apply', ['action' => 'RESOLVE', 'bug_arr' => [$bulk->id], 'resolution' => 80, 'bugnote_text' => 'Rimandata'])
        ->assertRedirect('/tickets');
    expect($bulk->fresh()->status->key)->toBe('suspended')->and($bulk->fresh()->resolution)->toBe(80);

    $edited = reviewTicketIn($this->dev, $this->project, 'work_in_progress');
    $this->put("/tickets/{$edited->id}", [
        'priority' => $edited->priority, 'severity' => $edited->severity, 'reproducibility' => $edited->reproducibility, 'resolution' => 80,
        'status' => reviewStatus('suspended')->id, 'summary' => $edited->summary, 'description' => $edited->description, 'bugnote_text' => 'Sospesa dal modulo',
    ])->assertRedirect("/tickets/{$edited->id}");
    expect($edited->fresh()->status->key)->toBe('suspended')->and($edited->notes()->value('body'))->toBe('Sospesa dal modulo');

    $mcp = reviewTicketIn($this->dev, $this->project, 'work_in_progress');
    [$error] = reviewMcp($this->dev, 'change-status', ['id' => $mcp->id, 'status' => 'suspended', 'resolution' => 'suspended', 'note' => 'Ferma']);
    expect($error)->toBeFalse()->and($mcp->fresh()->resolution)->toBe(80);
});

it('la riapertura segna sempre la motivazione «riaperta»', function () {
    $ticket = reviewTicketIn($this->dev, $this->project, 'suspended');
    Ticket::query()->whereKey($ticket->id)->update(['resolution' => 80]);

    $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/status", ['status' => reviewStatus('reopened')->id, 'handler_id' => $this->dev->id])->assertRedirect("/tickets/{$ticket->id}");
    expect($ticket->fresh()->resolution)->toBe(30)->and($ticket->fresh()->handler_id)->toBe($this->dev->id);
});

it('chi non può assegnare non cambia lo stato «assegnando» allo stesso assegnatario', function () {
    $client = clientOf($this->project);
    $ticket = openTicket($client, $this->project);
    Ticket::query()->whereKey($ticket->id)->update(['handler_id' => $this->dev->id]);

    $this->actingAs($client)->post("/tickets/{$ticket->id}/assign", ['handler_id' => $this->dev->id])->assertForbidden();
    expect($ticket->fresh()->status->key)->toBe('new');
    expect(fn () => $this->service->assign($client, $ticket->fresh(), $this->dev->id))->toThrow(AuthorizationException::class);
});

it('avvisa di stato e assegnazione anche chi non può leggere la nota privata salvata insieme', function () {
    Notification::fake();
    Queue::fake();
    Webhook::query()->create(['name' => 'Tutti', 'url' => 'https://hooks.example.com/x', 'events' => ['ticket_updated', 'note_added']]);
    $client = clientOf($this->project, [], ['username' => 'cliente', 'notification_settings' => ['status_changed' => 'immediate', 'note_added' => 'immediate', 'mentioned' => 'immediate']]);
    $ticket = openTicket($client, $this->project);

    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/status", ['status' => reviewStatus('assigned')->id, 'bugnote_text' => 'Solo per noi, non per @cliente', 'private' => '1'])->assertRedirect();

    Notification::assertSentTo($client, TicketNotification::class, fn ($n) => $n->event === 'status_changed' && $n->noteId === null);
    Notification::assertSentToTimes($client, TicketNotification::class, 1);
    Queue::assertPushed(SendWebhook::class, fn (SendWebhook $job) => $job->payload['event'] === 'ticket_updated' && $job->payload['note'] === null);
    Queue::assertPushed(SendWebhook::class, 1);
});

it('la timeline non rivela note private e nomi dei loro allegati a chi non può leggerle', function () {
    $client = clientOf($this->project);
    $ticket = openTicket($client, $this->project);
    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/notes", ['bugnote_text' => 'Interna', 'private' => '1', 'ufile' => [UploadedFile::fake()->createWithContent('contratto-riservato.txt', 'x')]])->assertRedirect();
    $this->post("/tickets/{$ticket->id}/notes", ['bugnote_text' => 'Interna due', 'private' => '1', 'ufile' => [UploadedFile::fake()->createWithContent('eliminato-riservato.txt', 'x')]])->assertRedirect();
    $this->service->deleteNote($this->dev, TicketNote::query()->where('body', 'Interna due')->sole());

    $texts = fn (User $u): array => array_column(Timeline::events($u, now()->subDay(), now()->addDay(), 50), 'text');
    expect($texts($client))->toBe(['created'])
        ->and($texts($this->dev))->toContain('note', 'file_added', 'file_deleted');
    $this->actingAs($client)->get('/')->assertOk()->assertDontSee('riservato');

    // Note e allegati pubblici restano visibili.
    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/notes", ['bugnote_text' => 'Pubblica', 'ufile' => [UploadedFile::fake()->createWithContent('schermata.txt', 'x')]])->assertRedirect();
    expect($texts($client))->toContain('note', 'file_added', 'created');
});

it('chi rende privata un\'anomalia che poi non vede più salva comunque il modulo', function () {
    $updater = User::factory()->role('updater')->create(['all_projects' => true]);
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($updater)->put("/tickets/{$ticket->id}", [
        'priority' => $ticket->priority, 'severity' => $ticket->severity, 'reproducibility' => $ticket->reproducibility, 'resolution' => $ticket->resolution,
        'status' => $ticket->status_id, 'summary' => 'Dati riservati', 'description' => $ticket->description, 'view_state' => 50, 'bugnote_text' => 'La rendo privata',
    ])->assertRedirect('/tickets');

    expect($ticket->fresh()->is_private)->toBeTrue()->and($ticket->fresh()->summary)->toBe('Dati riservati')
        ->and($ticket->notes()->value('body'))->toBe('La rendo privata');

    // Lo stesso dall'API, se il ruolo può usarla.
    config(['tracker.roles.updater.can' => [...config('tracker.roles.updater.can'), 'mcp.use']]);
    $second = openTicket($this->dev, $this->project);
    app('auth')->forgetGuards();
    $this->json('PATCH', "/api/rest/issues/{$second->id}", ['summary' => 'Privata da API', 'view_state' => ['name' => 'private']],
        ['Authorization' => $updater->createToken('api', ['api'])->plainTextToken])->assertOk();
    expect($second->fresh()->is_private)->toBeTrue()->and($second->fresh()->summary)->toBe('Privata da API');
});

it('una scadenza scritta male è un errore, non toglie la scadenza', function () {
    $due = now()->addDays(5)->startOfMinute();
    $ticket = openTicket($this->admin, $this->project, ['due_date' => $due]);

    $this->actingAs($this->admin)->post('/tickets/bulk/apply', ['action' => 'UP_DUE_DATE', 'bug_arr' => [$ticket->id], 'due_date' => '31/12/2026 10:00'])
        ->assertOk()->assertSee('Data non valida');
    expect($ticket->fresh()->due_date?->equalTo($due))->toBeTrue();

    // Vuota: la scadenza si toglie davvero.
    $cleared = openTicket($this->admin, $this->project, ['due_date' => $due]);
    $this->post('/tickets/bulk/apply', ['action' => 'UP_DUE_DATE', 'bug_arr' => [$cleared->id], 'due_date' => ''])->assertRedirect('/tickets');
    expect($cleared->fresh()->due_date)->toBeNull();

    [$error, $message] = reviewMcp($this->admin, 'update-ticket', ['id' => $ticket->id, 'due_date' => 'quando capita']);
    expect($error)->toBeTrue()->and($message)->toContain('due_date')
        ->and($ticket->fresh()->due_date?->equalTo($due))->toBeTrue();
    [$error] = reviewMcp($this->admin, 'create-ticket', ['project' => 'PRT', 'summary' => 'Con data', 'description' => 'x', 'due_date' => 'quando capita']);
    expect($error)->toBeTrue();
});

it('si può togliere la scadenza dal modulo di modifica', function () {
    $ticket = openTicket($this->admin, $this->project, ['due_date' => now()->addDays(5)]);

    $this->actingAs($this->admin)->put("/tickets/{$ticket->id}", [
        'priority' => $ticket->priority, 'severity' => $ticket->severity, 'reproducibility' => $ticket->reproducibility, 'resolution' => $ticket->resolution,
        'status' => $ticket->status_id, 'summary' => $ticket->summary, 'description' => $ticket->description, 'due_date' => '',
    ])->assertRedirect("/tickets/{$ticket->id}");
    expect($ticket->fresh()->due_date)->toBeNull();
});

it('apre l\'anteprima di un allegato con «%» nel nome', function () {
    $ticket = openTicket($this->dev, $this->project);
    $path = 'attachments/x.pdf';
    Storage::disk('local')->put($path, "%PDF-1.4\n");
    $file = Attachment::query()->create(['ticket_id' => $ticket->id, 'user_id' => $this->dev->id, 'filename' => 'Sconto 50% à.pdf', 'path' => $path, 'size' => 9, 'mime' => 'application/pdf']);

    $this->actingAs($this->dev)->get("/attachments/{$file->id}/preview")->assertOk();
});

it('dopo un errore del modulo le immagini incollate restano collegate', function () {
    Category::query()->create(['project_id' => $this->project->id, 'name' => 'Web']);
    $image = $this->actingAs($this->dev)->post('/attachments', ['file' => fakePng('schermata.png')])->assertCreated()->json('id');

    $this->from('/tickets/new?project_id='.$this->project->id)->post('/tickets', ['project_id' => $this->project->id, 'summary' => 'Senza categoria', 'description' => "![x](/attachments/$image)", 'attachments' => [$image]])
        ->assertSessionHasErrors('category_id');
    $this->get('/tickets/new?project_id='.$this->project->id)->assertOk()
        ->assertSee('name="attachments[]" value="'.$image.'"', false);
});

it('esporta Excel e RSS validi anche con caratteri di controllo nel testo', function () {
    openTicket($this->dev, $this->project, ['summary' => 'Testo incollato', 'description' => "Prima\x0Bdopo\x08 & <b>"]);
    $this->dev->forceFill(['preferences' => ['columns' => ['excel' => ['id', 'summary', 'description']]]])->save();

    $xml = $this->actingAs($this->dev)->get('/tickets/export/excel')->assertOk()->streamedContent();
    expect(@simplexml_load_string($xml))->not->toBeFalse();

    $rss = $this->get('/rss/issues?'.http_build_query(['username' => 'dev', 'key' => Rss::key($this->dev)]))->assertOk()->getContent();
    expect(@simplexml_load_string($rss))->not->toBeFalse();
});

it('protegge dalle formule anche il CSV del tempo impiegato', function () {
    $ticket = openTicket($this->admin, $this->project, ['summary' => '=HYPERLINK("http://evil.example";"x")']);
    $this->service->addNote($this->admin, $ticket, 'Lavoro', minutes: 30);

    $csv = $this->actingAs($this->admin)->get('/time?export=csv')->assertOk()->streamedContent();
    expect($csv)->toContain('HYPERLINK')->not->toContain('"=HYPERLINK');
});

it('non mostra le etichette dei progetti che l\'utente non vede', function () {
    $client = clientOf($this->project);
    $hidden = Project::query()->create(['name' => 'Altro cliente']);
    $secret = Tag::query()->create(['name' => 'Acquisizione-Rossi', 'project_id' => $hidden->id, 'user_id' => $this->dev->id]);
    $common = Tag::query()->create(['name' => 'comune', 'user_id' => $this->dev->id]);
    $other = Tag::query()->create(['name' => 'altra', 'user_id' => $this->dev->id]);
    openTicket($client, $this->project)->tags()->attach([$common->id, $other->id]);
    openTicket($this->dev, $hidden)->tags()->attach([$other->id]);

    $this->actingAs($client)->get('/tags/'.$secret->id)->assertNotFound();
    $this->get('/tickets')->assertOk()->assertDontSee('Acquisizione-Rossi');
    // Il conteggio delle etichette correlate riguarda solo le anomalie visibili.
    $this->get('/tags/'.$common->id)->assertOk()->assertSee('<span class="badge">1</span>', false);
    $this->actingAs($this->dev)->get('/tags/'.$secret->id)->assertOk();
});

it('copiando in un altro progetto lascia le etichette riservate al progetto di origine', function () {
    $target = Project::query()->create(['name' => 'Destinazione']);
    $ticket = openTicket($this->dev, $this->project);
    $ticket->tags()->attach([Tag::query()->create(['name' => 'solo-portale', 'project_id' => $this->project->id])->id, Tag::query()->create(['name' => 'comune'])->id]);

    $copy = $this->service->copy($this->dev, $ticket, $target, app(AttachmentStore::class));
    expect($copy->tags()->pluck('name')->all())->toBe(['comune']);
});

it('l\'API non mostra le email a chi non gestisce gli utenti', function () {
    $ticket = openTicket(clientOf($this->project, [], ['email' => 'riservata@example.com']), $this->project);
    $get = function (User $user, string $uri) {
        app('auth')->forgetGuards();

        return $this->json('GET', '/api/rest/'.$uri, [], ['Authorization' => $user->createToken('api', ['api'])->plainTextToken])->assertOk();
    };

    expect($get($this->dev, 'issues/'.$ticket->id)->getContent())->not->toContain('riservata@example.com')
        ->and($get($this->admin, 'issues/'.$ticket->id)->getContent())->toContain('riservata@example.com');
    $get($this->dev, 'users/me')->assertJsonPath('email', $this->dev->email);
});

it('collega un duplicato già risolto via MCP senza annullare il collegamento', function () {
    $original = openTicket($this->dev, $this->project);
    $duplicate = reviewTicketIn($this->dev, $this->project, 'suspended');

    [$error, $message] = reviewMcp($this->dev, 'link-tickets', ['id' => $original->id, 'other_id' => $duplicate->id, 'type' => 'has_duplicate']);
    expect($error)->toBeFalse($message);
    $this->assertDatabaseHas('ticket_relations', ['source_id' => $duplicate->id, 'target_id' => $original->id, 'type' => 'duplicate_of']);
});

it('non va in errore con parametri insoliti nel filtro e nella ricerca', function (string $url) {
    openTicket($this->dev, $this->project);
    $this->actingAs($this->dev)->get($url)->assertSuccessful();
})->with([
    '/tickets?temporary=y&sort[]=id&dir[0][]=x',
    '/tickets?temporary=y&project_id[0][]=1',
    '/search?q[]=x',
]);

/** Esegue $rival subito dopo la prima query che contiene $needle, come una richiesta parallela arrivata nel mezzo. */
function reviewRace(string $needle, Closure $rival): void
{
    $done = false;
    DB::listen(function ($query) use ($needle, $rival, &$done): void {
        if (! $done && str_starts_with($query->sql, 'select') && str_contains($query->sql, $needle)) {
            $done = true;
            $rival();
        }
    });
}

function reviewMail(string $from, string $subject): string
{
    return "From: <$from>\r\nTo: tracker@example.com\r\nSubject: $subject\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nTesto";
}

it('un numero tra parentesi nell\'oggetto di una email non è un\'anomalia, a meno che non sia un riferimento', function () {
    config(['tracker.mail.require_authentication' => false, 'tracker.mail.project_id' => $this->project->id]);
    openTicket($this->dev, $this->project);
    DB::table('sqlite_sequence')->where('name', 'tickets')->update(['seq' => 499]);
    expect(openTicket($this->dev, $this->project)->id)->toBe(500);
    $mail = fn (string $subject): string => app(InboundMail::class)->handle(reviewMail($this->dev->email, $subject))['action'];

    expect($mail('[Errore 500] Pagina bianca'))->toBe('ticket')
        ->and($mail('[Portale 500] Pagina bianca'))->toBe('ticket')
        ->and($mail('Re: [Portale #500] Stampa'))->toBe('note')
        ->and($mail('Re: [Portale 0000500]: Stampa'))->toBe('note')
        ->and($mail('R: [EXT] [Portale 2 #500] Stampa'))->toBe('note');
});

it('un commit «fixes» verso uno stato non raggiungibile lascia comunque la nota', function () {
    config(['tracker.git.secret' => 'segreto', 'tracker.git.username' => 'dev', 'tracker.git.fix_status' => 'released']);
    $ticket = openTicket($this->dev, $this->project);
    $this->postJson('/git/webhook', ['ref' => 'refs/heads/main', 'repository' => ['full_name' => 'acme/portale'], 'commits' => [
        ['id' => 'abcdef1234567890', 'message' => 'fixes #'.$ticket->id, 'author' => ['name' => 'Ada'], 'url' => 'https://git.example.com/1'],
    ]], ['X-Gitlab-Token' => 'segreto'])->assertOk()->assertJsonPath('processed.0.fixed', false)->assertJsonMissingPath('processed.0.error');

    expect($ticket->fresh()->status->key)->toBe('new')
        ->and($ticket->notes()->value('body'))->toContain('abcdef1234');
});

it('spostando un\'anomalia toglie le etichette riservate al vecchio progetto', function () {
    $target = Project::query()->create(['name' => 'Destinazione']);
    $ticket = openTicket($this->dev, $this->project);
    $ticket->tags()->attach([Tag::query()->create(['name' => 'solo-portale', 'project_id' => $this->project->id])->id, Tag::query()->create(['name' => 'comune'])->id]);

    $this->service->update($this->dev, $ticket, ['project_id' => $target->id]);
    expect($ticket->tags()->pluck('name')->all())->toBe(['comune'])
        ->and($ticket->history()->where('field', 'tag_removed')->value('old_value'))->toBe('solo-portale');
});

it('conta negli elenchi solo gli allegati e le note che l\'utente può leggere', function () {
    $client = clientOf($this->project);
    $trusted = clientOf($this->project, ['can_view_private_notes' => true]);
    $ticket = openTicket($client, $this->project);
    $note = $this->service->addNote($this->dev, $ticket, 'Parola segretissima', true);
    foreach ([null, $note->id] as $i => $noteId) {
        Attachment::query()->create(['ticket_id' => $ticket->id, 'note_id' => $noteId, 'user_id' => $this->dev->id, 'filename' => "f$i.txt", 'path' => "attachments/$i", 'size' => 1, 'mime' => 'text/plain']);
    }
    $row = fn (User $user, array $filter = []): ?Ticket => IssueList::build($user, IssueFilter::normalize($filter), 1)->tickets->first();

    expect($row($client)->attachments_count)->toBe(1)->and($row($client)->visible_notes_count)->toBe(0)
        ->and($row($trusted)->attachments_count)->toBe(2)->and($row($trusted)->visible_notes_count)->toBe(1)
        ->and($row($this->dev)->attachments_count)->toBe(2)
        ->and($row($client, ['search' => 'segretissima']))->toBeNull()
        ->and($row($trusted, ['search' => 'segretissima']))->not->toBeNull();
    $this->actingAs($client)->get('/')->assertOk()->assertSee('Visualizza 1 allegati', false)->assertDontSee('Visualizza 2 allegati', false);

    // Una query sola per l'elenco: il numero non cresce con le anomalie.
    $count = function () use ($trusted, $row): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $row($trusted);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $before = $count();
    foreach (range(1, 5) as $i) {
        openTicket($client, $this->project);
    }
    expect($count())->toBe($before);
});

it('il filtro per autore delle note non rivela le note private', function () {
    $client = clientOf($this->project);
    $ticket = openTicket($client, $this->project);
    $this->service->addNote($this->dev, $ticket, 'Interna', true);
    $found = fn (User $user, array $filter): int => IssueFilter::query($user, IssueFilter::normalize($filter))->count();

    expect($found($client, ['note_user_id' => [$this->dev->id]]))->toBe(0)
        ->and($found($client, ['note_user_id' => [IssueFilter::NONE]]))->toBe(1)
        ->and($found($this->dev, ['note_user_id' => [$this->dev->id]]))->toBe(1)
        ->and($found($this->dev, ['note_user_id' => [IssueFilter::NONE]]))->toBe(0);
});

it('il filtro per relazione non rivela i legami con anomalie nascoste', function () {
    $client = clientOf($this->project);
    $ticket = openTicket($client, $this->project);
    $hidden = openTicket($this->dev, $this->project, ['is_private' => true]);
    $this->service->addRelation($this->dev, $ticket, $hidden, 'related');
    $found = fn (User $user, array $filter): int => IssueFilter::query($user, IssueFilter::normalize($filter))->count();

    expect($found($client, ['relationship_type' => 1, 'relationship_bug' => $hidden->id]))->toBe(0)
        ->and($found($client, ['relationship_type' => IssueFilter::NONE]))->toBe(1)
        ->and($found($this->dev, ['relationship_type' => 1, 'relationship_bug' => $hidden->id]))->toBe(1)
        ->and($found($this->dev, ['relationship_type' => IssueFilter::NONE]))->toBe(0);
});

it('il doppio clic simultaneo non dà errore 500', function (string $table, string $url) {
    $ticket = openTicket($this->admin, $this->project);
    $row = ['ticket_id' => $ticket->id, 'user_id' => $this->dev->id];
    reviewRace('"'.$table.'"', fn () => DB::table($table)->insertOrIgnore($row));

    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/$url", ['user_id' => $this->dev->id])->assertRedirect();
    expect(DB::table($table)->where($row)->count())->toBe(1);
})->with([
    'voto' => ['ticket_votes', 'vote'],
    'osservatore' => ['ticket_watchers', 'monitor'],
    'collaboratore' => ['ticket_collaborators', 'collaborators'],
]);

it('due note simultanee della stessa persona non danno errore 500', function () {
    $ticket = openTicket($this->admin, $this->project);
    reviewRace('"ticket_watchers"', fn () => DB::table('ticket_watchers')->insertOrIgnore(['ticket_id' => $ticket->id, 'user_id' => $this->dev->id]));

    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/notes", ['bugnote_text' => 'Ciao'])->assertRedirect();
    expect($ticket->notes()->count())->toBe(1);
});

it('due etichettature simultanee non danno errore 500', function () {
    $ticket = openTicket($this->admin, $this->project);
    $tag = Tag::query()->create(['name' => 'comune']);
    reviewRace('"ticket_tag"', fn () => DB::table('ticket_tag')->insertOrIgnore(['ticket_id' => $ticket->id, 'tag_id' => $tag->id]));

    $this->service->attachTags($this->dev, $ticket, 'comune');
    expect($ticket->tags()->count())->toBe(1);
});

it('due relazioni uguali simultanee danno il messaggio, non errore 500', function () {
    [$a, $b] = [openTicket($this->dev, $this->project), openTicket($this->dev, $this->project)];
    reviewRace('"ticket_relations"', fn () => DB::table('ticket_relations')->insertOrIgnore(['source_id' => $a->id, 'target_id' => $b->id, 'type' => 'related']));

    expect(fn () => $this->service->addRelation($this->dev, $a, $b, 'related'))->toThrow(ValidationException::class, 'già collegati');
    expect(TicketRelation::query()->count())->toBe(1);
});

it('la relazione eliminata compare nella cronologia di entrambe le anomalie', function () {
    [$a, $b] = [openTicket($this->dev, $this->project), openTicket($this->dev, $this->project)];
    $this->service->addRelation($this->dev, $a, $b, 'parent_of');
    $this->service->removeRelation($this->dev, $b, TicketRelation::query()->sole());

    expect($a->history()->where('field', 'relation_removed')->value('old_value'))->toBe('madre di #'.$b->id)
        ->and($b->history()->where('field', 'relation_removed')->value('old_value'))->toBe('figlia di #'.$a->id);
});
