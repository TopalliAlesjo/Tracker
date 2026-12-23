<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\User;
use App\Support\Auth\TwoFactor;
use App\Support\Tickets\Columns;

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale', 'code' => 'PRT']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev', 'name' => 'Dario Dev', 'password' => 'password-sicura-1']);
});

it('salva tutte le preferenze e le riporta ai valori iniziali', function () {
    $this->actingAs($this->dev)->post('/account/preferences', [
        'default_project' => $this->project->id, 'refresh_delay' => 5, 'redirect_delay' => 0, 'bugnote_order' => 'DESC', 'timezone' => 'America/New_York',
        'language' => 'en', 'font_family' => 'Poppins', 'notifications' => ['note_added' => 'digest', 'inventato' => 'app'],
        'boxes' => ['reported' => ['on' => 1, 'position' => 2], 'unassigned' => ['on' => 1, 'position' => 1], 'inventato' => ['on' => 1], 'monitored' => ['position' => 3]],
    ])->assertSessionHasNoErrors()->assertRedirect('/account/preferences');

    $user = $this->dev->fresh();
    expect($user->preferences['account'])->toMatchArray(['default_project' => $this->project->id, 'bugnote_order' => 'DESC', 'timezone' => 'America/New_York', 'language' => 'en'])
        ->and($user->preferences['my_view_boxes'])->toBe(['unassigned', 'reported'])
        ->and($user->notification_settings)->not->toHaveKey('inventato');
    $this->actingAs($user)->get('/account/preferences')->assertOk()->assertSee('<html lang="en"', false);
    $this->get('/')->assertOk();

    $this->post('/account/preferences/reset')->assertRedirect('/account/preferences');
    expect($this->dev->fresh()->preferences)->not->toHaveKey('account')->and($this->dev->fresh()->notification_settings)->toBeNull();
});

it('rifiuta preferenze non valide', function (string $field, mixed $value) {
    $this->actingAs($this->dev)->post('/account/preferences', [$field => $value] + [
        'refresh_delay' => 5, 'redirect_delay' => 0, 'bugnote_order' => 'ASC', 'timezone' => 'Europe/Rome', 'font_family' => 'Open Sans',
    ])->assertSessionHasErrors($field);
})->with([['refresh_delay', -1], ['redirect_delay', 'x'], ['bugnote_order', 'SU'], ['timezone', 'Luna/Mare'], ['font_family', 'Comic Sans'], ['language', 'xx']]);

it('sceglie le colonne di elenco, stampa ed esportazioni e le azzera', function () {
    $fields = ['view_issues_columns' => 'id, summary, inventata', 'print_issues_columns' => 'id', 'csv_columns' => 'summary, id', 'excel_columns' => 'id'];
    $this->actingAs($this->dev)->post('/account/columns', $fields)->assertSessionHasNoErrors()->assertRedirect('/account/columns');
    expect(Columns::for($this->dev->fresh(), 'view'))->toBe(['id', 'summary'])->and(Columns::for($this->dev->fresh(), 'csv'))->toBe(['summary', 'id']);

    $this->post('/account/columns', ['csv_columns' => 'inventata'] + $fields)->assertSessionHasErrors('csv_columns');
    $this->post('/account/columns', ['reset' => 1])->assertSessionHasNoErrors();
    expect(Columns::for($this->dev->fresh(), 'view'))->toBe(Columns::VIEW_DEFAULT);
});

it('disattiva la verifica in due passaggi solo con la password giusta', function () {
    $this->actingAs($this->dev)->get('/account/two-factor');
    $this->post('/account/two-factor', ['code' => TwoFactor::code(session('two_factor.setup'), TwoFactor::currentStep())])->assertSessionHasNoErrors();

    $this->delete('/account/two-factor', ['password' => 'sbagliata'])->assertSessionHasErrors('password');
    expect($this->dev->fresh()->hasTwoFactor())->toBeTrue();
    $this->delete('/account/two-factor', ['password' => 'password-sicura-1'])->assertRedirect('/account/two-factor');
    expect($this->dev->fresh()->hasTwoFactor())->toBeFalse();
});

it('la pagina di un utente si vede solo se si lavora sugli stessi progetti', function () {
    $client = clientOf($this->project);
    $stranger = clientOf(Project::query()->create(['name' => 'Altro', 'is_private' => true]));

    $this->actingAs($client)->get("/users/{$client->id}")->assertOk()->assertSee($client->email);
    $this->get("/users/{$this->dev->id}")->assertOk()->assertDontSee($this->dev->email);
    $this->get("/users/{$stranger->id}")->assertNotFound();
    $this->actingAs($this->admin)->get("/users/{$stranger->id}")->assertOk()->assertSee($stranger->email);
});

it('porta gli indirizzi del vecchio tracker alle pagine nuove', function (string $old, string $new) {
    $this->actingAs($this->admin)->get($old)->assertRedirect($new)->assertStatus(301);
})->with([
    ['/view.php?id=7', '/tickets/7'], ['/view.php?id=7&nbn=2', '/tickets/7#bugnotes'], ['/bug_update_page.php?bug_id=7', '/tickets/7/edit'],
    ['/bug_change_status_page.php?id=7&new_status=3', '/tickets/7/status?new_status=3'], ['/my_view_page.php', '/'], ['/view_all_bug_page.php', '/tickets'],
    ['/bug_report_page.php', '/tickets/new'], ['/recap_page.php', '/recap'], ['/changelog_page.php', '/changelog'], ['/roadmap_page.php', '/roadmap'],
    ['/summary_page.php', '/summary'], ['/account_page.php', '/account'], ['/account_prefs_page.php', '/account/preferences'],
    ['/account_manage_columns_page.php', '/account/columns'], ['/api_tokens_page.php', '/account/ai'], ['/manage_overview_page.php', '/manage'],
    ['/manage_user_page.php', '/admin/users'], ['/manage_proj_page.php', '/admin/projects'], ['/manage_custom_field_page.php', '/admin/custom-fields'], ['/login_page.php', '/login'],
]);

it('un indirizzo vecchio senza numero o sconosciuto dà «non trovata»', function () {
    $this->actingAs($this->admin)->get('/view.php')->assertNotFound();
    $this->get('/pagina_inventata.php')->assertNotFound();
});

it('l\'anteprima del testo è formattata e senza codice pericoloso', function () {
    $html = $this->actingAs($this->dev)->postJson('/markdown/preview', ['text' => "**forte** <script>alert(1)</script>\n\n[x](javascript:alert(1))"])->assertOk()->json('html');
    expect($html)->toContain('<strong>forte</strong>')->not->toContain('<script')->not->toContain('href="javascript:');
    $this->postJson('/markdown/preview', [])->assertOk();
});
