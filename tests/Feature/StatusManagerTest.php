<?php

use App\Livewire\Admin\StatusManager;
use App\Models\Project;
use App\Models\Status;
use App\Models\User;
use App\Support\Statuses\StatusSetRepository;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = installTracker();
});

it('è riservato a chi può gestire gli stati', function () {
    auth()->logout();
    $this->get('/admin/statuses')->assertRedirect('/login');

    foreach (['viewer', 'reporter', 'developer', 'manager'] as $role) {
        $this->actingAs(User::factory()->role($role)->create())->get('/admin/statuses')->assertForbidden();
    }

    $this->actingAs($this->admin)->get('/admin/statuses')->assertOk()->assertSee('Sviluppo in corso');
});

it('salva nome e colore modificati', function () {
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class);
    $i = rowIndex($component->get('rows'), 'feedback');

    $component->set("rows.$i.labels.it", 'Attesa risposta')
        ->set("rows.$i.color", '#ABC')
        ->assertSet('dirty', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('dirty', false)
        ->assertSee('Stati salvati alle');

    $status = Status::query()->where('key', 'feedback')->sole();
    expect($status->label())->toBe('Attesa risposta')
        ->and($status->color)->toBe('#aabbcc')
        ->and(app(StatusSetRepository::class)->revision())->toBe(2);
});

it('aggiunge uno stato con chiave generata dal nome, transizioni e ruoli', function () {
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class)->call('addStatus');
    $rows = $component->get('rows');
    $new = count($rows) - 1;
    $completed = rowIndex($rows, 'completed');

    $component->set("rows.$new.labels.it", 'Ok dal cliente')
        ->assertSet("rows.$new.key", 'ok_dal_cliente')
        ->set("rows.$new.color", '#336699')
        ->set("rows.$new.next", [$rows[rowIndex($rows, 'closed')]['uid']])
        ->set("rows.$completed.next", [...$rows[$completed]['next'], $rows[$new]['uid']])
        ->call('save')
        ->assertHasNoErrors();

    $status = Status::query()->where('key', 'ok_dal_cliente')->sole();
    expect($status->position)->toBe(16)
        ->and($status->nextStatuses->pluck('key')->all())->toBe(['closed'])
        ->and($status->roles->pluck('role')->sort()->values()->all())->toBe(['administrator', 'developer', 'manager'])
        ->and(Status::query()->where('key', 'completed')->sole()->nextStatuses->pluck('key'))->toContain('ok_dal_cliente');
});

it('elimina uno stato insieme alle sue transizioni', function () {
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class);
    $suspendedId = Status::query()->where('key', 'suspended')->value('id');

    $component->call('removeStatus', rowIndex($component->get('rows'), 'suspended'))
        ->call('save')
        ->assertHasNoErrors();

    expect(Status::query()->where('key', 'suspended')->exists())->toBeFalse()
        ->and(DB::table('status_transitions')->where('to_status_id', $suspendedId)->orWhere('from_status_id', $suspendedId)->count())->toBe(0)
        ->and(DB::table('status_roles')->where('status_id', $suspendedId)->count())->toBe(0);
});

it('cambia l\'ordine degli stati', function () {
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class);

    $component->call('moveStatus', 0, 1)->call('save')->assertHasNoErrors();

    expect(Status::query()->ordered()->limit(2)->pluck('key')->all())->toBe(['to_be_evaluated', 'documentation']);
});

it('non salva nulla se l\'insieme non è valido', function () {
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class);
    $closed = rowIndex($component->get('rows'), 'closed');
    $first = $component->get('rows')[0]['key'];

    $component->set('rows.0.color', '#000000')
        ->set("rows.$closed.is_active", false)
        ->call('save')
        ->assertHasErrors('rows')
        ->assertSet('dirty', true)
        ->assertSee('Non salvato: correggi gli errori');

    expect(Status::query()->where('key', $first)->value('color'))->not->toBe('#000000')
        ->and(Status::query()->where('key', 'closed')->value('is_active'))->toBeTrue();
});

it('rifiuta il salvataggio se un altro amministratore ha salvato nel frattempo', function () {
    $first = Livewire::actingAs($this->admin)->test(StatusManager::class);
    $second = Livewire::actingAs($this->admin)->test(StatusManager::class);

    $first->set('rows.0.color', '#111111')->call('save')->assertHasNoErrors();
    $second->set('rows.0.color', '#222222')->call('save')->assertHasErrors('rows');

    expect(Status::query()->ordered()->first()->color)->toBe('#111111');
});

it('non cambia la chiave di uno stato esistente', function () {
    Livewire::actingAs($this->admin)->test(StatusManager::class)
        ->set('rows.0.key', 'altra_chiave')
        ->call('save')
        ->assertHasNoErrors();

    expect(Status::query()->ordered()->first()->key)->toBe('documentation');
});

it('annulla le modifiche non salvate', function () {
    Livewire::actingAs($this->admin)->test(StatusManager::class)
        ->set('rows.0.color', '#111111')
        ->call('discard')
        ->assertSet('rows.0.color', '#ffe118')
        ->assertSet('dirty', false);
});

it('verifica di nuovo il permesso al salvataggio', function () {
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class);

    $this->admin->forceFill(['role' => 'manager'])->save();

    $component->set('rows.0.color', '#111111')->call('save')->assertForbidden();
});

it('non elimina uno stato usato da anomalie e lo spiega', function () {
    openTicket($this->admin, Project::query()->create(['name' => 'Portale', 'code' => 'POR']));
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class);
    $new = rowIndex($component->get('rows'), 'new');

    $component->call('openStatus', $component->get('rows')[$new]['uid'])
        ->assertSee('1 anomalia')
        ->call('removeStatus', $new)
        ->assertCount('rows', 15)
        ->assertHasErrors("rows.$new.id")
        ->assertSee('è usato da 1 anomalia')
        ->assertSet('dirty', false);
});

it('se uno stato eliminato nell\'editor viene usato prima del salvataggio, non va in errore', function () {
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class);
    $component->call('removeStatus', rowIndex($component->get('rows'), 'suspended'))->assertCount('rows', 14);

    $ticket = openTicket($this->admin, Project::query()->create(['name' => 'Portale', 'code' => 'POR']));
    $ticket->forceFill(['status_id' => Status::query()->where('key', 'suspended')->value('id')])->save();

    $component->call('save')->assertHasErrors('rows')->assertSee('Lo stato «Sospesa» non si può eliminare');

    expect(Status::query()->count())->toBe(15);
});

it('apre lo stato con l\'errore e toglie l\'errore appena corretto', function () {
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class)->call('showTab', 'tabella');
    $i = rowIndex($component->get('rows'), 'feedback');
    $uid = $component->get('rows')[$i]['uid'];

    $component->set("rows.$i.labels.it", '')
        ->assertHasNoErrors()
        ->call('save')
        ->assertHasErrors("rows.$i.labels.it")
        ->assertSet('tab', 'stati')
        ->assertSet('selected', $uid)
        ->assertSee('Indica il nome.')
        ->set("rows.$i.labels.it", 'Attesa')
        ->assertHasNoErrors()
        ->assertDontSee('Indica il nome.');
});

it('conserva lo stato aperto e la vista nell\'indirizzo, scartando valori inventati', function () {
    Livewire::actingAs($this->admin)->withQueryParams(['vista' => 'prova', 'stato' => 'feedback'])->test(StatusManager::class)
        ->assertSet('tab', 'prova')
        ->assertSet('selected', 'id:'.Status::query()->where('key', 'feedback')->value('id'))
        ->assertSee('Posso passarla a');

    Livewire::actingAs($this->admin)->withQueryParams(['vista' => '../x', 'stato' => 'boh'])->test(StatusManager::class)
        ->assertSet('tab', 'stati')
        ->assertSet('selected', '');
});

it('mostra ogni vista', function (string $tab, string $text) {
    Livewire::actingAs($this->admin)->test(StatusManager::class)->call('showTab', $tab)->assertSee($text)->assertSee('Sviluppo in corso');
})->with([['stati', 'Che cosa significa'], ['mappa', 'Il percorso di un\'anomalia'], ['prova', 'Non posso passarla a'], ['tabella', 'Passaggi tra stati']]);

it('dice che cosa è cambiato e non segnala nulla se la modifica viene annullata a mano', function () {
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class);
    $i = rowIndex($component->get('rows'), 'feedback');
    $next = $component->get('rows')[$i]['next'];

    $component->set("rows.$i.next", [])->assertSet('dirty', true)->assertViewHas('changes', ['«feedback»'])
        ->set("rows.$i.next", array_reverse($next))->assertSet('dirty', false)
        ->call('moveStatus', 0, 1)->assertViewHas('changes', ['ordine degli stati'])
        ->call('moveStatus', 0, 1)->assertSet('dirty', false);
});

it('le scorciatoie Tutti e Nessuno valgono per destinazioni, provenienze e ruoli', function () {
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class);
    $rows = $component->get('rows');
    $i = rowIndex($rows, 'feedback');
    $uid = $rows[$i]['uid'];
    $reachedFrom = fn (): int => count(array_filter($component->get('rows'), fn (array $row): bool => in_array($uid, $row['next'], true)));

    $component->set('rows.0.is_active', false)
        ->call('fillGroup', $i, 'next', true)->call('fillGroup', $i, 'previous', true)->call('fillGroup', $i, 'roles', false);

    // Lo stato disattivato resta fuori; nessuno punta a se stesso.
    expect($component->get('rows')[$i]['next'])->toHaveCount(13)->not->toContain($uid)
        ->and($reachedFrom())->toBe(13)
        ->and($component->get('rows')[$i]['roles'])->toBe([]);

    $component->call('fillGroup', $i, 'previous', false)->call('fillGroup', $i, 'next', false);
    expect($reachedFrom())->toBe(0)->and($component->get('rows')[$i]['next'])->toBe([]);
});

it('una posizione inesistente non toglie lo stato iniziale', function () {
    $component = Livewire::actingAs($this->admin)->test(StatusManager::class)->call('setInitial', 99);

    expect(array_filter(array_column($component->get('rows'), 'is_initial')))->toHaveCount(1);
});

it('segnala il salvataggio concorrente e carica la versione aggiornata', function () {
    $first = Livewire::actingAs($this->admin)->test(StatusManager::class);
    $second = Livewire::actingAs($this->admin)->test(StatusManager::class);

    $first->set('rows.0.color', '#111111')->call('save');
    $second->set('rows.0.color', '#222222')->call('save')
        ->assertSet('conflict', true)->assertSee('Un altro amministratore ha salvato')
        ->call('discard')
        ->assertSet('conflict', false)->assertSet('rows.0.color', '#111111')
        ->set('rows.0.color', '#333333')->call('save')->assertHasNoErrors();
});
