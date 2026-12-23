<?php

use App\Livewire\Admin\ProjectManager;
use App\Models\AuditEntry;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = installTracker();
});

it('è riservata a chi ha il permesso projects.manage', function () {
    $this->actingAs(User::factory()->role('manager')->create())->get('/admin/projects')->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/projects')->assertOk();
});

it('crea un progetto e ne gestisce le versioni', function () {
    $component = Livewire::actingAs($this->admin)->test(ProjectManager::class)
        ->set('name', 'Portale')->call('save')->assertHasNoErrors()
        ->set('newVersion', '1.0')->call('addVersion')
        ->set('newVersion', '1.0')->call('addVersion')->assertHasErrors('newVersion')
        ->set('newVersion', '2.0')->call('addVersion')->assertHasNoErrors();

    $project = Project::query()->where('name', 'Portale')->firstOrFail();
    expect($project->versions()->pluck('name')->all())->toBe(['1.0', '2.0']);

    $client = User::factory()->create();
    $v1 = $project->versions()->where('name', '1.0')->firstOrFail();
    $client->projects()->attach($project, ['version_id' => $v1->id]);

    // Un cliente è limitato alla versione: eliminarla gli aprirebbe tutto il progetto.
    $component->call('toggleReleased', $v1->id)->call('deleteVersion', $v1->id)->assertHasErrors('newVersion');
    expect(ProjectVersion::query()->find($v1->id))->not->toBeNull();

    $client->projects()->updateExistingPivot($project->id, ['version_id' => null]);
    $component->call('deleteVersion', $v1->id)->assertHasNoErrors();
    expect(ProjectVersion::query()->find($v1->id))->toBeNull();
});

it('non modifica versioni di un altro progetto', function () {
    $other = Project::query()->create(['name' => 'Altro']);
    $version = ProjectVersion::query()->create(['project_id' => $other->id, 'name' => '1.0']);
    $mine = Project::query()->create(['name' => 'Mio']);

    Livewire::actingAs($this->admin)->test(ProjectManager::class)
        ->call('edit', $mine->id)
        ->call('deleteVersion', $version->id)
        ->assertNotFound();

    expect(ProjectVersion::query()->find($version->id))->not->toBeNull();
});

it('apre dall\'URL elenco, modulo nuovo o un progetto, mai insieme', function () {
    $project = Project::query()->create(['name' => 'Portale']);
    $page = fn (array $query) => Livewire::actingAs($this->admin)->withQueryParams($query)->test(ProjectManager::class);

    $page([])->assertViewHas('screen', 'list')->assertSee('Portale')->assertDontSee('Salva progetto');
    $page(['project' => 'new'])->assertViewHas('screen', 'new')->assertSee('Crea progetto')->assertDontSee('Cerca progetti');
    $page(['project' => (string) $project->id, 'tab' => 'versions'])->assertViewHas('screen', 'detail')->assertSee('Aggiungi versione');
    $page(['project' => (string) $project->id, 'tab' => 'boh'])->assertViewHas('active', 'general');
    $page(['project' => '9999'])->assertViewHas('screen', 'list')->assertSet('open', '');
    $page(['project' => 'abc'])->assertViewHas('screen', 'list');
});

it('dopo la creazione apre il progetto e propone i passi successivi', function () {
    Livewire::actingAs($this->admin)->test(ProjectManager::class)->call('create')->assertViewHas('screen', 'new')
        ->set('name', 'App')->set('code', 'app')->call('save')->assertHasNoErrors()
        ->assertViewHas('screen', 'detail')->assertSet('open', (string) Project::query()->where('code', 'APP')->firstOrFail()->id)
        ->assertSee('Aggiungi le categorie')
        ->call('showTab', 'categories')->assertViewHas('active', 'categories');
});

it('se il permesso viene tolto a pagina aperta non mostra più i progetti', function () {
    $project = Project::query()->create(['name' => 'Portale']);
    $page = Livewire::actingAs($this->admin)->test(ProjectManager::class);
    $this->admin->forceFill(['role' => 'developer'])->save();

    $page->call('edit', $project->id)->assertForbidden();
});

it('senza un progetto aperto le azioni non fanno nulla', function (string $method, array $args) {
    Livewire::actingAs($this->admin)->test(ProjectManager::class)
        ->set('newVersion', '1.0')->set('newCategory', 'Varie')->call($method, ...$args)->assertNotFound();
})->with([
    ['addVersion', []], ['addCategory', []], ['saveVersion', []], ['renameCategory', []], ['linkCustomField', []],
    ['unlinkCustomField', [1]], ['moveCustomField', [1, 1]], ['deleteCategory', [1]],
]);

it('aggiunge, rinomina ed elimina le categorie lasciando traccia nel registro', function () {
    $project = Project::query()->create(['name' => 'Portale']);
    $page = Livewire::actingAs($this->admin)->test(ProjectManager::class)->call('edit', $project->id)->call('showTab', 'categories')
        ->set('newCategory', 'Acesso')->call('addCategory')->set('newCategory', 'Pagamenti')->call('addCategory')->assertHasNoErrors();
    $category = Category::query()->where('name', 'Acesso')->firstOrFail();
    $ticket = openTicket($this->admin, $project, ['category_id' => $category->id]);

    $page->call('editCategory', $category->id)->set('categoryName', 'Pagamenti')->call('renameCategory')->assertHasErrors('categoryName')
        ->set('categoryName', 'Accesso')->call('renameCategory')->assertHasNoErrors()->assertSet('editingCategoryId', null)
        ->assertSee('1 anomalia resta, senza categoria');
    expect($ticket->fresh()->category_id)->toBe($category->id)->and($category->fresh()->name)->toBe('Accesso');

    $page->call('deleteCategory', $category->id);
    expect($ticket->fresh()->category_id)->toBeNull()
        ->and(AuditEntry::query()->pluck('action')->all())->toContain('category.created', 'category.updated', 'category.deleted');
});

it('non rinomina categorie di un altro progetto', function () {
    $mine = Project::query()->create(['name' => 'Mio']);
    $category = Category::query()->create(['project_id' => Project::query()->create(['name' => 'Altro'])->id, 'name' => 'Sua']);

    Livewire::actingAs($this->admin)->test(ProjectManager::class)->call('edit', $mine->id)->call('editCategory', $category->id)->assertNotFound();
});

it('controlla la data e corregge nome, data e stato di una versione', function () {
    $project = Project::query()->create(['name' => 'Portale']);
    $page = Livewire::actingAs($this->admin)->test(ProjectManager::class)->call('edit', $project->id)->call('showTab', 'versions')
        ->set('newVersion', '1.O')->set('newVersionDate', 'domani')->call('addVersion')->assertHasErrors('newVersionDate')
        ->set('newVersionDate', '2026-02-10')->set('newVersionDescription', 'Prima uscita')->call('addVersion')->assertHasNoErrors();
    $version = $project->versions()->firstOrFail();
    ProjectVersion::query()->create(['project_id' => $project->id, 'name' => '2.0']);

    $page->call('editVersion', $version->id)->assertSet('versionDate', '2026-02-10')->assertSet('versionState', 'work')
        ->set('versionName', '2.0')->call('saveVersion')->assertHasErrors('versionName')
        ->set('versionName', '1.0')->set('versionDate', '')->set('versionState', 'released')->call('saveVersion')->assertHasNoErrors();

    expect($version->fresh())->name->toBe('1.0')->released_at->toBeNull()->is_released->toBeTrue()->is_obsolete->toBeFalse()->description->toBe('Prima uscita');
    $page->call('toggleObsolete', $version->id)->assertSee('Obsoleta');
    expect(AuditEntry::query()->where('action', 'version.updated')->count())->toBe(2);
});

it('riordina i campi con su e giù', function () {
    $project = Project::query()->create(['name' => 'Portale']);
    $ids = array_map(fn (string $name): int => CustomField::query()->create(['name' => $name, 'type' => 'string'])->id, ['Ambiente', 'Browser', 'Cliente']);
    // Stessa sequenza per tutti, come nei dati importati.
    $project->customFields()->attach($ids, ['sequence' => 0]);

    $page = Livewire::actingAs($this->admin)->test(ProjectManager::class)->call('edit', $project->id);
    $page->call('moveCustomField', $ids[2], -1);
    expect($project->customFields()->pluck('name')->all())->toBe(['Ambiente', 'Cliente', 'Browser']);
    $page->call('moveCustomField', $ids[0], -1);
    expect($project->customFields()->pluck('name')->all())->toBe(['Ambiente', 'Cliente', 'Browser']);
});

it('mostra gerarchia, anomalie aperte e chi vede il progetto', function () {
    $parent = Project::query()->create(['name' => 'Portale']);
    $child = Project::query()->create(['name' => 'Area riservata', 'parent_id' => $parent->id]);
    openTicket($this->admin, $child);
    clientOf($child, ['only_own_tickets' => true, 'role' => 'viewer'], ['name' => 'Cliente Rossi']);

    Livewire::actingAs($this->admin)->test(ProjectManager::class)
        ->assertViewHas('rows', fn (array $rows) => array_map(fn ($r) => [$r['project']->name, $r['depth'], $r['open']], $rows) === [['Portale', 0, 0], ['Area riservata', 1, 1]])
        ->set('search', 'riservata')->assertViewHas('rows', fn (array $rows) => count($rows) === 1)
        ->call('edit', $child->id)->call('showTab', 'people')
        ->assertSee('Cliente Rossi')->assertSee('Solo le sue anomalie')->assertSee('Osservatore')->assertSee('Admin');
});
