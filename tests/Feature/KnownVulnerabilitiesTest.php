<?php

use App\Models\Project;
use App\Models\SavedFilter;
use App\Models\Tag;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Storage;

/*
 * Vulnerabilità note del vecchio tracker (CVE 2024-2026): ognuna ha un test che
 * verifica che in Tracker non si ripresenti.
 */

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
});

// CVE-2025-46556: note di lunghezza eccessiva.
it('rifiuta note troppo lunghe anche nelle azioni di gruppo', function () {
    $ticket = openTicket($this->dev, $this->project);

    $this->actingAs($this->dev)->post('/tickets/bulk/apply', [
        'action' => 'EXT_ADD_NOTE', 'bug_arr' => [$ticket->id], 'bugnote_text' => str_repeat('a', 65536),
    ])->assertSessionHasErrors('bugnote_text');

    expect($ticket->notes()->count())->toBe(0);
});

it('limita il numero di file caricati in una chiamata API', function () {
    Storage::fake('local');
    $ticket = openTicket($this->dev, $this->project);
    $token = $this->dev->createToken('api', ['api'])->plainTextToken;
    $files = array_fill(0, 11, ['name' => 'a.txt', 'content' => base64_encode('x')]);

    $this->json('POST', "/api/rest/issues/{$ticket->id}/files", ['files' => $files], ['Authorization' => $token])
        ->assertUnprocessable();

    expect($ticket->attachments()->count())->toBe(0);
});

// CVE-2024-23830 e CVE-2024-34077: link nelle email costruiti con l'Host della richiesta.
it('costruisce i link con APP_URL e non con l\'header Host', function () {
    config(['app.url' => 'https://tracker.example.it']);
    (new AppServiceProvider(app()))->boot();

    $this->get('/login', ['Host' => 'attaccante.example'])
        ->assertOk()
        ->assertDontSee('attaccante.example');

    $mail = (new ResetPasswordNotification('codice'))->toMail($this->dev);
    expect($mail->actionUrl)->toStartWith('https://tracker.example.it/');
});

// CVE-2025-47776: confronto delle password con conversione automatica dei tipi.
it('non accetta password diverse con hash MD5 «magici» 0e…', function () {
    // md5('240610708') e md5('QNKCDZO') valgono entrambi 0 se confrontati con ==.
    User::factory()->create(['username' => 'mario', 'legacy_password' => md5('240610708')]);

    $this->post('/login', ['username' => 'mario', 'password' => 'QNKCDZO'])->assertSessionHasErrors('username');
    $this->assertGuest();
});

// CVE-2025-62520 e CVE-2024-45792: dati di progetti non visibili.
it('non lascia eliminare i filtri pubblici di progetti che non si vedono', function () {
    $other = Project::query()->create(['name' => 'Riservato']);
    $manager = clientOf($this->project, [], ['role' => 'manager']);
    $filter = SavedFilter::query()->create([
        'user_id' => $this->dev->id, 'project_id' => $other->id, 'name' => 'Riservato', 'criteria' => [], 'is_public' => true,
    ]);

    $this->actingAs($manager)->delete("/tickets/filters/{$filter->id}")->assertForbidden();
    expect($filter->fresh())->not->toBeNull();

    $this->actingAs($manager)->get('/tickets/filters')->assertOk()->assertDontSee('Riservato');
});

// CVE-2026-33517: HTML nel nome di un'etichetta mostrato nella conferma di eliminazione.
it('mostra come testo l\'HTML nei nomi di etichette e progetti', function () {
    Tag::query()->create(['name' => '<img src=x onerror=alert(1)>', 'user_id' => $this->admin->id]);
    Project::query()->create(['name' => '<b>Progetto</b>']);

    $this->actingAs($this->admin)->get('/manage/tags')->assertOk()
        ->assertDontSee('<img src=x', false)
        ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);

    $this->actingAs($this->admin)->get('/tickets')->assertOk()->assertDontSee('<b>Progetto</b>', false);
});

// CVE-2026-40596/40597: la CSP non deve permettere script senza nonce.
it('invia una CSP senza unsafe-inline per gli script', function () {
    $csp = (string) $this->actingAs($this->admin)->get('/tickets')->headers->get('Content-Security-Policy');

    expect($csp)->toContain("script-src 'self' 'nonce-")
        ->and($csp)->not->toMatch("/script-src[^;]*'unsafe-inline'/")
        ->and($csp)->toContain("object-src 'none'")
        ->and($csp)->toContain("base-uri 'self'");
});
