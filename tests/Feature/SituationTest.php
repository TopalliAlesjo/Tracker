<?php

use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\User;
use App\Support\Tickets\Situation;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->admin = installTracker();
    $this->travelTo(Carbon::parse('2026-11-11 12:00:00'));
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->manager = User::factory()->role('manager')->create(['all_projects' => true]);
    $this->make = function (string $summary, string $status, int $priority, int $days, array $extra = []): Ticket {
        $ticket = Ticket::query()->create([
            'project_id' => $this->project->id, 'reporter_id' => $this->admin->id, 'handler_id' => $this->manager->id,
            'status_id' => Status::query()->where('key', $status)->sole()->id, 'priority' => $priority, 'severity' => 50,
            'summary' => $summary, 'description' => 'x', 'created_at' => now()->subDays(60), 'updated_at' => now(), ...$extra,
        ]);
        TicketHistory::query()->create(['ticket_id' => $ticket->id, 'user_id' => $this->admin->id, 'field' => 'status', 'old_value' => 'altro', 'new_value' => $status, 'created_at' => now()->subDays($days)]);

        return $ticket;
    };
    $this->rows = fn (): array => ($s = new Situation($this->manager, [$this->project->id]))->withTickets($s->rows())
        ->map(fn (array $r): string => $r['level'].':'.$r['ticket']->summary)->all();
});

it('mette in prima fila l\'urgente fermo in «da rilasciare» e poi scende per gravità', function () {
    ($this->make)('normale nei tempi', 'assigned', 30, 1);
    ($this->make)('normale ferma', 'assigned', 30, 10);
    ($this->make)('alta ferma', 'assigned', 40, 5);
    ($this->make)('urgente appena arrivata', 'new', 50, 0);
    ($this->make)('immediata in sviluppo', 'work_in_progress', 60, 20);
    ($this->make)('normale scaduta', 'assigned', 30, 1, ['due_date' => now()->subDays(3)]);
    ($this->make)('urgente da rilasciare', 'ready_to_release', 50, 3);
    ($this->make)('risolta', 'released', 60, 30);

    expect(($this->rows)())->toBe([
        'now:urgente da rilasciare', 'now:immediata in sviluppo',
        'soon:urgente appena arrivata', 'soon:alta ferma', 'soon:normale scaduta',
        'watch:normale ferma', 'ok:normale nei tempi',
    ]);
});

it('conta, filtra e raggruppa per stato, persona e progetto', function () {
    ($this->make)('A', 'ready_to_release', 50, 3);
    ($this->make)('B', 'assigned', 30, 1, ['handler_id' => null]);
    ($this->make)('C', 'assigned', 30, 9);
    $situation = new Situation($this->manager, [$this->project->id]);

    expect($situation->counts())->toBe(['subito' => 1, 'attenzione' => 0, 'rilascio' => 1, 'scaduti' => 0, 'liberi' => 1, 'tutti' => 3])
        ->and($situation->withTickets($situation->filtered(null, person: 0))->pluck('ticket.summary')->all())->toBe(['B'])
        ->and($situation->byStatus()->map(fn ($r) => [$r['status']->key, $r['total'], $r['late']])->all())->toBe([['assigned', 2, 1], ['ready_to_release', 1, 1]])
        ->and($situation->byPerson()->map(fn ($r) => [$r['user']?->id, $r['total'], $r['hot']])->all())->toBe([[$this->manager->id, 2, 1], [null, 1, 0]]);
});

it('nell\'andamento conta una volta sola chi è risolto e poi chiuso', function () {
    $ticket = ($this->make)('A', 'closed', 30, 8);
    TicketHistory::query()->create(['ticket_id' => $ticket->id, 'user_id' => $this->admin->id, 'field' => 'status', 'old_value' => 'released', 'new_value' => 'closed', 'created_at' => now()]);
    $trend = (new Situation($this->manager, [$this->project->id]))->trend();

    expect($trend)->toHaveCount(8)->and(array_sum(array_column($trend, 'resolved')))->toBe(1)->and($trend[6]['resolved'])->toBe(1);
});

it('è riservata a chi coordina e mostra solo i suoi progetti', function () {
    ($this->make)('Visibile <b>x</b>', 'ready_to_release', 50, 3);
    $other = Project::query()->create(['name' => 'Segreto']);
    ($this->make)('Nascosta', 'ready_to_release', 50, 3, ['project_id' => $other->id]);

    $this->actingAs(User::factory()->role('developer')->create())->get('/situation')->assertForbidden();
    $this->get('/')->assertDontSee('Situazione ticket');

    // Sviluppatore, ma manager in un solo progetto.
    $lead = User::factory()->create(['role' => 'developer', 'all_projects' => false]);
    $lead->projects()->attach($this->project, ['role' => 'manager']);
    $lead->projects()->attach($other);
    $this->actingAs($lead)->get('/situation')->assertOk()->assertSee('1 ticket da sbloccare subito')
        ->assertSee('Visibile <b>x</b>')->assertDontSee('Visibile <b>x</b>', false)->assertDontSee('Nascosta');
});

it('regge pagine vuote, filtri senza risultati e parametri inventati', function () {
    $this->actingAs($this->manager)->get('/situation')->assertOk()->assertSee('Nessun ticket aperto');
    ($this->make)('Tranquilla', 'assigned', 30, 1);
    $this->get('/situation')->assertOk()->assertSee('Tutto sotto controllo')->assertDontSee('Tranquilla');
    $this->get('/situation?vista=tutti')->assertOk()->assertSee('Tranquilla');
    foreach (['vista=scaduti', 'stato=999', 'persona=999', 'progetto=999', 'vista[]=x&stato[]=1', 'persona=0'] as $query) {
        $this->get('/situation?'.$query)->assertOk();
    }
});

it('mostra le prime righe e poi tutte su richiesta', function () {
    config(['tracker.dashboard.rows' => 2]);
    foreach (['Uno', 'Due', 'Tre'] as $name) {
        ($this->make)("Ticket $name", 'assigned', 30, 20);
    }
    $this->actingAs($this->manager)->get('/situation')->assertSee('Ticket Due')->assertDontSee('Ticket Tre')->assertSee('2 di 3');
    $this->get('/situation?tutti=1')->assertSee('Ticket Tre')->assertDontSee('2 di 3');
});
