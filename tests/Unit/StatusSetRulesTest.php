<?php

use App\Support\Statuses\StatusSetRules;

function errorsFor(array $rows): array
{
    return StatusSetRules::validator($rows)->errors()->messages();
}

it('accetta il preset predefinito senza errori né avvisi', function () {
    $rows = presetRows();

    expect($rows)->toHaveCount(15)
        ->and(errorsFor($rows))->toBe([])
        ->and(StatusSetRules::warnings($rows))->toBe([]);
});

it('richiede uno stato iniziale', function () {
    $rows = array_map(fn ($row) => [...$row, 'is_initial' => false], presetRows());

    expect(errorsFor($rows))->toHaveKey('rows');
});

it('ammette un solo stato iniziale', function () {
    $rows = presetRows();
    $rows[rowIndex($rows, 'feedback')]['is_initial'] = true;

    expect(errorsFor($rows))->toHaveKey('rows.'.rowIndex($rows, 'feedback').'.is_initial');
});

it('richiede che lo stato iniziale sia attivo e aperto', function () {
    $rows = presetRows();
    $new = rowIndex($rows, 'new');
    $rows[$new]['is_active'] = false;
    $rows[$new]['type'] = 'resolved';

    expect(errorsFor($rows))->toHaveKeys(["rows.$new.is_active", "rows.$new.type"]);
});

it('richiede almeno uno stato chiuso attivo', function () {
    $rows = presetRows();
    $rows[rowIndex($rows, 'closed')]['is_active'] = false;

    expect(errorsFor($rows)['rows'] ?? [])->toContain('Serve almeno uno stato attivo di tipo Chiuso.');
});

it('rifiuta colori, chiavi e ruoli non validi', function () {
    $rows = presetRows();
    $rows[0]['color'] = 'deepskyblue';
    $rows[1]['key'] = 'Con Spazi';
    $rows[2]['roles'][] = 'superuser';

    expect(errorsFor($rows))->toHaveKeys(['rows.0.color', 'rows.1.key', 'rows.2.roles.'.(count($rows[2]['roles']) - 1)]);
});

it('rifiuta chiavi duplicate', function () {
    $rows = presetRows();
    $rows[1]['key'] = $rows[0]['key'];

    expect(errorsFor($rows))->toHaveKey('rows.1.key');
});

it('rifiuta nomi duplicati senza distinguere maiuscole e spazi', function () {
    $rows = presetRows();
    $rows[3]['labels']['it'] = '  '.strtoupper($rows[2]['labels']['it']);

    expect(errorsFor($rows))->toHaveKey('rows.3.labels.it');
});

it('richiede il nome nella lingua principale', function () {
    $rows = presetRows();
    $rows[0]['labels']['it'] = null;
    $rows[0]['labels']['en'] = null;

    expect(errorsFor($rows))->toHaveKey('rows.0.labels.it')->not->toHaveKey('rows.0.labels.en');
});

it('rifiuta transizioni verso se stessi o verso stati inesistenti', function () {
    $rows = presetRows();
    $rows[0]['next'][] = $rows[0]['uid'];
    $rows[1]['next'][] = 'preset:inesistente';

    expect(errorsFor($rows))->toHaveKey('rows.1.next.'.(count($rows[1]['next']) - 1));

    $rows[1]['next'] = [];
    expect(errorsFor($rows))->toHaveKey('rows.0.next');
});

it('segnala stati irraggiungibili, senza uscita o senza ruoli', function () {
    $rows = presetRows();
    $documentation = rowIndex($rows, 'documentation');
    $rows[$documentation]['next'] = [];
    $rows[$documentation]['roles'] = [];
    $rows[rowIndex($rows, 'new')]['next'] = array_values(array_diff($rows[rowIndex($rows, 'new')]['next'], ['preset:documentation']));

    expect(StatusSetRules::warnings($rows))->toBe([
        'Documentazione non è raggiungibile dallo stato iniziale.',
        'Da Documentazione non si può passare a nessun altro stato.',
        'Nessun ruolo può impostare Documentazione.',
    ]);
});
