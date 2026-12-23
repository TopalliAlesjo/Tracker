<?php

use App\Models\Attachment;
use App\Models\Category;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\SavedFilter;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Support\Projects\AccessCache;
use App\Support\Tickets\HistoryLabels;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\TicketService;
use App\Support\Tickets\Timeline;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
 * Seconda revisione del codice: ogni test copre un difetto trovato e corretto.
 */

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->service = app(TicketService::class);
});

it('elimina gli allegati di una nota privata insieme alla nota', function () {
    Storage::fake('local');
    $ticket = openTicket($this->dev, $this->project);
    $client = clientOf($this->project);

    $this->actingAs($this->dev)->post("/tickets/{$ticket->id}/notes", [
        'bugnote_text' => 'Log riservato', 'private' => 1, 'ufile' => [fakePng('log.png')],
    ])->assertRedirect();
    $file = Attachment::query()->firstOrFail();
    $note = $file->note;
    expect($note->is_private)->toBeTrue();

    $this->actingAs($client)->get("/attachments/{$file->id}")->assertNotFound();

    $this->actingAs($this->dev)->delete("/notes/{$note->id}")->assertRedirect();

    expect(Attachment::query()->find($file->id))->toBeNull();
    Storage::disk('local')->assertMissing($file->path);
    $this->actingAs($client)->get("/attachments/{$file->id}")->assertNotFound();
});

it('il cliente limitato a una versione vede le anomalie che apre', function () {
    $version = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '3.1']);
    ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '4.0']);
    $client = clientOf($this->project, ['version_id' => $version->id]);

    $this->actingAs($client)->get('/tickets/new?project_id='.$this->project->id)->assertOk()
        ->assertSee('3.1')->assertDontSee('4.0');

    $this->actingAs($client)->post('/tickets', [
        'project_id' => $this->project->id, 'summary' => 'Errore', 'description' => 'Dettagli', 'view_state' => 10,
    ])->assertRedirect();

    $ticket = Ticket::query()->latest('id')->firstOrFail();
    expect($ticket->version_id)->toBe($version->id);
    $this->actingAs($client)->get("/tickets/{$ticket->id}")->assertOk();

    // Non può togliere la sua versione dall'anomalia.
    $updater = clientOf($this->project, ['version_id' => $version->id, 'role' => 'updater']);
    expect(fn () => $this->service->update($updater, $ticket, ['version_id' => null]))->toThrow(ValidationException::class);
});

it('il filtro salvato segue gli stati aggiunti dopo', function () {
    $this->actingAs($this->dev)->get('/tickets?sort_add=priority')->assertRedirect('/tickets');
    expect($this->dev->fresh()->preferences['filter']['status'])->toBe([IssueFilter::NOT_CLOSED]);

    $new = Status::query()->create(['key' => 'in_review', 'labels' => ['it' => 'In revisione'], 'color' => '#123456', 'type' => 'open', 'position' => 99, 'is_active' => true]);

    expect(IssueFilter::current($this->dev->fresh())['status'])->toContain($new->id);
});

it('scarta le date impossibili nel filtro invece di andare in errore', function () {
    $this->actingAs($this->dev)->post('/tickets/filter', [
        'type' => 1, 'filter_by_date' => 'on',
        'start_year' => 2026, 'start_month' => 13, 'start_day' => 40, 'end_year' => 2026, 'end_month' => 2, 'end_day' => 31,
    ])->assertRedirect('/tickets');

    expect($this->dev->fresh()->preferences['filter']['start_date'])->toBeNull();
    $this->actingAs($this->dev)->get('/tickets')->assertOk();
});

it('gestione filtri mostra solo i progetti visibili e protegge i filtri privati', function () {
    $hidden = Project::query()->create(['name' => 'Riservato']);
    $other = User::factory()->role('manager')->create(['all_projects' => true]);
    SavedFilter::query()->create(['user_id' => $other->id, 'project_id' => $hidden->id, 'name' => 'Segreto', 'criteria' => [], 'is_public' => true]);
    $private = SavedFilter::query()->create(['user_id' => $other->id, 'project_id' => null, 'name' => 'Mio', 'criteria' => [], 'is_public' => false]);
    $client = clientOf($this->project);

    $this->actingAs($client)->get('/tickets/filters')->assertOk()->assertDontSee('Segreto')->assertDontSee('Riservato');

    // Anche chi può condividere non cancella i filtri privati degli altri.
    $this->actingAs($this->admin)->delete("/tickets/filters/{$private->id}")->assertForbidden();
});

it('manda una sola email per un salvataggio con più modifiche', function () {
    Notification::fake();
    $handler = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'gestore']);
    $manager = User::factory()->role('manager')->create(['all_projects' => true, 'name' => '', 'username' => 'capo']);
    $ticket = openTicket($this->dev, $this->project);
    DB::table('notification_digest_items')->delete();

    // Priorità, assegnazione (che porta anche in «assegnata») e nota nello stesso modulo.
    $this->actingAs($manager)->put("/tickets/{$ticket->id}", [
        'last_updated' => $ticket->updated_at->getTimestamp(), 'priority' => 40, 'severity' => 50, 'reproducibility' => 70,
        'status' => $ticket->status_id, 'resolution' => 10, 'summary' => $ticket->summary, 'description' => $ticket->description,
        'handler_id' => $handler->id, 'bugnote_text' => 'Presa in carico',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($ticket->fresh()->status->key)->toBe('assigned');

    Notification::assertSentToTimes($handler, TicketNotification::class, 1);
    Notification::assertSentTo($handler, TicketNotification::class, fn (TicketNotification $n) => $n->event === 'assigned' && $n->actorName === 'capo');
    // Il segnalatore riceve nel riepilogo una sola riga (nota), non una per modifica.
    expect(DB::table('notification_digest_items')->where('user_id', $this->dev->id)->count())->toBe(1);
});

it('non rinotifica le menzioni già presenti quando si modifica la descrizione', function () {
    Notification::fake();
    $mario = User::factory()->create(['username' => 'mario', 'all_projects' => true]);
    $luca = User::factory()->create(['username' => 'luca', 'all_projects' => true]);
    $ticket = openTicket($this->dev, $this->project, ['description' => 'Chiedere a @mario']);
    Notification::assertSentToTimes($mario, TicketNotification::class, 1);

    $this->service->update($this->dev, $ticket, ['description' => 'Chiedere a @mario e @luca']);

    Notification::assertSentToTimes($mario, TicketNotification::class, 1);
    Notification::assertSentToTimes($luca, TicketNotification::class, 1);
});

it('non manda email se il salvataggio viene annullato', function () {
    Notification::fake();
    $handler = User::factory()->role('developer')->create(['all_projects' => true]);
    $ticket = openTicket($this->dev, $this->project);

    try {
        $this->service->batch(function () use ($ticket, $handler): void {
            $this->service->assign($this->dev, $ticket, $handler->id);
            throw new RuntimeException('annullato');
        });
    } catch (RuntimeException) {
    }

    Notification::assertNotSentTo($handler, TicketNotification::class);
});

it('la cronologia degli stati sopravvive alla rinomina di uno stato', function () {
    $ticket = openTicket($this->dev, $this->project);
    $resolved = Status::query()->where('key', 'released')->firstOrFail();
    $this->service->assign($this->dev, $ticket, $this->dev->id);
    DB::table('tickets')->where('id', $ticket->id)->update(['status_id' => Status::query()->where('key', 'ready_to_release')->value('id')]);
    $manager = User::factory()->role('manager')->create(['all_projects' => true]);
    $this->service->changeStatus($manager, $ticket->fresh(), $resolved);

    $resolved->update(['labels' => ['it' => 'Pubblicata', 'en' => 'Published']]);
    app(AccessCache::class)->flush();

    $row = $ticket->history()->where('field', 'status')->latest('id')->firstOrFail();
    expect($row->new_value)->toBe('released')
        ->and(HistoryLabels::row($row)[1])->toEndWith('Pubblicata');

    $events = Timeline::events($this->dev, now()->subDay(), now()->addMinute(), null);
    expect(collect($events)->pluck('text'))->toContain('resolved');
});

it('riapre solo con il permesso o se si è il segnalatore, e segna la risoluzione riaperta', function () {
    $reporter = User::factory()->role('reporter')->create(['all_projects' => true]);
    $ticket = openTicket($reporter, $this->project);
    DB::table('tickets')->where('id', $ticket->id)->update(['status_id' => Status::query()->where('key', 'released')->value('id'), 'resolution' => 20]);
    $reopened = Status::query()->where('key', 'reopened')->firstOrFail();

    $updater = User::factory()->role('updater')->create(['all_projects' => true]);
    expect(fn () => $this->service->changeStatus($updater, $ticket->fresh(), $reopened))
        ->toThrow(ValidationException::class, 'Non puoi riaprire questa anomalia.');

    $this->service->changeStatus($reporter, $ticket->fresh(), $reopened);
    expect($ticket->fresh()->status_id)->toBe($reopened->id)
        ->and($ticket->fresh()->resolution)->toBe(30);
});

it('una nota di un altro utente non blocca il salvataggio del modulo', function () {
    $ticket = openTicket($this->dev, $this->project);
    $seen = $ticket->updated_at->getTimestamp();
    $this->travel(2)->seconds();
    $other = User::factory()->role('developer')->create(['all_projects' => true]);
    $this->service->addNote($other, $ticket, 'Una nota');

    $form = [
        'last_updated' => $seen, 'priority' => 40, 'severity' => 50, 'reproducibility' => 70, 'status' => $ticket->status_id,
        'resolution' => 10, 'summary' => 'Nuovo riassunto', 'description' => $ticket->description,
    ];
    $this->actingAs($this->dev)->put("/tickets/{$ticket->id}", $form)->assertSessionHasNoErrors();

    // Una modifica dei campi invece sì.
    $this->travel(2)->seconds();
    $this->service->update($other, $ticket->fresh(), ['priority' => 50]);
    $this->actingAs($this->dev)->put("/tickets/{$ticket->id}", ['summary' => 'Altro'] + $form)->assertSessionHasErrors('last_updated');
});

it('un ID duplicato inesistente è un errore del modulo, non una pagina 404', function () {
    $ticket = openTicket($this->dev, $this->project);
    $resolved = Status::query()->where('key', 'suspended')->firstOrFail();
    DB::table('tickets')->where('id', $ticket->id)->update(['status_id' => Status::query()->where('key', 'assigned')->value('id')]);

    $this->actingAs($this->dev)->from("/tickets/{$ticket->id}/status?new_status={$resolved->id}")
        ->post("/tickets/{$ticket->id}/status", ['status' => $resolved->id, 'duplicate_id' => 999999, 'bugnote_text' => 'Testo da non perdere'])
        ->assertSessionHasErrors('duplicate_id');

    expect($ticket->fresh()->status_id)->not->toBe($resolved->id);
});

it('le categorie comuni compaiono solo nei progetti che le ereditano', function () {
    Category::query()->create(['project_id' => null, 'name' => 'Comune']);
    $own = Project::query()->create(['name' => 'Isolato', 'inherit_global_categories' => false]);

    expect(Category::query()->forProject($this->project->id)->pluck('name')->all())->toContain('Comune')
        ->and(Category::query()->forProject($own->id)->pluck('name')->all())->not->toContain('Comune');

    // Senza categorie il modulo non le chiede.
    $this->actingAs($this->dev)->get('/tickets/new?project_id='.$own->id)->assertOk()->assertDontSee('category_id" class="autofocus input-sm" tabindex="1" required', false);
});

it('lo sviluppatore con tags.manage apre la gestione etichette', function () {
    $this->actingAs($this->dev)->withSession(['auth.password_confirmed_at' => time()])->get('/manage/tags')->assertOk();
    $this->actingAs($this->dev)->withSession(['auth.password_confirmed_at' => time()])
        ->post('/manage/tags', ['name' => 'urgente'])->assertRedirect('/manage/tags');

    $reporter = User::factory()->role('reporter')->create(['all_projects' => true]);
    $this->actingAs($reporter)->withSession(['auth.password_confirmed_at' => time()])->get('/manage/tags')->assertForbidden();
});

it('«Tutti i progetti» si può scegliere come progetto predefinito', function () {
    $this->dev->forceFill(['current_project_id' => $this->project->id])->save();

    $this->actingAs($this->dev)->post('/account/preferences', [
        'default_project' => 0, 'refresh_delay' => 5, 'redirect_delay' => 2, 'bugnote_order' => 'ASC',
        'timezone' => 'Europe/Rome', 'font_family' => 'Open Sans',
    ])->assertRedirect();

    expect($this->dev->fresh()->current_project_id)->toBeNull();
    $this->actingAs($this->dev->fresh())->get('/tickets')->assertSee('http-equiv="refresh" content="300"', false);
});
