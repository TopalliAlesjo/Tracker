<?php

declare(strict_types=1);

use App\Jobs\SendWebhook;
use App\Livewire\Admin\CustomFieldManager;
use App\Livewire\Admin\GeneralSettings;
use App\Livewire\Admin\McpManager;
use App\Livewire\Admin\ProjectManager;
use App\Livewire\Admin\UserList;
use App\Livewire\Admin\WebhookManager;
use App\Models\AuditEntry;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\User;
use App\Models\Webhook;
use App\Support\Audit;
use App\Support\AuditDescriber;
use App\Support\Mail\SmtpProbe;
use App\Support\System\HealthChecks;
use App\Support\System\SystemSettings;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale', 'code' => 'PRT']);
    $this->actingAs($this->admin);
});

it('crea, prova, modifica ed elimina un webhook', function () {
    Http::fake(['*' => Http::response('ok')]);
    Livewire::test(WebhookManager::class)->call('create')->assertSet('open', 'nuovo')
        ->call('save')->assertHasErrors(['name', 'url'])
        ->set('name', 'Chat')->set('url', 'file:///etc/passwd')->set('format', 'json')->set('events', ['ticket_created'])->call('save')->assertHasErrors('url')
        ->set('url', 'https://hooks.example.test/x')->set('projectId', (string) $this->project->id)
        ->call('saveAndTest')->assertHasNoErrors()->assertSet('testingId', null)->assertSee('riuscita')
        ->set('name', 'Chat interna')->call('save')->assertSet('open', '');
    $hook = Webhook::query()->sole();
    expect($hook->name)->toBe('Chat interna')->and($hook->last_status)->toBe(200);
    // Firmato con il segreto: chi riceve può controllare da dove arriva.
    Http::assertSent(fn ($request) => $request->header('X-Tracker-Signature')[0] === 'sha256='.hash_hmac('sha256', $request->body(), (string) $hook->secret));

    Livewire::withQueryParams(['id' => (string) $hook->id])->test(WebhookManager::class)->assertSet('name', 'Chat interna')
        ->set('open', '')->assertSet('showForm', false)->set('open', (string) $hook->id)
        ->call('delete')->assertSet('open', '');
    expect(Webhook::query()->count())->toBe(0);
});

it('spiega ogni esito di un webhook', function (?int $code, string $label, string $help) {
    $hook = new Webhook(['name' => 'Chat', 'last_status' => $code, 'last_called_at' => now()]);
    expect(WebhookManager::outcome($hook)['label'])->toBe($label)->and(WebhookManager::outcome($hook)['help'])->toContain($help);
})->with([[null, 'Non raggiungibile', 'non ha risposto'], [204, 'Funziona', ''], [302, 'Errore 302', 'quello finale'], [403, 'Errore 403', 'rifiuta'], [410, 'Errore 410', 'non esiste'], [429, 'Errore 429', 'Troppi messaggi'], [503, 'Errore 503', 'si risolve da solo'], [418, 'Errore 418', 'formato']]);

it('un webhook irraggiungibile o in attesa non resta appeso', function () {
    $hook = Webhook::query()->create(['name' => 'Chat', 'url' => 'https://hooks.example.test/x', 'format' => 'json', 'events' => ['ticket_created']]);
    Http::fake(fn () => throw new RuntimeException('timeout'));
    (new SendWebhook($hook->id, ['event' => 'test', 'text' => 'x']))->handle();
    expect($hook->fresh()->last_status)->toBeNull()->and($hook->fresh()->last_error)->toContain('timeout');
    $hook->fresh()?->update(['last_called_at' => null]);

    Queue::fake();
    $page = Livewire::test(WebhookManager::class)->call('test', $hook->id)->assertSet('testingId', $hook->id);
    $this->travel(5)->minutes();
    $page->call('checkTest')->assertSet('testingId', null)->assertSee('ancora in attesa');
    $page->call('checkTest')->assertSet('testingId', null);
});

it('collega, ordina e scollega un campo personalizzato dal progetto', function () {
    $field = CustomField::query()->create(['name' => 'Browser', 'type' => 'string']);
    Livewire::test(ProjectManager::class)->call('edit', $this->project->id)->call('showTab', 'fields')
        ->call('linkCustomField')->assertHasErrors('newCustomField')
        ->set('newCustomField', (string) $field->id)->call('linkCustomField')->assertHasNoErrors()->assertSee('collegato')
        ->call('setCustomFieldSequence', $field->id, 70);
    expect((int) DB::table('custom_field_project')->value('sequence'))->toBe(70);
    Livewire::test(ProjectManager::class)->call('edit', $this->project->id)->call('unlinkCustomField', $field->id)->assertSee('scollegato');
    expect($this->project->customFields()->count())->toBe(0);
});

it('un progetto non può stare sotto sé stesso o un suo sottoprogetto', function () {
    $child = Project::query()->create(['name' => 'Figlio', 'parent_id' => $this->project->id]);
    foreach ([$this->project->id, $child->id] as $parent) {
        Livewire::test(ProjectManager::class)->call('edit', $this->project->id)->set('parentId', (string) $parent)->call('save')->assertHasErrors('parentId');
    }
    Livewire::test(ProjectManager::class)->call('create')->set('name', 'Nuovo')->set('code', 'NUO')->call('save')->assertHasNoErrors()->assertSet('justCreated', true)
        ->call('dismissSteps')->assertSet('justCreated', false);
});

it('elimina un campo e rifiuta un valore predefinito non valido', function () {
    $field = CustomField::query()->create(['name' => 'Peso', 'type' => 'numeric']);
    Livewire::withQueryParams(['id' => (string) $field->id])->test(CustomFieldManager::class)->assertSet('editingId', $field->id)
        ->set('defaultValue', 'molto')->call('save')->assertHasErrors('defaultValue')
        ->set('open', '')->assertSet('editingId', null)->set('open', (string) $field->id)
        ->call('delete')->assertSet('editingId', null);
    expect(CustomField::query()->count())->toBe(0);
});

it('riapre le impostazioni di posta salvate senza mandare la password alla pagina', function () {
    SystemSettings::saveMail(['mode' => 'smtp', 'host' => 'smtp.example.test', 'port' => 465, 'encryption' => 'tls', 'username' => 'posta', 'password' => 'parola-segreta', 'from_address' => 'a@example.test', 'from_name' => 'Aiuto']);
    $page = Livewire::test(GeneralSettings::class)->assertSet('mailMode', 'smtp')->assertSet('mailHost', 'smtp.example.test')->assertSet('mailPort', '465')->assertSet('mailFromName', 'Aiuto');
    expect($page->html())->not->toContain('parola-segreta');
});

it('revoca la chiave di un assistente', function () {
    $this->admin->createToken('Claude', ['mcp']);
    $token = PersonalAccessToken::query()->sole();
    Livewire::test(McpManager::class)->call('revoke', $token->id)->assertSee('revocata')->call('revoke', $token->id);
    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('filtra gli utenti per tipo, ruolo e testo', function () {
    User::factory()->role('developer')->create(['name' => 'Dario Interno', 'all_projects' => true]);
    clientOf($this->project, [], ['name' => 'Carla Cliente']);
    Livewire::test(UserList::class)->call('showType', 'client')->assertSee('Carla Cliente')->assertDontSee('Dario Interno')
        ->call('showType', 'internal')->assertSee('Dario Interno')->assertDontSee('Carla Cliente')
        ->call('showType', 'inventato')->assertSet('type', '')->set('role', 'developer')->assertDontSee('Carla Cliente')
        ->call('clearFilters')->set('search', 'carla')->assertSee('Carla Cliente')->assertDontSee('Dario Interno');
});

it('il registro si legge anche quando ciò di cui parla non c\'è più', function () {
    $other = User::factory()->create(['name' => 'Elena']);
    foreach ([
        ['user.updated', $this->admin, ['campi' => 'role, email']], ['user.updated', $other, ['ruolo' => 'developer', 'all_projects' => true]],
        ['user.access_changed', $other, ['prima' => [], 'dopo' => ['Portale' => ['ruolo' => 'reporter', 'solo suoi' => true, 'versione' => 999]]]],
        ['appearance.updated', null, ['palette' => ['black', 'blue']]], ['webhook.saved', null, ['nome' => 'Chat', 'url' => 'https://hooks.example.test/SEGRETO']],
        ['custom_field.created', null, ['nome' => 'Peso', 'tipo' => 'numeric']], ['version.deleted', null, ['project_id' => 999, 'versione' => 888, 'stato' => '']],
        ['azione.futura', null, ['utente' => 777, 'valori' => [1, true, null]]], ['login.failed', null, ['login' => 'x', 'motivo' => 'accesso singolo']],
    ] as [$action, $subject, $details]) {
        Audit::log($action, $subject, $details);
    }
    $entries = AuditEntry::query()->with('user')->get();
    $describer = app()->make(AuditDescriber::class, ['entries' => $entries]);
    $text = $entries->map(fn (AuditEntry $e) => implode(' ', array_filter($describer->sentence($e))).' '.json_encode($describer->details($e), JSON_UNESCAPED_UNICODE))->implode("\n");

    expect($text)->toContain('ha modificato il proprio profilo')->toContain('segnalatore')->toContain('Rosso e nero → Blu')->toContain('Numero intero')
        ->toContain('n. 999 (eliminato)')->toContain('n. 888 (eliminata)')->toContain('n. 777 (eliminato)')->toContain('hooks.example.test')->not->toContain('SEGRETO');
    $this->get('/admin/audit')->assertOk()->assertDontSee('SEGRETO');
});

it('segnala i problemi di produzione nella pagina Stato', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.debug' => true, 'app.url' => 'http://tracker.example.test', 'queue.default' => 'database']);
    DB::table('jobs')->insert(array_fill(0, 101, ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => 0, 'created_at' => 0]));
    $checks = collect(HealthChecks::groups())->flatten(1)->keyBy('key');
    expect($checks['debug']['state'])->toBe('error')->and($checks['address']['state'])->toBe('warning')->and($checks['queue']['state'])->toBe('warning')
        ->and($checks['scheduler']['state'])->toBe('error')->and($checks['database']['state'])->toBe('ok');
    config(['queue.default' => 'sync']);
    expect(collect(HealthChecks::groups())->flatten(1)->keyBy('key')['queue']['state'])->toBe('warning');
});

it('la prova di posta spedisce davvero un messaggio', function () {
    Event::fake([MessageSent::class]);
    $probe = new SmtpProbe;
    $probe->connect(['transport' => 'array']);
    $probe->send(['transport' => 'array'], 'tracker@example.test', 'Tracker', 'capo@example.test');
    Event::assertDispatched(fn (MessageSent $event) => $event->message->getTo()[0]->getAddress() === 'capo@example.test');
});
