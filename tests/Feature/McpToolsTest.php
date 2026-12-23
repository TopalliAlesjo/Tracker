<?php

use App\Livewire\Admin\McpManager;
use App\Models\Attachment;
use App\Models\McpCall;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Mcp\McpSettings;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale', 'code' => 'PRT']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev', 'name' => 'Dario Dev']);
    $this->token = $this->dev->createToken('ai', ['mcp'])->plainTextToken;
});

/**
 * Chiama uno strumento come un client MCP e restituisce [risultato strutturato, isError, testo].
 *
 * @return array{0: array<string, mixed>|null, 1: bool, 2: string}
 */
function mcpTool(string $token, string $name, array $arguments = []): array
{
    // Nei test l'app resta la stessa tra due richieste: senza questo il guard
    // ricorderebbe l'utente del token precedente.
    app('auth')->forgetGuards();
    $response = test()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]],
        ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer $token"])->assertOk();

    return [$response->json('result.structuredContent'), (bool) $response->json('result.isError'), (string) $response->json('result.content.0.text')];
}

it('crea, cerca, legge, assegna, commenta e risolve un ticket come farebbe un utente', function () {
    [$created, $error] = mcpTool($this->token, 'create-ticket', [
        'project' => 'Portale', 'summary' => 'Login lento', 'description' => 'Il login impiega **10 secondi**.',
        'priority' => 'alta', 'severity' => 'maggiore', 'tags' => ['performance'],
    ]);
    expect($error)->toBeFalse();
    $id = $created['ticket']['id'];
    expect($created['ticket']['priority'])->toBe('alta')->and($created['ticket']['url'])->toEndWith("/tickets/$id");

    [$found] = mcpTool($this->token, 'search-tickets', ['text' => 'login', 'assigned_to' => 'none']);
    expect($found['total'])->toBe(1)->and($found['tickets'][0]['id'])->toBe($id);

    [, $error] = mcpTool($this->token, 'assign-ticket', ['id' => $id, 'assign_to' => 'me']);
    expect($error)->toBeFalse()->and(Ticket::query()->find($id)->handler_id)->toBe($this->dev->id);

    [$note] = mcpTool($this->token, 'add-note', ['id' => $id, 'text' => 'Sto analizzando le query.', 'time_minutes' => 30]);
    expect($note['note']['id'])->toBeInt();

    [$ticket] = mcpTool($this->token, 'get-ticket', ['id' => $id, 'include_history' => true]);
    expect($ticket['assigned_to'])->toBe(['username' => 'dev', 'name' => 'Dario Dev'])
        ->and($ticket['notes'][0]['time_minutes'])->toBe(30)
        ->and($ticket)->not->toHaveKey('reporter.email')
        ->and(json_encode($ticket))->not->toContain('@')
        ->and($ticket['notes'][0]['text'])->toBe('Sto analizzando le query.')
        ->and($ticket['tags'])->toBe(['performance'])
        ->and($ticket['you_can']['change_status_to'])->not->toBeEmpty()
        ->and($ticket['history'])->not->toBeEmpty();

    $target = $ticket['you_can']['change_status_to'][0]['key'];
    [$changed, $error] = mcpTool($this->token, 'change-status', ['id' => $id, 'status' => $target, 'note' => 'Fatto.']);
    expect($error)->toBeFalse()->and($changed['to'])->toBe($target)
        ->and(Ticket::query()->find($id)->notes()->count())->toBe(2);
});

it('rispetta workflow e permessi e lo spiega nell\'errore', function () {
    $ticket = openTicket($this->dev, $this->project);
    // Dal preset lo sviluppatore non può chiudere un ticket nuovo.
    [, $error, $text] = mcpTool($this->token, 'change-status', ['id' => $ticket->id, 'status' => 'closed']);
    expect($error)->toBeTrue()->and($text)->toContain('non puoi andare in')->toContain('Stati raggiungibili ora:');

    config(['tracker.roles.reporter.can' => [...config('tracker.roles.reporter.can'), 'mcp.use']]);
    $client = clientOf($this->project);
    $clientToken = $client->createToken('ai', ['mcp'])->plainTextToken;
    $ticket->update(['is_private' => false]);
    [, $error, $text] = mcpTool($clientToken, 'update-ticket', ['id' => $ticket->id, 'summary' => 'Cambiato']);
    expect($error)->toBeTrue()->and($text)->toContain('summary')->and($ticket->fresh()->summary)->not->toBe('Cambiato');

    [, $error, $text] = mcpTool($this->token, 'get-ticket', ['id' => 999999]);
    expect($error)->toBeTrue()->and($text)->toContain('non trovato');
});

it('non mostra ticket e note private a chi non può vederli', function () {
    $other = Project::query()->create(['name' => 'Segreto', 'is_private' => true]);
    $hidden = openTicket($this->admin, $other, ['summary' => 'Nascosto']);
    $ticket = openTicket($this->dev, $this->project, ['is_private' => false]);
    app(TicketService::class)->addNote($this->dev, $ticket, 'Nota privata interna', private: true);

    config(['tracker.roles.reporter.can' => [...config('tracker.roles.reporter.can'), 'mcp.use']]);
    $client = clientOf($this->project);
    $token = $client->createToken('ai', ['mcp'])->plainTextToken;

    [, $error] = mcpTool($token, 'get-ticket', ['id' => $hidden->id]);
    expect($error)->toBeTrue();
    [$list] = mcpTool($token, 'search-tickets', ['status' => ['all']]);
    expect(collect($list['tickets'])->pluck('id')->all())->not->toContain($hidden->id);
    [$data] = mcpTool($token, 'get-ticket', ['id' => $ticket->id]);
    expect(collect($data['notes'])->pluck('text')->all())->not->toContain('Nota privata interna');
});

it('aggiorna campi, note, etichette, collegamenti e osservatori', function () {
    $a = openTicket($this->dev, $this->project, ['summary' => 'A']);
    $b = openTicket($this->dev, $this->project, ['summary' => 'B']);

    // La scadenza la cambiano solo i manager: errore chiaro e nessun campo toccato.
    [, $error, $msg] = mcpTool($this->token, 'update-ticket', ['id' => $a->id, 'summary' => 'No', 'due_date' => '2030-01-15 10:00']);
    expect($error)->toBeTrue()->and($msg)->toContain('due_date')->and($a->fresh()->summary)->toBe('A');

    [$upd, $error] = mcpTool($this->token, 'update-ticket', ['id' => $a->id, 'summary' => 'A corretto', 'priority' => 'urgente']);
    expect($error)->toBeFalse()->and($upd['updated'])->toContain('summary', 'priority')
        ->and($a->fresh()->summary)->toBe('A corretto');

    $note = app(TicketService::class)->addNote($this->dev, $a, 'Prima');
    [$n] = mcpTool($this->token, 'update-note', ['note_id' => $note->id, 'text' => 'Seconda']);
    expect($n['note']['versions'])->toBe(2);

    [$tags] = mcpTool($this->token, 'manage-tags', ['id' => $a->id, 'add' => ['ui', 'urgente']]);
    expect($tags['tags'])->toBe(['ui', 'urgente']);
    [$tags] = mcpTool($this->token, 'manage-tags', ['id' => $a->id, 'remove' => ['ui']]);
    expect($tags['tags'])->toBe(['urgente']);

    [, $error] = mcpTool($this->token, 'link-tickets', ['id' => $b->id, 'other_id' => $a->id, 'type' => 'duplicate_of']);
    expect($error)->toBeFalse();
    [$ticket] = mcpTool($this->token, 'get-ticket', ['id' => $a->id]);
    expect($ticket['relationships'])->toHaveCount(1);
    [, $error] = mcpTool($this->token, 'link-tickets', ['id' => $a->id, 'other_id' => $b->id, 'remove' => true]);
    expect($error)->toBeFalse();

    [$w] = mcpTool($this->token, 'watch-ticket', ['id' => $a->id, 'watch' => false]);
    expect($w['watching'])->toBeFalse()->and($a->watchers()->where('users.id', $this->dev->id)->exists())->toBeFalse();
});

it('allega e legge file di testo, e rifiuta quelli vietati', function () {
    $ticket = openTicket($this->dev, $this->project);
    [$added, $error] = mcpTool($this->token, 'add-attachment', ['id' => $ticket->id, 'filename' => 'errore.log', 'text' => "riga 1\nriga 2"]);
    expect($error)->toBeFalse();

    [, , $text] = mcpTool($this->token, 'read-attachment', ['attachment_id' => $added['attachment']['id']]);
    expect($text)->toContain("riga 1\nriga 2");

    [, $error] = mcpTool($this->token, 'add-attachment', ['id' => $ticket->id, 'filename' => 'virus.exe', 'content_base64' => base64_encode('MZ')]);
    expect($error)->toBeTrue()->and(Attachment::query()->count())->toBe(1);
});

it('elenca progetti, utenti assegnabili e la panoramica', function () {
    openTicket($this->dev, $this->project, ['summary' => 'Uno']);

    [$projects] = mcpTool($this->token, 'list-projects');
    expect(collect($projects['projects'])->firstWhere('name', 'Portale'))->toMatchArray(['code' => 'PRT', 'your_role' => 'developer']);

    [$users] = mcpTool($this->token, 'list-users', ['project' => 'Portale']);
    expect(collect($users['users'])->pluck('username'))->toContain('dev');

    [$summary] = mcpTool($this->token, 'tracker-summary', ['project' => 'Portale']);
    expect($summary['total'])->toBe(1)->and($summary['unassigned_not_closed'])->toBe(1);
});

it('registra le chiamate e rispetta gli interruttori della pagina di amministrazione', function () {
    mcpTool($this->token, 'list-projects');
    mcpTool($this->token, 'get-ticket', ['id' => 424242]);
    expect(McpCall::query()->where('tool', 'list-projects')->value('ok'))->toBeTrue()
        ->and(McpCall::query()->where('tool', 'get-ticket')->value('ok'))->toBeFalse();

    McpSettings::setToolEnabled('create-ticket', false);
    $names = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$this->token}"])
        ->json('result.tools.*.name');
    expect($names)->not->toContain('create-ticket')->toContain('get-ticket');

    McpSettings::setEnabled(false);
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$this->token}"])
        ->assertStatus(503);
});

it('mostra la pagina AI e MCP solo all\'amministratore', function () {
    $this->actingAs($this->dev)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/mcp')->assertForbidden();
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])->get('/admin/mcp')->assertOk()
        ->assertSee('Server MCP di Tracker')->assertSee('claude mcp add', false);
    $this->get('/admin/mcp?vista=strumenti')->assertOk()->assertSee('search-tickets');

    Livewire\Livewire::actingAs($this->admin)->test(McpManager::class)
        ->call('toggleTool', 'add-note', false)->call('create')->assertSet('plainToken', fn ($t) => is_string($t) && str_contains($t, '|'));
    expect(McpSettings::toolEnabled('add-note'))->toBeFalse();
});

it('spiega gli errori in italiano con i valori ammessi', function () {
    $ticket = openTicket($this->dev, $this->project);

    [, , $msg] = mcpTool($this->token, 'change-status', ['id' => $ticket->id, 'status' => 'closed']);
    expect($msg)->toContain('Stati raggiungibili ora:');
    [, , $msg] = mcpTool($this->token, 'change-status', ['id' => $ticket->id, 'status' => 'inventato']);
    expect($msg)->toContain('Stati disponibili (chiave):')->toContain('new');
    [, , $msg] = mcpTool($this->token, 'update-ticket', ['id' => $ticket->id, 'priority' => 'altissima']);
    expect($msg)->toContain('Valori ammessi:')->toContain('urgente');
    [, , $msg] = mcpTool($this->token, 'update-ticket', ['id' => $ticket->id, 'sticky' => true]);
    expect($msg)->toContain('sticky')->not->toContain('is_sticky');
    [, , $msg] = mcpTool($this->token, 'update-ticket', ['id' => $ticket->id, 'colore' => 'rosso']);
    expect($msg)->toContain('Parametri sconosciuti: colore');
    [, , $msg] = mcpTool($this->token, 'update-ticket', ['id' => $ticket->id, 'description' => '']);
    expect($msg)->toContain('obbligatorio');
    [, , $msg] = mcpTool($this->token, 'link-tickets', ['id' => $ticket->id, 'other_id' => $ticket->id]);
    expect($msg)->toContain('sé stesso');
    [, , $msg] = mcpTool($this->token, 'search-tickets', ['limit' => 0, 'updated_since' => 'ieri']);
    expect($msg)->toContain('almeno 1')->toContain('AAAA-MM-GG')->not->toContain('must');
    [, , $msg] = mcpTool($this->token, 'add-attachment', ['id' => $ticket->id, 'filename' => 'x.exe', 'text' => 'x']);
    expect($msg)->toContain('Estensioni vietate:');

    [$data] = mcpTool($this->token, 'get-ticket', ['id' => $ticket->id]);
    expect($data['you_can']['editable_fields'])->toContain('summary', 'priority')->not->toContain('due_date', 'sticky');
});

it('rifiuta chi non ha il permesso con un messaggio chiaro e senza stack trace', function () {
    config(['app.debug' => true]);
    $reporter = User::factory()->create(['role' => 'reporter']);
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer '.$reporter->createToken('t', ['mcp'])->plainTextToken])
        ->assertForbidden()->assertJsonPath('message', fn ($m) => str_contains($m, 'mcp.use'))->assertJsonMissingPath('trace');
    app('auth')->forgetGuards();
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer '.$this->dev->createToken('api', ['api'])->plainTextToken])
        ->assertForbidden()->assertJsonPath('message', fn ($m) => str_contains($m, 'Assistenti AI'))->assertJsonMissingPath('trace');
});

it('mostra le versioni di una nota per poterla ripristinare', function () {
    $ticket = openTicket($this->dev, $this->project);
    $note = app(TicketService::class)->addNote($this->dev, $ticket, 'Testo originale');
    mcpTool($this->token, 'update-note', ['note_id' => $note->id, 'text' => 'Sovrascritto']);

    [$v] = mcpTool($this->token, 'get-note-versions', ['note_id' => $note->id]);
    expect(array_column($v['versions'], 'text'))->toBe(['Testo originale', 'Sovrascritto'])
        ->and($v['versions'][1]['current'])->toBeTrue();
});

it('pulisce titoli ed etichette da markup e caratteri ingannevoli', function () {
    [$created] = mcpTool($this->token, 'create-ticket', ['project' => 'PRT', 'summary' => "Fattura \u{202E}fdp.exe\u{202C} pronta", 'description' => 'x']);
    expect($created['ticket']['summary'])->toBe('Fattura fdp.exe pronta');

    [, $error, $msg] = mcpTool($this->token, 'manage-tags', ['id' => $created['ticket']['id'], 'add' => ['<script>x</script>']]);
    expect($error)->toBeTrue()->and($msg)->toContain('caratteri non ammessi');
});
