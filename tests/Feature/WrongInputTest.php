<?php

declare(strict_types=1);

use App\Livewire\Admin\StatusManager;
use App\Livewire\Install\Installer;
use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Ciò che un utente può sbagliare: valori inventati, passaggi saltati, servizi esterni che non rispondono. */

beforeEach(fn () => Storage::fake('local'));

it('rifiuta i valori sbagliati di un\'anomalia dicendo quale campo', function (array $changes, string $field) {
    $admin = installTracker();
    $ticket = openTicket($admin, Project::query()->create(['name' => 'Portale']));
    try {
        app(TicketService::class)->update($admin, $ticket, $changes);
        $this->fail('Valore accettato');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($field);
    }
    expect($ticket->fresh()->summary)->toBe('Problema di prova');
})->with([
    [['summary' => ''], 'summary'], [['priority' => 999], 'priority'], [['severity' => 999], 'severity'], [['resolution' => 999], 'resolution'],
    [['reproducibility' => 999], 'reproducibility'], [['category_id' => 999], 'category_id'], [['version_id' => 999], 'version_id'], [['target_version_id' => 999], 'target_version_id'],
]);

it('il modulo della nuova anomalia segnala i campi mancanti e conserva ciò che è scritto', function () {
    $admin = installTracker();
    $project = Project::query()->create(['name' => 'Portale']);
    $this->actingAs($admin)->from('/tickets/new')->post('/tickets', ['project_id' => $project->id, 'description' => 'Testo già scritto'])
        ->assertRedirect('/tickets/new')->assertSessionHasErrors('summary');
    $this->get('/tickets/new')->assertOk()->assertSee('Testo già scritto');
    expect(Ticket::query()->count())->toBe(0);
});

it('note vuote, relazioni sbagliate e numeri inesistenti sono spiegati', function () {
    $admin = installTracker();
    $project = Project::query()->create(['name' => 'Portale']);
    [$a, $b] = [openTicket($admin, $project), openTicket($admin, $project)];
    $this->actingAs($admin);

    $this->post("/tickets/{$a->id}/notes", ['bugnote_text' => '  '])->assertSessionHasErrors('bugnote_text');
    foreach (['', '99999', (string) $a->id] as $wrong) {
        $this->post("/tickets/{$a->id}/relations", ['rel_type' => 1, 'dest_bug_id' => $wrong])->assertSessionHasErrors();
    }
    $this->post("/tickets/{$a->id}/relations", ['rel_type' => 1, 'dest_bug_id' => (string) $b->id])->assertSessionHasNoErrors();
    $this->post("/tickets/{$a->id}/relations", ['rel_type' => 1, 'dest_bug_id' => (string) $b->id])->assertSessionHasErrors();
    $this->from('/')->post('/tickets/jump', ['bug_id' => '99999'])->assertRedirect('/')->assertSessionHasErrors('bug_id');
    $this->post("/tickets/{$a->id}/monitor/others", ['user_to_add' => 'sconosciuto'])->assertSessionHasErrors('user_to_add');
});

it('chi non ha il permesso non può fare ciò che non vede', function (string $method, string $url) {
    $admin = installTracker();
    $project = Project::query()->create(['name' => 'Portale']);
    $ticket = openTicket($admin, $project);
    $note = app(TicketService::class)->addNote($admin, $ticket, 'Nota');
    $before = $ticket->fresh()->getAttributes();
    $url = strtr($url, ['{t}' => (string) $ticket->id, '{n}' => (string) $note->id, '{u}' => (string) $admin->id]);

    $viewer = User::factory()->role('viewer')->create(['all_projects' => true]);
    $response = $this->actingAs($viewer)->call($method, $url, [
        'bugnote_text' => 'x', 'summary' => 'x', 'description' => 'x', 'tag_string' => 'x', 'user_to_add' => 'admin', 'user_id' => $admin->id, 'to' => [$admin->id],
        'last_updated' => $ticket->fresh()->updated_at->getTimestamp(), 'handler_id' => $admin->id, 'dest_bug_id' => '1', 'action' => 'stick', 'status' => Status::query()->where('key', 'feedback')->value('id'), 'priority' => 50, 'severity' => 50, 'reproducibility' => 70, 'resolution' => 10,
    ]);
    // Un modulo può anche tornare indietro con l'errore, ma non può riuscire.
    $response->isRedirect() ? $response->assertSessionHasErrors() : expect($response->getStatusCode())->toBeIn([403, 404]);
    // Un'anomalia di un progetto privato non si rivela nemmeno.
    $project->update(['is_private' => true]);
    $stranger = User::factory()->role('developer')->create(['all_projects' => false]);
    expect($this->actingAs($stranger)->call($method, $url, ['bugnote_text' => 'x'])->getStatusCode())->toBeIn([403, 404]);
    expect($ticket->fresh()->getAttributes())->toBe($before)->and($ticket->notes()->count())->toBe(1);
})->with([
    ['PUT', '/tickets/{t}'], ['POST', '/tickets/{t}/status'], ['POST', '/tickets/{t}/assign'], ['POST', '/tickets/{t}/sticky'], ['POST', '/tickets/{t}/notes'],
    ['POST', '/tickets/{t}/monitor'], ['POST', '/tickets/{t}/monitor/others'], ['DELETE', '/tickets/{t}/monitor/{u}'], ['POST', '/tickets/{t}/reminder'],
    ['POST', '/tickets/{t}/collaborators'], ['POST', '/tickets/{t}/relations'], ['POST', '/tickets/{t}/tags'],
    ['GET', '/tickets/{t}/edit'], ['PUT', '/notes/{n}'], ['DELETE', '/notes/{n}'], ['GET', '/notes/{n}/edit'], ['GET', '/notes/{n}/delete'], ['POST', '/notes/{n}/visibility'], ['GET', '/notes/{n}/revisions'],
]);

it('l\'accesso singolo che non risponde riporta all\'accesso con una spiegazione', function () {
    installTracker();
    $this->get('/login/sso')->assertNotFound();
    config(['tracker.sso.issuer' => 'https://id.example.com', 'tracker.sso.client_id' => 'tracker', 'tracker.sso.client_secret' => 's']);
    Http::fake(['id.example.com/.well-known/*' => Http::sequence()->push('giù', 500)->push(['issuer' => 'x'])
        ->push(['issuer' => 'https://id.example.com', 'authorization_endpoint' => 'https://id.example.com/auth', 'token_endpoint' => 'https://id.example.com/token']), 'id.example.com/token' => Http::response(['id_token' => 'falso'])]);
    $this->get('/login/sso')->assertRedirect('/login')->assertSessionHasErrors('username');
    $this->get('/login/sso')->assertRedirect('/login')->assertSessionHasErrors('username');
    $this->get('/login/sso')->assertRedirectContains('id.example.com/auth');
    $this->get('/login/sso/callback?code=c&state='.session('sso.state'))->assertRedirect('/login')->assertSessionHasErrors('username');
    $this->assertGuest();
});

it('l\'editor degli stati ignora le righe inesistenti e non toglie uno stato in uso', function () {
    $admin = installTracker();
    openTicket($admin, Project::query()->create(['name' => 'Portale']));
    $page = Livewire::actingAs($admin)->test(StatusManager::class);
    $rows = $page->get('rows');
    $page->call('removeStatus', 999)->call('moveStatus', 0, -1)->call('setInitial', 999)->call('fillGroup', 999, 'next', true)->assertSet('rows', $rows);

    $new = rowIndex($rows, 'new');
    $page->call('removeStatus', $new)->assertHasErrors("rows.$new.id");
    $feedback = rowIndex($rows, 'feedback');
    $page->call('setInitial', $feedback)->call('openStatus', $rows[$feedback]['uid'])->assertSet('tab', 'stati')->call('closeStatus')->assertSet('selected', '');
    foreach (['next', 'previous', 'roles'] as $group) {
        $page->call('fillGroup', $feedback, $group, false)->call('fillGroup', $feedback, $group, true);
    }
    expect($page->get("rows.$feedback.is_initial"))->toBeTrue()->and(count($page->get("rows.$feedback.next")))->toBeGreaterThan(5);
});

it('l\'installazione si può percorrere avanti e indietro senza perdere i dati, in inglese', function () {
    app()->setLocale('en');
    $page = Livewire::test(Installer::class)->call('install')->assertSet('step', 'requirements')
        ->call('prepareDatabase')->assertSet('step', 'site')
        ->set('siteUrl', 'https://tracker.example.test')->call('confirmSite')->assertHasNoErrors()->assertSet('step', 'admin')
        ->call('confirmAdmin')->assertHasErrors(['username', 'email', 'password'])
        ->set('username', 'boss')->set('name', 'The Boss')->set('email', 'boss@example.test')
        ->set('password', 'a-long-password')->set('password_confirmation', 'a-long-password')->call('confirmAdmin')->assertSet('step', 'mail')
        ->call('back')->assertSet('step', 'admin')->assertSet('username', 'boss')->call('confirmAdmin')
        ->call('toggleMail', true);
    expect(italianTexts($page->html()))->toBe([]);
    $page->call('confirmMail')->assertHasErrors()->set('mailMode', 'none')->call('confirmMail')->assertHasNoErrors()->set('origin', 'legacy');
    expect(italianTexts($page->html()))->toBe([]);
    $page->set('origin', 'new');
    expect(italianTexts($page->html()))->toBe([]);
    $page->set('projectName', 'Website')->call('confirmData')->assertHasNoErrors()->assertSet('step', 'statuses')->call('loadPreset');
    expect(italianTexts($page->html()))->toBe([]);
    $page->call('install')->assertHasNoErrors();

    $this->get('/install')->assertNotFound();
    $this->assertDatabaseHas('users', ['username' => 'boss', 'role' => 'administrator']);
    $this->assertDatabaseHas('projects', ['name' => 'Website']);
    app('auth')->forgetGuards();
    $this->post('/login', ['username' => 'boss', 'password' => 'a-long-password'])->assertRedirect();
    $this->assertAuthenticated();
});
