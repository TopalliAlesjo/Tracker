<?php

use App\Models\User;

beforeEach(fn () => installTracker());

it('accede con nome utente o email', function () {
    $user = User::factory()->create(['username' => 'mario', 'email' => 'mario@example.test', 'password' => 'password-di-prova']);

    $this->post('/login', ['username' => 'mario', 'password' => 'password-di-prova'])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);

    $this->post('/logout')->assertRedirect('/login');
    $this->assertGuest();

    $this->post('/login', ['username' => 'mario@example.test', 'password' => 'password-di-prova'])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
});

it('rifiuta credenziali errate e limita i tentativi', function () {
    User::factory()->create(['username' => 'mario', 'password' => 'password-di-prova']);

    foreach (range(1, 5) as $attempt) {
        $this->post('/login', ['username' => 'mario', 'password' => 'sbagliata'])->assertSessionHasErrors(['username']);
    }

    $this->post('/login', ['username' => 'mario', 'password' => 'password-di-prova'])->assertSessionHasErrors('username');
    $this->assertGuest();
});

it('apre il riepilogo personale dopo l\'accesso, senza Gestisci per i clienti', function () {
    $this->actingAs(User::factory()->create())->get('/')
        ->assertOk()
        ->assertSee('Riepilogo personale')
        ->assertSee('Segnalate da me')
        ->assertDontSee('Gestisci');
});

it('chiede prima il nome utente e poi la password, come il vecchio tracker', function () {
    $this->get('/login')->assertOk()->assertSee('Nome utente')->assertDontSee('type="password"', false);

    $this->post('/login/password', ['username' => 'chiunque'])
        ->assertOk()
        ->assertSee("Inserisci la password per 'chiunque'")
        ->assertSee('Mantienimi collegata/o')
        ->assertSee("Consenti l'uso della sessione solo da questo indirizzo IP.");
});

it('mostra l\'errore del vecchio tracker senza dire se l\'utente esiste', function () {
    User::factory()->create(['username' => 'mario', 'password' => 'password-di-prova']);

    foreach (['mario', 'nessuno'] as $name) {
        $this->post('/login', ['username' => $name, 'password' => 'sbagliata'])
            ->assertRedirect(route('login', ['username' => $name]))
            ->assertSessionHasErrors(['username' => "L'account potrebbe essere stato disabilitato o bloccato oppure potresti aver immesso un nome e/o una password errata."]);
    }
});

it('con «sessione sicura» chiude la sessione se cambia l\'indirizzo IP', function () {
    $user = User::factory()->create(['username' => 'mario', 'password' => 'password-di-prova']);

    $this->post('/login', ['username' => 'mario', 'password' => 'password-di-prova', 'secure_session' => '1'])->assertRedirect('/');
    $this->get('/')->assertOk();

    $this->withServerVariables(['REMOTE_ADDR' => '10.9.8.7'])->get('/')->assertRedirect('/login');
    $this->assertGuest();
    expect($user->fresh()->is_active)->toBeTrue();
});

it('chiede di nuovo la password per Gestisci dopo 5 minuti', function () {
    $admin = User::query()->where('username', 'admin')->sole();
    $this->be($admin);

    $this->withSession(['auth.password_confirmed_at' => time() - 301])->get('/manage')->assertRedirect(route('password.confirm'));
    $this->get(route('password.confirm'))->assertOk()->assertSee('Autenticazione')->assertSee('la tua sessione è scaduta');

    $this->post(route('password.confirm.store'), ['password' => 'sbagliata'])->assertSessionHasErrors('password');
    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect(route('manage'));
    $this->get('/manage')->assertOk()->assertSee('Informazioni sul sito');
});

it('limita anche i tentativi su molti account dallo stesso indirizzo', function () {
    foreach (range(1, 20) as $attempt) {
        $this->post('/login', ['username' => "utente$attempt", 'password' => 'sbagliata']);
    }

    User::factory()->create(['username' => 'mario', 'password' => 'password-di-prova']);

    $this->post('/login', ['username' => 'mario', 'password' => 'password-di-prova'])->assertSessionHasErrors('username');
    $this->assertGuest();
});

it('impedisce di incorporare le pagine in altri siti', function () {
    $this->get('/login')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});
