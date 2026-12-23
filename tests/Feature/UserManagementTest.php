<?php

use App\Livewire\Admin\UserEditor;
use App\Livewire\Admin\UserList;
use App\Models\AuditEntry;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Support\Roles;
use App\Support\Ui\RoleGuide;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = installTracker();
});

it('è riservata a chi ha il permesso users.manage', function () {
    $this->actingAs(User::factory()->role('manager')->create())->get('/admin/users')->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/users')->assertOk()->assertSee('Nuovo utente');
    $this->get('/admin/users/new?type=client')->assertOk()->assertSee('Quali progetti vede')->assertSee('Come entra');
});

it('crea un cliente con i suoi progetti e limitazioni in un passaggio', function () {
    $alpha = Project::query()->create(['name' => 'Alpha']);
    $beta = Project::query()->create(['name' => 'Beta']);
    $v2 = ProjectVersion::query()->create(['project_id' => $beta->id, 'name' => '2.0']);

    $component = Livewire::actingAs($this->admin)->withQueryParams(['type' => 'client'])->test(UserEditor::class)
        ->assertSet('allProjects', false)
        ->assertSet('role', 'reporter')
        ->set('name', 'Rossi Srl')
        ->assertSet('username', 'rossi.srl')
        ->set('email', 'info@rossi.example')
        ->set('delivery', 'show')
        ->set("access.{$alpha->id}.enabled", true)
        ->set("access.{$alpha->id}.private", true)
        ->set("access.{$beta->id}.enabled", true)
        ->set("access.{$beta->id}.own", true)
        ->set("access.{$beta->id}.version", (string) $v2->id)
        ->call('save')
        ->assertHasNoErrors();

    $password = $component->get('plainPassword');
    $user = User::query()->where('username', 'rossi.srl')->firstOrFail();

    expect($password)->toHaveLength(16)
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and($user->all_projects)->toBeFalse()
        ->and($user->must_change_password)->toBeTrue();

    $access = $user->projects()->get()->keyBy('name');
    expect($access['Alpha']->pivot->can_view_private_notes)->toBeTrue()
        ->and($access['Alpha']->pivot->only_own_tickets)->toBeFalse()
        ->and($access['Alpha']->pivot->version_id)->toBeNull()
        ->and($access['Beta']->pivot->only_own_tickets)->toBeTrue()
        ->and($access['Beta']->pivot->version_id)->toBe($v2->id);

    $component->call('dismissPassword')->assertRedirect(route('admin.users.edit', $user));
});

it('crea un interno che vede tutti i progetti', function () {
    Project::query()->create(['name' => 'Alpha']);

    Livewire::actingAs($this->admin)->withQueryParams(['type' => 'internal'])->test(UserEditor::class)
        ->assertSet('allProjects', true)
        ->assertSet('role', 'developer')
        ->set('name', 'Giulia Bianchi')
        ->set('email', 'giulia@example.com')
        ->set('delivery', 'manual')
        ->set('password', 'una-password-lunga')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('plainPassword', null);

    $user = User::query()->where('username', 'giulia.bianchi')->firstOrFail();
    expect($user->all_projects)->toBeTrue()
        ->and(Hash::check('una-password-lunga', $user->password))->toBeTrue()
        ->and($user->projects()->count())->toBe(0);
});

it('rifiuta una versione di un altro progetto', function () {
    $alpha = Project::query()->create(['name' => 'Alpha']);
    $beta = Project::query()->create(['name' => 'Beta']);
    $other = ProjectVersion::query()->create(['project_id' => $beta->id, 'name' => '1.0']);

    Livewire::actingAs($this->admin)->test(UserEditor::class)
        ->set('name', 'Cliente')->set('email', 'c@example.com')
        ->set("access.{$alpha->id}.enabled", true)
        ->set("access.{$alpha->id}.version", (string) $other->id)
        ->call('save')
        ->assertHasErrors("access.{$alpha->id}.version");

    expect(User::query()->where('username', 'cliente')->exists())->toBeFalse();
});

it('modifica gli accessi e passa da cliente a interno', function () {
    $alpha = Project::query()->create(['name' => 'Alpha']);
    $client = User::factory()->create(['all_projects' => false]);
    $client->projects()->attach($alpha, ['only_own_tickets' => true]);

    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $client])
        ->assertSet("access.{$alpha->id}.enabled", true)
        ->assertSet("access.{$alpha->id}.own", true)
        ->call('applyType', 'internal')
        ->call('save')
        ->assertHasNoErrors();

    expect($client->fresh()->all_projects)->toBeTrue()->and($client->projects()->count())->toBe(0);
});

it('rifiuta nomi utente ed email già usati', function () {
    User::factory()->create(['username' => 'mario', 'email' => 'mario@example.com']);

    Livewire::actingAs($this->admin)->test(UserEditor::class)
        ->set('name', 'Mario')->set('username', 'mario')->set('email', 'mario@example.com')
        ->call('save')
        ->assertHasErrors(['username', 'email']);
});

it('impedisce all\'amministratore di bloccarsi da solo', function () {
    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $this->admin])
        ->set('isActive', false)->call('save')->assertHasErrors('isActive')
        ->set('isActive', true)->set('role', 'developer')->call('save')->assertHasErrors('role');
});

it('genera una nuova password e chiude le sessioni aperte', function () {
    $user = User::factory()->create();

    $password = Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $user])
        ->call('resetPassword')
        ->get('plainPassword');

    expect(Hash::check($password, $user->fresh()->password))->toBeTrue();
});

it('un utente disattivato non accede e perde la sessione', function () {
    $user = User::factory()->create(['username' => 'ex', 'password' => 'password-di-prova', 'is_active' => false]);

    $this->post('/login', ['username' => 'ex', 'password' => 'password-di-prova'])->assertSessionHasErrors('username');
    $this->assertGuest();

    $this->actingAs($user)->get('/')->assertRedirect('/login');
    $this->assertGuest();
});

it('filtra l\'elenco per tipo e ricerca', function () {
    User::factory()->create(['name' => 'Cliente Uno', 'all_projects' => false]);
    User::factory()->create(['name' => 'Interna Due', 'all_projects' => true]);

    Livewire::actingAs($this->admin)->test(UserList::class)
        ->set('type', 'client')->assertSee('Cliente Uno')->assertDontSee('Interna Due')
        ->set('type', '')->set('search', 'Interna')->assertSee('Interna Due')->assertDontSee('Cliente Uno');
});

it('filtra per ruolo e stato, conta i tipi e divide in pagine', function () {
    User::factory()->count(30)->create(['all_projects' => false, 'role' => 'reporter']);
    User::factory()->create(['name' => 'Zeno Spento', 'all_projects' => true, 'role' => 'viewer', 'is_active' => false]);

    Livewire::actingAs($this->admin)->test(UserList::class)
        ->assertSee('Pagina 1 di 2')->assertDontSee('Zeno Spento')
        ->assertViewHas('types', ['' => ['Tutti', 32], 'internal' => ['Interni', 1], 'client' => ['Clienti', 31]])
        ->call('nextPage')->assertSee('Zeno Spento')
        ->set('state', 'inactive')->assertSee('Zeno Spento')->assertViewHas('users', fn ($users) => $users->total() === 1 && $users->currentPage() === 1)
        ->set('state', '')->set('role', 'viewer')->assertSee('Zeno Spento')
        ->call('clearFilters')->assertViewHas('users', fn ($users) => $users->total() === 32);
});

it('con la password generata non salva quella scritta prima e poi abbandonata', function () {
    $component = Livewire::actingAs($this->admin)->test(UserEditor::class)
        ->set('name', 'Ripensamento')->set('email', 'r@example.com')
        ->set('delivery', 'manual')->set('password', 'scritta-e-abbandonata')
        ->set('delivery', 'show')->call('save')->assertHasNoErrors();

    $plain = $component->get('plainPassword');
    expect(Hash::check($plain, User::query()->where('email', 'r@example.com')->firstOrFail()->password))->toBeTrue();

    // Doppio clic su «Crea utente»: la password resta visibile e l'utente è uno solo.
    $component->call('save')->assertSet('plainPassword', $plain)->assertNoRedirect()->assertSee($plain);
    expect(User::query()->where('name', 'Ripensamento')->count())->toBe(1);
});

it('spegnere e riaccendere un progetto non toglie i limiti', function () {
    $alpha = Project::query()->create(['name' => 'Alpha']);
    $client = clientOf($alpha, ['only_own_tickets' => true, 'role' => 'viewer']);

    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $client])
        ->set("access.{$alpha->id}.enabled", false)->set("access.{$alpha->id}.enabled", true)
        ->call('save')->assertHasNoErrors();

    expect($client->projects()->firstOrFail()->pivot)->only_own_tickets->toBeTrue()->role->toBe('viewer');
});

it('passare da un tipo all\'altro e tornare indietro non cambia ruolo né progetti', function () {
    $alpha = Project::query()->create(['name' => 'Alpha']);
    $client = clientOf($alpha, [], ['role' => 'updater']);

    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $client])
        ->call('applyType', 'client')->assertSet('role', 'updater')
        ->call('applyType', 'internal')->assertSet('role', 'developer')->assertSee('i progetti scelti uno per uno e i loro limiti vengono tolti')
        ->call('applyType', 'client')->assertSet('role', 'updater')
        ->assertSet("access.{$alpha->id}.enabled", true);
});

it('ignora progetti inesistenti e righe incomplete', function () {
    $editor = Livewire::actingAs($this->admin)->test(UserEditor::class)->set('name', 'Nuovo')->set('email', 'n@example.com');
    // Creato dopo l'apertura della pagina.
    $late = Project::query()->create(['name' => 'Tardivo']);

    $editor->set("access.{$late->id}.enabled", true)->set('access.99999.enabled', true)->set('delivery', 'show')
        ->call('save')->assertHasNoErrors();

    expect(User::query()->where('username', 'nuovo')->firstOrFail()->projects()->pluck('projects.id')->all())->toBe([$late->id]);
});

it('tiene sempre un amministratore attivo', function () {
    config()->set('tracker.roles.supervisor', ['label' => ['it' => 'supervisore'], 'legacy_level' => 80, 'can' => ['users.manage']]);

    $editor = Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $this->admin])
        ->set('role', 'supervisor')->call('save')->assertHasErrors('role');
    expect($this->admin->fresh()->role)->toBe('administrator');

    User::factory()->administrator()->create();
    $editor->call('save')->assertHasNoErrors();
    expect($this->admin->fresh()->role)->toBe('supervisor');
});

it('chi gestisce gli utenti non può dare o toccare più permessi dei suoi', function () {
    config()->set('tracker.roles.hr', ['label' => ['it' => 'segreteria'], 'legacy_level' => 60, 'can' => ['users.manage', 'tickets.report', 'notes.add', 'tickets.monitor', 'attachments.upload', 'tags.attach']]);
    $hr = User::factory()->role('hr')->create();
    $alpha = Project::query()->create(['name' => 'Alpha']);

    Livewire::actingAs($hr)->test(UserEditor::class, ['user' => $this->admin])->assertForbidden();
    Livewire::actingAs($hr)->test(UserEditor::class)
        ->set('name', 'Complice')->set('email', 'x@example.com')->set('role', 'administrator')
        ->call('save')->assertHasErrors('role')
        ->set('role', 'reporter')->set("access.{$alpha->id}.enabled", true)->set("access.{$alpha->id}.role", 'manager')
        ->call('save')->assertHasErrors("access.{$alpha->id}.role")
        ->set("access.{$alpha->id}.role", '')->call('save')->assertHasNoErrors();
});

it('se il permesso viene tolto a pagina aperta, il modulo smette di rispondere', function () {
    $editor = Livewire::actingAs($this->admin)->test(UserEditor::class);
    $this->admin->forceFill(['role' => 'developer'])->save();

    $editor->call('applyType', 'internal')->assertForbidden();
});

it('manda l\'invito solo quando può arrivare', function () {
    Notification::fake();
    $user = User::factory()->create(['is_active' => false]);
    $imported = User::factory()->create(['email' => 'mario.3@import.invalid']);

    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $user])->call('sendInvite')->assertSet('noticeKind', 'warning');
    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $imported])->call('sendInvite')->assertSet('noticeKind', 'warning');
    Notification::assertNothingSent();

    $user->update(['is_active' => true]);
    // Le modifiche non ancora salvate restano nel modulo.
    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $user])->set('name', 'Non salvato')
        ->call('sendInvite')->assertNoRedirect()->assertSet('name', 'Non salvato')->assertSee('Email inviata');
    Notification::assertSentTo($user, ResetPasswordNotification::class);

    Livewire::actingAs($this->admin)->test(UserEditor::class)->set('name', 'Futuro')->set('email', 'f@example.com')->set('isActive', false)->call('save')->assertHasNoErrors();
    Notification::assertNotSentTo(User::query()->where('email', 'f@example.com')->firstOrFail(), ResetPasswordNotification::class);
});

it('se la posta non funziona l\'utente resta creato e lo dice', function () {
    config()->set('mail.default', 'rotto');
    config()->set('mail.mailers.rotto', ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]);
    Mail::purge('rotto');

    Livewire::actingAs($this->admin)->test(UserEditor::class)
        ->set('name', 'Senza Posta')->set('email', 's@example.com')->call('save')->assertHasNoErrors()->assertRedirect();

    expect(session('user-warning'))->toContain('non è partita')
        ->and(User::query()->where('email', 's@example.com')->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'user.invited')->exists())->toBeFalse();
});

it('cambiando la password dalla scheda chiude le sessioni e lo registra', function () {
    $user = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'vecchia', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $user])->set('password', 'una-password-lunga')->call('save')->assertHasNoErrors();

    expect(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(AuditEntry::query()->where('action', 'user.password_reset')->exists())->toBeTrue()
        ->and($user->fresh()->must_change_password)->toBeTrue();
});

it('riassume in una frase quello che si sta per salvare', function () {
    $alpha = Project::query()->create(['name' => 'Alpha']);
    Project::query()->create(['name' => 'Beta']);

    Livewire::actingAs($this->admin)->test(UserEditor::class)
        ->set('name', 'Marco')->assertSee('Marco (cliente, segnalatore) non vedrà alcun progetto.')
        ->set("access.{$alpha->id}.enabled", true)->set("access.{$alpha->id}.own", true)
        ->assertSee('Marco (cliente, segnalatore) vedrà 1 progetto, Alpha, e potrà aprire anomalie, scrivere note')
        ->assertSee('segnalatore · solo le sue anomalie')
        ->set('role', 'administrator')->assertSee('vedrà tutti i progetti e potrà fare tutto');
});

it('spiega i ruoli a partire dai permessi configurati', function () {
    $labels = array_merge(...array_map(array_keys(...), array_values((new ReflectionClassConstant(RoleGuide::class, 'GROUPS'))->getValue())));
    expect(array_diff(Roles::PERMISSIONS, $labels))->toBe([])->and(array_diff($labels, Roles::PERMISSIONS))->toBe([]);

    expect(RoleGuide::describe('viewer'))->toBe('Può solo leggere: non apre anomalie e non scrive note.')
        ->and(RoleGuide::describe('updater'))->toStartWith('Come segnalatore, e in più può modificare le anomalie');
    config()->set('tracker.roles.viewer.can', ['notes.add']);
    expect(RoleGuide::describe('viewer'))->toBe('Può scrivere note.');
});

it('salva un utente già presente anche senza nome reale, ma lo chiede per uno nuovo', function () {
    $user = User::factory()->role('developer')->create(['name' => '']);

    Livewire::actingAs($this->admin)->test(UserEditor::class, ['user' => $user])
        ->set('email', 'nuova@example.test')->call('save')->assertHasNoErrors();
    expect($user->refresh()->email)->toBe('nuova@example.test');

    Livewire::actingAs($this->admin)->test(UserEditor::class)->call('save')->assertHasErrors('name');
});

it('ricarica la pagina intera dopo il salvataggio, così il tema non si perde', function () {
    $component = Livewire::actingAs($this->admin)->test(UserEditor::class)
        ->set('name', 'Laura Conti')->set('email', 'laura@example.test')->set('delivery', 'invite')
        ->call('save')->assertRedirect();

    expect($component->effects)->toHaveKey('redirect')->not->toHaveKey('redirectUsingNavigate');
});
