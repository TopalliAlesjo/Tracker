<?php

use App\Models\Attachment;
use App\Models\Category;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\TicketService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
 * Casi emersi dalla revisione del codice: ognuno era un difetto o una regola non coperta.
 */

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->service = app(TicketService::class);
});

it('sposta un\'anomalia in un altro progetto anche se ha categoria e versioni', function () {
    $target = Project::query()->create(['name' => 'Altro']);
    $category = Category::query()->create(['project_id' => $this->project->id, 'name' => 'Interfaccia']);
    $same = Category::query()->create(['project_id' => $target->id, 'name' => 'Interfaccia']);
    $version = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '1.0']);
    $ticket = openTicket($this->dev, $this->project, ['category_id' => $category->id, 'version_id' => $version->id]);
    $this->service->assign($this->dev, $ticket, $this->dev->id);

    $this->actingAs($this->dev)->post('/tickets/bulk/apply', ['action' => 'MOVE', 'bug_arr' => [$ticket->id], 'project_id' => $target->id])->assertRedirect('/tickets');

    $ticket->refresh();
    expect($ticket->project_id)->toBe($target->id)
        ->and($ticket->category_id)->toBe($same->id)   // stessa categoria per nome
        ->and($ticket->version_id)->toBeNull()          // le versioni del vecchio progetto non valgono
        ->and($ticket->handler_id)->toBe($this->dev->id);

    // Senza categoria omonima resta senza categoria.
    $third = Project::query()->create(['name' => 'Terzo']);
    $this->service->update($this->dev, $ticket, ['project_id' => $third->id]);
    expect($ticket->fresh()->category_id)->toBeNull();
});

it('salva la data di scadenza nel fuso dell\'utente e la mostra uguale', function () {
    $manager = User::factory()->role('manager')->create(['all_projects' => true]);
    $ticket = openTicket($manager, $this->project, ['is_private' => false]);
    $form = [
        'last_updated' => $ticket->updated_at->getTimestamp(), 'priority' => 30, 'severity' => 50, 'reproducibility' => 70,
        'status' => $ticket->status_id, 'resolution' => 10, 'summary' => $ticket->summary, 'description' => 'x',
        'due_date' => '2026-12-01 10:00',
    ];

    $this->actingAs($manager)->put('/tickets/'.$ticket->id, $form)->assertRedirect();

    // Europe/Rome in inverno è UTC+1.
    expect($ticket->fresh()->due_date->format('Y-m-d H:i'))->toBe('2026-12-01 09:00')
        ->and(LocalTime::parse('non una data'))->toBeNull();
    $this->get('/tickets/'.$ticket->id)->assertSee('2026-12-01 10:00');
});

it('non chiede la categoria se il progetto non ne ha', function () {
    $this->actingAs($this->dev)->post('/tickets', ['project_id' => $this->project->id, 'summary' => 'Senza categoria', 'description' => 'x'])->assertRedirect();

    Category::query()->create(['project_id' => $this->project->id, 'name' => 'Interfaccia']);
    $this->post('/tickets', ['project_id' => $this->project->id, 'summary' => 'Ora serve', 'description' => 'x'])->assertSessionHasErrors('category_id');
});

it('con l\'invio dei file trascinati risponde in JSON con indirizzo o errori', function () {
    Storage::fake('local');
    $ticket = openTicket($this->dev, $this->project);
    $ajax = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    $this->actingAs($this->dev)->post('/tickets/'.$ticket->id.'/notes', ['bugnote_text' => 'Con file', 'ufile' => [fakePng('a.png')]], $ajax)
        ->assertOk()->assertJsonStructure(['redirect']);

    // Un file vietato tra più file: errore leggibile e nessun file salvato a metà.
    $this->post('/tickets/'.$ticket->id.'/notes', ['ufile' => [fakePng('b.png'), UploadedFile::fake()->create('c.php', 1)]], $ajax)
        ->assertUnprocessable()->assertJsonValidationErrors('file');
    expect(Attachment::query()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1);

    $this->post('/tickets', ['project_id' => $this->project->id, 'summary' => 'Da Dropzone', 'description' => 'x', 'ufile' => [fakePng('d.png')]], $ajax)
        ->assertOk()->assertJsonStructure(['redirect']);
});

it('elimina gli allegati propri, e quelli altrui solo da sviluppatore', function () {
    Storage::fake('local');
    $client = clientOf($this->project);
    $updater = clientOf($this->project, [], ['role' => 'updater']);
    $ticket = openTicket($client, $this->project, ['is_private' => false]);
    $this->actingAs($client)->post('/tickets/'.$ticket->id.'/notes', ['ufile' => [fakePng('mio.png'), fakePng('altro.png')]]);
    [$first, $second] = Attachment::query()->orderBy('id')->get()->all();

    // L'aggiornatore modifica le anomalie ma non ha delete_attachments_threshold.
    $this->actingAs($updater)->delete('/attachments/'.$first->id)->assertForbidden();
    $this->actingAs($client)->delete('/attachments/'.$first->id)->assertRedirect();
    $this->actingAs($this->dev)->delete('/attachments/'.$second->id)->assertRedirect();
    expect(Attachment::query()->count())->toBe(0);
});

it('assegna solo a chi può gestire le anomalie del progetto', function () {
    $client = clientOf($this->project);
    $ticket = openTicket($this->dev, $this->project);

    expect(fn () => $this->service->assign($this->dev, $ticket, $client->id))->toThrow(ValidationException::class);

    // Con ruolo sviluppatore solo in questo progetto diventa assegnabile.
    $client->projects()->updateExistingPivot($this->project->id, ['role' => 'developer']);
    expect($this->service->assign($this->dev, $ticket, $client->id)->handler_id)->toBe($client->id);
});

it('chi può solo cambiare stato non viene respinto per i campi che non può modificare', function () {
    $reporter = clientOf($this->project);
    $ticket = openTicket($reporter, $this->project);
    $reopened = Status::query()->where('key', 'reopened')->sole();
    DB::table('tickets')->where('id', $ticket->id)->update(['status_id' => Status::query()->where('key', 'feedback')->value('id')]);
    DB::table('status_transitions')->insertOrIgnore(['from_status_id' => $ticket->fresh()->status_id, 'to_status_id' => $reopened->id]);

    $this->actingAs($reporter)->post('/tickets/'.$ticket->id.'/status', ['status' => $reopened->id, 'resolution' => 30, 'due_date' => '2030-01-01 00:00'])
        ->assertRedirect('/tickets/'.$ticket->id);

    expect($ticket->fresh()->status_id)->toBe($reopened->id)
        ->and($ticket->fresh()->resolution)->toBe(10)
        ->and($ticket->fresh()->due_date)->toBeNull();
});

it('«Reimposta» torna al filtro predefinito, che segue gli stati configurati', function () {
    $this->actingAs($this->dev)->post('/tickets/filter', ['type' => 1, 'status' => ['0'], 'search' => 'qualcosa']);
    expect($this->dev->fresh()->preferences['filter']['search'])->toBe('qualcosa');

    $this->get('/tickets/filter?type=0')->assertRedirect('/tickets');
    expect($this->dev->fresh()->preferences)->not->toHaveKey('filter')
        ->and(IssueFilter::current($this->dev->fresh()))->toBe(IssueFilter::defaults());
});

it('i vecchi indirizzi senza numero danno 404 invece di un indirizzo vuoto', function () {
    $this->actingAs($this->dev)->get('/view.php?nbn=3')->assertNotFound();
    $this->get('/view.php')->assertNotFound();
});

it('gli accessi in memoria si aggiornano quando cambiano accessi, progetti e utente', function () {
    $client = User::factory()->create(['all_projects' => false, 'role' => 'reporter']);

    expect(ProjectPermissions::visibleProjectList($client))->toHaveCount(0);
    $client->projects()->attach($this->project);
    expect(ProjectPermissions::visibleProjectList($client))->toHaveCount(1)
        ->and(ProjectPermissions::can($client, $this->project, 'tickets.update'))->toBeFalse();

    $client->projects()->updateExistingPivot($this->project->id, ['role' => 'updater']);
    expect(ProjectPermissions::can($client, $this->project, 'tickets.update'))->toBeTrue();

    $this->project->update(['is_active' => false]);
    expect(ProjectPermissions::visibleProjectList($client))->toHaveCount(0);

    $this->project->update(['is_active' => true]);
    $client->projects()->detach($this->project);
    expect(ProjectPermissions::visibleProjectList($client))->toHaveCount(0);

    $client->update(['all_projects' => true]);
    expect(ProjectPermissions::visibleProjectList($client))->toHaveCount(1);
});

it('le pagine principali restano sotto un numero fisso di query al crescere di progetti, utenti e anomalie', function () {
    foreach (range(1, 12) as $i) {
        $project = Project::query()->create(['name' => 'Progetto '.$i]);
        clientOf($project, [], ['role' => 'developer']);
        foreach (range(1, 3) as $n) {
            $ticket = openTicket($this->dev, $project, ['summary' => "Anomalia $i.$n"]);
            $this->service->addNote($this->dev, $ticket, 'Nota');
        }
    }
    $last = Ticket::query()->latest('id')->firstOrFail();
    $client = clientOf($this->project);

    foreach ([$this->dev, $client] as $user) {
        foreach (['/', '/tickets', '/tickets/'.$last->id => $user->id === $this->dev->id] as $path => $allowed) {
            if (is_int($path)) {
                $path = $allowed;
                $allowed = true;
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->actingAs($user)->get($path);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            expect($response->getStatusCode())->toBe($allowed ? 200 : 404)
                ->and($queries)->toBeLessThan(60, "$path: $queries query");
        }
    }
});

it('non registra modifiche del testo quando cambiano solo gli a capo del browser', function () {
    $ticket = openTicket($this->dev, $this->project, ['description' => "Riga uno\nRiga due", 'steps_to_reproduce' => "1. Apri\n2. Salva"]);

    $this->service->update($this->dev, $ticket, ['description' => "Riga uno\r\nRiga due", 'steps_to_reproduce' => "1. Apri\r\n2. Salva"]);
    expect($ticket->history()->whereIn('field', ['description', 'steps_to_reproduce'])->exists())->toBeFalse();

    $note = $this->service->addNote($this->dev, $ticket, "A\r\nB");
    expect($note->body)->toBe("A\nB");
    $this->service->updateNote($this->dev, $note, "A\r\nB", false);
    expect($ticket->history()->where('field', 'note_edited')->exists())->toBeFalse();
});
