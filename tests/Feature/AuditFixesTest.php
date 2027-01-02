<?php

use App\Livewire\Account\ChangePassword;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Support\Mail\InboundMail;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\IssueFilter;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/*
 * Problemi trovati dal controllo di sicurezza del gennaio 2027: ognuno ha un test
 * che verifica che non si ripresenti.
 */

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'email' => 'dev@example.com']);
});

/** Stato di un componente nella pagina, come lo conserva il browser. */
function auditSnapshot(TestResponse $page, string $component): string
{
    preg_match_all('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $found);
    foreach ($found[1] as $raw) {
        $json = html_entity_decode($raw, ENT_QUOTES);
        if (str_contains(json_decode($json, true)['memo']['name'], $component)) {
            return $json;
        }
    }

    throw new RuntimeException("Componente $component non trovato");
}

/**
 * Aggiornamento inviato dal browser: a differenza di Livewire::test() passa dai middleware.
 *
 * @param  array<string, mixed>  $updates
 */
function auditUpdate(string $snapshot, array $updates, string $method): TestResponse
{
    app('auth')->forgetGuards();

    return test()->withHeaders(['X-Livewire' => '1', 'Accept' => 'application/json'])->postJson(app('livewire')->getUpdateUri(), ['components' => [[
        'snapshot' => $snapshot,
        'updates' => (object) $updates,
        'calls' => [['method' => $method, 'params' => [], 'metadata' => (object) []]],
    ]]]);
}

function auditLogin(string $username, string $password): void
{
    app('auth')->forgetGuards();
    session()->flush();
    test()->withHeaders(['Accept' => 'text/html'])->post('/login', ['username' => $username, 'password' => $password])->assertRedirect();
    app('auth')->forgetGuards();
}

function auditMail(string $from, string $subject, string $body): string
{
    return "From: $from\r\nSubject: $subject\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n$body";
}

it('blocca gli aggiornamenti Livewire di un amministratore disattivato', function () {
    $boss = User::factory()->administrator()->create(['username' => 'boss', 'password' => 'boss-password-12']);
    auditLogin('boss', 'boss-password-12');
    $create = auditSnapshot($this->get('/admin/users/new')->assertOk(), 'user-editor');
    $own = auditSnapshot($this->get('/admin/users/'.$boss->id)->assertOk(), 'user-editor');
    $new = fn (string $name): array => ['name' => $name, 'username' => $name, 'email' => $name.'@example.com', 'role' => 'administrator', 'allProjects' => true, 'delivery' => 'show'];

    // Finché è attivo la pagina funziona.
    auditUpdate($create, $new('primo'), 'save')->assertOk();
    expect(User::query()->where('username', 'primo')->exists())->toBeTrue();

    User::query()->whereKey($boss->id)->update(['is_active' => false]);
    auditUpdate($own, ['isActive' => true], 'save');
    expect($boss->fresh()->is_active)->toBeFalse();

    // Di nuovo con una sessione valida: il primo rifiuto l'ha chiusa.
    User::query()->whereKey($boss->id)->update(['is_active' => true]);
    auditLogin('boss', 'boss-password-12');
    User::query()->whereKey($boss->id)->update(['is_active' => false]);
    auditUpdate($create, $new('secondo'), 'save');
    expect(User::query()->where('username', 'secondo')->exists())->toBeFalse();
});

it('nega ogni permesso agli utenti disattivati', function () {
    expect(Gate::forUser($this->admin)->allows('users.manage'))->toBeTrue();
    $this->admin->forceFill(['is_active' => false])->save();
    expect(Gate::forUser($this->admin)->allows('users.manage'))->toBeFalse();
});

it('non cambia la password senza quella attuale con il modulo di un altro account', function () {
    User::factory()->create(['username' => 'nuovo', 'password' => 'nuovo-password-12', 'must_change_password' => true]);
    $victim = User::factory()->create(['username' => 'vittima', 'password' => 'vittima-password-12']);
    auditLogin('nuovo', 'nuovo-password-12');
    $form = auditSnapshot($this->get('/account/password')->assertOk(), 'change-password');
    $chosen = ['newPassword' => 'scelta-da-altri-1', 'newPasswordConfirmation' => 'scelta-da-altri-1'];

    auditLogin('vittima', 'vittima-password-12');
    auditUpdate($form, $chosen, 'save')->assertForbidden();
    expect(Hash::check('vittima-password-12', $victim->fresh()->password))->toBeTrue();

    // Il cambio obbligatorio continua a funzionare, anche attraverso i middleware.
    auditLogin('nuovo', 'nuovo-password-12');
    auditUpdate($form, $chosen, 'save')->assertOk();
    $changed = User::query()->where('username', 'nuovo')->sole();
    expect(Hash::check('scelta-da-altri-1', $changed->password))->toBeTrue()->and($changed->must_change_password)->toBeFalse();
});

it('rifiuta il cambio obbligatorio già completato in un\'altra scheda', function () {
    $user = User::factory()->create(['must_change_password' => true]);
    $form = Livewire::actingAs($user)->test(ChangePassword::class)->set('newPassword', 'una-nuova-password')->set('newPasswordConfirmation', 'una-nuova-password');
    $user->forceFill(['must_change_password' => false])->save();
    $form->call('save')->assertForbidden();
});

it('tiene private le risposte via email quando la conversazione ha note private', function () {
    config(['tracker.mail.require_authentication' => false]);
    $client = clientOf($this->project, [], ['email' => 'cliente@example.com']);
    $ticket = openTicket($client, $this->project);
    $reply = function (string $from, string $body) use ($ticket): TicketNote {
        app(InboundMail::class)->handle(auditMail($from, 'Re: [Portale #'.$ticket->id.'] Problema', $body));

        return TicketNote::query()->latest('id')->firstOrFail();
    };

    // Senza note private la risposta è pubblica, come prima.
    expect($reply('dev@example.com', 'Ci guardo')->is_private)->toBeFalse();

    app(TicketService::class)->addNote($this->admin, $ticket, 'Solo per noi', true);
    $private = $reply('dev@example.com', "D'accordo\r\n\r\nDa: Tracker\r\nOggetto: nota\r\n\r\nSolo per noi");
    expect($private->is_private)->toBeTrue()->and(ProjectPermissions::canViewNote($client, $private))->toBeFalse();
    $this->actingAs($client)->get('/tickets/'.$ticket->id)->assertOk()->assertSee('Ci guardo')->assertDontSee('Solo per noi');

    // Chi non vede le note private scrive note pubbliche e non scopre che ce ne sono.
    expect($reply('cliente@example.com', 'Grazie')->is_private)->toBeFalse();
});

it('non copia i campi personalizzati che non si possono leggere nell\'originale', function () {
    $target = Project::query()->create(['name' => 'Interno']);
    $field = CustomField::query()->create(['name' => 'Margine', 'type' => 'string', 'read_role' => 'developer', 'write_role' => 'developer', 'display_report' => true]);
    $field->projects()->attach([$this->project->id => ['sequence' => 0], $target->id => ['sequence' => 0]]);
    // Segnalatore nel progetto di partenza, sviluppatore in quello di arrivo.
    $user = clientOf($this->project);
    $user->projects()->attach($target, ['role' => 'developer']);
    ProjectPermissions::flush();
    $ticket = openTicket($this->dev, $this->project);
    CustomFieldValue::query()->create(['custom_field_id' => $field->id, 'ticket_id' => $ticket->id, 'value' => 'VALORE-RISERVATO']);
    $clone = "/tickets/new?m_id={$ticket->id}&project_id={$target->id}";

    $this->actingAs($user)->get($clone)->assertOk()->assertSee('Margine')->assertDontSee('VALORE-RISERVATO');
    $this->post('/tickets/bulk/apply', ['action' => 'COPY', 'bug_arr' => [$ticket->id], 'project_id' => $target->id])->assertRedirect(route('tickets.index'));
    expect(Ticket::query()->where('project_id', $target->id)->sole()->customValues()->count())->toBe(0);

    // Chi lo legge in entrambi i progetti continua a copiarlo.
    $this->actingAs($this->dev)->get($clone)->assertOk()->assertSee('VALORE-RISERVATO');
    $copy = app(TicketService::class)->copy($this->dev, $ticket, $target, app(AttachmentStore::class));
    expect($copy->customValues()->pluck('value')->all())->toBe(['VALORE-RISERVATO']);
});

it('legge i progetti del filtro con un numero fisso di query', function () {
    $child = Project::query()->create(['name' => 'Figlio', 'parent_id' => $this->project->id]);
    $grandchild = Project::query()->create(['name' => 'Nipote', 'parent_id' => $child->id]);
    $other = Project::query()->create(['name' => 'Altro']);
    $tickets = array_map(fn (Project $p): int => openTicket($this->dev, $p)->id, [$this->project, $child, $grandchild, $other]);
    $found = fn (array $ids): array => IssueFilter::query($this->dev, ['project_id' => $ids])->pluck('tickets.id')->sort()->values()->all();

    expect($found([$this->project->id]))->toBe(array_slice($tickets, 0, 3))
        ->and($found([$child->id]))->toBe(array_slice($tickets, 1, 2))
        ->and($found([$grandchild->id, $other->id]))->toBe(array_slice($tickets, 2, 2))
        ->and($found([99999]))->toBe([])
        ->and($found([IssueFilter::ANY]))->toBe($tickets);

    DB::enableQueryLog();
    expect($found([$this->project->id, ...range(1000, 5000)]))->toBe(array_slice($tickets, 0, 3))
        ->and(count(DB::getQueryLog()))->toBeLessThan(10);
});

it('limita i valori di ogni campo del filtro', function () {
    $filter = IssueFilter::normalize([
        'handler_id' => range(1, 5000),
        'project_id' => range(1, 5000),
        'version' => array_map(fn (int $n): string => 'v'.$n, range(1, 5000)),
    ]);

    expect($filter['handler_id'])->toHaveCount(IssueFilter::MAX_VALUES)
        ->and($filter['project_id'])->toHaveCount(IssueFilter::MAX_VALUES)
        ->and($filter['version'])->toHaveCount(IssueFilter::MAX_VALUES);
});

it('accetta posta e webhook Git senza token CSRF anche fuori dai test', function () {
    config(['tracker.mail.token' => 'segreto-mail', 'tracker.mail.require_authentication' => false, 'tracker.mail.project_id' => $this->project->id,
        'tracker.git.secret' => 'segreto-git', 'tracker.git.username' => $this->dev->username]);
    // Laravel salta il controllo CSRF nei test: qui deve valere come in produzione.
    app()->detectEnvironment(fn (): string => 'production');

    $this->post('/login', ['username' => 'x', 'password' => 'y'])->assertStatus(419);

    $mail = auditMail('dev@example.com', 'Arrivata via HTTP', 'Testo');
    $this->call('POST', '/mail/inbound', [], [], [], ['HTTP_X_TRACKER_TOKEN' => 'sbagliato'], $mail)->assertNotFound();
    $this->call('POST', '/mail/inbound', [], [], [], ['HTTP_X_TRACKER_TOKEN' => 'segreto-mail'], $mail)->assertCreated();

    $push = (string) json_encode(['ref' => 'refs/heads/main', 'commits' => []]);
    $sign = fn (string $secret): array => ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $push, $secret)];
    $this->call('POST', '/git/webhook', [], [], [], $sign('sbagliato'), $push)->assertNotFound();
    $this->call('POST', '/git/webhook', [], [], [], $sign('segreto-git'), $push)->assertOk();
});
