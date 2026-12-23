<?php

use App\Livewire\Account\ChangePassword;
use App\Livewire\Admin\UserEditor;
use App\Models\AuditEntry;
use App\Models\Project;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = installTracker();
});

it('accetta la password MD5 del vecchio tracker una volta e la converte', function () {
    $user = User::factory()->create(['username' => 'mario', 'legacy_password' => md5('vecchia-password')]);

    $this->post('/login', ['username' => 'mario', 'password' => 'sbagliata'])->assertSessionHasErrors('username');
    $this->post('/login', ['username' => 'mario', 'password' => 'vecchia-password'])->assertRedirect('/');

    $user->refresh();
    expect($user->legacy_password)->toBeNull()
        ->and(Hash::check('vecchia-password', $user->password))->toBeTrue()
        ->and($user->last_login_at)->not->toBeNull()
        ->and(AuditEntry::query()->where('action', 'login.legacy_password')->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'login.failed')->exists())->toBeTrue();
});

it('obbliga a cambiare la password scelta dall\'amministratore', function () {
    $user = User::factory()->create(['password' => 'temporanea-123456', 'must_change_password' => true]);

    $this->actingAs($user)->get('/tickets')->assertRedirect('/account/password');
    $this->actingAs($user)->getJson('/mentions/users')->assertForbidden();

    Livewire::actingAs($user)->test(ChangePassword::class)
        ->set('newPassword', 'temporanea-123456')->set('newPasswordConfirmation', 'temporanea-123456')
        ->call('save')->assertHasErrors('newPassword')
        ->set('newPassword', 'la-mia-nuova-password')->set('newPasswordConfirmation', 'la-mia-nuova-password')
        ->call('save')->assertRedirect(route('home'));

    expect($user->fresh()->must_change_password)->toBeFalse();
    // Livewire::test non passa dal middleware: si riparte da una sessione nuova.
    $this->flushSession();
    $this->actingAs($user->fresh())->get('/tickets')->assertOk();
});

it('cambiando la password chiude le altre sessioni ma non questa', function () {
    $user = User::factory()->create(['password' => 'vecchia-password-1']);

    $this->actingAs($user)->get('/tickets')->assertOk();
    $oldHash = session('password_hash_web');

    $this->post('/account', [
        'email' => $user->email, 'realname' => 'Mario', 'password_current' => 'vecchia-password-1',
        'password' => 'nuova-password-12', 'password_confirm' => 'nuova-password-12',
    ])->assertRedirect('/account');
    $this->get('/tickets')->assertOk();

    // Un'altra sessione aperta con la vecchia password viene chiusa (anche con SESSION_DRIVER=file).
    $this->withSession(['password_hash_web' => $oldHash])->get('/tickets')->assertRedirect('/login');
});

it('chiede la password attuale per cambiare email', function () {
    $user = User::factory()->create(['password' => 'vecchia-password-1', 'email' => 'mario@example.test']);

    $this->actingAs($user)->post('/account', ['email' => 'altro@example.test', 'realname' => 'Mario'])
        ->assertSessionHasErrors('password_current');
    expect($user->fresh()->email)->toBe('mario@example.test');

    $this->actingAs($user)->post('/account', ['email' => 'altro@example.test', 'realname' => 'Mario', 'password_current' => 'vecchia-password-1'])
        ->assertSessionHasNoErrors();
    expect($user->fresh()->email)->toBe('altro@example.test');
});

it('recupera la password via email senza rivelare chi è registrato', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'mario@example.com']);

    $this->post('/forgot-password', ['username' => $user->username, 'email' => 'nessuno@example.com'])->assertSessionHas('status');
    $this->post('/forgot-password', ['username' => 'altro', 'email' => 'mario@example.com'])->assertSessionHas('status');
    Notification::assertNothingSent();
    $this->post('/forgot-password', ['username' => $user->username, 'email' => 'mario@example.com'])->assertSessionHas('status');

    $token = null;
    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use (&$token) {
        $token = $n->token;

        return ! $n->invite;
    });

    $this->get('/reset-password/'.$token.'?email=mario@example.com')->assertOk();
    $this->post('/reset-password', ['token' => $token, 'email' => 'mario@example.com', 'password' => 'nuova-password-lunga', 'password_confirmation' => 'nuova-password-lunga'])
        ->assertRedirect('/login');

    expect(Hash::check('nuova-password-lunga', $user->fresh()->password))->toBeTrue();
});

it('crea un utente con invito via email e registra l\'attività', function () {
    Notification::fake();

    Livewire::actingAs($this->admin)->withQueryParams(['type' => 'client'])->test(UserEditor::class)
        ->set('name', 'Bianchi Spa')->set('email', 'it@bianchi.example')
        ->assertSet('delivery', 'invite')
        ->call('save')->assertHasNoErrors()->assertSet('plainPassword', null);

    $user = User::query()->where('email', 'it@bianchi.example')->firstOrFail();
    expect($user->must_change_password)->toBeFalse();

    Notification::assertSentTo($user, ResetPasswordNotification::class, fn ($n) => $n->invite
        && Password::broker('invites')->tokenExists($user, $n->token)
        && ! Password::broker('users')->tokenExists($user, $n->token));

    expect(AuditEntry::query()->pluck('action')->all())->toContain('user.created', 'user.invited');
});

it('cambia la password dall\'account verificando quella attuale', function () {
    $user = User::factory()->create(['password' => 'password-attuale-1', 'email' => 'io@example.test']);
    $form = ['email' => 'io@example.test', 'realname' => 'Io', 'password' => 'nuova-password-ok', 'password_confirm' => 'nuova-password-ok'];

    $this->actingAs($user)->post('/account', $form + ['password_current' => 'sbagliata'])->assertSessionHasErrors('password_current');
    $this->post('/account', array_merge($form, ['password_current' => 'password-attuale-1', 'password_confirm' => 'diversa-password']))->assertSessionHasErrors('password');
    $this->post('/account', $form + ['password_current' => 'password-attuale-1'])->assertRedirect('/account');

    expect(Hash::check('nuova-password-ok', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->name)->toBe('Io');
});

it('invia una Content-Security-Policy con nonce sugli script', function () {
    $response = $this->actingAs($this->admin)->get('/');
    $csp = (string) $response->headers->get('Content-Security-Policy');

    preg_match("/'nonce-([^']+)'/", $csp, $m);
    expect($csp)->toContain("default-src 'self'")->toContain("object-src 'none'")->toContain("frame-ancestors 'none'")
        ->and($m[1] ?? null)->not->toBeNull();
    $response->assertSee('nonce="'.$m[1].'"', false);
    expect($response->getContent())->not->toContain('onclick=');
});

it('mostra il registro attività solo all\'amministratore', function () {
    $this->actingAs(User::factory()->role('manager')->create())->get('/admin/audit')->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/audit')->assertOk()->assertSee('Registro attività');
});

it('assegna un ruolo diverso per progetto e copia gli accessi da un altro utente', function () {
    $alpha = Project::query()->create(['name' => 'Alpha']);
    $source = clientOf($alpha, ['role' => 'updater', 'only_own_tickets' => true]);

    Livewire::actingAs($this->admin)->withQueryParams(['type' => 'client'])->test(UserEditor::class)
        ->set('copyFrom', (string) $source->id)->call('copyAccess')
        ->assertSet("access.{$alpha->id}.enabled", true)
        ->assertSet("access.{$alpha->id}.role", 'updater')
        ->assertSet("access.{$alpha->id}.own", true)
        ->set('name', 'Collega')->set('email', 'collega@example.com')->set('delivery', 'show')
        ->call('save')->assertHasNoErrors();

    $copy = User::query()->where('email', 'collega@example.com')->firstOrFail();
    expect(ProjectPermissions::roleIn($copy, $alpha))->toBe('updater')
        ->and(ProjectPermissions::can($copy, $alpha, 'tickets.update'))->toBeTrue()
        ->and(ProjectPermissions::onlyOwnTickets($copy, $alpha))->toBeTrue();
});
