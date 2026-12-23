<?php

use App\Models\Status;
use App\Support\Statuses\StatusSetRepository;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    installTracker();
    $this->repository = app(StatusSetRepository::class);
});

it('rifiuta due righe con lo stesso stato invece di andare in errore', function () {
    $rows = $this->repository->load();
    $rows[1]['id'] = $rows[0]['id'];

    expect(fn () => $this->repository->save($rows, $this->repository->revision()))
        ->toThrow(ValidationException::class);

    expect(Status::query()->count())->toBe(15);
});

it('rifiuta numeri del vecchio tracker doppi o fuori intervallo', function () {
    $new = $this->repository->newRow();
    $new['key'] = 'nuovo';
    $new['labels']['it'] = 'Nuovo stato';
    $new['legacy_id'] = Status::query()->where('key', 'closed')->value('legacy_id');

    $save = fn (array $row) => $this->repository->save([...$this->repository->load(), $row], $this->repository->revision());

    expect(fn () => $save($new))->toThrow(ValidationException::class);
    expect(fn () => $save([...$new, 'legacy_id' => 70000]))->toThrow(ValidationException::class);
    expect(Status::query()->where('key', 'nuovo')->exists())->toBeFalse();
});

it('valida con la chiave salvata anche se l\'editor ne manda un\'altra', function () {
    $rows = $this->repository->load();
    $closed = rowIndex($rows, 'closed');
    $rows[$closed]['key'] = 'chiave_manomessa';

    // Un nuovo stato con la chiave reale di uno esistente va rifiutato, non deve rompere il database.
    $new = $this->repository->newRow();
    $new['key'] = 'closed';
    $new['labels']['it'] = 'Chiuso bis';
    $rows[] = $new;

    try {
        $this->repository->save($rows, $this->repository->revision());
        $this->fail('Il salvataggio doveva essere rifiutato.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('rows.'.(count($rows) - 1).'.key');
    }

    array_pop($rows);
    $this->repository->save($rows, $this->repository->revision());

    expect(Status::query()->where('key', 'closed')->exists())->toBeTrue()
        ->and(Status::query()->where('key', 'chiave_manomessa')->exists())->toBeFalse();
});
