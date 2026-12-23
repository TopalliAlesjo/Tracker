<?php

use App\Jobs\SendWebhook;
use App\Livewire\Admin\AuditLog;
use App\Livewire\Admin\CustomFieldManager;
use App\Livewire\Admin\McpManager;
use App\Livewire\Admin\WebhookManager;
use App\Models\AuditEntry;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Project;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Webhook;
use App\Support\Audit;
use App\Support\CustomFields\CustomFields;
use App\Support\Mcp\McpSettings;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->withSession(['auth.password_confirmed_at' => time()]);
});

function savedField(Project $project, array $attributes, array $values = []): CustomField
{
    $field = CustomField::query()->create($attributes + ['name' => 'Ambiente', 'type' => 'enum', 'possible_values' => 'Test|Produzione']);
    $field->projects()->attach($project, ['sequence' => 0]);
    ProjectPermissions::flush();
    foreach ($values as $value) {
        CustomFieldValue::query()->create(['custom_field_id' => $field->id, 'ticket_id' => openTicket(test()->admin, $project)->id, 'value' => $value]);
    }

    return $field;
}

// Panoramica

it('la panoramica segnala i problemi veri con il collegamento alla soluzione', function () {
    DB::table('failed_jobs')->insert(['uuid' => 'a', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => "SMTP irraggiungibile\n#0", 'failed_at' => now()]);
    Webhook::query()->create(['name' => 'Canale', 'url' => 'https://hooks.example.com/x', 'events' => ['ticket_created'], 'last_error' => 'no', 'last_status' => 404, 'last_called_at' => now()]);

    $this->actingAs($this->admin)->get('/manage')->assertOk()
        ->assertSee('Da sistemare')->assertSee('SMTP irraggiungibile')->assertSee('«Canale»')->assertSee('Un progetto è senza categorie')
        ->assertSee('Per iniziare')
        ->assertDontSee('Tutto a posto');
});

it('la guida iniziale sparisce quando i passi sono fatti', function () {
    Category::query()->create(['name' => 'Generale', 'project_id' => null]);

    $this->actingAs($this->admin)->get('/manage')->assertOk()->assertDontSee('Per iniziare')->assertDontSee('senza categorie');
});

it('un manager vede in panoramica solo ciò che può aprire', function () {
    $manager = User::factory()->role('manager')->create(['all_projects' => true]);

    $this->actingAs($manager)->get('/manage')->assertOk()
        ->assertSee('Tutto a posto')->assertSee(route('manage.tags'))
        ->assertDontSee(route('admin.users'))->assertDontSee(route('admin.system'))->assertDontSee(route('admin.webhooks'))->assertDontSee('Per iniziare');
});

it('non segnala come senza progetti chi con il suo ruolo li vede tutti', function () {
    User::factory()->administrator()->create(['username' => 'capo', 'all_projects' => false]);
    $this->actingAs($this->admin)->get('/manage')->assertOk()->assertDontSee('non vede nessun progetto');

    User::factory()->role('reporter')->create(['username' => 'vuoto', 'all_projects' => false]);
    $this->get('/manage')->assertOk()->assertSee('Un utente non vede nessun progetto');
});

// Campi personalizzati

it('un campo obbligatorio è sempre visibile e ogni metodo richiede il permesso', function () {
    Livewire::actingAs($this->admin)->test(CustomFieldManager::class)
        ->call('create')
        ->set('flags.require_closed', true)->assertSet('flags.display_closed', true)
        ->set('flags.display_closed', false)->assertSet('flags.require_closed', false)
        // Anche se arriva uno stato incoerente, si salva quello giusto.
        ->set('flags', ['display_report' => false, 'require_report' => true, 'display_update' => true, 'require_update' => false, 'display_resolved' => false, 'require_resolved' => false, 'display_closed' => false, 'require_closed' => false])
        ->set('name', 'Cliente')->call('save')->assertHasNoErrors();
    expect(CustomField::query()->sole())->display_report->toBeTrue()->require_report->toBeTrue();

    $component = Livewire::actingAs($this->admin)->test(CustomFieldManager::class);
    $this->actingAs($this->dev);
    $component->call('create')->assertForbidden();
});

it('inserisce i valori uno per riga e conserva il formato e i valori speciali del vecchio tracker', function () {
    Livewire::actingAs($this->admin)->test(CustomFieldManager::class)
        ->call('create')->set('name', 'Ambiente')->set('type', 'checkbox')
        ->set('possibleValues', "Test\n\n Produzione \nTest")->set('defaultChoices', ['Test'])
        ->call('save')->assertHasNoErrors();
    expect(CustomField::query()->sole())->possible_values->toBe('Test|Produzione')->default_value->toBe('Test');

    $dynamic = CustomField::query()->create(['name' => 'Dal vecchio tracker', 'type' => 'enum', 'possible_values' => '|A||B']);
    Livewire::actingAs($this->admin)->withQueryParams(['id' => $dynamic->id])->test(CustomFieldManager::class)
        ->assertSet('possibleValues', "A\nB")->set('name', 'Rinominato')->call('save')->assertHasNoErrors();
    expect($dynamic->fresh())->name->toBe('Rinominato')->possible_values->toBe('|A||B');
});

it('avvisa prima di rendere non validi i valori già salvati', function () {
    $field = savedField($this->project, [], ['Test', 'Produzione']);

    $component = Livewire::actingAs($this->admin)->test(CustomFieldManager::class)->call('edit', $field->id)
        ->set('possibleValues', 'Test')->call('save')
        ->assertSet('impact', ['count' => 1, 'examples' => ['Produzione']])->assertSee('Salva comunque');
    expect($field->fresh()->possible_values)->toBe('Test|Produzione');

    $component->call('save', true)->assertSet('impact', null);
    expect($field->fresh()->possible_values)->toBe('Test')
        ->and(CustomFieldValue::query()->pluck('value')->all())->toBe(['Test', 'Produzione']);
});

it('salvare subito con la forzatura non salta l\'avviso', function () {
    $field = savedField($this->project, [], ['Produzione']);

    Livewire::actingAs($this->admin)->test(CustomFieldManager::class)->call('edit', $field->id)
        ->set('possibleValues', 'Test')->call('save', true)->assertSet('impact.count', 1);
    expect($field->fresh()->possible_values)->toBe('Test|Produzione');
});

it('cambiando tipo converte i valori salvati', function () {
    $field = savedField($this->project, [], ['Test']);
    $change = fn (string $type) => Livewire::actingAs($this->admin)->test(CustomFieldManager::class)->call('edit', $field->id)->set('type', $type)->call('save')->assertHasNoErrors()->assertSet('impact', null);

    $change('checkbox');
    expect(CustomFieldValue::query()->value('value'))->toBe('|Test|');
    $change('enum');
    expect(CustomFieldValue::query()->value('value'))->toBe('Test');
});

it('una lunghezza rimasta da un altro tipo non blocca un elenco', function () {
    $field = savedField($this->project, ['length_min' => 20, 'valid_regexp' => '^x$']);

    Livewire::actingAs($this->admin)->test(CustomFieldManager::class)->call('edit', $field->id)->call('save')->assertHasNoErrors();
    expect(CustomFields::normalize($field->fresh(), 'Test'))->toBe('Test');
});

it('un\'espressione regolare importata non valida non blocca le anomalie e «/» si può usare', function () {
    expect(CustomFields::normalize(new CustomField(['name' => 'C', 'type' => 'string', 'valid_regexp' => '([']), 'testo'))->toBe('testo')
        ->and(CustomFields::matches('^\d+\/\d+$', '12/26'))->toBeTrue()
        ->and(CustomFields::matches('^\d+/\d+$', '12-26'))->toBeFalse();
});

it('controlla minimo e massimo e apre il modulo dall\'indirizzo', function () {
    Livewire::actingAs($this->admin)->withQueryParams(['id' => 'nuovo'])->test(CustomFieldManager::class)
        ->assertSet('showForm', true)
        ->set('name', 'Codice')->set('lengthMin', 9)->set('lengthMax', 3)->call('save')->assertHasErrors('lengthMin');
    Livewire::actingAs($this->admin)->withQueryParams(['id' => '999'])->test(CustomFieldManager::class)->assertSet('showForm', false)->assertSet('open', '');
});

it('un valore non più ammesso resta visibile nel modulo e non si perde salvando', function (array $definition, string $value, string $html) {
    $field = savedField($this->project, $definition, [$value]);
    $ticket = $field->values()->sole()->ticket_id;

    $this->actingAs($this->admin)->get("/tickets/$ticket/edit")->assertOk()->assertSee($html, false);
})->with([
    'menu' => [['type' => 'enum', 'possible_values' => 'Test'], 'Produzione', '<option value="Produzione" selected>'],
    'menu obbligatorio' => [['type' => 'enum', 'possible_values' => 'Test', 'require_update' => true], 'Produzione', '<option value="Produzione" selected>'],
    'elenco' => [['type' => 'list', 'possible_values' => 'Test'], 'Produzione', '<option value="Produzione" selected>'],
    'pulsanti' => [['type' => 'radio', 'possible_values' => 'Test'], 'Produzione', 'value="Produzione" checked'],
    'caselle' => [['type' => 'checkbox', 'possible_values' => 'Test'], '|Test|Produzione|', 'value="Produzione" checked'],
    'elenco multiplo' => [['type' => 'multilist', 'possible_values' => 'Test'], '|Produzione|', '<option value="Produzione" selected>'],
    'numero' => [['type' => 'numeric', 'possible_values' => null], 'dodici', 'type="text" step="1"'],
    'data' => [['type' => 'date', 'possible_values' => null], 'ieri', '<input type="text"'],
]);

it('un menu obbligatorio senza valore non preseleziona la prima voce', function () {
    $field = savedField($this->project, ['require_report' => true]);

    $this->actingAs($this->admin)->get('/tickets/new?project_id='.$this->project->id)->assertOk()
        ->assertSee('name="custom_field_'.$field->id.'" class="input-sm" required><option value=""></option>', false);
});

it('l\'anteprima di un campo obbligatorio vuoto non blocca il salvataggio nel browser', function () {
    Livewire::actingAs($this->admin)->test(CustomFieldManager::class)
        ->call('create')->set('flags.require_report', true)->assertSeeHtml('id="manage-custom-field-form" class="adm-stack" novalidate')
        ->call('save')->assertHasErrors('name')->assertSee('Non salvato.');
});

it('un indirizzo di webhook non valido è spiegato in italiano', function () {
    Livewire::actingAs($this->admin)->test(WebhookManager::class)->call('create')
        ->set('name', 'Prova')->set('url', 'non-valido')->call('save')
        ->assertHasErrors('url')->assertSee('deve essere un indirizzo completo')->assertDontSee('validation.');
});

// Etichette

it('modifica nome e descrizione di un\'etichetta con il permesso e nome unico', function () {
    $tag = Tag::query()->create(['name' => 'vecchia']);
    Tag::query()->create(['name' => 'occupata']);

    $this->actingAs($this->dev)->get('/manage/tags?edit='.$tag->id)->assertOk()->assertSee('Modifica etichetta');
    $this->put('/manage/tags/'.$tag->id, ['name' => 'occupata'])->assertSessionHasErrors('name');
    $this->put('/manage/tags/'.$tag->id, ['name' => 'con,virgola'])->assertSessionHasErrors('name');
    $this->put('/manage/tags/'.$tag->id, ['name' => ' nuova  etichetta ', 'description' => 'Perché'])->assertRedirect('/manage/tags');
    expect($tag->fresh())->name->toBe('nuova etichetta')->description->toBe('Perché');

    $this->actingAs(User::factory()->role('reporter')->create())->put('/manage/tags/'.$tag->id, ['name' => 'x'])->assertForbidden();
});

it('non mostra e non fa eliminare le etichette di progetti che non si vedono', function () {
    $secret = Project::query()->create(['name' => 'Cliente riservato']);
    $tag = Tag::query()->create(['name' => 'nascosta', 'project_id' => $secret->id]);
    $dev = clientOf($this->project, [], ['role' => 'developer']);

    $this->actingAs($dev)->get('/manage/tags')->assertOk()->assertDontSee('nascosta')->assertDontSee('Cliente riservato');
    $this->delete('/manage/tags/'.$tag->id)->assertNotFound();
    $this->put('/manage/tags/'.$tag->id, ['name' => 'x'])->assertNotFound();
    expect($tag->fresh())->not->toBeNull();
});

it('cerca le etichette e mostra Etichette nel menu a chi può gestirle', function () {
    Tag::query()->create(['name' => 'regressione']);
    Tag::query()->create(['name' => 'sicurezza', 'description' => 'Falle e permessi']);

    $this->actingAs($this->dev)->get('/manage/tags?q=falle')->assertOk()->assertSee('sicurezza')->assertDontSee('regressione')
        ->assertSee('href="'.route('manage.tags').'" class="is-active"', false);
    $this->get('/manage/tags?q=100%25')->assertOk()->assertSee('Nessuna etichetta trovata');
});

// Webhook

it('la prova di un webhook dice l\'esito in parole e non parte se è spento', function () {
    Http::fake(['*' => Http::response('no_service', 404)]);
    $hook = Webhook::query()->create(['name' => 'Canale', 'url' => 'https://hooks.example.com/x', 'format' => 'slack', 'events' => ['ticket_created']]);

    Livewire::actingAs($this->admin)->test(WebhookManager::class)->call('test', $hook->id)
        ->assertSet('testingId', null)->assertSee('Errore 404')->assertSee('L\'indirizzo non esiste');

    Queue::fake();
    $hook->update(['is_active' => false]);
    Livewire::actingAs($this->admin)->test(WebhookManager::class)->call('test', $hook->id)->assertSet('testingId', null)->assertSee('è spento');
    Queue::assertNotPushed(SendWebhook::class);
});

it('non scrive nel registro l\'indirizzo segreto del webhook e azzera l\'esito se cambia', function () {
    $hook = Webhook::query()->create(['name' => 'Canale', 'url' => 'https://hooks.example.com/x', 'format' => 'slack', 'events' => ['ticket_created'], 'last_status' => 404, 'last_error' => 'x', 'last_called_at' => now()]);

    Livewire::actingAs($this->admin)->test(WebhookManager::class)->call('edit', $hook->id)
        ->set('url', 'https://hooks.example.com/services/CHIAVE')->call('save')->assertHasNoErrors()->assertSet('open', '');
    expect((string) json_encode(AuditEntry::query()->latest('id')->first()->details))->toContain('hooks.example.com')->not->toContain('CHIAVE')
        ->and($hook->fresh()->last_called_at)->toBeNull();
});

// AI e MCP

it('spiega gli strumenti AI in parole semplici e ignora viste inesistenti', function () {
    Livewire::actingAs($this->admin)->test(McpManager::class)->set('tab', 'strumenti')
        ->assertSee('Rileggere le versioni precedenti di una nota')
        ->set('tab', 'inesistente')->assertSet('tab', 'collegare');
});

it('una pagina vecchia non riaccende l\'accesso AI né gli strumenti già spenti', function () {
    $stale = Livewire::actingAs($this->admin)->test(McpManager::class)->assertSeeHtml('wire:click="toggleEnabled(false)"');
    McpSettings::setEnabled(false);
    McpSettings::setToolEnabled('add-note', false);

    $stale->call('toggleEnabled', false)->call('toggleTool', 'add-note', false);
    expect(McpSettings::enabled())->toBeFalse()->and(McpSettings::toolEnabled('add-note'))->toBeFalse();
});

// Registro

it('un progetto con un nome fatto di cifre non viene scambiato per un id', function () {
    $this->actingAs($this->admin);
    Audit::log('category.created', null, ['progetto' => (string) $this->project->id, 'categoria' => 'Fatture']);
    Audit::log('category.created', null, ['progetto' => '2026', 'categoria' => 'Accesso']);

    Livewire::test(AuditLog::class)->assertDontSee('(eliminato)')->assertSee('2026')->assertDontSeeHtml('<dd>Portale</dd>');
});

it('ogni azione registrata nel codice ha un\'etichetta', function () {
    $missing = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            preg_match_all("/Audit::log\(([^;]*?)(?:,|\);)/s", (string) file_get_contents($file->getPathname()), $calls);
            preg_match_all("/'([a-z_]+\.[a-z_]+)'/", implode(' ', $calls[1]), $actions);
            $missing = [...$missing, ...array_filter($actions[1], fn (string $a): bool => $a !== 'mcp.tool_' && Audit::label($a) === $a)];
        }
    }
    expect($missing)->toBe([])->and(Audit::label('mcp.tool_disabled'))->toBe('Strumento AI disattivato')
        ->and(Audit::label('version.updated'))->toBe('Versione modificata')->and(Audit::label('category.deleted'))->toBe('Categoria eliminata');
});

it('il registro racconta le attività con frasi, nomi ed etichette italiane', function () {
    $this->actingAs($this->admin);
    Audit::log('project.updated', $this->project, ['nome' => 'Portale', 'attivo' => true]);
    Audit::log('version.deleted', null, ['progetto' => $this->project->id, 'versione' => '2.0']);
    Audit::log('user.access_changed', $this->dev, ['prima' => [], 'dopo' => ['Portale' => ['ruolo' => 'reporter', 'note private' => true]]]);
    Audit::log('webhook.saved', null, ['nome' => 'Canale', 'url' => 'https://hooks.example.com/services/CHIAVE']);

    $html = Livewire::test(AuditLog::class)->assertDontSee('CHIAVE')->html();
    $text = (string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES));
    expect($text)->toContain('Admin ha modificato il progetto Portale')->toContain('Attivo: sì')
        ->toContain('ha eliminato la versione 2.0')->toContain('Progetto: Portale')
        ->toContain('Prima: nessuno')->toContain('Portale (Ruolo: segnalatore, Vede le note private)')
        ->not->toContain('true')->not->toContain('NULL');
});

it('filtra il registro per argomento, persona e periodo', function () {
    $this->actingAs($this->admin);
    Audit::log('project.created', $this->project, ['nome' => 'Portale']);
    Audit::log('mcp.enabled');
    AuditEntry::query()->where('action', 'mcp.enabled')->update(['created_at' => now()->subDays(20), 'user_id' => $this->dev->id]);

    Livewire::test(AuditLog::class)
        ->set('action', 'gruppo:Progetti')->assertSee('ha creato il progetto')->assertDontSee('ha acceso')
        ->set('action', '')->set('person', (string) $this->dev->id)->assertSee('ha acceso')->assertDontSee('ha creato il progetto')
        ->set('period', '7')->assertSee('Nessuna attività con questi filtri')
        ->call('clear')->assertSee('ha acceso')->assertSee('ha creato il progetto');
});

it('i tipi di campo hanno lo stesso nome nella pagina Campi e nel registro', function () {
    $help = array_map(fn (array $type): string => $type[1], CustomFieldManager::TYPE_HELP);
    expect($help)->toEqualCanonicalizing(CustomFields::TYPES)->and(array_diff_assoc($help, CustomFields::TYPES))->toBe([]);
});

it('il registro chiama per nome una categoria rinominata e poi eliminata', function () {
    $this->actingAs($this->admin);
    $category = $this->project->categories()->create(['name' => 'Incassi']);
    Audit::log('category.updated', $category, ['progetto' => 'Portale', 'prima' => 'Pagamenti', 'dopo' => 'Incassi']);
    $id = $category->id;
    $category->delete();

    Livewire::test(AuditLog::class)->assertSee('Incassi')->assertDontSee('n. '.$id);
});

it('salvare con un valore non più ammesso viene rifiutato e il valore resta', function () {
    $field = savedField($this->project, ['type' => 'enum', 'possible_values' => 'Test'], ['Produzione']);
    $ticket = Ticket::query()->findOrFail($field->values()->sole()->ticket_id);
    $data = ['summary' => 'Nuovo riassunto', 'description' => 'Descrizione', 'last_updated' => $ticket->updated_at->getTimestamp(),
        'priority' => $ticket->priority, 'severity' => $ticket->severity, 'reproducibility' => $ticket->reproducibility,
        'status' => $ticket->status_id, 'resolution' => $ticket->resolution];

    $this->actingAs($this->admin)->put("/tickets/{$ticket->id}", [...$data, "custom_field_{$field->id}" => 'Produzione'])
        ->assertSessionHasErrors("custom_field_{$field->id}");
    expect($field->values()->sole()->value)->toBe('Produzione')->and($ticket->refresh()->summary)->not->toBe('Nuovo riassunto');
});
