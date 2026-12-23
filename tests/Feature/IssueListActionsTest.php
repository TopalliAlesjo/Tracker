<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\SavedFilter;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketRelation;
use App\Models\User;
use App\Support\Tickets\BulkActions;
use App\Support\Tickets\Columns;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale', 'code' => 'PRT']);
    $this->target = Project::query()->create(['name' => 'Sito']);
    $this->category = Category::query()->create(['project_id' => $this->project->id, 'name' => 'Interfaccia']);
    $this->version = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '1.0', 'is_released' => true]);
    $this->a = openTicket($this->admin, $this->project, ['summary' => 'Prima']);
    $this->b = openTicket($this->admin, $this->project, ['summary' => 'Seconda']);
});

/** Numeri delle anomalie trovate da un filtro. */
function found(object $test, array $filter): array
{
    $page = $test->get('/tickets?'.http_build_query(['temporary' => 'y', 'status' => [0]] + $filter))->assertOk();

    return collect($page->viewData('list')->tickets)->pluck('id')->sort()->values()->all();
}

it('esegue ogni azione su più anomalie', function (string $action, array $fields, Closure $check) {
    $fields = array_map(fn ($value) => $value instanceof Closure ? $value->call($this) : $value, $fields);
    $ids = ['bug_arr' => [$this->a->id, $this->b->id]];
    if ($action === 'RESOLVE') {
        // Nel workflow del preset si risolve solo da «Da Rilasciare».
        Ticket::query()->update(['status_id' => Status::query()->where('key', 'ready_to_release')->value('id')]);
    }

    $this->actingAs($this->admin)->post('/tickets/bulk', ['action' => $action] + $ids)->assertOk()->assertSee('Prima')->assertSee('Seconda');
    $this->post('/tickets/bulk/apply', ['action' => $action] + $fields + $ids)->assertRedirect('/tickets');
    foreach ([$this->a, $this->b] as $ticket) {
        expect($check->call($this, Ticket::query()->find($ticket->id)))->toBeTrue();
    }
})->with([
    'copia' => ['COPY', ['project_id' => fn () => $this->target->id], fn ($t) => Ticket::query()->where('project_id', $this->target->id)->where('summary', $t->summary)->exists()],
    'sposta' => ['MOVE', ['project_id' => fn () => $this->target->id, 'bugnote_text' => 'Spostata'], fn ($t) => $t->project_id === $this->target->id && $t->notes()->value('body') === 'Spostata'],
    'assegna' => ['ASSIGN', ['handler_id' => fn () => $this->admin->id], fn ($t) => $t->handler_id === $this->admin->id],
    'risolvi' => ['RESOLVE', ['resolution' => 20, 'fixed_in_version_id' => fn () => $this->version->id], fn ($t) => $t->status->type->value === 'resolved' && $t->fixed_in_version_id === $this->version->id],
    'chiudi' => ['CLOSE', ['bugnote_text' => 'Fatto', 'private' => 1], fn ($t) => $t->status->type->value === 'closed' && $t->notes()->first()->is_private],
    'stato' => ['UP_STATUS', ['status' => fn () => Status::query()->where('key', 'feedback')->value('id')], fn ($t) => $t->status->key === 'feedback'],
    'nota' => ['EXT_ADD_NOTE', ['bugnote_text' => 'Nota comune'], fn ($t) => $t->notes()->value('body') === 'Nota comune'],
    'etichette' => ['EXT_ATTACH_TAGS', ['tag_string' => 'urgente, web'], fn ($t) => $t->tags()->count() === 2],
    'primo piano' => ['SET_STICKY', [], fn ($t) => $t->is_sticky],
    'priorità' => ['UP_PRIOR', ['priority' => 50], fn ($t) => $t->priority === 50],
    'gravità' => ['EXT_UPDATE_SEVERITY', ['severity' => 70], fn ($t) => $t->severity === 70],
    'categoria' => ['UP_CATEGORY', ['category_id' => 'Interfaccia'], fn ($t) => $t->category_id === $this->category->id],
    'visibilità' => ['VIEW_STATUS', ['view_state' => 50], fn ($t) => $t->is_private],
    'scadenza' => ['UP_DUE_DATE', ['due_date' => '2030-05-01 10:00'], fn ($t) => $t->due_date !== null],
    'versione' => ['UP_PRODUCT_VERSION', ['version_id' => '1.0'], fn ($t) => $t->version_id === $this->version->id],
    'risolta in' => ['UP_FIXED_IN_VERSION', ['fixed_in_version_id' => '1.0'], fn ($t) => $t->fixed_in_version_id === $this->version->id],
    'assegnata a versione' => ['UP_TARGET_VERSION', ['target_version_id' => '1.0'], fn ($t) => $t->target_version_id === $this->version->id],
    'elimina' => ['DELETE', [], fn ($t) => $t === null],
]);

it('spiega quali anomalie non sono state modificate', function (string $action, array $fields) {
    $this->actingAs($this->admin)->post('/tickets/bulk/apply', ['action' => $action, 'bug_arr' => [$this->a->id]] + $fields)
        ->assertOk()->assertViewIs('tickets.bulk-results')->assertSee('Prima');
})->with([['UP_CATEGORY', ['category_id' => 'Inventata']], ['UP_PRODUCT_VERSION', ['version_id' => '9.9']], ['UP_DUE_DATE', ['due_date' => 'domani']]]);

it('un\'azione inventata o senza permesso non fa niente', function () {
    $this->actingAs($this->admin)->post('/tickets/bulk', ['action' => 'INVENTATA', 'bug_arr' => [$this->a->id]])->assertRedirect('/tickets');
    $this->post('/tickets/bulk', ['action' => 'CLOSE'])->assertRedirect('/tickets');
    $viewer = User::factory()->role('viewer')->create(['all_projects' => true]);
    foreach (array_keys(BulkActions::ACTIONS) as $action) {
        $this->actingAs($viewer)->post('/tickets/bulk/apply', ['action' => $action, 'bug_arr' => [$this->a->id]])->assertForbidden();
    }
    expect(Ticket::query()->count())->toBe(2);
});

it('svuota categoria, versione e scadenza', function () {
    $this->a->forceFill(['category_id' => $this->category->id, 'version_id' => $this->version->id, 'due_date' => now()])->save();
    foreach ([['UP_CATEGORY', 'category_id'], ['UP_PRODUCT_VERSION', 'version_id'], ['UP_DUE_DATE', 'due_date']] as [$action, $field]) {
        $this->actingAs($this->admin)->post('/tickets/bulk/apply', ['action' => $action, $field => '', 'bug_arr' => [$this->a->id]])->assertRedirect('/tickets');
        expect($this->a->fresh()->getAttribute($field))->toBeNull();
    }
});

it('trova le anomalie con ogni campo del filtro', function (array $filter, array $expected) {
    $service = app(TicketService::class);
    $service->update($this->admin, $this->a, ['category_id' => $this->category->id, 'priority' => 50, 'version_id' => $this->version->id, 'due_date' => now()->subDay(), 'is_private' => true]);
    $service->attachTags($this->admin, $this->a, 'web');
    $service->assign($this->admin, $this->a->refresh(), $this->admin->id);
    $service->addNote($this->admin, $this->a->refresh(), 'parola segreta');
    $filter = array_map(fn ($value) => $value === ['io'] ? [$this->admin->id] : ($value === 'B' ? $this->b->id : $value), $filter);
    $this->actingAs($this->admin);

    expect(found($this, $filter))->toBe(array_map(fn (string $name) => $this->{$name}->id, $expected));
})->with([
    'categoria' => [['category_id' => ['Interfaccia']], ['a']], 'senza categoria' => [['category_id' => ['-2']], ['b']],
    'priorità' => [['priority' => [50]], ['a']], 'versione' => [['version' => ['1.0']], ['a']], 'senza versione' => [['version' => ['-2']], ['b']],
    'assegnata a me' => [['handler_id' => [-1]], ['a']], 'non assegnata' => [['handler_id' => [-2]], ['b']], 'segnalata da' => [['reporter_id' => ['io']], ['a', 'b']],
    'note di' => [['note_user_id' => ['io']], ['a']], 'private' => [['view_state' => 50], ['a']], 'pubbliche' => [['view_state' => 10], ['b']],
    'etichetta' => [['tag_string' => 'web'], ['a']], 'senza etichetta' => [['tag_string' => '-web'], ['b']], 'in ritardo' => [['overdue' => 1], ['a']],
    'testo nella nota' => [['search' => 'segreta'], ['a']], 'senza relazioni' => [['relationship_type' => -2], ['a', 'b']],
    'relazione che non c\'è' => [['relationship_type' => 1, 'relationship_bug' => 'B'], []], 'progetto vuoto' => [['project_id' => [99999]], []],
    'una condizione qualsiasi' => [['match_type' => 1, 'priority' => [50], 'view_state' => 10], ['a', 'b']],
]);

it('filtra per tipo di relazione nei due versi', function () {
    $this->actingAs($this->admin);
    foreach ([0 => 4, 2 => 3, 1 => 1] as $type => $reverse) {
        $this->post("/tickets/{$this->a->id}/relations", ['rel_type' => $type, 'dest_bug_id' => (string) $this->b->id])->assertSessionHasNoErrors();
        expect(found($this, ['relationship_type' => $type, 'relationship_bug' => $this->b->id]))->toBe([$this->a->id], "tipo $type")
            ->and(found($this, ['relationship_type' => $reverse, 'relationship_bug' => $this->a->id]))->toBe([$this->b->id], "tipo $reverse")
            ->and(found($this, ['relationship_type' => -2]))->toBe([]);
        TicketRelation::query()->delete();
    }
});

it('filtra per date di inserimento e di modifica', function () {
    $this->a->forceFill(['created_at' => '2026-01-10 12:00:00', 'updated_at' => '2026-02-10 12:00:00'])->saveQuietly();
    $this->actingAs($this->admin);
    expect(found($this, ['filter_by_date' => 1, 'start_date' => '2026-01-10', 'end_date' => '2026-01-10']))->toBe([$this->a->id])
        ->and(found($this, ['filter_by_last_updated_date' => 1, 'last_updated_start_date' => '2026-02-01', 'last_updated_end_date' => '2026-02-28']))->toBe([$this->a->id]);
});

it('ordina per ogni colonna nei due versi', function () {
    $this->actingAs($this->admin);
    foreach (array_keys(IssueFilter::SORTS) as $column) {
        foreach (['ASC', 'DESC'] as $dir) {
            expect(found($this, ['sort' => [$column], 'dir' => [$dir]]))->toHaveCount(2);
        }
    }
    // Clic sull'intestazione: ordina, il secondo clic inverte; una colonna inventata non cambia niente.
    $this->get('/tickets?sort_add=summary')->assertRedirect('/tickets');
    $this->get('/tickets?sort_add=summary')->assertRedirect('/tickets');
    expect(IssueFilter::current($this->admin->fresh())['sort'][0])->toBe('summary')->and(IssueFilter::current($this->admin->fresh())['dir'][0])->toBe('DESC');
    $this->get('/tickets?sort_add=inventata')->assertRedirect('/tickets');
    $this->get('/tickets?temporary=1&sort_add=id')->assertRedirectContains('filter=');
});

it('salva, riusa, condivide ed elimina i filtri', function () {
    $this->actingAs($this->admin)->post('/tickets/filter', ['type' => 1, 'search' => 'Prima', 'sticky' => 'on'])->assertRedirect('/tickets');
    $this->get('/tickets')->assertSee('Prima')->assertDontSee('Seconda');
    $this->get('/tickets/filters/save')->assertOk();
    $this->post('/tickets/filters', ['query_name' => 'Le mie', 'is_public' => 1, 'all_projects' => 1])->assertSessionHasNoErrors();
    $filter = SavedFilter::query()->sole();
    $this->post('/tickets/filters', ['query_name' => 'Le mie'])->assertSessionHasErrors('query_name');
    $this->post('/tickets/filters', ['query_name' => ''])->assertSessionHasErrors('query_name');

    $this->get('/tickets/filter?type=0')->assertRedirect('/tickets');
    $this->get('/tickets')->assertSee('Seconda');
    $this->get("/tickets/filter?type=3&source_query_id={$filter->id}")->assertRedirect("/tickets?source_query_id={$filter->id}");
    $this->get('/tickets')->assertDontSee('Seconda');
    $this->get('/tickets/filter?type=2&search=Seconda')->assertRedirect('/tickets');
    $this->get('/tickets')->assertSee('Seconda');
    $this->get('/tickets/filter?type=3&source_query_id=999')->assertRedirect('/tickets');

    $permalink = $this->get('/tickets/filters/permalink')->assertOk()->viewData('url');
    $this->get($permalink)->assertOk()->assertSee('Seconda');
    $this->get('/tickets?filter=non-valido')->assertOk();

    $other = User::factory()->role('developer')->create(['all_projects' => true]);
    $this->actingAs($other)->delete("/tickets/filters/{$filter->id}")->assertForbidden();
    $this->actingAs($this->admin)->delete("/tickets/filters/{$filter->id}")->assertRedirect('/tickets/filters');
    expect(SavedFilter::query()->count())->toBe(0);
});

it('mostra ed esporta tutte le colonne', function () {
    $all = array_values(array_diff(array_keys(Columns::all()), ['selection', 'edit']));
    $this->a->forceFill(['category_id' => $this->category->id, 'version_id' => $this->version->id, 'target_version_id' => $this->version->id, 'fixed_in_version_id' => $this->version->id, 'due_date' => now()])->save();
    $this->admin->forceFill(['preferences' => ['columns' => ['view' => $all, 'print' => $all, 'csv' => $all, 'excel' => $all]]])->save();

    $this->actingAs($this->admin->fresh())->get('/tickets')->assertOk()->assertSee('Interfaccia');
    $this->get('/tickets/print')->assertOk()->assertSee('Interfaccia');
    foreach (['csv', 'excel', 'word'] as $format) {
        $response = $this->get("/tickets/export/$format")->assertOk();
        $body = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : (string) $response->getContent();
        expect($body)->toContain('Prima')->toContain('Seconda');
    }
});

it('in inglese ogni azione su più anomalie è tradotta', function () {
    $this->admin->forceFill(['preferences' => ['account' => ['language' => 'en']]])->save();
    $left = [];
    foreach (array_keys(BulkActions::ACTIONS) as $action) {
        $page = $this->actingAs($this->admin->fresh())->post('/tickets/bulk', ['action' => $action, 'bug_arr' => [$this->a->id]])->assertOk();
        $left = [...$left, ...italianTexts((string) $page->getContent())];
    }
    expect(array_values(array_diff($left, ['Prima'])))->toBe([]);
});
