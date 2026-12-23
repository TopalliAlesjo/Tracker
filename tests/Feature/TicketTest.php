<?php

use App\Livewire\Admin\ProjectManager;
use App\Models\Attachment;
use App\Models\AuditEntry;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\SavedFilter;
use App\Models\Status;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TicketRelation;
use App\Models\User;
use App\Notifications\TicketNotification;
use App\Support\Projects\ProjectPermissions;
use App\Support\Rss;
use App\Support\Tickets\TicketService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->category = Category::query()->create(['project_id' => $this->project->id, 'name' => 'Interfaccia']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev', 'name' => 'Elena Rossi']);
    $this->service = app(TicketService::class);
});

/**
 * Dati del modulo «Nuova anomalia».
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function reportForm(Project $project, Category $category, array $overrides = []): array
{
    return array_merge([
        'project_id' => $project->id,
        'category_id' => $category->id,
        'reproducibility' => 70,
        'severity' => 50,
        'priority' => 30,
        'summary' => 'Login non funziona',
        'description' => 'Dopo il cambio password **non entra**.',
    ], $overrides);
}

it('segnala un\'anomalia privata per default, nello stato iniziale, con cronologia e osservatore', function () {
    $client = clientOf($this->project);

    $this->actingAs($client)->get('/tickets/new?project_id='.$this->project->id)->assertOk()
        ->assertSee('Inserisci dettagli anomalia')
        ->assertSee('value="50" checked', false);

    $this->post('/tickets', reportForm($this->project, $this->category))->assertRedirect();

    $ticket = Ticket::query()->firstOrFail();
    expect($ticket->status->is_initial)->toBeTrue()
        ->and($ticket->reporter_id)->toBe($client->id)
        ->and($ticket->is_private)->toBeTrue()
        ->and($ticket->reproducibility)->toBe(70)
        ->and($ticket->history()->value('field'))->toBe('created')
        ->and($ticket->watchers()->pluck('users.id')->all())->toBe([$client->id]);

    $this->get('/tickets/'.$ticket->id)->assertOk()
        ->assertSee('<strong>non entra</strong>', false)
        ->assertSee('Visualizza dettagli anomalia')
        ->assertSee($ticket->displayId());
});

it('con «Tutti i progetti» chiede il progetto prima della segnalazione', function () {
    Project::query()->create(['name' => 'Secondo']);

    $this->actingAs($this->dev)->get('/tickets/new')->assertOk()->assertSee('Seleziona progetto');
    $this->get('/tickets/new?project_id='.$this->project->id.'&make_default=1')->assertOk()->assertSee('Inserisci dettagli anomalia');
    expect($this->dev->fresh()->current_project_id)->toBe($this->project->id);
});

it('rifiuta la segnalazione senza i campi obbligatori e con «Rimani sul report» torna al modulo', function () {
    $this->actingAs($this->dev)->post('/tickets', reportForm($this->project, $this->category, ['summary' => '', 'description' => '']))
        ->assertSessionHasErrors(['summary', 'description']);

    $this->post('/tickets', reportForm($this->project, $this->category, ['report_stay' => '1']))
        ->assertRedirect(route('tickets.create', ['project_id' => $this->project->id]));
    expect(Ticket::query()->count())->toBe(1);
});

it('un osservatore non può segnalare anomalie', function () {
    $viewer = clientOf($this->project, [], ['role' => 'viewer']);

    expect(fn () => openTicket($viewer, $this->project))->toThrow(AuthorizationException::class);
    $this->actingAs($viewer)->get('/tickets/new')->assertForbidden();
    $this->post('/tickets', reportForm($this->project, $this->category))->assertForbidden();
    expect(Ticket::query()->count())->toBe(0);
});

it('nasconde l\'anomalia privata a chi non può vederla: pagina, elenco, conteggi, export, ricerca e salto', function () {
    $author = clientOf($this->project);
    $other = clientOf($this->project);
    $secret = openTicket($author, $this->project, ['is_private' => true, 'summary' => 'Segreto aziendale']);
    openTicket($author, $this->project, ['summary' => 'Pubblico per tutti']);

    expect(ProjectPermissions::canViewTicket($author, $secret))->toBeTrue()
        ->and(ProjectPermissions::canViewTicket($other, $secret))->toBeFalse()
        ->and(ProjectPermissions::canViewTicket($this->dev, $secret))->toBeTrue();

    $this->actingAs($other);
    $this->get('/tickets/'.$secret->id)->assertNotFound();
    $this->get('/tickets/'.$secret->id.'/edit')->assertNotFound();
    $this->get('/tickets')->assertOk()->assertSee('Pubblico per tutti')->assertDontSee('Segreto aziendale')->assertSee('1 - 1 / 1');
    $this->get('/tickets?temporary=y&search=Segreto')->assertDontSee('Segreto aziendale');
    expect($this->get('/tickets/export/csv')->streamedContent())->not->toContain('Segreto');
    $this->post('/tickets/jump', ['bug_id' => (string) $secret->id])->assertSessionHasErrors('bug_id');
    $this->get('/')->assertDontSee('Segreto aziendale');
    $this->post('/tickets/'.$secret->id.'/notes', ['bugnote_text' => 'ciao'])->assertNotFound();

    // Un osservatore di un altro progetto non vede nulla.
    $outsider = clientOf(Project::query()->create(['name' => 'Altro']), [], ['role' => 'viewer']);
    $this->actingAs($outsider)->get('/tickets/'.$secret->id)->assertNotFound();
    $this->get('/tickets?temporary=y&project_id[]=0')->assertSee('0 - 0 / 0');
});

it('applica «solo i suoi ticket» e la versione del cliente', function () {
    $v1 = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '1.0']);
    $v2 = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '2.0']);
    $colleague = clientOf($this->project);
    $own = clientOf($this->project, ['only_own_tickets' => true]);
    $versioned = clientOf($this->project, ['version_id' => $v1->id]);

    $a = openTicket($colleague, $this->project, ['version_id' => $v1->id]);
    $b = openTicket($own, $this->project, ['version_id' => $v2->id]);
    $c = openTicket($this->dev, $this->project);
    $c = $this->service->update($this->dev, $c, ['target_version_id' => $v1->id]);

    $ids = fn (User $u) => ProjectPermissions::visibleTickets($u)->orderBy('id')->pluck('id')->all();

    expect($ids($own))->toBe([$b->id])
        ->and($ids($versioned))->toBe([$a->id, $c->id])
        ->and($ids($colleague))->toBe([$a->id, $b->id, $c->id]);
});

it('mostra le note private solo a chi può leggerle', function () {
    $client = clientOf($this->project);
    $trusted = clientOf($this->project, ['can_view_private_notes' => true]);
    $ticket = openTicket($client, $this->project);
    $this->service->addNote($this->dev, $ticket, 'Interna: il problema è nel DB', private: true);
    $this->service->addNote($this->dev, $ticket, 'Ci stiamo lavorando');

    expect(ProjectPermissions::visibleNotes($trusted, $ticket)->count())->toBe(2);

    $this->actingAs($client)->get('/tickets/'.$ticket->id)
        ->assertSee('Ci stiamo lavorando')->assertDontSee('il problema è nel DB')
        ->assertDontSee('bugnote_add_view_status', false);
    $this->actingAs($this->dev)->get('/tickets/'.$ticket->id)
        ->assertSee('il problema è nel DB')->assertSee('bugnote-private', false)->assertSee('bugnote_add_view_status', false);

    // Un cliente senza permesso non può scrivere note private: diventano pubbliche.
    $this->actingAs($client)->post('/tickets/'.$ticket->id.'/notes', ['bugnote_text' => 'Grazie', 'private' => '1'])->assertRedirect();
    expect($ticket->notes()->reorder()->latest('id')->firstOrFail()->is_private)->toBeFalse();
});

it('cambia stato dalla pagina «Cambia stato» secondo workflow e ruolo nel progetto', function () {
    $client = clientOf($this->project);
    $ticket = openTicket($client, $this->project);
    $assigned = Status::query()->where('key', 'assigned')->sole();

    $this->actingAs($client)->get('/tickets/'.$ticket->id.'/status?new_status='.$assigned->id)->assertForbidden();
    expect(fn () => $this->service->changeStatus($client, $ticket, $assigned))->toThrow(ValidationException::class);

    // Con ruolo «manager» nel solo progetto può farlo.
    $client->projects()->updateExistingPivot($this->project->id, ['role' => 'manager']);
    $this->get('/tickets/'.$ticket->id.'/status?new_status='.$assigned->id)->assertOk()->assertSee('Assegna anomalia');
    $this->post('/tickets/'.$ticket->id.'/status', ['status' => $assigned->id, 'handler_id' => $this->dev->id, 'bugnote_text' => 'Presa in carico'])
        ->assertRedirect('/tickets/'.$ticket->id);

    $ticket->refresh();
    expect($ticket->status_id)->toBe($assigned->id)
        ->and($ticket->handler_id)->toBe($this->dev->id)
        ->and($ticket->notes()->value('body'))->toBe('Presa in carico')
        ->and($ticket->history()->where('field', 'status')->value('new_value'))->toBe($assigned->key);
});

it('risolvendo chiede la motivazione e avvisa delle figlie non risolte', function () {
    $parent = openTicket($this->dev, $this->project);
    $child = openTicket($this->dev, $this->project);
    $this->service->addRelation($this->dev, $parent, $child, 'parent_of');
    $released = Status::query()->where('key', 'released')->sole();
    Ticket::query()->whereKey($parent->id)->update(['status_id' => Status::query()->where('key', 'ready_to_release')->value('id')]);

    $this->actingAs($this->admin)->get('/tickets/'.$parent->id.'/status?new_status='.$released->id)->assertOk()
        ->assertSee('Rilascia Segnalazione')->assertSee('Segnalazione Rilasciata')
        ->assertSee('Motivazione')->assertSee('non tutte le anomalie figlie', false);

    // allow_parent_of_unresolved_to_close: la chiusura della madre è comunque consentita.
    $this->post('/tickets/'.$parent->id.'/status', ['status' => $released->id, 'resolution' => 20])->assertRedirect();
    expect($parent->fresh()->status_id)->toBe($released->id)->and($parent->fresh()->resolution)->toBe(20);
});

it('assegnando un\'anomalia nuova la porta in «assegnata»', function () {
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->post('/tickets/'.$ticket->id.'/assign', ['handler_id' => $this->dev->id])->assertRedirect();

    expect($ticket->fresh()->handler_id)->toBe($this->dev->id)
        ->and($ticket->fresh()->status->key)->toBe('assigned');
});

it('modifica i campi con cronologia, rifiuta quelli non permessi e i salvataggi concorrenti', function () {
    $client = clientOf($this->project);
    $ticket = openTicket($client, $this->project, ['category_id' => $this->category->id]);

    expect(fn () => $this->service->update($client, $ticket, ['handler_id' => $this->dev->id]))->toThrow(AuthorizationException::class);
    $this->actingAs($client)->get('/tickets/'.$ticket->id.'/edit')->assertForbidden();

    $form = fn (array $o = []) => array_merge([
        'last_updated' => $ticket->fresh()->updated_at->getTimestamp(),
        'category_id' => $this->category->id, 'priority' => 50, 'severity' => 50, 'reproducibility' => 10,
        'status' => $ticket->fresh()->status_id, 'resolution' => 10, 'handler_id' => $this->dev->id,
        'summary' => 'Problema di prova', 'description' => 'Descrizione',
    ], $o);

    $this->actingAs($this->dev)->get('/tickets/'.$ticket->id.'/edit')->assertOk()->assertSee('Aggiorna anomalia');
    $first = $form();
    $this->put('/tickets/'.$ticket->id, $first)->assertRedirect('/tickets/'.$ticket->id);

    $history = $ticket->history()->get()->keyBy('field');
    expect($ticket->fresh()->handler_id)->toBe($this->dev->id)
        ->and($history['handler_id']->new_value)->toBe('dev')
        ->and($history['priority']->new_value)->toBe('urgente')
        ->and($history['reproducibility']->new_value)->toBe('sempre')
        ->and($history->has('summary'))->toBeFalse();

    // Doppio salvataggio: il secondo, con la pagina aperta prima, viene rifiutato.
    $this->travel(2)->seconds();
    $this->put('/tickets/'.$ticket->id, $form(['summary' => 'Modifica altrui']));
    $this->put('/tickets/'.$ticket->id, array_merge($first, ['summary' => 'Modifica vecchia']))->assertSessionHasErrors('last_updated');
    expect($ticket->fresh()->summary)->toBe('Modifica altrui');
});

it('mostra testi con HTML e script come testo', function () {
    $ticket = openTicket($this->dev, $this->project, ['summary' => '<script>alert(1)</script>', 'description' => '<img src=x onerror=alert(2)>']);
    $this->service->addNote($this->dev, $ticket, '<script>alert(3)</script>');

    $this->actingAs($this->dev);
    foreach (['/tickets/'.$ticket->id, '/tickets', '/'] as $page) {
        $html = $this->get($page)->assertOk()->getContent();
        expect($html)->not->toContain('<script>alert')->not->toContain('<img src=x onerror');
    }
});

it('gestisce note, relazioni e osservatori dalla pagina dell\'anomalia', function () {
    $ticket = openTicket($this->dev, $this->project);
    $other = openTicket($this->dev, $this->project, ['summary' => 'Altro']);

    $this->actingAs($this->dev);
    $this->post('/tickets/'.$ticket->id.'/notes', ['bugnote_text' => 'Prima nota per @dev'])->assertRedirect();
    // «figlia di»: l'altra anomalia diventa la madre.
    $this->post('/tickets/'.$ticket->id.'/relations', ['rel_type' => 3, 'dest_bug_id' => (string) $other->id])->assertRedirect();
    $this->post('/tickets/'.$ticket->id.'/monitor', ['action' => 'unmonitor'])->assertRedirect();

    $relation = TicketRelation::query()->sole();
    expect($ticket->notes()->count())->toBe(1)
        ->and([$relation->source_id, $relation->target_id, $relation->type])->toBe([$other->id, $ticket->id, 'parent_of'])
        ->and($ticket->watchers()->whereKey($this->dev->id)->exists())->toBeFalse()
        ->and($other->history()->where('field', 'relation_added')->exists())->toBeTrue();

    $this->get('/tickets/'.$ticket->id)->assertSee('Prima nota per')->assertSee('figlia di')->assertSee('Tieni sotto controllo');
    $this->get('/tickets/'.$other->id)->assertSee('madre di');

    $note = $ticket->notes()->firstOrFail();
    $this->get('/notes/'.$note->id)->assertRedirect('/tickets/'.$ticket->id.'#c'.$note->id);

    $this->delete('/tickets/'.$ticket->id.'/relations/'.$relation->id)->assertRedirect();
    expect(TicketRelation::query()->count())->toBe(0);
});

it('aggiunge altri osservatori solo da sviluppatore in su', function () {
    $client = clientOf($this->project, [], ['username' => 'cliente']);
    $ticket = openTicket($client, $this->project, ['is_private' => false]);

    $this->actingAs($client)->get('/tickets/'.$ticket->id)->assertDontSee('Utenti che tengono sotto controllo');
    $this->post('/tickets/'.$ticket->id.'/monitor/others', ['user_to_add' => 'dev'])->assertForbidden();

    $this->actingAs($this->dev)->post('/tickets/'.$ticket->id.'/monitor/others', ['user_to_add' => 'cliente'])->assertRedirect();
    $this->get('/tickets/'.$ticket->id)->assertSee('Utenti che tengono sotto controllo');
    $this->delete('/tickets/'.$ticket->id.'/monitor/'.$client->id)->assertRedirect();
    expect($ticket->watchers()->whereKey($client->id)->exists())->toBeFalse();
});

it('modifica ed elimina le note da sviluppatore in su, come nel vecchio tracker', function () {
    $client = clientOf($this->project);
    $ticket = openTicket($client, $this->project);
    $own = $this->service->addNote($client, $ticket, 'Nota del cliente');
    $devNote = $this->service->addNote($this->dev, $ticket, 'Nota dello sviluppatore');

    // bugnote_user_edit_threshold = DEVELOPER: il segnalatore non modifica nemmeno le sue.
    $this->actingAs($client)->get('/notes/'.$own->id.'/edit')->assertNotFound();
    expect(fn () => $this->service->updateNote($client, $devNote, 'cambiata', false))->toThrow(AuthorizationException::class);

    $this->actingAs($this->dev)->put('/notes/'.$own->id, ['bugnote_text' => 'Corretta dallo sviluppatore'])->assertRedirect();
    expect($own->fresh()->body)->toBe('Corretta dallo sviluppatore');

    $this->get('/notes/'.$devNote->id.'/delete')->assertOk()->assertSee('Eliminare questa nota?');
    $this->delete('/notes/'.$devNote->id)->assertRedirect();
    expect($devNote->fresh())->toBeNull()
        ->and($ticket->history()->where('field', 'note_deleted')->exists())->toBeTrue();
});

it('rende privata o pubblica una nota', function () {
    $ticket = openTicket($this->dev, $this->project);
    $note = $this->service->addNote($this->dev, $ticket, 'Testo');

    $this->actingAs($this->dev)->post('/notes/'.$note->id.'/visibility', ['private' => '1'])->assertRedirect();
    expect($note->fresh()->is_private)->toBeTrue();
    $this->get('/tickets/'.$ticket->id)->assertSee('Rendi pubblica');
});

it('carica allegati con la nota e li protegge con i permessi dell\'anomalia', function () {
    Storage::fake('local');
    $author = clientOf($this->project);
    $stranger = clientOf($this->project);
    $ticket = openTicket($author, $this->project, ['is_private' => true]);

    $this->actingAs($author)->post('/tickets/'.$ticket->id.'/notes', ['ufile' => [fakePng('schermata.png')]])->assertRedirect();

    $attachment = Attachment::query()->firstOrFail();
    $this->get('/tickets/'.$ticket->id)->assertSee('File allegati')->assertSee('schermata.png');
    $this->get('/attachments/'.$attachment->id)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->actingAs($stranger)->get('/attachments/'.$attachment->id)->assertNotFound();
    $this->actingAs($stranger)->get('/attachments/'.$attachment->id.'/download')->assertNotFound();
});

it('rifiuta allegati oltre 10 MB e con estensioni vietate, anche doppie o con MIME falso', function () {
    Storage::fake('local');
    $ticket = openTicket($this->dev, $this->project);
    $this->actingAs($this->dev);

    $this->post('/tickets/'.$ticket->id.'/notes', ['ufile' => [UploadedFile::fake()->create('grande.pdf', 10 * 1024 + 1)]])->assertSessionHasErrors();
    $this->post('/tickets/'.$ticket->id.'/notes', ['ufile' => [UploadedFile::fake()->create('script.php', 1, 'image/png')]])->assertSessionHasErrors();
    $this->post('/tickets/'.$ticket->id.'/notes', ['ufile' => [UploadedFile::fake()->create('foto.jpg.php', 1, 'image/jpeg')]])->assertSessionHasErrors();
    $this->post('/tickets/'.$ticket->id.'/notes', ['ufile' => [UploadedFile::fake()->create('avvio.sh', 1)]])->assertSessionHasErrors();
    $this->postJson('/attachments', ['file' => UploadedFile::fake()->create('x.exe', 1)])->assertUnprocessable();

    expect(Attachment::query()->count())->toBe(0);

    // «x.php.png» è un'immagine: come nel vecchio tracker conta l'ultima estensione.
    $this->post('/tickets/'.$ticket->id.'/notes', ['ufile' => [fakePng('x.php.png')]])->assertRedirect();
    expect(Attachment::query()->count())->toBe(1);
});

it('collega all\'anomalia le immagini incollate prima di salvarla', function () {
    Storage::fake('local');
    $client = clientOf($this->project);

    $upload = $this->actingAs($client)->postJson('/attachments', ['file' => fakePng('incollata.png')])->assertCreated()->json();

    expect($upload['markdown'])->toBe('![incollata](/attachments/'.$upload['id'].')');
    $this->actingAs(clientOf($this->project))->get('/attachments/'.$upload['id'])->assertNotFound();

    $ticket = app(TicketService::class)->create($client, [
        'project_id' => $this->project->id, 'summary' => 'Con immagine', 'description' => $upload['markdown'],
    ], [$upload['id']]);

    expect(Attachment::query()->find($upload['id'])->ticket_id)->toBe($ticket->id);
    $this->actingAs($client)->get('/tickets/'.$ticket->id)->assertSee('<img src="/attachments/'.$upload['id'].'"', false);
});

it('assegna e toglie etichette', function () {
    $ticket = openTicket($this->dev, $this->project);
    $client = clientOf($this->project);
    $mine = openTicket($client, $this->project);

    $this->actingAs($this->dev)->post('/tickets/'.$ticket->id.'/tags', ['tag_string' => 'urgente, ui'])->assertRedirect();
    expect($ticket->tags()->pluck('name')->sort()->values()->all())->toBe(['ui', 'urgente']);

    $tag = Tag::query()->where('name', 'ui')->sole();
    $this->get('/tickets/'.$ticket->id)->assertSee('Etichetta assegnata: ui');
    $this->get('/tags/'.$tag->id)->assertOk()->assertSee('Dettagli etichetta: ui');
    $this->delete('/tickets/'.$ticket->id.'/tags/'.$tag->id)->assertRedirect();
    expect($ticket->tags()->count())->toBe(1);

    // Il segnalatore toglie solo le etichette che ha messo lui.
    $this->actingAs($client)->post('/tickets/'.$mine->id.'/tags', ['tag_string' => 'mia'])->assertRedirect();
    $this->service->attachTags($this->dev, $mine, 'altrui');
    $this->delete('/tickets/'.$mine->id.'/tags/'.Tag::query()->where('name', 'mia')->value('id'))->assertRedirect();
    $this->delete('/tickets/'.$mine->id.'/tags/'.Tag::query()->where('name', 'altrui')->value('id'))->assertForbidden();
});

it('filtra con i campi del vecchio tracker, cerca, ordina e salva i filtri', function () {
    openTicket($this->dev, $this->project, ['summary' => 'Errore stampa fattura', 'priority' => 50, 'category_id' => $this->category->id]);
    $b = openTicket($this->dev, $this->project, ['summary' => 'Ritocco grafico', 'priority' => 20]);
    $this->service->addNote($this->dev, $b, 'Dettaglio sul colore del pulsante');

    $this->actingAs($this->dev)->get('/tickets')->assertOk()->assertSee('Errore stampa fattura')->assertSee('Ritocco grafico');

    $this->post('/tickets/filter', ['type' => 2, 'search' => 'pulsante'])->assertRedirect('/tickets');
    $this->get('/tickets')->assertSee('Ritocco grafico')->assertDontSee('Errore stampa fattura');

    $this->post('/tickets/filter', ['type' => 1, 'priority' => ['50'], 'status' => ['0'], 'search' => ''])->assertRedirect('/tickets');
    $this->get('/tickets')->assertSee('Errore stampa fattura')->assertDontSee('Ritocco grafico');

    // «Qualsiasi condizione»: priorità bassa oppure categoria Interfaccia.
    $this->get('/tickets?temporary=y&priority[]=20&category_id[]=Interfaccia&match_type=1')->assertSee('Errore stampa fattura')->assertSee('Ritocco grafico');
    $this->get('/tickets?temporary=y&priority[]=20&category_id[]=Interfaccia')->assertSee('0 - 0 / 0');

    // Valori inesistenti non rompono la pagina.
    $this->get('/tickets?temporary=y&status[]=999&handler_id[]=abc&sort[]=nulla&per_page=-5')->assertOk()->assertSee('0 - 0 / 0');

    $this->post('/tickets/filters', ['query_name' => 'Urgenti'])->assertRedirect();
    $this->post('/tickets/filters', ['query_name' => 'Urgenti'])->assertSessionHasErrors('query_name');
    $this->get('/tickets/filter?type=0')->assertRedirect('/tickets');
    $this->get('/tickets')->assertSee('Ritocco grafico')->assertSee('Urgenti');

    $saved = SavedFilter::query()->sole();
    $this->get('/tickets/filter?type=3&source_query_id='.$saved->id)->assertRedirect();
    $this->get('/tickets')->assertDontSee('Ritocco grafico');

    // Ordinamento dall'intestazione: la priorità crescente mette prima la bassa.
    $this->get('/tickets/filter?type=0');
    $this->get('/tickets?sort_add=priority')->assertRedirect('/tickets');
    $this->get('/tickets')->assertSeeInOrder(['Ritocco grafico', 'Errore stampa fattura']);
});

it('pagina l\'elenco e resta sull\'ultima pagina se il numero è troppo alto', function () {
    foreach (range(1, 3) as $i) {
        openTicket($this->dev, $this->project, ['summary' => 'Anomalia numero '.$i]);
    }

    $this->actingAs($this->dev)->post('/tickets/filter', ['type' => 1, 'per_page' => 2, 'status' => ['0']]);
    $this->get('/tickets')->assertSee('1 - 2 / 3')->assertSee('Successiva');
    $this->get('/tickets?page_number=99')->assertSee('3 - 3 / 3');
});

it('con un progetto scelto include i suoi sottoprogetti', function () {
    $child = Project::query()->create(['name' => 'Figlio', 'parent_id' => $this->project->id]);
    openTicket($this->dev, $child, ['summary' => 'Nel sottoprogetto']);
    openTicket($this->dev, Project::query()->create(['name' => 'Esterno']), ['summary' => 'Fuori']);

    $this->actingAs($this->dev)->get('/set-project?project_id='.$this->project->id)->assertRedirect();
    $this->get('/tickets')->assertSee('Nel sottoprogetto')->assertDontSee('Fuori');

    $this->get('/set-project?project_id=0');
    $this->get('/tickets')->assertSee('Nel sottoprogetto')->assertSee('Fuori');
});

it('esporta in CSV ed Excel con le colonne del vecchio tracker', function () {
    openTicket($this->dev, $this->project, ['summary' => '=SOMMA(A1)']);

    $csv = $this->actingAs($this->dev)->get('/tickets/export/csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
    expect($csv)->toStartWith("\u{FEFF}Id,Progetto,Segnalata da")
        ->toContain("\"\t=SOMMA(A1)\"");

    $xml = $this->get('/tickets/export/excel')->assertOk()->streamedContent();
    expect($xml)->toContain('<Data ss:Type="String">Riassunto</Data>')->toContain('=SOMMA(A1)');

    $this->get('/tickets/print')->assertOk()->assertSee('Elenco delle anomalie');
});

it('applica azioni su più anomalie solo dove consentito', function () {
    $a = openTicket($this->dev, $this->project);
    $b = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->post('/tickets/bulk', ['action' => 'UP_PRIOR', 'bug_arr' => [$a->id, $b->id]])
        ->assertOk()->assertSee('Scegli la priorità dell&#039;anomalia', false)->assertSee('Anomalie selezionate');
    $this->post('/tickets/bulk/apply', ['action' => 'UP_PRIOR', 'bug_arr' => [$a->id, $b->id], 'priority' => 40])->assertRedirect('/tickets');

    expect($a->fresh()->priority)->toBe(40)->and($b->fresh()->priority)->toBe(40);

    // Il segnalatore non ha l'azione: non compare e non si applica.
    $client = clientOf($this->project);
    $c = openTicket($client, $this->project);
    $this->actingAs($client)->get('/tickets')->assertDontSee('value="UP_PRIOR"', false);
    $this->post('/tickets/bulk/apply', ['action' => 'UP_PRIOR', 'bug_arr' => [$c->id], 'priority' => 60])->assertForbidden();
    expect($c->fresh()->priority)->toBe(30);
});

it('aggiunge note ed elimina in blocco, segnalando le anomalie non riuscite', function () {
    $a = openTicket($this->dev, $this->project);
    $b = openTicket($this->dev, $this->project);

    $this->actingAs($this->admin)->post('/tickets/bulk/apply', ['action' => 'EXT_ADD_NOTE', 'bug_arr' => [$a->id, $b->id], 'bugnote_text' => 'Nota comune'])->assertRedirect();
    expect($a->notes()->count() + $b->notes()->count())->toBe(2);

    // Il workflow non porta un aggiornatore da «Nuovo» a «Rilasciata»: compare tra le non riuscite.
    $updater = clientOf($this->project, [], ['role' => 'updater']);
    $mine = openTicket($updater, $this->project);
    $this->actingAs($updater)->post('/tickets/bulk/apply', ['action' => 'UP_STATUS', 'bug_arr' => [$mine->id], 'status' => Status::query()->where('key', 'released')->value('id')])
        ->assertOk()->assertSee('Non è stato possibile aggiornare');

    $this->actingAs($this->dev)->post('/tickets/bulk/apply', ['action' => 'DELETE', 'bug_arr' => [$a->id]])->assertRedirect();
    expect(Ticket::query()->find($a->id))->toBeNull()
        ->and(AuditEntry::query()->where('action', 'ticket.deleted')->exists())->toBeTrue();
});

it('mette e toglie in primo piano solo da manager', function () {
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->get('/tickets/'.$ticket->id)->assertDontSee('value="Evidenza"', false);
    $this->post('/tickets/'.$ticket->id.'/sticky', ['action' => 'stick'])->assertForbidden();

    $manager = User::factory()->role('manager')->create(['all_projects' => true]);
    $this->actingAs($manager)->post('/tickets/'.$ticket->id.'/sticky', ['action' => 'stick'])->assertRedirect();
    expect($ticket->fresh()->is_sticky)->toBeTrue();
    $this->get('/tickets/'.$ticket->id)->assertSee('Togli evidenza');
});

it('salta all\'anomalia dal numero e reindirizza i vecchi indirizzi del vecchio tracker', function () {
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->post('/tickets/jump', ['bug_id' => '#'.$ticket->id])->assertRedirect('/tickets/'.$ticket->id);
    $this->get('/view.php?id='.$ticket->id)->assertRedirect('/tickets/'.$ticket->id);
    $this->get('/bug_update_page.php?bug_id='.$ticket->id)->assertRedirect('/tickets/'.$ticket->id.'/edit');
    $this->get('/view_all_bug_page.php')->assertRedirect('/tickets');
    $this->get('/my_view_page.php')->assertRedirect('/');
    $this->get('/pagina_inesistente.php')->assertNotFound();
});

it('il riepilogo personale mostra i riquadri secondo il ruolo', function () {
    $mine = openTicket($this->dev, $this->project, ['summary' => 'Assegnata a me']);
    $this->service->assign($this->dev, $mine, $this->dev->id);

    $this->actingAs($this->dev)->get('/')->assertOk()
        ->assertSee('Assegnate a me (non risolte)')->assertSee('Assegnata a me')
        ->assertSee('Non assegnate')->assertSee('Timeline')->assertSee('si è assegnato');

    $viewer = clientOf($this->project, [], ['role' => 'viewer']);
    $this->actingAs($viewer)->get('/')->assertOk()
        ->assertDontSee('Assegnate a me')->assertDontSee('Segnalate da me')->assertSee('Non assegnate')->assertSee('Risolte');
});

it('ricorda le anomalie esaminate di recente', function () {
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->get('/tickets/'.$ticket->id);
    $this->get('/')->assertSee('Esaminate di recente')->assertSee($ticket->displayId());
});

it('mostra registro modifiche, rilasci e sommario', function () {
    $version = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '2.0', 'is_released' => false]);
    $ticket = openTicket($this->dev, $this->project, ['summary' => 'Da rilasciare']);
    $this->service->update($this->dev, $ticket, ['target_version_id' => $version->id]);

    $this->actingAs($this->dev)->get('/roadmap')->assertOk()->assertSee('Roadmap')->assertSee('Da rilasciare')->assertSee('0 di 1 anomalie risolte');
    $this->get('/changelog')->assertOk()->assertSee('Il registro non contiene nessuna informazione');
    $this->get('/summary')->assertForbidden();

    $manager = User::factory()->role('manager')->create(['all_projects' => true]);
    $this->actingAs($manager)->get('/summary')->assertOk()->assertSee('Per stato')->assertSee('Segnalatore per efficacia');
});

it('elimina i caricamenti mai collegati a un\'anomalia', function () {
    Storage::fake('local');
    $client = clientOf($this->project);
    $id = $this->actingAs($client)->postJson('/attachments', ['file' => fakePng('vecchia.png')])->json('id');
    Attachment::query()->whereKey($id)->update(['created_at' => now()->subDays(2)]);

    $this->artisan('tracker:prune-uploads')->assertSuccessful();

    expect(Attachment::query()->find($id))->toBeNull();
});

it('invia un promemoria: nota con i destinatari, osservatori ed email', function () {
    Notification::fake();
    $client = clientOf($this->project);
    $ticket = openTicket($client, $this->project, ['is_private' => false]);

    $this->actingAs($client)->get('/tickets/'.$ticket->id)->assertDontSee('Invia un promemoria');
    $this->get('/tickets/'.$ticket->id.'/reminder')->assertForbidden();

    $this->actingAs($this->dev)->get('/tickets/'.$ticket->id.'/reminder')->assertOk()->assertSee('Il promemoria arriva agli utenti scelti');
    $this->post('/tickets/'.$ticket->id.'/reminder', ['to' => [$client->id], 'bugnote_text' => 'Ciao'])->assertSessionHasErrors('to');
    $this->post('/tickets/'.$ticket->id.'/reminder', ['to' => [$this->admin->id], 'bugnote_text' => 'Puoi guardarla?'])->assertRedirect();

    $note = $ticket->notes()->sole();
    expect($note->note_type)->toBe('reminder')
        ->and($note->reminderRecipients())->toBe([$this->admin->id])
        ->and($ticket->watchers()->whereKey($this->admin->id)->exists())->toBeTrue();
    Notification::assertSentTo($this->admin, TicketNotification::class);
    $this->get('/tickets/'.$ticket->id)->assertSee('Memorandum spedito a:');
});

it('mantiene viva la sessione e prepara bozze e avviso di scadenza nei moduli delle note', function () {
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->get('/session/keepalive')->assertNoContent();
    auth()->logout();
    $this->get('/session/keepalive')->assertRedirect('/login');

    $html = $this->actingAs($this->dev)->get('/tickets/'.$ticket->id)->getContent();
    expect($html)->toContain('data-session-warning="1200"')
        ->toContain('data-note-draft="1"')
        ->toContain('data-draft-bug-id="'.$ticket->id.'"')
        ->toContain('ui/js/common.js');
});

it('esporta in Word le anomalie del filtro con note e campi personalizzati leggibili', function () {
    $project = Project::query()->create(['name' => 'Esportazione']);
    $dev = User::factory()->role('developer')->create(['all_projects' => true]);
    $ticket = openTicket($dev, $project, ['summary' => 'Da esportare']);
    app(TicketService::class)->addNote($dev, $ticket, 'Nota visibile');
    $field = CustomField::query()->create(['name' => 'Ambiente', 'type' => 'string']);
    $field->projects()->attach($project);
    app(TicketService::class)->setCustomFields($dev, $ticket->fresh(), [$field->id => 'Produzione']);

    $this->actingAs($dev)->get('/tickets/print')->assertOk()->assertSee('type_page=word', false);
    $this->get('/tickets/export/word?type_page=word')->assertOk()
        ->assertHeader('Content-Type', 'application/msword; charset=UTF-8')
        ->assertHeader('Content-Disposition')
        ->assertSee('Da esportare')->assertSee('Nota visibile')->assertSee('Produzione');
    $this->get('/tickets/export/word?type_page=html&show_flag=1&export=999999')->assertOk()->assertDontSee('Da esportare');
});

it('pubblica il feed RSS con la chiave dell\'utente e solo le anomalie che vede', function () {
    $project = Project::query()->create(['name' => 'Feed']);
    $hidden = Project::query()->create(['name' => 'Nascosto']);
    $client = clientOf($project);
    $dev = User::factory()->role('developer')->create(['all_projects' => true]);
    openTicket($client, $project, ['summary' => 'Visibile nel feed']);
    openTicket($dev, $hidden, ['summary' => 'Fuori dal feed']);

    $url = Rss::url($client);
    $this->get($url)->assertOk()
        ->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')
        ->assertSee('Visibile nel feed')->assertDontSee('Fuori dal feed');
    $this->get(route('rss.issues', ['username' => $client->username, 'key' => 'sbagliata']))->assertNotFound();
    $this->get(Rss::url($client, $hidden->id))->assertNotFound();

    // Una nuova chiave invalida l'indirizzo vecchio.
    $this->actingAs($client)->get('/account')->assertOk()->assertSee('Feed RSS');
    $this->post('/account/rss')->assertRedirect('/account');
    auth()->logout();
    $this->get($url)->assertNotFound();
});

it('nel registro modifiche nasconde le versioni obsolete finché non si chiede di vederle', function () {
    $admin = User::query()->where('username', 'admin')->firstOrFail();
    $old = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '0.9', 'is_released' => true, 'is_obsolete' => true]);
    $next = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '3.0', 'is_released' => false]);
    $closed = Status::query()->where('type', 'closed')->firstOrFail();
    foreach ([[$old, 'Corretta nella vecchia'], [$next, 'Corretta nella prossima']] as [$version, $summary]) {
        $ticket = openTicket($this->dev, $this->project, ['summary' => $summary]);
        $ticket->forceFill(['fixed_in_version_id' => $version->id, 'status_id' => $closed->id])->save();
    }

    // Come VERSION_ALL del vecchio tracker: anche le versioni non ancora rilasciate.
    $this->actingAs($this->dev)->get('/changelog')->assertOk()
        ->assertSee('Corretta nella prossima')->assertSee('Non ancora rilasciato')
        ->assertDontSee('Corretta nella vecchia')->assertSee('Mostra le versioni obsolete');
    $this->get('/changelog?show_obsolete=1')->assertOk()->assertSee('Corretta nella vecchia')->assertSee('obsoleta');

    Livewire\Livewire::actingAs($admin)->test(ProjectManager::class)
        ->call('edit', $this->project->id)->call('toggleObsolete', $next->id);
    expect($next->fresh()->is_obsolete)->toBeTrue();
});
