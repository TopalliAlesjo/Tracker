<?php

use App\Models\Project;
use App\Models\User;
use App\Support\Text\LineDiff;
use App\Support\Tickets\TicketService;

beforeEach(function () {
    installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->ticket = openTicket($this->dev, $this->project, ['is_private' => false]);
    $this->note = app(TicketService::class)->addNote($this->dev, $this->ticket, "Prima riga\nSeconda riga");
});

it('conserva ogni versione della nota, originale compresa', function () {
    $this->actingAs($this->dev)->put("/notes/{$this->note->id}", ['bugnote_text' => "Prima riga\nSeconda riga corretta"])->assertRedirect();
    $this->put("/notes/{$this->note->id}", ['bugnote_text' => "Prima riga\nSeconda riga corretta\nTerza riga"])->assertRedirect();
    // Salvare lo stesso testo non crea versioni.
    $this->put("/notes/{$this->note->id}", ['bugnote_text' => "Prima riga\nSeconda riga corretta\nTerza riga"])->assertRedirect();

    expect($this->note->revisions()->pluck('body')->all())->toBe([
        "Prima riga\nSeconda riga",
        "Prima riga\nSeconda riga corretta",
        "Prima riga\nSeconda riga corretta\nTerza riga",
    ]);

    $this->get("/tickets/{$this->ticket->id}")->assertOk()->assertSee('3 versioni')->assertSee(route('notes.revisions', $this->note), false);
    $this->get("/notes/{$this->note->id}/revisions")->assertOk()
        ->assertSeeInOrder(['Versione 3', 'attuale', 'Versione 2', 'Versione 1', 'originale'])
        ->assertSee('Cosa è cambiato rispetto alla versione 2');
    // Nel popup arriva solo il contenuto, senza la pagina intorno.
    $fragment = $this->get("/notes/{$this->note->id}/revisions", ['X-Fragment' => '1'])->assertOk()->getContent();
    expect($fragment)->toContain('note-revisions')->not->toContain('<html');
});

it('mostra le versioni solo a chi può vederle', function () {
    $this->actingAs($this->dev)->put("/notes/{$this->note->id}", ['bugnote_text' => 'Testo nuovo'])->assertRedirect();

    $client = clientOf($this->project);
    // Vede la nota ma non ha notes.revisions e non ne è l'autore.
    $this->actingAs($client)->get("/tickets/{$this->ticket->id}")->assertOk()->assertSee('Testo nuovo')->assertDontSee('2 versioni');
    $this->actingAs($client)->get("/notes/{$this->note->id}/revisions")->assertNotFound();

    // L'autore vede sempre le versioni della propria nota.
    $own = app(TicketService::class)->addNote($client, $this->ticket, 'Mia');
    app(TicketService::class)->updateNote($this->dev, $own, 'Mia, corretta', false);
    $this->actingAs($client)->get("/notes/{$own->id}/revisions")->assertOk()->assertSee('Mia, corretta');

    // Nota privata: chi non la vede non vede neanche le versioni.
    $private = app(TicketService::class)->addNote($this->dev, $this->ticket, 'Segreta', private: true);
    app(TicketService::class)->updateNote($this->dev, $private, 'Segreta, corretta', true);
    $this->actingAs($client)->get("/notes/{$private->id}/revisions")->assertNotFound();
});

it('calcola le righe aggiunte e tolte', function () {
    expect(LineDiff::compute("a\nb\nc", "a\nB\nc\nd"))->toBe([
        ['type' => 'same', 'text' => 'a'],
        ['type' => 'removed', 'text' => 'b'],
        ['type' => 'added', 'text' => 'B'],
        ['type' => 'same', 'text' => 'c'],
        ['type' => 'added', 'text' => 'd'],
    ])->and(LineDiff::compute(str_repeat("x\n", 700), 'y'))->toBeNull();
});
