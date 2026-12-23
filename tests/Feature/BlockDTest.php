<?php

use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->service = app(TicketService::class);
});

it('collega le scorciatoie da tastiera a elenco e anomalia', function () {
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->get('/tickets')->assertOk()
        ->assertSee('x-data="ticketList"', false)->assertSee('data-ticket-row', false)->assertSee('shortcuts-dialog', false);
    $this->get("/tickets/{$ticket->id}")->assertSee('data-shortcut="edit"', false);
});

it('modifica priorità, assegnatario e stato dall\'elenco', function () {
    $ticket = openTicket($this->dev, $this->project);
    $client = clientOf($this->project);

    $this->actingAs($this->dev)->get('/tickets')->assertSee(route('tickets.quick', $ticket));
    $this->from('/tickets')->post("/tickets/{$ticket->id}/quick", ['priority' => 50])->assertRedirect('/tickets#ticket-'.$ticket->id);
    $this->post("/tickets/{$ticket->id}/quick", ['assign_me' => 1]);
    $ticket->refresh();
    expect($ticket->priority)->toBe(50)->and($ticket->handler_id)->toBe($this->dev->id);

    // Uno stato non raggiungibile dal workflow è rifiutato.
    $released = Status::query()->where('key', 'released')->firstOrFail();
    $this->post("/tickets/{$ticket->id}/quick", ['status' => $released->id])->assertForbidden();

    $this->actingAs($client)->post("/tickets/{$ticket->id}/quick", ['priority' => 10])->assertForbidden();
    expect($ticket->fresh()->priority)->toBe(50);
});

it('prepara la bozza della segnalazione nel browser', function () {
    $this->actingAs($this->dev)->get('/tickets/new?project_id='.$this->project->id)
        ->assertSee('data-report-draft="tracker:draft:report:'.$this->dev->id.':'.$this->project->id.'"', false);
});

it('assegna al sostituto chi è assente', function () {
    $away = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'via']);
    $this->actingAs($away)->post('/account/absence', ['absent_until' => now()->addDays(5)->toDateString(), 'substitute_id' => $this->dev->id])->assertRedirect('/account');
    $this->post('/account/absence', ['absent_until' => now()->subDay()->toDateString()])->assertSessionHasErrors('absent_until');
    $ticket = openTicket($this->admin, $this->project);

    $this->service->assign($this->admin, $ticket, $away->id);
    expect($ticket->fresh()->handler_id)->toBe($this->dev->id)
        ->and($ticket->history()->where('field', 'absence_substitute')->value('old_value'))->toBe('via');
    $this->actingAs($this->admin)->get("/tickets/{$ticket->id}")->assertSee('assente fino al');

    // Rientrato: le assegnazioni tornano a lui.
    $away->forceFill(['absent_until' => null])->save();
    $this->service->assign($this->admin, openTicket($this->admin, $this->project), $away->id);
    expect(Ticket::query()->where('handler_id', $away->id)->count())->toBe(1);
});

it('mostra nella mia vista solo i riquadri scelti, nell\'ordine scelto', function () {
    $this->actingAs($this->dev)->post('/account/preferences', [
        'refresh_delay' => 30, 'redirect_delay' => 2, 'bugnote_order' => 'ASC', 'timezone' => 'Europe/Rome', 'font_family' => 'Open Sans',
        'boxes' => ['monitored' => ['on' => 1, 'position' => 10], 'unassigned' => ['on' => 1, 'position' => 20], 'assigned' => ['on' => 0, 'position' => 0]],
    ])->assertRedirect('/account/preferences');

    expect($this->dev->fresh()->preferences['my_view_boxes'])->toBe(['monitored', 'unassigned']);
    $this->get('/')->assertOk()->assertSeeInOrder(['Sotto controllo da parte mia', 'Non assegnate'])->assertDontSee('Assegnate a me (non risolte)');
});

it('cerca in anomalie, note e allegati visibili ed evidenzia il testo', function () {
    Storage::fake('local');
    $ticket = openTicket($this->dev, $this->project, ['summary' => 'Stampante bloccata']);
    $this->service->addNote($this->dev, $ticket, 'La stampante del piano terra');
    $this->service->addNote($this->dev, $ticket, 'Nota riservata sulla stampante', true);
    $client = clientOf($this->project);
    $hidden = openTicket($this->dev, Project::query()->create(['name' => 'Altro']), ['summary' => 'Stampante segreta']);

    $this->actingAs($this->dev)->post('/tickets/jump', ['bug_id' => 'stampante'])->assertRedirect(route('search', ['q' => 'stampante']));
    $this->get('/search?q=stampante')->assertOk()->assertSee('<mark>Stampante</mark> bloccata', false)->assertSee('piano terra');

    $this->actingAs($client)->get('/search?q=stampante')->assertOk()
        ->assertSee('bloccata')->assertDontSee('segreta')->assertDontSee('riservata');
});

it('disegna i grafici di andamento nel sommario', function () {
    $manager = User::factory()->role('manager')->create(['all_projects' => true]);
    $ticket = openTicket($manager, $this->project);
    $closed = Status::query()->where('key', 'closed')->firstOrFail();
    $this->service->changeStatus($manager, $ticket, $closed);

    $this->actingAs($manager)->get('/summary')->assertOk()->assertSee('Aperte e risolte per settimana')->assertSee('<svg', false)
        ->assertSee('1 aperte')->assertSee('1 risolte');
});

it('dopo la modifica rapida torna alla riga dell\'elenco', function () {
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->from('/tickets?page_number=2')->post("/tickets/{$ticket->id}/quick", ['priority' => 40])
        ->assertRedirect('/tickets?page_number=2#ticket-'.$ticket->id);
    $this->get('/tickets')->assertSee('id="ticket-'.$ticket->id.'"', false);
});

it('avvisa chi è assente e dice a chi è andata l\'anomalia', function () {
    $away = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'via', 'name' => 'Mario Via']);
    $away->forceFill(['absent_until' => now()->addDays(3), 'substitute_id' => $this->dev->id])->save();
    $ticket = openTicket($this->admin, $this->project);

    $this->actingAs($away)->get('/')->assertSee('Sei segnato come assente fino al');
    $this->actingAs($this->admin)->post("/tickets/{$ticket->id}/assign", ['handler_id' => $away->id])
        ->assertSessionHas('status', fn (string $s) => str_contains($s, 'Mario Via è assente') && str_contains($s, 'sostituto'));
});

it('mostra pagine d\'errore in italiano con il messaggio di Tracker', function () {
    $client = clientOf($this->project);
    $this->actingAs($client)->get('/tickets/999999')->assertNotFound()->assertSee('Pagina non trovata')->assertDontSee('No query results');
    $this->get('/pagina-inesistente')->assertNotFound()->assertSee('non esiste')->assertDontSee('could not be found')->assertSee('tokens.css?v=', false);
    $this->actingAs($this->dev)->get('/admin/webhooks')->assertForbidden()->assertSee('Accesso negato');

    $ticket = openTicket($this->dev, $this->project);
    $ticket->forceFill(['status_id' => Status::query()->where('type', 'resolved')->value('id')])->save();
    $this->get("/tickets/{$ticket->id}/edit")->assertForbidden()->assertSee('va riaperta per modificarla');
});
