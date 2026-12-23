<?php

use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;

beforeEach(function () {
    installTracker();
    $this->alpha = Project::query()->create(['name' => 'Alpha']);
    $this->beta = Project::query()->create(['name' => 'Beta']);
});

it('l\'interno vede tutti i progetti attivi e le note private secondo il ruolo', function () {
    $developer = User::factory()->role('developer')->create(['all_projects' => true]);
    $updater = User::factory()->role('updater')->create(['all_projects' => true]);
    $this->beta->update(['is_active' => false]);

    expect(ProjectPermissions::visibleProjects($developer)->pluck('name')->all())->toBe(['Alpha'])
        ->and(ProjectPermissions::canViewPrivateNotes($developer, $this->alpha))->toBeTrue()
        ->and(ProjectPermissions::canViewPrivateNotes($updater, $this->alpha))->toBeFalse()
        ->and(ProjectPermissions::onlyOwnTickets($developer, $this->alpha))->toBeFalse();
});

it('il cliente vede solo i suoi progetti con le limitazioni scelte', function () {
    $version = ProjectVersion::query()->create(['project_id' => $this->alpha->id, 'name' => '3.1']);
    $client = User::factory()->create(['all_projects' => false]);
    $client->projects()->attach($this->alpha, ['can_view_private_notes' => true, 'only_own_tickets' => true, 'version_id' => $version->id]);

    expect(ProjectPermissions::visibleProjects($client)->pluck('name')->all())->toBe(['Alpha'])
        ->and(ProjectPermissions::canAccess($client, $this->beta))->toBeFalse()
        ->and(ProjectPermissions::canViewPrivateNotes($client, $this->alpha))->toBeTrue()
        ->and(ProjectPermissions::canViewPrivateNotes($client, $this->beta))->toBeFalse()
        ->and(ProjectPermissions::restrictedVersionId($client, $this->alpha))->toBe($version->id)
        ->and(ProjectPermissions::onlyOwnTickets($client, $this->alpha))->toBeTrue();

    $client->update(['is_active' => false]);
    expect(ProjectPermissions::canAccess($client, $this->alpha))->toBeFalse();
});
