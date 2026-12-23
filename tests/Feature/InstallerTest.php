<?php

use App\Livewire\Install\Installer;
use App\Models\Category;
use App\Models\Project;
use App\Models\Status;
use App\Models\User;
use App\Support\Install\Installation;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/** Fino al passo amministratore, con i dati compilati ma non confermati. */
function fillAdmin($component)
{
    return $component
        ->set('siteUrl', 'https://tracker.example.test/')
        ->call('confirmSite')
        ->set('username', 'admin')
        ->set('name', 'Amministratore')
        ->set('email', 'admin@example.test')
        ->set('password', 'una-password-lunga')
        ->set('password_confirmation', 'una-password-lunga');
}

/** Dal passo amministratore agli stati: nessuna email, un progetto nuovo. */
function toStatuses($component)
{
    return $component->call('confirmAdmin')
        ->set('mailMode', 'none')->call('confirmMail')
        ->set('projectName', 'Portale')->set('categories', 'Accesso, Fatture, accesso')->call('confirmData');
}

it('porta all\'installazione finché non è completata', function () {
    $this->get('/')->assertRedirect('/install');
    $this->get('/login')->assertRedirect('/install');
    $this->get('/admin/statuses')->assertRedirect('/install');
    $this->get('/install', ['Accept-Language' => 'it'])->assertOk()->assertSee('Il server è pronto')->assertSee('Inizia l\'installazione');
});

it('installa amministratore e stati scelti in un solo passaggio finale', function () {
    $component = Livewire::test(Installer::class)
        ->call('prepareDatabase')
        ->assertHasNoErrors()
        ->assertSet('step', 'site');

    toStatuses(fillAdmin($component))->assertHasNoErrors()->assertSet('step', 'statuses');

    expect(User::query()->count())->toBe(0)->and(Status::query()->count())->toBe(0);

    $rows = $component->get('rows');
    $component->set('rows.'.rowIndex($rows, 'work_in_progress').'.color', '#123ABC');

    $component->call('install')->assertHasNoErrors()->assertRedirect(route('home'));

    $admin = User::query()->sole();
    expect($admin->role)->toBe('administrator')
        ->and($admin->hasPermission('statuses.manage'))->toBeTrue()
        ->and(Status::query()->count())->toBe(15)
        ->and(Status::query()->where('key', 'work_in_progress')->value('color'))->toBe('#123abc')
        ->and(Status::query()->where('is_initial', true)->value('key'))->toBe('new')
        ->and(DB::table('status_transitions')->count())->toBeGreaterThan(20)
        ->and(app(Installation::class)->isComplete())->toBeTrue();

    $this->assertAuthenticatedAs($admin);

    $project = Project::query()->sole();
    expect($project->name)->toBe('Portale')
        ->and(Category::query()->where('project_id', $project->id)->pluck('name')->all())->toBe(['Accesso', 'Fatture'])
        ->and(Settings::get('site.url'))->toBe('https://tracker.example.test')
        ->and(config('app.name'))->toBe('Tracker');

    // Pronto all'uso: si può segnalare subito.
    $this->get(route('tickets.create'))->assertOk()->assertSee('Fatture');
});

it('non permette di completare con stati non validi', function () {
    $component = toStatuses(fillAdmin(Livewire::test(Installer::class)->call('prepareDatabase')));

    $rows = $component->get('rows');
    $component->set('rows.'.rowIndex($rows, 'closed').'.type', 'open')
        ->call('install')
        ->assertHasErrors('rows');

    expect(User::query()->count())->toBe(0)->and(app(Installation::class)->isComplete())->toBeFalse();
});

it('usa lo stesso editor degli stati, in tutte le viste', function () {
    $component = toStatuses(fillAdmin(Livewire::test(Installer::class)->call('prepareDatabase')))
        ->assertSee('Che cosa significa');

    foreach (['mappa' => 'Il percorso di un\'anomalia', 'prova' => 'Posso passarla a', 'tabella' => 'Passaggi tra stati'] as $tab => $text) {
        $component->call('showTab', $tab)->assertSee($text);
    }

    $component->set('rows.4.labels.it', '')->call('install')
        ->assertHasErrors('rows.4.labels.it')
        ->assertSet('step', 'statuses')
        ->assertSet('tab', 'stati')
        ->assertSet('selected', 'preset:feedback');
});

it('torna al passo amministratore se i suoi dati non sono validi', function () {
    $component = toStatuses(fillAdmin(Livewire::test(Installer::class)->call('prepareDatabase')));

    $component->set('email', 'non-email')
        ->call('install')
        ->assertHasErrors('email')
        ->assertSet('step', 'admin');
});

it('dopo il passo amministratore conserva solo l\'hash della password', function () {
    $component = toStatuses(fillAdmin(Livewire::test(Installer::class)->call('prepareDatabase')));

    $component->assertSet('password', '')->assertSet('password_confirmation', '');
    expect(Hash::check('una-password-lunga', $component->get('passwordHash')))->toBeTrue();

    // Tornando indietro non serve riscriverla, a meno di volerla cambiare.
    $component->call('back')->call('back')->call('back')->assertSet('step', 'admin')->set('name', 'Altro nome')->call('confirmAdmin')->assertHasNoErrors()->assertSet('step', 'mail')
        ->call('install')->assertHasNoErrors();

    expect(Hash::check('una-password-lunga', User::query()->sole()->password))->toBeTrue();
});

it('valida i dati dell\'amministratore', function () {
    Livewire::test(Installer::class)
        ->call('prepareDatabase')
        ->call('confirmSite')
        ->set('username', 'con spazi')
        ->set('email', 'non-email')
        ->set('password', 'corta')
        ->call('confirmAdmin')
        ->assertHasErrors(['username', 'name', 'email', 'password'])
        ->assertSet('step', 'admin');
});

it('richiede il codice di installazione se configurato', function () {
    config(['tracker.general.install_token' => 'segreto-123']);

    Livewire::test(Installer::class)
        ->set('token', 'sbagliato')
        ->call('prepareDatabase')
        ->assertHasErrors('token')
        ->assertSet('step', 'requirements')
        ->set('token', 'segreto-123')
        ->call('prepareDatabase')
        ->assertHasNoErrors()
        ->assertSet('step', 'site');
});

it('non è più raggiungibile dopo l\'installazione', function () {
    installTracker();

    $this->get('/install')->assertNotFound();
});

it('blocca un\'installazione concorrente', function () {
    $component = toStatuses(fillAdmin(Livewire::test(Installer::class)->call('prepareDatabase')));

    User::factory()->administrator()->create();

    $component->call('install')->assertHasErrors('install');
    expect(User::query()->count())->toBe(1)->and(Status::query()->count())->toBe(0);
});

it('risponde 503 all\'endpoint MCP prima dell\'installazione', function () {
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json, text/event-stream'])
        ->assertStatus(503);
});

it('toglie gli spazi dai dati dell\'amministratore così poi può accedere', function () {
    $component = fillAdmin(Livewire::test(Installer::class)->call('prepareDatabase'))
        ->set('username', ' admin ')
        ->set('email', ' admin@example.test ')
        ->call('confirmAdmin')
        ->assertHasNoErrors();

    toStatuses($component)->call('install')->assertHasNoErrors();
    auth()->logout();

    expect(User::query()->sole()->username)->toBe('admin');
    $this->post('/login', ['username' => 'admin', 'password' => 'una-password-lunga'])->assertRedirect('/');
});

it('parte nella lingua del browser e propone gli stati con quel nome', function () {
    $this->get('/install', ['Accept-Language' => 'en'])->assertOk()->assertSee('Start the installation')->assertSee('<html lang="en"', false);
    $this->get('/install', ['Accept-Language' => 'fr'])->assertOk()->assertSee('<html lang="en"', false);

    app()->setLocale('en');
    Livewire::test(Installer::class)->assertSet('language', 'en')->assertSet('categories', 'General');
    expect(config('tracker.general.locale'))->toBe('en');
});
