<?php

use App\Models\Status;
use App\Models\User;
use App\Support\Statuses\Workflow;

beforeEach(fn () => installTracker());

function status(string $key): Status
{
    return Status::query()->where('key', $key)->sole();
}

it('propone solo gli stati consentiti al ruolo', function () {
    $workflow = app(Workflow::class);
    $reporter = User::factory()->role('reporter')->create();
    $developer = User::factory()->role('developer')->create();

    expect($workflow->targetsFor($developer, status('work_in_progress'))->pluck('key')->all())
        ->toBe(['feedback', 'completed', 'suspended'])
        ->and($workflow->targetsFor($reporter, status('work_in_progress')))->toBeEmpty()
        ->and($workflow->canMove($reporter, status('closed'), status('reopened')))->toBeTrue()
        ->and($workflow->canMove($developer, status('closed'), status('new')))->toBeFalse()
        ->and($workflow->initial()?->key)->toBe('new');
});

it('ignora gli stati disattivati', function () {
    status('suspended')->update(['is_active' => false]);
    $developer = User::factory()->role('developer')->create();

    expect(app(Workflow::class)->targetsFor($developer, status('work_in_progress'))->pluck('key')->all())
        ->toBe(['feedback', 'completed']);
});
