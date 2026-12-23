<?php

use App\Livewire\Admin\CustomFieldManager;
use App\Livewire\Admin\ProjectManager;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Project;
use App\Models\Status;
use App\Models\User;
use App\Support\CustomFields\CustomFields;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\TicketService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->service = app(TicketService::class);
});

function customField(Project $project, array $attributes = []): CustomField
{
    $field = CustomField::query()->create($attributes + ['name' => 'Cliente finale', 'type' => 'string']);
    $field->projects()->attach($project, ['sequence' => 0]);
    ProjectPermissions::flush();

    return $field;
}

it('si gestisce da Gestisci solo con il permesso e si collega ai progetti', function () {
    $this->actingAs($this->dev)->get('/admin/custom-fields')->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/custom-fields')->assertOk()->assertSee('Campi personalizzati');

    Livewire::actingAs($this->admin)->test(CustomFieldManager::class)
        ->call('create')
        ->set('name', 'Ambiente')->set('type', 'enum')->set('possibleValues', '')
        ->call('save')->assertHasErrors('possibleValues')
        ->set('possibleValues', 'Test|Produzione')->set('validRegexp', '([')
        ->call('save')->assertHasErrors('validRegexp')
        ->set('validRegexp', '')->set('readRole', 'developer')->set('writeRole', 'reporter')
        ->call('save')->assertHasErrors('writeRole')
        ->set('writeRole', 'developer')->set('projectIds', [(string) $this->project->id])
        ->call('save')->assertHasNoErrors();

    $field = CustomField::query()->where('name', 'Ambiente')->firstOrFail();
    expect($field->projects()->pluck('projects.id')->all())->toBe([$this->project->id]);

    Livewire::actingAs($this->admin)->test(ProjectManager::class)
        ->call('edit', $this->project->id)->assertSee('Ambiente')
        ->call('unlinkCustomField', $field->id);
    expect($field->projects()->count())->toBe(0);
});

it('chiede i campi in segnalazione, controlla obbligo e formato e non scrive cronologia', function () {
    $field = customField($this->project, ['name' => 'Numero ordine', 'type' => 'numeric', 'require_report' => true]);

    $base = ['project_id' => $this->project->id, 'summary' => 'Ordine bloccato', 'description' => 'Non parte'];
    $this->actingAs($this->dev)->get('/tickets/new?project_id='.$this->project->id)->assertOk()->assertSee('Numero ordine');
    $this->post('/tickets', $base)->assertSessionHasErrors('custom_field_'.$field->id);
    $this->post('/tickets', $base + ['custom_field_'.$field->id => 'abc'])->assertSessionHasErrors('custom_field_'.$field->id);
    $this->post('/tickets', $base + ['custom_field_'.$field->id => '1234'])->assertRedirect();

    $value = CustomFieldValue::query()->firstOrFail();
    expect($value->value)->toBe('1234')
        ->and($value->ticket->history()->where('field', 'like', 'cf:%')->exists())->toBeFalse();
});

it('in modifica salva il valore e lo scrive in cronologia con il nome del campo', function () {
    $field = customField($this->project, ['name' => 'Moduli', 'type' => 'checkbox', 'possible_values' => 'Ordini|Magazzino|Fatture']);
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->get("/tickets/{$ticket->id}/edit")->assertOk()->assertSee('Moduli');
    $this->put("/tickets/{$ticket->id}", [
        'summary' => $ticket->summary, 'description' => $ticket->description, 'priority' => 30, 'severity' => 50,
        'reproducibility' => 70, 'status' => $ticket->status_id, 'resolution' => 10, 'last_updated' => $ticket->updated_at->getTimestamp(),
        'custom_field_'.$field->id => ['', 'Fatture', 'Ordini'],
    ])->assertSessionHasNoErrors()->assertRedirect("/tickets/{$ticket->id}");

    // Nell'ordine dei valori possibili, come il vecchio tracker.
    expect(CustomFields::values($ticket->fresh()))->toBe([$field->id => '|Ordini|Fatture|']);
    $this->get("/tickets/{$ticket->id}")->assertOk()
        ->assertSee('Ordini, Fatture')
        ->assertSeeInOrder(['Moduli', 'history-new">Ordini, Fatture'], false);
});

it('nasconde i campi che il ruolo non può leggere, anche in cronologia, API ed esportazione', function () {
    $field = customField($this->project, ['name' => 'Costo interno', 'read_role' => 'developer', 'write_role' => 'developer']);
    $client = clientOf($this->project, [], ['role' => 'reporter']);
    $ticket = openTicket($client, $this->project);
    $this->service->setCustomFields($this->dev, $ticket, [$field->id => '1500 euro']);

    $this->actingAs($this->dev)->get("/tickets/{$ticket->id}")->assertSee('1500 euro');
    $this->actingAs($client)->get("/tickets/{$ticket->id}")->assertOk()->assertDontSee('Costo interno')->assertDontSee('1500 euro');

    $devToken = $this->dev->createToken('api', ['api'])->plainTextToken;
    $this->json('GET', "/api/rest/issues/{$ticket->id}", [], ['Authorization' => $devToken])
        ->assertJsonPath('issues.0.custom_fields.0.field.name', 'Costo interno')
        ->assertJsonPath('issues.0.custom_fields.0.value', '1500 euro');

    $client->update(['preferences' => ['columns' => ['csv' => ['id', 'custom_Costo interno']]]]);
    // La chiamata API ha lasciato attiva la guardia di Sanctum.
    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');
    $csv = (string) $this->actingAs($client)->get('/tickets/export/csv')->assertOk()->streamedContent();
    expect($csv)->toContain('Costo interno')->not->toContain('1500');

    // Un cliente non può scriverlo nemmeno passando dal servizio.
    expect(fn () => $this->service->setCustomFields($client, $ticket, [$field->id => 'x']))
        ->toThrow(AuthorizationException::class);
});

it('chiede i campi obbligatori alla chiusura', function () {
    $field = customField($this->project, ['name' => 'Versione corretta', 'display_report' => false, 'display_closed' => true, 'require_closed' => true]);
    $ticket = openTicket($this->admin, $this->project);
    $closed = Status::query()->where('key', 'closed')->firstOrFail();

    $this->actingAs($this->admin)->get("/tickets/{$ticket->id}/status?new_status={$closed->id}")->assertOk()->assertSee('Versione corretta');
    $this->post("/tickets/{$ticket->id}/status", ['status' => $closed->id, 'last_updated' => $ticket->updated_at->getTimestamp()])
        ->assertSessionHasErrors('custom_field_'.$field->id);
    expect($ticket->fresh()->status_id)->not->toBe($closed->id);

    $this->post("/tickets/{$ticket->id}/status", ['status' => $closed->id, 'custom_field_'.$field->id => '2.4.1', 'last_updated' => $ticket->updated_at->getTimestamp()])
        ->assertSessionHasNoErrors();
    expect($ticket->fresh()->status_id)->toBe($closed->id)
        ->and(CustomFields::values($ticket->fresh()))->toBe([$field->id => '2.4.1']);
});

it('controlla i formati dei tipi', function (string $type, ?string $options, mixed $input, ?string $expected) {
    $field = new CustomField(['name' => 'Campo', 'type' => $type, 'possible_values' => $options]);

    if ($expected === 'errore') {
        expect(fn () => CustomFields::normalize($field, $input))->toThrow(InvalidArgumentException::class);
    } else {
        expect(CustomFields::normalize($field, $input))->toBe($expected);
    }
})->with([
    'numero' => ['numeric', null, '42', '42'],
    'numero non valido' => ['numeric', null, '4.2', 'errore'],
    'decimale con virgola' => ['float', null, '4,5', '4.5'],
    'email' => ['email', null, 'mario@example.com', 'mario@example.com'],
    'email non valida' => ['email', null, 'mario', 'errore'],
    'data' => ['date', null, '2026-11-14', '2026-11-14'],
    'data impossibile' => ['date', null, '2026-02-30', 'errore'],
    'lista' => ['enum', 'A|B', 'B', 'B'],
    'valore fuori lista' => ['enum', 'A|B', 'C', 'errore'],
    'vuoto' => ['string', null, '  ', null],
    'selezione multipla vuota' => ['multilist', 'A|B', [''], null],
]);

it('rispetta lunghezza ed espressione regolare', function () {
    $field = new CustomField(['name' => 'Codice', 'type' => 'string', 'length_min' => 3, 'length_max' => 5, 'valid_regexp' => '^[A-Z]+$']);

    expect(fn () => CustomFields::normalize($field, 'AB'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CustomFields::normalize($field, 'abcd'))->toThrow(InvalidArgumentException::class)
        ->and(CustomFields::normalize($field, 'ABCD'))->toBe('ABCD');
});

it('mostra la colonna nell\'elenco e copia i valori con l\'anomalia', function () {
    $field = customField($this->project, ['name' => 'Ambiente']);
    $ticket = openTicket($this->dev, $this->project);
    $this->service->setCustomFields($this->dev, $ticket, [$field->id => 'Produzione']);

    $this->dev->update(['preferences' => ['columns' => ['view' => ['id', 'summary', 'custom_Ambiente']]]]);
    $this->actingAs($this->dev)->get('/tickets')->assertOk()->assertSee('Ambiente')->assertSee('Produzione');

    $copy = $this->service->copy($this->dev, $ticket, $this->project, app(AttachmentStore::class));
    expect(CustomFields::values($copy))->toBe([$field->id => 'Produzione']);
});

it('rifiuta valori per campi non collegati al progetto', function () {
    $other = Project::query()->create(['name' => 'Altro']);
    $field = customField($other);
    $ticket = openTicket($this->dev, $this->project);

    expect(fn () => $this->service->setCustomFields($this->dev, $ticket, [$field->id => 'x']))
        ->toThrow(ValidationException::class);
});
