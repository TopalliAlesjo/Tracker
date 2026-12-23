<?php

use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketHistory;
use App\Models\User;
use App\Support\Tickets\Recap;
use Illuminate\Support\Carbon;

/*
 * Equivalente del vecchio tracker/docker/check-recap.php: stessi scenari e stessi risultati attesi.
 */

beforeEach(function () {
    $this->admin = installTracker();
    $this->now = Carbon::parse('2026-11-10 12:00:00');
    $this->travelTo($this->now);
    $this->project = Project::query()->create(['name' => 'Recap', 'is_private' => true]);
    $this->status = fn (int $legacy) => Status::query()->where('legacy_id', $legacy)->sole();

    // Anomalia nello stato $status da $age giorni (creata 100 giorni fa), come recap_fixture_issue().
    $this->issue = function (int $priority, int $age, int $status = 71, bool $private = false, ?User $reporter = null): Ticket {
        $ticket = Ticket::query()->create([
            'project_id' => $this->project->id, 'reporter_id' => ($reporter ?? $this->admin)->id,
            'status_id' => ($this->status)($status)->id, 'priority' => $priority, 'severity' => 50,
            'summary' => '<script>alert("recap")</script> '.str_repeat('Ticket lungo ', 7),
            'description' => 'x', 'is_private' => $private,
            'created_at' => $this->now->copy()->subDays(100), 'updated_at' => $this->now,
        ]);
        ($this->transition)($ticket, 70, $status, $age);

        return $ticket;
    };
    $this->transition = function (Ticket $ticket, int $old, int $new, int $age): void {
        TicketHistory::query()->create([
            'ticket_id' => $ticket->id, 'user_id' => $this->admin->id, 'field' => 'status',
            'old_value' => ($this->status)($old)->label(), 'new_value' => ($this->status)($new)->label(),
            'created_at' => $this->now->copy()->subDays($age),
        ]);
    };
});

function recapIds(array $report): array
{
    return array_map(fn (array $row) => $row['ticket']->id, $report['rows']);
}

it('ordina per attesa e calcola rientri, stime e totali come la versione personale', function () {
    $immediate = ($this->issue)(60, 1);
    $urgentOld = ($this->issue)(50, 20, 60);
    $urgentNew = ($this->issue)(50, 2, 75);
    $high = ($this->issue)(40, 30);
    $normal = ($this->issue)(30, 20);
    ($this->transition)($normal, 71, 71, 1);
    $return = ($this->issue)(30, 30);
    ($this->transition)($return, 71, 60, 10);
    ($this->transition)($return, 60, 71, 2);
    $private = ($this->issue)(30, 20, 71, true);
    $fallback = ($this->issue)(20, 45);
    TicketHistory::query()->where('ticket_id', $fallback->id)->delete();
    foreach ([80, 81, 90] as $closed) {
        ($this->issue)(60, 90, $closed);
    }

    $report = Recap::report($this->admin, [$this->project->id], 0, 0, 0, 1, $this->now);
    $rows = collect($report['rows'])->keyBy(fn ($r) => $r['ticket']->id);

    // oldest waits first; stable ties by issue ID
    expect(recapIds($report))->toBe([$fallback->id, $high->id, $urgentOld->id, $normal->id, $private->id, $urgentNew->id, $return->id, $immediate->id])
        // only completed / testing / release queues
        ->and($report['total'])->toBe(8)
        // updates and no-op do not reset age
        ->and($rows[$normal->id]['age'])->toBe(20)
        // re-entry starts a new wait
        ->and($rows[$return->id]['age'])->toBe(2)
        // missing history explicitly estimated
        ->and($rows[$fallback->id]['estimated'])->toBeTrue()->and($rows[$fallback->id]['age'])->toBe(100)
        // urgent and stale totals
        ->and([$report['urgent'], $report['stale'], $report['oldest']])->toBe([3, 5, 100]);

    $total = fn (int $status, int $days, int $priority) => Recap::report($this->admin, [$this->project->id], $status, $days, $priority, 1, $this->now)['total'];
    $s = fn (int $legacy) => ($this->status)($legacy)->id;
    expect($total($s(75), 0, 0))->toBe(1)          // status filter
        ->and($total(0, 20, 0))->toBe(5)           // minimum age inclusive
        ->and($total(0, 0, 40))->toBe(4)           // minimum priority inclusive
        ->and($total($s(60), 20, 50))->toBe(1)     // combined filters
        ->and(Recap::report($this->admin, [], 0, 0, 0, 1, $this->now)['total'])->toBe(0) // empty scope
        ->and(Recap::ageDays($this->now->copy()->addDay(), $this->now))->toBe(0); // future dates clamp to zero
});

it('pagina a 50 righe senza duplicati e torna all\'ultima pagina fuori intervallo', function () {
    foreach (range(1, 58) as $i) {
        ($this->issue)(30, $i % 30);
    }

    $page1 = Recap::report($this->admin, [$this->project->id], 0, 0, 0, 1, $this->now);
    $page2 = Recap::report($this->admin, [$this->project->id], 0, 0, 0, 2, $this->now);
    $beyond = Recap::report($this->admin, [$this->project->id], 0, 0, 0, 999, $this->now);

    expect(count($page1['rows']))->toBe(50)->and(count($page2['rows']))->toBe(8)->and($page2['total'])->toBe(58)
        ->and(array_intersect(recapIds($page1), recapIds($page2)))->toBe([])
        ->and(recapIds($beyond))->toBe(recapIds($page2));
});

it('mostra sette colonne senza classifica, tre filtri GET e il riassunto senza markup', function () {
    ($this->issue)(60, 9);
    $manager = User::factory()->role('manager')->create(['all_projects' => true]);

    $html = $this->actingAs($manager)->get('/set-project?project_id='.$this->project->id)->isRedirect()
        ? $this->get('/recap?status=0&days=0&priority=0')->assertOk()->getContent() : '';

    preg_match('/<thead><tr>(.*?)<\/tr><\/thead>/s', $html, $head);
    expect(substr_count($head[1] ?? '', '<th scope="col">'))->toBe(7)
        ->and($html)->not->toContain('recap-rank')->not->toContain('<script>alert("recap")')->toContain('&lt;script&gt;')
        ->toContain('name="status"')->toContain('name="days"')->toContain('name="priority"')
        ->toContain('Attesa oltre soglia')->toContain('recap-priority-urgent');

    // Categoria assente gestita senza errori.
    expect(Ticket::query()->first()->category_id)->toBeNull();
});

it('limita il recap ai progetti con ruolo manager e alle anomalie visibili', function () {
    $other = Project::query()->create(['name' => 'Altro']);
    $developer = User::factory()->role('developer')->create(['all_projects' => false]);
    $developer->projects()->attach($this->project, ['role' => 'manager']);
    $developer->projects()->attach($other);

    // project manager sees authorized private project / scope excludes project without manager role
    $ids = Recap::projectIds($developer, null);
    expect($ids)->toContain($this->project->id)->not->toContain($other->id);

    // private issue excluded from rows and totals
    $reporter = User::factory()->create();
    ($this->issue)(30, 10, 71, false);
    $private = ($this->issue)(30, 10, 71, true, $reporter);
    $client = User::factory()->role('reporter')->create(['all_projects' => false]);
    $client->projects()->attach($this->project, ['role' => 'manager']);
    $report = Recap::report($client, Recap::projectIds($client, null), 0, 0, 0, 1, $this->now);
    // Il ruolo manager nel progetto vede i privati (tickets.view_private): il cliente con ruolo segnalatore no.
    $limited = User::factory()->role('reporter')->create(['all_projects' => false]);
    $limited->projects()->attach($this->project, ['role' => 'reporter']);
    expect(recapIds($report))->toContain($private->id)
        ->and(Recap::projectIds($limited, null))->toBe([]);

    // viewer has no recap access; direct page denied
    $viewer = User::factory()->role('viewer')->create(['all_projects' => true]);
    expect(Recap::projectIds($viewer, null))->toBe([]);
    foreach (['viewer', 'reporter', 'updater', 'developer'] as $role) {
        $this->actingAs(User::factory()->role($role)->create(['all_projects' => true]))->get('/recap')->assertForbidden();
    }
});
