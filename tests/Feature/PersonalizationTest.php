<?php

use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Roles;
use App\Support\Ui\Appearance;
use App\Support\Ui\TicketUi;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Carbon;

/*
 * Equivalente del vecchio tracker/docker/check-personalizations.php: configurazione
 * personale replicata in Tracker.
 */

beforeEach(fn () => $this->admin = installTracker());

it('ha i 15 stati personali con gli stessi numeri, nomi e colori', function () {
    $statuses = Status::query()->ordered()->get();

    expect($statuses->pluck('legacy_id')->all())->toBe([1, 9, 10, 11, 20, 30, 50, 51, 60, 70, 71, 75, 80, 81, 90])
        ->and($statuses->map->label()->all())->toBe(['Documentazione', 'In Attesa Valutazione', 'Nuovo', 'In Attesa Conferma', 'feedback', 'Riaperta', 'assegnata', 'Confermata', 'Da Testare', 'Sviluppo in corso', 'Completato', 'Da Rilasciare', 'Rilasciata', 'Sospesa', 'chiusa'])
        ->and($statuses->firstWhere('legacy_id', 1)->color)->toBe('#ffe118')
        ->and($statuses->firstWhere('legacy_id', 70)->color)->toBe('#00bfff') // deepskyblue
        ->and($statuses->firstWhere('legacy_id', 81)->color)->toBe('#ff0000');
});

it('data di scadenza: vista da tutti, modificata da manager, con quattro livelli di avviso', function () {
    expect(config('tracker.fields.due_date_warning_levels'))->toBe(['overdue' => 0, 'high' => 86400, 'medium' => 259200, 'low' => 604800]);

    foreach (['viewer' => false, 'reporter' => false, 'updater' => false, 'developer' => false, 'manager' => true, 'administrator' => true] as $role => $can) {
        expect(Roles::allows($role, 'due_date.update'))->toBe($can);
    }

    $now = Carbon::parse('2026-11-10 12:00');
    $project = Project::query()->create(['name' => 'P']);
    $ticket = openTicket($this->admin, $project);
    $level = function (?string $due) use ($ticket, $now) {
        $ticket->due_date = $due === null ? null : $now->copy()->modify($due);

        return TicketUi::dueLevel($ticket, $now);
    };

    expect($level('-1 hour'))->toBe('overdue')
        ->and($level('+12 hours'))->toBe('high')
        ->and($level('+2 days'))->toBe('medium')
        ->and($level('+6 days'))->toBe('low')
        ->and($level('+8 days'))->toBeNull()
        ->and($level(null))->toBeNull();

    // Anomalia risolta: nessun avviso.
    $ticket->setRelation('status', Status::query()->where('key', 'released')->sole());
    expect($level('-1 day'))->toBeNull();

    // La data si vede anche da osservatore.
    $ticket->update(['due_date' => $now->copy()->addDay(), 'is_private' => false]);
    $viewer = clientOf($project, [], ['role' => 'viewer']);
    $this->actingAs($viewer)->get('/tickets/'.$ticket->id)->assertSee('Data di scadenza')->assertSee($ticket->fresh()->due_date->format('Y-m-d'));
});

it('anomalie private per default, allegati da 10 MiB, nomi reali, palette rosso e nero', function () {
    expect(config('tracker.fields.private_by_default'))->toBeTrue()
        ->and(config('tracker.fields.attachment_max_kb'))->toBe(10240)
        ->and(config('tracker.fields.attachment_blocked_extensions'))->toContain('exe', 'bat', 'sh', 'php')
        ->and(Appearance::palette())->toBe('black');

    $user = User::factory()->create(['username' => 'mrossi', 'name' => 'Mario Rossi']);
    expect((string) TicketUi::userLink($user))->toContain('title="mrossi"')->toContain('>Mario Rossi</a>')
        ->and(TicketUi::userOption($user))->toBe('Mario Rossi (mrossi)');
});

it('il logo personale è presente e locale', function () {
    foreach (['tracker.svg', 'tracker-light.svg', 'tracker-icon.svg', 'tracker-180.png'] as $file) {
        expect(is_file(public_path('images/'.$file)))->toBeTrue();
    }
    $this->get('/login')->assertSee('images/tracker.svg', false)->assertSee('images/tracker-light.svg', false)->assertSee('images/tracker-icon.svg', false);
});

it('cambia la palette per tutti dalla pagina Aspetto, solo da amministratore', function () {
    $this->actingAs(User::factory()->role('manager')->create(['all_projects' => true]))->get('/manage/appearance')->assertForbidden();

    $this->actingAs($this->admin)->get('/manage/appearance')->assertOk()->assertSee('Palette di colori')->assertSee('Petrolio');
    $this->post('/manage/appearance', ['palette' => 'rosa'])->assertSessionHasErrors('palette');
    $this->post('/manage/appearance', ['palette' => 'teal'])->assertRedirect('/manage/appearance?saved=1');

    $this->get('/')->assertSee('data-palette="teal"', false);
    $this->actingAs(User::factory()->create())->get('/login');
    expect(Appearance::palette())->toBe('teal');
});

it('crea i dati di prova come docker/seed.php', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class); // si può rieseguire

    $project = Project::query()->where('name', 'Tracker UI Demo')->sole();
    expect(Ticket::query()->where('project_id', $project->id)->count())->toBe(3)
        ->and(User::query()->whereIn('username', ['demo.manager', 'demo.developer', 'demo.updater', 'demo.reporter', 'demo.viewer', 'demo.cliente'])->count())->toBe(6)
        ->and(Ticket::query()->where('summary', 'like', 'Il filtro%')->sole()->notes()->where('is_private', true)->count())->toBe(1);
});
