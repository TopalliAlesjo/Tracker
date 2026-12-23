<?php

use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Tickets\TicketService;
use Illuminate\Auth\Access\AuthorizationException;

/*
 * Anomalie risolte o chiuse in sola lettura (bug_is_readonly del vecchio tracker):
 * bug_readonly_status_threshold = RESOLVED, update_readonly_bug_threshold = MANAGER.
 */

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->manager = User::factory()->role('manager')->create(['all_projects' => true, 'username' => 'capo']);
    $this->service = app(TicketService::class);
});

function resolvedTicket(User $reporter, Project $project): Ticket
{
    $ticket = openTicket($reporter, $project);
    $resolved = Status::query()->where('type', 'resolved')->orderBy('position')->firstOrFail();
    $ticket->forceFill(['status_id' => $resolved->id])->save();

    return $ticket->fresh();
}

it('blocca modifiche, note, relazioni e promemoria a chi non è manager', function () {
    $ticket = resolvedTicket($this->dev, $this->project);
    $other = openTicket($this->dev, $this->project);

    expect(TicketService::isReadOnly($this->dev, $ticket))->toBeTrue()
        ->and(TicketService::isReadOnly($this->manager, $ticket))->toBeFalse()
        ->and(fn () => $this->service->update($this->dev, $ticket, ['summary' => 'Altro']))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->service->addNote($this->dev, $ticket, 'Nota'))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->service->addRelation($this->dev, $ticket, $other, 'related'))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->service->assign($this->dev, $ticket, $this->dev->id))->toThrow(AuthorizationException::class);

    // Il manager può.
    $this->service->update($this->manager, $ticket, ['summary' => 'Corretto dal manager']);
    expect($ticket->fresh()->summary)->toBe('Corretto dal manager');
});

it('nasconde modifica, nota e cambio di stato ma lascia chiudere e riaprire', function () {
    $ticket = resolvedTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->get("/tickets/{$ticket->id}")->assertOk()
        ->assertDontSee(route('tickets.edit', $ticket))
        ->assertDontSee('name="bugnote_text"', false)
        ->assertSee('Chiudi');
    $this->get("/tickets/{$ticket->id}/edit")->assertForbidden();
    $this->post("/tickets/{$ticket->id}/notes", ['bugnote_text' => 'Ancora una cosa'])->assertForbidden();

    $this->actingAs($this->manager)->get("/tickets/{$ticket->id}")->assertSee(route('tickets.edit', $ticket));
});

it('mostra Riapri verso lo stato aperto previsto dal workflow', function () {
    $ticket = resolvedTicket($this->dev, $this->project);
    $button = fn (string $key): string => 'name="new_status" value="'.Status::query()->where('key', $key)->value('id').'"';

    // Il preset passa da «reopened», non da «feedback».
    $this->actingAs($this->dev)->get("/tickets/{$ticket->id}")->assertOk()->assertSee('name="change_type" value="reopen"', false)->assertSee($button('reopened'), false);

    $ticket->status->nextStatuses()->attach(Status::query()->where('key', 'feedback')->value('id'));
    $this->get("/tickets/{$ticket->id}")->assertSee($button('feedback'), false);

    $viewer = User::factory()->role('viewer')->create(['all_projects' => true]);
    $this->actingAs($viewer)->get("/tickets/{$ticket->id}")->assertOk()->assertDontSee('value="reopen"', false);
});

it('permette di riaprire con una nota anche in sola lettura, senza altri campi', function () {
    $ticket = resolvedTicket($this->dev, $this->project);
    $reopened = Status::query()->where('key', 'reopened')->firstOrFail();

    $this->actingAs($this->dev)->get("/tickets/{$ticket->id}/status?new_status={$reopened->id}")->assertOk()
        ->assertDontSee('name="handler_id"', false);
    $this->post("/tickets/{$ticket->id}/status", [
        'status' => $reopened->id, 'handler_id' => $this->manager->id, 'bugnote_text' => 'Il problema si ripresenta', 'last_updated' => $ticket->updated_at->getTimestamp(),
    ])->assertSessionHasNoErrors()->assertRedirect("/tickets/{$ticket->id}");

    $ticket->refresh();
    expect($ticket->status_id)->toBe($reopened->id)
        // L'assegnatario inviato a mano non passa: in sola lettura cambia solo lo stato.
        ->and($ticket->handler_id)->toBeNull()
        ->and($ticket->notes()->value('body'))->toBe('Il problema si ripresenta');
});

it('blocca il passaggio a un altro stato risolto', function () {
    $ticket = resolvedTicket($this->dev, $this->project);
    $other = Status::query()->where('type', 'resolved')->whereKeyNot($ticket->status_id)->first();
    if ($other === null) {
        $this->markTestSkipped('Il preset ha un solo stato risolto.');
    }

    expect(fn () => $this->service->changeStatus($this->dev, $ticket, $other))->toThrow(Exception::class);
});

it('si disattiva dalla configurazione', function () {
    config(['tracker.fields.readonly_from' => null]);
    $ticket = resolvedTicket($this->dev, $this->project);

    $this->service->addNote($this->dev, $ticket, 'Nota libera');
    expect($ticket->notes()->count())->toBe(1);
});
