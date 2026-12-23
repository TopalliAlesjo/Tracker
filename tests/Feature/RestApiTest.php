<?php

use App\Models\Category;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketRelation;
use App\Models\User;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    installTracker();
    Storage::fake('local');
});

/**
 * Chiamata come la fa client esistenti: token nell'header Authorization senza «Bearer».
 */
function rest(string $method, string $uri, ?string $token, array $data = []): TestResponse
{
    $headers = $token === null ? [] : ['Authorization' => $token];
    // Sanctum tiene in memoria l'utente della richiesta precedente dello stesso test.
    app('auth')->forgetGuards();

    return test()->json($method, '/api/rest/'.$uri, $data, $headers);
}

function newProject(?string $name = null): Project
{
    static $n = 0;

    return Project::query()->create(['name' => $name ?? 'Progetto '.++$n]);
}

function apiToken(User $user): string
{
    return $user->createToken('api', ['mcp', 'api'])->plainTextToken;
}

it('rifiuta richieste senza token, con la sessione del browser o di ruoli senza permesso', function () {
    rest('GET', 'users/me', null)->assertUnauthorized();

    $reporter = User::factory()->role('reporter')->create();
    rest('GET', 'users/me', apiToken($reporter))->assertForbidden();
});

it('non accetta la sessione del browser al posto del token', function () {
    $this->actingAs(User::factory()->role('developer')->create(['all_projects' => true]), 'web');
    rest('GET', 'users/me', null)->assertUnauthorized();
});

it('restituisce l\'utente del token con livello di accesso e progetti, anche con Bearer', function () {
    $developer = User::factory()->role('developer')->create(['username' => 'dev', 'name' => 'Dev Uno', 'all_projects' => true]);
    $project = newProject('Portale');

    rest('GET', 'users/me', apiToken($developer))
        ->assertOk()
        ->assertJsonPath('name', 'dev')
        ->assertJsonPath('real_name', 'Dev Uno')
        ->assertJsonPath('access_level.name', 'developer')
        ->assertJsonPath('access_level.id', 55)
        ->assertJsonPath('projects.0.name', 'Portale');

    // Un token creato solo per MCP vale anche per l'API.
    $this->json('GET', '/api/rest/users/me', [], ['Authorization' => 'Bearer '.$developer->createToken('mcp', ['mcp'])->plainTextToken])->assertOk();
    $project->delete();
});

it('legge un\'anomalia nel formato del vecchio tracker con note, allegati e relazioni visibili', function () {
    $developer = User::factory()->role('developer')->create(['all_projects' => true]);
    $project = newProject();
    $ticket = openTicket($developer, $project, ['summary' => 'Login rotto', 'priority' => 40]);
    $other = openTicket($developer, $project, ['summary' => 'Correlata']);
    $service = app(TicketService::class);
    $service->addNote($developer, $ticket, 'Nota pubblica');
    $service->addNote($developer, $ticket, 'Nota privata', true);
    $service->addRelation($developer, $ticket, $other, 'related');

    rest('GET', "issues/{$ticket->id}", apiToken($developer))
        ->assertOk()
        ->assertJsonPath('issues.0.summary', 'Login rotto')
        ->assertJsonPath('issues.0.priority.name', 'high')
        ->assertJsonPath('issues.0.priority.label', 'alta')
        ->assertJsonPath('issues.0.project.name', $project->name)
        ->assertJsonPath('issues.0.notes.1.view_state.name', 'private')
        ->assertJsonPath('issues.0.relationships.0.type.name', 'related-to')
        ->assertJsonPath('issues.0.relationships.0.issue.id', $other->id);

    // Chi nel progetto ha un ruolo senza note private non la vede.
    $client = clientOf($project, ['role' => 'reporter'], ['role' => 'developer']);
    rest('GET', "issues/{$ticket->id}", apiToken($client))
        ->assertOk()
        ->assertJsonCount(1, 'issues.0.notes')
        ->assertJsonPath('issues.0.notes.0.text', 'Nota pubblica');
});

it('non mostra anomalie di progetti non accessibili', function () {
    $developer = User::factory()->role('developer')->create(['all_projects' => true]);
    $hidden = openTicket($developer, newProject());
    $visible = openTicket($developer, $project = newProject(), ['summary' => 'Visibile']);
    $client = clientOf($project, [], ['role' => 'developer']);
    $token = apiToken($client);

    rest('GET', "issues/{$hidden->id}", $token)->assertNotFound();
    rest('GET', 'issues?page_size=10', $token)
        ->assertOk()
        ->assertJsonCount(1, 'issues')
        ->assertJsonPath('issues.0.id', $visible->id);
});

it('cerca e pagina le anomalie per progetto', function () {
    $developer = User::factory()->role('developer')->create(['all_projects' => true]);
    $a = newProject();
    $b = newProject();
    openTicket($developer, $a, ['summary' => 'Errore stampa']);
    openTicket($developer, $a, ['summary' => 'Errore login']);
    openTicket($developer, $b, ['summary' => 'Errore altrove']);
    $token = apiToken($developer);

    rest('GET', "issues?page_size=10&project_id[]={$a->id}&search=Errore", $token)->assertJsonCount(2, 'issues');
    rest('GET', "issues?page_size=1&project_id[]={$a->id}", $token)->assertJsonCount(1, 'issues');
    rest('GET', "issues?page_size=1&page=2&project_id[]={$a->id}", $token)->assertJsonCount(1, 'issues');
    rest('GET', 'issues?page_size=10&search=stampa', $token)->assertJsonCount(1, 'issues')->assertJsonPath('issues.0.summary', 'Errore stampa');
});

it('aggiunge una nota privata come add_note', function () {
    $developer = User::factory()->role('developer')->create(['all_projects' => true]);
    $ticket = openTicket($developer, newProject());

    rest('POST', "issues/{$ticket->id}/notes", apiToken($developer), ['text' => 'Analisi fatta', 'view_state' => ['name' => 'private']])
        ->assertCreated()
        ->assertJsonPath('note.text', 'Analisi fatta')
        ->assertJsonPath('note.view_state.name', 'private');

    expect($ticket->notes()->sole()->is_private)->toBeTrue();
    rest('POST', "issues/{$ticket->id}/notes", apiToken($developer), ['text' => ''])->assertUnprocessable();
});

it('carica e scarica allegati in base64, rifiutando i tipi bloccati', function () {
    $developer = User::factory()->role('developer')->create(['all_projects' => true]);
    $ticket = openTicket($developer, newProject());
    $token = apiToken($developer);

    rest('POST', "issues/{$ticket->id}/files", $token, ['files' => [['name' => 'log.txt', 'content' => base64_encode('riga 1')]]])->assertCreated();
    rest('POST', "issues/{$ticket->id}/files", $token, ['files' => [['name' => 'ok.txt', 'content' => base64_encode('x')], ['name' => 'x.php', 'content' => base64_encode('<?php')]]])
        ->assertUnprocessable();
    rest('POST', "issues/{$ticket->id}/files", $token, ['files' => [['name' => 'a.txt', 'content' => '***']]])->assertUnprocessable();

    $attachment = $ticket->attachments()->sole();
    expect($attachment->filename)->toBe('log.txt');

    rest('GET', "issues/{$ticket->id}/files/{$attachment->id}", $token)
        ->assertOk()
        ->assertJsonPath('files.0.filename', 'log.txt')
        ->assertJsonPath('files.0.content', base64_encode('riga 1'));
    rest('GET', "issues/{$ticket->id}/files/999999", $token)->assertNotFound();

    $outsider = User::factory()->role('developer')->create(['all_projects' => false]);
    rest('GET', "issues/{$ticket->id}/files/{$attachment->id}", apiToken($outsider))->assertNotFound();
});

it('elenca i progetti visibili con categorie, versioni e campi personalizzati', function () {
    $dev = User::factory()->role('developer')->create(['all_projects' => true]);
    $project = newProject('Portale');
    Category::query()->create(['project_id' => $project->id, 'name' => 'Interfaccia']);
    ProjectVersion::query()->create(['project_id' => $project->id, 'name' => '1.0', 'is_released' => true]);
    $field = CustomField::query()->create(['name' => 'Ambiente', 'type' => 'string']);
    $field->projects()->attach($project);
    $client = clientOf(newProject('Altro'), [], ['role' => 'developer']);
    $token = apiToken($dev);

    rest('GET', 'projects/'.$project->id, $token)->assertOk()
        ->assertJsonPath('projects.0.name', 'Portale')
        ->assertJsonPath('projects.0.categories.0.name', 'Interfaccia')
        ->assertJsonPath('projects.0.versions.0.name', '1.0')
        ->assertJsonPath('projects.0.custom_fields.0.name', 'Ambiente');
    rest('GET', 'projects/'.$project->id, apiToken($client))->assertNotFound();
    expect(collect(rest('GET', 'projects', apiToken($client))->json('projects'))->pluck('name')->all())->toBe(['Altro']);
});

it('crea un\'anomalia nel formato del vecchio tracker', function () {
    $dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $project = newProject('Portale');
    $category = Category::query()->create(['project_id' => $project->id, 'name' => 'Interfaccia']);
    $field = CustomField::query()->create(['name' => 'Ambiente', 'type' => 'enum', 'possible_values' => 'Test|Produzione', 'require_report' => true]);
    $field->projects()->attach($project);
    $token = apiToken($dev);

    $body = ['summary' => 'Errore al salvataggio', 'description' => 'Non salva', 'project' => ['name' => 'Portale']];
    rest('POST', 'issues', $token, $body)->assertUnprocessable()->assertJsonValidationErrors('category');
    rest('POST', 'issues', $token, $body + ['category' => ['name' => 'Interfaccia']])->assertUnprocessable()->assertJsonValidationErrors('custom_field_'.$field->id);

    $response = rest('POST', 'issues', $token, $body + [
        'category' => ['id' => $category->id],
        'priority' => ['name' => 'high'],
        'severity' => ['name' => 'major'],
        'handler' => ['name' => 'dev'],
        'view_state' => ['name' => 'private'],
        'custom_fields' => [['field' => ['name' => 'Ambiente'], 'value' => 'Produzione']],
        'tags' => [['name' => 'api']],
        'files' => [['name' => 'log.txt', 'content' => base64_encode('righe')]],
    ])->assertCreated()
        ->assertJsonPath('issue.priority.name', 'high')
        ->assertJsonPath('issue.severity.name', 'major')
        ->assertJsonPath('issue.handler.name', 'dev')
        ->assertJsonPath('issue.view_state.name', 'private')
        ->assertJsonPath('issue.custom_fields.0.value', 'Produzione')
        ->assertJsonPath('issue.tags.0.name', 'api')
        ->assertJsonPath('issue.attachments.0.filename', 'log.txt');

    $ticket = Ticket::query()->findOrFail($response->json('issue.id'));
    expect($ticket->status->key)->toBe('assigned')->and($ticket->reporter_id)->toBe($dev->id);
});

it('modifica, collega ed elimina con gli stessi permessi dell\'interfaccia', function () {
    $dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $reporter = User::factory()->role('reporter')->create(['all_projects' => true]);
    $project = newProject('Portale');
    $ticket = app(TicketService::class)->create($dev, ['project_id' => $project->id, 'summary' => 'Uno', 'description' => 'Testo']);
    $other = app(TicketService::class)->create($dev, ['project_id' => $project->id, 'summary' => 'Due', 'description' => 'Testo']);
    $token = apiToken($dev);

    rest('PATCH', 'issues/'.$ticket->id, $token, ['summary' => 'Uno corretto', 'priority' => ['id' => 50], 'handler' => ['name' => 'dev']])->assertOk()
        ->assertJsonPath('issues.0.summary', 'Uno corretto')
        ->assertJsonPath('issues.0.priority.name', 'urgent')
        ->assertJsonPath('issues.0.handler.name', 'dev');
    rest('PATCH', 'issues/'.$ticket->id, $token, ['issue' => ['status' => ['name' => 'inesistente']]])->assertUnprocessable();

    rest('POST', 'issues/'.$ticket->id.'/relationships', $token, ['issue' => ['id' => $other->id], 'type' => ['name' => 'related-to']])->assertCreated()
        ->assertJsonPath('issues.0.relationships.0.issue.id', $other->id);
    rest('DELETE', 'issues/'.$ticket->id.'/relationships/'.TicketRelation::query()->value('id'), $token)->assertOk()
        ->assertJsonCount(0, 'issues.0.relationships');

    rest('POST', 'issues/'.$ticket->id.'/tags', $token, ['tags' => [['name' => 'urgente']]])->assertCreated()->assertJsonPath('issues.0.tags.0.name', 'urgente');
    rest('DELETE', 'issues/'.$ticket->id.'/tags/'.Tag::query()->value('id'), $token)->assertOk()->assertJsonCount(0, 'issues.0.tags');

    // Un segnalatore non ha mcp.use: niente API.
    rest('POST', 'issues/'.$ticket->id.'/monitors', apiToken($reporter))->assertForbidden();
    rest('POST', 'issues/'.$ticket->id.'/monitors', $token, ['users' => [['name' => 'dev']]])->assertCreated();
    expect($ticket->watchers()->whereKey($dev->id)->exists())->toBeTrue();

    rest('DELETE', 'issues/'.$other->id, $token)->assertNoContent();
    expect(Ticket::query()->find($other->id))->toBeNull();
});

it('filtra con i filtri standard del vecchio tracker', function () {
    $dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $project = newProject('Portale');
    $mine = app(TicketService::class)->create($dev, ['project_id' => $project->id, 'summary' => 'Mia', 'description' => 'x']);
    app(TicketService::class)->assign($dev, $mine, $dev->id);
    app(TicketService::class)->create($dev, ['project_id' => $project->id, 'summary' => 'Libera', 'description' => 'x']);
    $token = apiToken($dev);

    expect(collect(rest('GET', 'issues?filter_id=assigned', $token)->json('issues'))->pluck('summary')->all())->toBe(['Mia'])
        ->and(collect(rest('GET', 'issues?filter_id=unassigned', $token)->json('issues'))->pluck('summary')->all())->toBe(['Libera']);
});
