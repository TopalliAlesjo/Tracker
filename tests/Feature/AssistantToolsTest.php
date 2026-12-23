<?php

declare(strict_types=1);

use App\Models\Attachment;
use App\Models\McpCall;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tickets\TicketService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale', 'code' => 'PRT']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev', 'name' => 'Dario Dev']);
    $this->token = $this->dev->createToken('ai', ['mcp'])->plainTextToken;
    $this->ticket = openTicket($this->dev, $this->project, ['summary' => 'Login lento']);
});

/** @return array{0: array<string, mixed>|null, 1: bool, 2: string} risultato, errore, testo */
function tool(string $name, array $arguments = [], ?string $token = null): array
{
    app('auth')->forgetGuards();
    $response = test()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]],
        ['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer '.($token ?? test()->token)])->assertOk();

    return [$response->json('result.structuredContent'), (bool) $response->json('result.isError'), (string) $response->json('result.content.0.text')];
}

it('elenca gli stati in breve con quelli raggiungibili', function () {
    [$result] = tool('list-statuses', ['compact' => true]);
    expect($result['initial'])->toBe('new')->and(collect($result['statuses'])->firstWhere('key', 'new')['you_can_move_to'])->toContain('assigned');
});

it('cerca con i gruppi di stati, le persone e l\'ultima nota', function () {
    app(TicketService::class)->addNote($this->dev, $this->ticket, 'Ultima notizia');
    foreach ([[['all'], 1], [['not_closed'], 1], [['open'], 1], [['closed'], 0], [['new', 'resolved'], 1]] as [$status, $total]) {
        expect(tool('search-tickets', ['status' => $status])[0]['total'])->toBe($total);
    }
    expect(tool('search-tickets', ['reporter' => 'me', 'include_last_note' => true])[0]['tickets'][0]['last_note']['excerpt'])->toBe('Ultima notizia')
        ->and(tool('search-tickets', ['reporter' => 'dev', 'assigned_to' => 'none', 'project' => 'PRT'])[0]['total'])->toBe(1)
        ->and(tool('search-tickets', ['assigned_to' => 'sconosciuto'])[1])->toBeTrue()
        ->and(tool('search-tickets', ['sort' => 'inventato'])[1])->toBeTrue();
});

it('legge gli allegati che l\'utente può vedere', function () {
    $this->actingAs($this->dev)->post("/tickets/{$this->ticket->id}/notes", ['bugnote_text' => 'File', 'private' => 1, 'ufile' => [
        UploadedFile::fake()->createWithContent('log.txt', "riga perch\xE9"), fakePng('schermo.png'), UploadedFile::fake()->createWithContent('dati.zip', "PK\x03\x04"),
    ]])->assertSessionHasNoErrors();
    $id = fn (string $name) => (int) Attachment::query()->where('filename', $name)->value('id');

    expect(tool('read-attachment', ['attachment_id' => $id('log.txt')])[2])->toContain('riga perché')
        ->and(tool('read-attachment', ['attachment_id' => $id('schermo.png')])[1])->toBeFalse()
        ->and(tool('read-attachment', ['attachment_id' => 99999])[1])->toBeTrue();
    if ($id('dati.zip') > 0) {
        expect(tool('read-attachment', ['attachment_id' => $id('dati.zip')])[2])->toContain('si scarica da');
    }

    // Allegato di una nota privata: chi non la vede non lo legge.
    config(['tracker.roles.reporter.can' => [...config('tracker.roles.reporter.can'), 'mcp.use']]);
    $client = clientOf($this->project)->createToken('ai', ['mcp'])->plainTextToken;
    expect(tool('read-attachment', ['attachment_id' => $id('log.txt')], $client)[1])->toBeTrue();
});

it('modifica i campi di un\'anomalia e rifiuta i valori sbagliati', function () {
    [, $error, $text] = tool('update-ticket', ['id' => $this->ticket->id, 'summary' => 'Login lentissimo', 'priority' => 'urgente', 'severity' => 'maggiore', 'private' => true]);
    expect($error)->toBeFalse($text)->and($this->ticket->fresh()->summary)->toBe('Login lentissimo')->and($this->ticket->fresh()->priority)->toBe(50);
    foreach ([['category' => 'Inventata'], ['target_version' => '9.9'], ['priority' => 'boh'], ['project' => 'Inventato']] as $wrong) {
        expect(tool('update-ticket', ['id' => $this->ticket->id] + $wrong)[1])->toBeTrue(json_encode($wrong) ?: '');
    }
    expect(tool('assign-ticket', ['id' => $this->ticket->id, 'assign_to' => 'sconosciuto'])[1])->toBeTrue()
        ->and(tool('assign-ticket', ['id' => $this->ticket->id, 'assign_to' => 'me'])[1])->toBeFalse()
        ->and(tool('assign-ticket', ['id' => $this->ticket->id, 'assign_to' => 'none'])[1])->toBeFalse()
        ->and($this->ticket->fresh()->handler_id)->toBeNull();
});

it('registra anche le chiamate sbagliate', function () {
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'strumento-inventato']], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$this->token}"]);
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$this->token}"]);
    expect(McpCall::query()->count())->toBe(1)->and(McpCall::query()->sole()->ok)->toBeFalse()->and(McpCall::query()->sole()->error)->not->toBeEmpty();
});

it('le note dei commit sono nella lingua dell\'installazione', function (string $locale, string $expected) {
    config(['tracker.general.locale' => $locale, 'tracker.git.secret' => 'git-segreto', 'tracker.git.username' => 'dev']);
    $payload = (string) json_encode(['ref' => 'refs/heads/main', 'repository' => ['full_name' => 'acme/site'], 'commits' => [['id' => 'abc1234567890', 'message' => "See #{$this->ticket->id}", 'url' => 'https://git.example.test/c', 'author' => ['name' => 'Anna']], 'rotto']]);
    $this->call('POST', '/git/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'git-segreto')], $payload)->assertOk();
    expect($this->ticket->notes()->value('body'))->toContain($expected);
})->with([['it', 'Commit `abc1234567` su acme/site (main) di Anna:'], ['en', 'Commit `abc1234567` to acme/site (main) by Anna:']]);

it('importare con l\'interfaccia in inglese salva la cronologia come in italiano', function () {
    Ticket::query()->delete();
    legacyFixture();
    DB::connection('legacy')->table('legacy_bug_history_table')->insert([
        ['user_id' => 2, 'bug_id' => 1, 'field_name' => 'priority', 'old_value' => '30', 'new_value' => '50', 'type' => 0, 'date_modified' => 1767225600],
        ['user_id' => 2, 'bug_id' => 1, 'field_name' => 'severity', 'old_value' => '50', 'new_value' => '70', 'type' => 0, 'date_modified' => 1767225600],
    ]);
    app()->setLocale('en');
    $this->artisan('tracker:import', ['--force' => true])->assertSuccessful();
    $this->assertDatabaseHas('ticket_history', ['field' => 'priority', 'new_value' => 'urgente']);
    $this->assertDatabaseHas('ticket_history', ['field' => 'severity', 'new_value' => 'crash']);
});

it('la posta in entrata da riga di comando spiega gli errori', function () {
    $file = fn (string $text): string => tap((string) tempnam(sys_get_temp_dir(), 'eml'), fn (string $f) => file_put_contents($f, $text));
    $this->artisan('tracker:mail-in', ['--file' => $file('')])->expectsOutputToContain('Nessun messaggio da leggere')->assertFailed();
    $this->artisan('tracker:mail-in', ['--file' => $file("From: ignoto@example.test\nSubject: x\n\nciao")])->assertFailed();
    $this->artisan('tracker:mail-in', ['--file' => $file("From: dev@example.test\nAuto-Submitted: auto-replied\nSubject: x\n\nciao")])->expectsOutputToContain('ignorato')->assertSuccessful();
});
