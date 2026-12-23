<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Blade;

beforeEach(function () {
    $this->admin = installTracker();
});

it('suggerisce gli utenti il cui nome utente o nome inizia con il testo', function () {
    User::factory()->create(['username' => 'anna', 'name' => 'Anna Verdi', 'all_projects' => true]);
    User::factory()->create(['username' => 'bruno', 'name' => 'Bruno Arancio', 'all_projects' => true]);
    User::factory()->create(['username' => 'carla', 'name' => 'Carla Neri', 'all_projects' => true]);
    User::factory()->create(['username' => 'aldo', 'name' => 'Aldo Spento', 'all_projects' => true, 'is_active' => false]);

    $usernames = fn (string $q) => $this->actingAs($this->admin)->getJson('/mentions/users?q='.$q)->assertOk()->json('*.username');

    // Prima chi ha il nome utente che inizia così, poi chi ha una parola del nome.
    expect($usernames('a'))->toBe(['admin', 'anna', 'bruno'])
        ->and($usernames('ne'))->toBe(['carla'])
        ->and($usernames(''))->toContain('carla')->not->toContain('aldo');
});

it('ai clienti suggerisce solo chi lavora sui loro progetti', function () {
    $alpha = Project::query()->create(['name' => 'Alpha']);
    $beta = Project::query()->create(['name' => 'Beta']);
    $client = User::factory()->create(['username' => 'cliente.a', 'all_projects' => false]);
    $client->projects()->attach($alpha);
    User::factory()->create(['username' => 'collega.a', 'all_projects' => false])->projects()->attach($alpha);
    User::factory()->create(['username' => 'cliente.b', 'all_projects' => false])->projects()->attach($beta);
    User::factory()->role('developer')->create(['username' => 'dev', 'all_projects' => true]);

    $names = $this->actingAs($client)->getJson('/mentions/users')->json('*.username');
    expect($names)->toContain('collega.a', 'dev', 'admin')->not->toContain('cliente.b');

    // Un progetto non suo non dà suggerimenti.
    expect($this->getJson('/mentions/users?project='.$beta->id)->json())->toBe([]);
});

it('rifiuta caratteri non validi e richiede l\'accesso', function () {
    $this->getJson('/mentions/users?q=a')->assertUnauthorized();
    $this->actingAs($this->admin)->getJson('/mentions/users?q='.urlencode('a%'))->assertUnprocessable();
});

it('il componente collega l\'area di testo ai suggerimenti', function () {
    $html = Blade::render('<x-mention-textarea id="nota" wire:model="testo" :project="7" rows="4" />');

    expect($html)->toContain('mentionInput(')
        ->toContain('mentions\\/users')
        ->toContain('id="nota"')
        ->toContain('wire:model="testo"')
        ->toContain('role="combobox"');
});
