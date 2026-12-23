<?php

use App\Livewire\Admin\StatusManager;
use App\Models\Project;
use App\Models\Status;
use App\Models\User;
use App\Support\Roles;
use App\Support\Statuses\StatusSetRepository;
use App\Support\Statuses\StatusSetRules;
use App\Support\Statuses\Workflow;
use App\Support\Tickets\TicketService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => installTracker());

it('la prova sui dati salvati coincide con Workflow::targetsFor per ogni stato e ruolo', function () {
    // Anche con uno stato disattivato di mezzo.
    Status::query()->where('key', 'assigned')->update(['is_active' => false]);
    $rows = app(StatusSetRepository::class)->load();
    $user = User::factory()->create();

    foreach (Status::query()->get() as $from) {
        foreach (Roles::keys() as $role) {
            $expected = app(Workflow::class)->targetsFor($user, $from, $role)->map(fn (Status $s): string => 'id:'.$s->id)->all();
            $allowed = array_keys(array_filter(Workflow::preview($rows, 'id:'.$from->id, $role), fn (array $r): bool => $r['transition'] && $r['role']));

            expect($allowed)->toBe($expected, "$from->key / $role");
        }
    }
});

it('la prova coincide con quello che TicketService permette davvero', function (bool $reporterReopen) {
    config(['tracker.fields.allow_reporter_reopen' => $reporterReopen]);
    // Workflow aperto a tutti: restano solo i limiti di riapertura e sola lettura.
    $rows = array_values(array_filter(app(StatusSetRepository::class)->load(), fn (array $r): bool => in_array($r['key'], ['new', 'feedback', 'released', 'suspended', 'closed'], true)));
    $uids = array_column($rows, 'uid');
    foreach ($rows as $i => $row) {
        $rows[$i]['next'] = array_values(array_diff($uids, [$row['uid']]));
        $rows[$i]['roles'] = Roles::keys();
    }
    app(StatusSetRepository::class)->save($rows, null);
    $project = Project::query()->create(['name' => 'Portale']);

    foreach (['updater', 'developer', 'manager'] as $role) {
        $user = User::factory()->role($role)->create(['all_projects' => true]);
        foreach ($rows as $from) {
            foreach (Workflow::preview($rows, $from['uid'], $role) as $uid => $result) {
                // Il segnalatore può riaprire le sue: la prova dice che cosa può il ruolo, al meglio.
                $ticket = openTicket($user, $project);
                $ticket->forceFill(['status_id' => $from['id']])->save();
                try {
                    app(TicketService::class)->changeStatus($user, $ticket->refresh(), Status::query()->findOrFail((int) substr($uid, 3)));
                    $real = true;
                } catch (ValidationException|AuthorizationException) {
                    $real = false;
                }
                expect($result['allowed'])->toBe($real, "$role: {$from['key']} → $uid");
            }
        }
    }
})->with([true, false]);

it('spiega nella prova perché un\'anomalia risolta non si può spostare in un altro stato risolto', function () {
    $component = Livewire::actingAs(User::query()->sole())->test(StatusManager::class);
    $rows = $component->get('rows');
    $from = rowIndex($rows, 'released');
    $component->set("rows.$from.next", [$rows[rowIndex($rows, 'suspended')]['uid']])
        ->set('selected', $rows[$from]['uid'])->call('showTab', 'prova')->set('simRole', 'developer')
        ->assertSee('prima va riaperta')
        ->set('simRole', 'manager')->assertDontSee('prima va riaperta');
});

it('dice che cosa manca a uno stato non disponibile', function () {
    $rows = presetRows();
    $preview = Workflow::preview($rows, 'preset:new', 'developer');

    expect($preview['preset:closed'])->toBe(['allowed' => false, 'transition' => true, 'role' => false, 'limit' => null])
        ->and($preview['preset:completed'])->toBe(['allowed' => false, 'transition' => false, 'role' => true, 'limit' => null])
        ->and($preview)->not->toHaveKey('preset:new')
        ->and(Workflow::preview($rows, 'inesistente', 'developer'))->toBe([]);
});

it('collega ogni avviso allo stato interessato', function () {
    $rows = presetRows();
    $rows[rowIndex($rows, 'documentation')]['roles'] = [];
    $issues = StatusSetRules::issues($rows);

    expect($issues)->toHaveCount(1)
        ->and($issues[0]['uid'])->toBe('preset:documentation')
        ->and($issues[0]['code'])->toBe('no_role')
        ->and(StatusSetRules::warnings($rows))->toBe([$issues[0]['message']]);
});

it('uno stato nuovo con il nome svuotato resta senza nome e non diventa «s»', function () {
    $component = Livewire::actingAs(User::query()->sole())->test(StatusManager::class)->call('addStatus');
    $i = array_key_last($component->get('rows'));

    $component->set("rows.$i.labels.it", 'Sospeso')->assertSet("rows.$i.key", 'sospeso')
        ->set("rows.$i.labels.it", '')->assertSet("rows.$i.key", '')->assertSee('(senza nome)')
        ->call('save')->assertHasErrors("rows.$i.labels.it")->assertSee('Indica il nome.');
});
