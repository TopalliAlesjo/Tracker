<?php

use App\Http\Controllers\SystemStatusController;
use App\Jobs\SendWebhook;
use App\Livewire\Admin\WebhookManager;
use App\Models\Category;
use App\Models\Project;
use App\Models\User;
use App\Models\Webhook;
use App\Notifications\TicketAlert;
use App\Support\Statuses\Workflow;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale', 'code' => 'PRT']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->service = app(TicketService::class);
});

it('mette in coda i webhook per gli eventi scelti e mai per le anomalie private', function () {
    Queue::fake();
    Webhook::query()->create(['name' => 'Slack', 'url' => 'https://hooks.example.com/x', 'format' => 'slack', 'events' => ['ticket_created']]);
    Webhook::query()->create(['name' => 'Altro progetto', 'url' => 'https://hooks.example.com/y', 'events' => ['ticket_created'], 'project_id' => Project::query()->create(['name' => 'Altro'])->id]);

    openTicket($this->dev, $this->project, ['summary' => 'Visibile']);
    openTicket($this->dev, $this->project, ['summary' => 'Segreta', 'is_private' => true]);

    Queue::assertPushed(SendWebhook::class, 1);
    Queue::assertPushed(SendWebhook::class, fn (SendWebhook $job) => str_contains($job->payload['text'], 'Visibile') && $job->payload['event'] === 'ticket_created');
});

it('manda le anomalie dei progetti privati solo ai webhook di quel progetto', function () {
    Queue::fake();
    $private = Project::query()->create(['name' => 'Cliente riservato', 'is_private' => true]);
    Webhook::query()->create(['name' => 'Tutti', 'url' => 'https://hooks.example.com/all', 'events' => ['ticket_created']]);
    $own = Webhook::query()->create(['name' => 'Suo', 'url' => 'https://hooks.example.com/own', 'events' => ['ticket_created'], 'project_id' => $private->id]);

    openTicket($this->dev, $private, ['summary' => 'Riservata']);

    Queue::assertPushed(SendWebhook::class, 1);
    Queue::assertPushed(SendWebhook::class, fn (SendWebhook $job) => $job->webhookId === $own->id);
});

it('firma il corpo del webhook JSON e registra l\'esito', function () {
    Http::fake(['hooks.example.com/*' => Http::response('ok', 200)]);
    $hook = Webhook::query()->create(['name' => 'Firmato', 'url' => 'https://hooks.example.com/json', 'secret' => 'segreto', 'events' => ['ticket_created']]);

    (new SendWebhook($hook->id, ['event' => 'ticket_created', 'text' => 'x']))->handle();

    Http::assertSent(fn ($request) => $request->hasHeader('X-Tracker-Signature', 'sha256='.hash_hmac('sha256', $request->body(), 'segreto')));
    expect($hook->fresh()->last_status)->toBe(200);
});

it('gestisce i webhook solo dall\'amministratore e solo verso http(s)', function () {
    $this->actingAs($this->dev)->get('/admin/webhooks')->assertForbidden();
    Livewire\Livewire::actingAs($this->admin)->test(WebhookManager::class)
        ->call('create')->set('name', 'X')->set('url', 'file:///etc/passwd')->call('save')->assertHasErrors('url')
        ->set('url', 'https://hooks.example.com/z')->call('save')->assertHasNoErrors();
    expect(Webhook::query()->value('url'))->toBe('https://hooks.example.com/z');
});

it('collega i commit alle anomalie e risolve con «fixes»', function () {
    $mentioned = openTicket($this->dev, $this->project, ['summary' => 'Citata']);
    $fixed = openTicket($this->dev, $this->project, ['summary' => 'Corretta']);
    // Uno stato raggiungibile dallo sviluppatore secondo il workflow del preset.
    $target = app(Workflow::class)->targetsFor($this->dev, $fixed->status, 'developer')->first();
    config(['tracker.git.secret' => 'git-segreto', 'tracker.git.username' => 'dev', 'tracker.git.fix_status' => $target->key]);

    $payload = json_encode(['ref' => 'refs/heads/main', 'repository' => ['full_name' => 'acme/portale'], 'commits' => [
        ['id' => 'abc1234567890', 'message' => "Sistemato il login, vedi #{$mentioned->id}. Fixes PRT-{$fixed->id}", 'url' => 'https://git.example.com/c/abc', 'author' => ['name' => 'Mario']],
    ]]);
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'git-segreto')];

    $this->call('POST', '/git/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=sbagliata'], $payload)->assertNotFound();
    $this->call('POST', '/git/webhook', [], [], [], $headers, $payload)->assertOk()->assertJsonCount(2, 'processed');
    // Lo stesso push ripetuto non duplica le note.
    $this->call('POST', '/git/webhook', [], [], [], $headers, $payload)->assertOk()->assertJsonCount(0, 'processed');

    expect($mentioned->notes()->value('body'))->toContain('`abc1234567`')->toContain('acme/portale (main)')
        ->and($mentioned->fresh()->status_id)->toBe($mentioned->status_id)
        ->and($fixed->fresh()->status_id)->toBe($target->id);
});

it('ignora le pull request e applica «fixes» a tutto l\'elenco', function () {
    $a = openTicket($this->dev, $this->project, ['summary' => 'A']);
    $b = openTicket($this->dev, $this->project, ['summary' => 'B']);
    $pr = openTicket($this->dev, $this->project, ['summary' => 'Numero come la PR']);
    $target = app(Workflow::class)->targetsFor($this->dev, $a->status, 'developer')->first();
    config(['tracker.git.secret' => 'git-segreto', 'tracker.git.username' => 'dev', 'tracker.git.fix_status' => $target->key]);

    $payload = json_encode(['ref' => 'refs/heads/main', 'commits' => [
        ['id' => 'aaa1111111111', 'message' => "Merge pull request #{$pr->id} from acme/ramo\n\nFixes #{$a->id}, PRT-{$b->id}"],
        ['id' => 'bbb2222222222', 'message' => "Vedi PR #{$pr->id}; utf-8 e prt-{$pr->id} non sono riferimenti"],
    ]]);
    $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'git-segreto')];

    $this->call('POST', '/git/webhook', [], [], [], $headers, $payload)->assertOk()->assertJsonCount(2, 'processed');
    expect($a->fresh()->status_id)->toBe($target->id)
        ->and($b->fresh()->status_id)->toBe($target->id)
        ->and($pr->notes()->count())->toBe(0);
});

it('mostra lo stato del sistema all\'amministratore', function () {
    $this->actingAs($this->dev)->get('/admin/system')->assertForbidden();
    $this->actingAs($this->admin)->get('/admin/system')->assertOk()
        ->assertSee('Database')->assertSee('Scheduler')->assertSee('mai eseguito');

    Cache::forever(SystemStatusController::HEARTBEAT, now()->toIso8601String());
    $this->get('/admin/system')->assertSee('ultimo battito');
});

it('pulisce i dati di servizio scaduti', function () {
    $ticket = openTicket($this->dev, $this->project);
    $this->dev->notify(new TicketAlert($ticket, 'assigned', 'vecchia'));
    $this->dev->notify(new TicketAlert($ticket, 'assigned', 'recente'));
    $this->dev->notifications()->where('data', 'like', '%vecchia%')->update(['read_at' => now()->subDays(100), 'created_at' => now()->subDays(100)]);
    $this->dev->notifications()->where('data', 'like', '%recente%')->update(['read_at' => now()]);

    $this->artisan('tracker:cleanup --dry-run')->assertSuccessful();
    expect($this->dev->notifications()->count())->toBe(2);
    $this->artisan('tracker:cleanup')->assertSuccessful();
    expect($this->dev->notifications()->count())->toBe(1);
});

it('salva gli allegati sul disco configurato', function () {
    Storage::fake('s3');
    config(['tracker.fields.attachments_disk' => 's3']);
    $ticket = openTicket($this->dev, $this->project);

    $attachment = app(AttachmentStore::class)->store(fakePng('foto.png'), $this->dev, $ticket);
    Storage::disk('s3')->assertExists($attachment->path);
    $this->actingAs($this->dev)->get('/attachments/'.$attachment->id.'/download')->assertOk();
});

it('entra con OpenID Connect solo con un account esistente', function () {
    config(['tracker.sso.issuer' => 'https://id.example.com', 'tracker.sso.client_id' => 'tracker', 'tracker.sso.client_secret' => 's']);
    $user = User::factory()->create(['email' => 'mario@example.com']);
    $nonce = null;
    $idToken = fn (string $nonce, string $sub = 'u1') => 'x.'.rtrim(strtr(base64_encode(json_encode(['iss' => 'https://id.example.com', 'aud' => 'tracker', 'exp' => time() + 300, 'nonce' => $nonce, 'sub' => $sub, 'email' => 'mario@example.com'])), '+/', '-_'), '=').'.y';
    Http::fake([
        'id.example.com/.well-known/*' => Http::response(['issuer' => 'https://id.example.com', 'authorization_endpoint' => 'https://id.example.com/auth', 'token_endpoint' => 'https://id.example.com/token', 'userinfo_endpoint' => 'https://id.example.com/me']),
        'id.example.com/token' => function () use (&$nonce, $idToken) {
            return Http::response(['access_token' => 'a', 'id_token' => $idToken((string) $nonce)]);
        },
        'id.example.com/me' => Http::response(['sub' => 'u1', 'email' => 'MARIO@example.com', 'email_verified' => true]),
    ]);

    $this->get('/login')->assertSee('Accedi con l');
    $location = $this->get('/login/sso')->assertRedirect()->headers->get('Location');
    expect($location)->toStartWith('https://id.example.com/auth?')->toContain('code_challenge_method=S256');
    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

    $this->get('/login/sso/callback?code=c&state=sbagliato')->assertRedirect('/login');
    $this->assertGuest();
    $this->get('/login/sso');
    $state = session('sso.state');
    $nonce = session('sso.nonce');
    $this->get('/login/sso/callback?code=c&state='.$state)->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->preferences['sso_sub'])->toBe('u1');
});

it('rifiuta l\'accesso singolo con email non verificata o identità diversa', function () {
    config(['tracker.sso.issuer' => 'https://id.example.com', 'tracker.sso.client_id' => 'tracker', 'tracker.sso.client_secret' => 's']);
    $user = User::factory()->create(['email' => 'mario@example.com']);
    $nonce = null;
    $sub = 'u1';
    $userinfo = ['email' => 'mario@example.com'];
    Http::fake([
        'id.example.com/.well-known/*' => Http::response(['issuer' => 'https://id.example.com', 'authorization_endpoint' => 'https://id.example.com/auth', 'token_endpoint' => 'https://id.example.com/token', 'userinfo_endpoint' => 'https://id.example.com/me']),
        'id.example.com/token' => function () use (&$nonce, &$sub) {
            return Http::response(['access_token' => 'a', 'id_token' => 'x.'.rtrim(strtr(base64_encode(json_encode(['iss' => 'https://id.example.com', 'aud' => 'tracker', 'exp' => time() + 300, 'nonce' => $nonce, 'sub' => $sub])), '+/', '-_'), '=').'.y']);
        },
        'id.example.com/me' => function () use (&$sub, &$userinfo) {
            return Http::response(['sub' => $sub] + $userinfo);
        },
    ]);
    $attempt = function () use (&$nonce) {
        $this->get('/login/sso');
        $nonce = session('sso.nonce');

        return $this->get('/login/sso/callback?code=c&state='.session('sso.state'));
    };

    // Il provider non dice se l'email è verificata: rifiutata, salvo fiducia esplicita.
    $attempt()->assertRedirect('/login');
    $this->assertGuest();
    config(['tracker.sso.trust_unverified_email' => true]);
    $attempt()->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
    auth()->logout();

    // Un'altra identità del provider con la stessa email non entra.
    $sub = 'u2';
    $userinfo = ['email' => 'mario@example.com', 'email_verified' => true];
    $attempt()->assertRedirect('/login');
    $this->assertGuest();
});

it('scarica gli allegati con lettere accentate nel nome', function () {
    Storage::fake('local');
    $ticket = openTicket($this->dev, $this->project);
    $attachment = app(AttachmentStore::class)->store(fakePng('schermata attività.png'), $this->dev, $ticket);

    $inline = $this->actingAs($this->dev)->get('/attachments/'.$attachment->id)->assertOk()->headers->get('Content-Disposition');
    expect($inline)->toStartWith('inline;')->toContain("filename*=utf-8''schermata%20attivit%C3%A0.png");
});

it('mostra nell\'elenco da dove viene una categoria comune', function () {
    $global = Category::query()->create(['name' => 'Generale', 'project_id' => null]);
    $own = Category::query()->create(['name' => 'Generale', 'project_id' => $this->project->id]);
    openTicket($this->dev, $this->project, ['category_id' => $global->id, 'summary' => 'Con comune']);
    openTicket($this->dev, $this->project, ['category_id' => $own->id, 'summary' => 'Con propria']);

    $this->actingAs($this->dev)->get('/tickets?project_id='.$this->project->id)->assertOk()
        ->assertSeeInOrder(['Con propria', 'Generale', 'Con comune', 'Generale', '(comune)']);
});

it('nell\'elenco mostra assegnatario e, con tutti i progetti, il progetto prima della categoria', function () {
    $ticket = openTicket($this->dev, $this->project, ['summary' => 'Senza assegnatario']);
    $other = openTicket($this->dev, Project::query()->create(['name' => 'Secondo progetto']), ['summary' => 'Assegnata']);
    app(TicketService::class)->assign($this->dev, $other, $this->dev->id);

    $html = $this->actingAs($this->dev)->get('/tickets')->assertOk()
        ->assertSeeInOrder(['Assegnata a', 'Progetto', 'Categoria'])
        ->assertSee('non assegnata')
        ->assertSee('Secondo progetto')
        ->getContent();
    expect(substr_count($html, 'class="person-chip"'))->toBeGreaterThanOrEqual(1);
});
