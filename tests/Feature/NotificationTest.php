<?php

use App\Models\Project;
use App\Models\User;
use App\Notifications\DailyDigest;
use App\Notifications\TicketNotification;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    installTracker();
    Notification::fake();
    $this->project = Project::query()->create(['name' => 'Portale']);
    $this->dev = User::factory()->role('developer')->create(['all_projects' => true, 'username' => 'dev']);
    $this->service = app(TicketService::class);
});

it('avvisa subito chi viene menzionato, non chi scrive', function () {
    $client = clientOf($this->project, [], ['username' => 'cliente']);
    $ticket = openTicket($client, $this->project);

    $this->service->addNote($this->dev, $ticket, 'Ciao @cliente, ci serve un esempio. Anche `@dev` nel codice non conta.');

    Notification::assertSentTo($client, TicketNotification::class, fn ($n) => $n->event === 'mentioned');
    Notification::assertNotSentTo($this->dev, TicketNotification::class);
});

it('non avvisa delle note private chi non può leggerle', function () {
    $client = clientOf($this->project, [], ['username' => 'cliente']);
    $ticket = openTicket($client, $this->project);

    $this->service->addNote($this->dev, $ticket, 'Privata per @cliente', private: true);

    Notification::assertNotSentTo($client, TicketNotification::class);
    expect(DB::table('notification_digest_items')->count())->toBe(0);
});

it('avvisa l\'assegnatario e accumula il resto nel riepilogo', function () {
    $client = clientOf($this->project);
    $ticket = openTicket($client, $this->project);

    $this->service->update($this->dev, $ticket, ['handler_id' => $this->dev->id]);
    Notification::assertNotSentTo($this->dev, TicketNotification::class); // si è assegnato da solo

    $other = User::factory()->role('developer')->create(['all_projects' => true]);
    $this->service->update($other, $ticket->fresh(), ['handler_id' => $other->id]);
    $this->service->update($other, $ticket->fresh(), ['handler_id' => $this->dev->id]);
    Notification::assertSentTo($this->dev, TicketNotification::class, fn ($n) => $n->event === 'assigned');

    // Nota: il segnalatore la riceve nel riepilogo (predefinito per note_added).
    $this->service->addNote($this->dev, $ticket->fresh(), 'Risolto in sviluppo');
    expect(DB::table('notification_digest_items')->where('user_id', $client->id)->where('event', 'note_added')->exists())->toBeTrue();

    $this->artisan('tracker:send-digest')->assertSuccessful();
    Notification::assertSentTo($client, DailyDigest::class, fn ($n) => $n->tickets[0]['ticket_id'] === $ticket->id);
    expect(DB::table('notification_digest_items')->count())->toBe(0);
});

it('rispetta le preferenze dell\'utente', function () {
    $client = clientOf($this->project, [], ['username' => 'cliente', 'notification_settings' => ['mentioned' => 'never']]);
    $ticket = openTicket($client, $this->project);

    $this->service->addNote($this->dev, $ticket, '@cliente prova');

    Notification::assertNotSentTo($client, TicketNotification::class);
});

it('non avvisa utenti disattivati', function () {
    $client = clientOf($this->project, [], ['username' => 'cliente']);
    $ticket = openTicket($client, $this->project);
    $client->update(['is_active' => false]);

    $this->service->addNote($this->dev, $ticket, '@cliente prova');

    Notification::assertNotSentTo($client, TicketNotification::class);
});

it('salva le preferenze dal profilo', function () {
    $this->actingAs($this->dev)->post('/account/preferences', [
        'default_project' => 0, 'refresh_delay' => 30, 'redirect_delay' => 2, 'bugnote_order' => 'ASC',
        'timezone' => 'Europe/Rome', 'font_family' => 'Open Sans',
        'notifications' => ['note_added' => 'immediate', 'ticket_created' => 'digest'],
    ])->assertRedirect('/account/preferences');

    expect($this->dev->fresh()->notificationMode('note_added'))->toBe('immediate')
        ->and($this->dev->fresh()->notificationMode('ticket_created'))->toBe('digest');
});
