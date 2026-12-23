<?php

use App\Models\Project;
use App\Models\User;
use App\Notifications\DailyDigest;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\TicketNotification;
use App\Support\Mail\SmtpProbe;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->admin = installTracker();
    Notification::fake();
    $this->project = Project::query()->create(['name' => 'Portale']);
});

it('spedisce ogni email in HTML e testo, con il logo incorporato e in italiano', function () {
    $ticket = openTicket($this->admin, $this->project);
    $mailer = Mail::mailer('array');

    foreach ([
        new TicketNotification($ticket, 'ticket_created', 'Admin ha aperto un nuovo ticket', 'Admin'),
        new DailyDigest([['ticket_id' => $ticket->id, 'ticket_summary' => 'Problema', 'project' => 'Portale', 'lines' => ['Una novità']]]),
        new ResetPasswordNotification('codice', invite: true),
        new ResetPasswordNotification('codice'),
    ] as $notification) {
        $mail = $notification->toMail($this->admin);
        $sent = $mailer->send($mail->view, $mail->data(), fn ($m) => $m->to('a@example.test')->from('t@example.test')->subject($mail->subject));
        $email = $sent->getOriginalMessage();
        $html = (string) $email->getHtmlBody();

        expect($html)->toContain('cid:')->toContain('<html lang="it">')->toContain(e($mail->actionUrl))
            ->not->toContain('Regards')->not->toContain('All rights')->not->toMatch('/(src|background)="https?:/')
            ->and((string) $email->getTextBody())->toContain($mail->actionUrl)->not->toContain('<');
    }
});

it('nelle email il testo degli utenti è formattato e innocuo, con link completi', function () {
    $ticket = openTicket($this->admin, $this->project, ['summary' => '<b>Titolo</b> & co']);
    $note = app(TicketService::class)->addNote($this->admin, $ticket, "**Urgente**, vedi #{$ticket->id}\n<script>alert(1)</script>\n![schermata](/attachments/5)");
    $mail = (new TicketNotification($ticket, 'note_added', 'Admin ha aggiunto una nota', 'Admin', $note->id))->toMail(User::factory()->create());
    $html = (string) $mail->render();

    expect($html)->toContain('<strong>Urgente</strong>')->toContain('href="'.url('/tickets/'.$ticket->id).'"')
        ->toContain('&lt;b&gt;Titolo')->toContain('Immagine: schermata')
        ->not->toContain('<script')->not->toContain('src="/attachments')->not->toContain('href="/');
});

it('anche la prova di invio è in HTML', function () {
    app(SmtpProbe::class)->send(['transport' => 'array'], 't@example.test', 'Tracker', 'a@example.test');
    expect(view('mail.test')->render())->toContain('Le email funzionano');
});
