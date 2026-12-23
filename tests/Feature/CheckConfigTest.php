<?php

it('approva la configurazione distribuita', function () {
    $this->artisan('tracker:check-config')->assertSuccessful();
});

it('segnala un preset non valido', function () {
    config(['tracker.statuses.presets.tracker_completo.statuses.closed.color' => 'grigio']);
    config(['tracker.statuses.presets.tracker_completo.statuses.new.next' => ['inesistente']]);

    $this->artisan('tracker:check-config')
        ->expectsOutputToContain('closed.color')
        ->expectsOutputToContain('new.next.0')
        ->assertFailed();
});

it('segnala un ruolo di installazione che non può gestire gli stati', function () {
    config(['tracker.general.install_role' => 'manager']);

    $this->artisan('tracker:check-config')->expectsOutputToContain('install_role')->assertFailed();
});

it('segnala un permesso scritto male', function () {
    config(['tracker.roles.developer.can' => ['mcp.usa']]);

    $this->artisan('tracker:check-config')->expectsOutputToContain('permesso sconosciuto «mcp.usa»')->assertFailed();
});

it('segnala durate dei token non valide', function () {
    config(['tracker.mcp.token_lifetimes' => [30, 0]]);

    $this->artisan('tracker:check-config')->expectsOutputToContain('token_lifetimes')->assertFailed();
});

it('segnala un fuso orario non valido', function () {
    config(['tracker.general.timezone' => 'Europa/Roma']);

    $this->artisan('tracker:check-config')->expectsOutputToContain('timezone')->assertFailed();
});

it('segnala ogni altro valore sbagliato nei file di configurazione', function (array $config, string $message) {
    config($config);
    $this->artisan('tracker:check-config')->expectsOutputToContain($message)->assertFailed();
})->with([
    [['tracker.roles' => []], 'nessun ruolo definito'],
    [['tracker.roles.Capo Area' => ['label' => ['it' => 'capo'], 'can' => []]], 'non valida'],
    [['tracker.roles.developer.label' => []], 'non ha un\'etichetta'],
    [['tracker.roles.developer.can' => 'tutto'], 'deve essere un elenco di permessi'],
    [['tracker.fields.priorities' => []], 'priorities'],
    [['tracker.fields.default_severity' => 999], 'default_severity'],
    [['tracker.recap.statuses' => ['inventato']], 'recap.php'],
    [['tracker.dashboard.release_statuses' => ['inventato']], 'dashboard.php'],
    [['tracker.dashboard.max_days' => [50 => 0]], 'max_days'],
    [['tracker.notifications.events.note_added.default' => 'mai'], 'notifications.php'],
    [['tracker.notifications.digest_time' => 'alle otto'], 'digest_time'],
    [['tracker.mcp.requests_per_minute' => 0], 'requests_per_minute'],
    [['tracker.statuses.default_preset' => 'inventato'], 'default_preset'],
]);
