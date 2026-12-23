<?php

declare(strict_types=1);

namespace App\Support\Mail;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;

/**
 * Prova un server di posta prima di salvarlo. Gli errori arrivano come eccezioni.
 */
class SmtpProbe
{
    /**
     * Collegamento, cifratura e accesso, senza spedire nulla.
     *
     * @param  array<string, mixed>  $mailer
     */
    public function connect(array $mailer): void
    {
        $transport = Mail::build($mailer)->getSymfonyTransport();
        if ($transport instanceof SmtpTransport) {
            $transport->start();
            $transport->stop();
        }
    }

    /** @param  array<string, mixed>  $mailer */
    public function send(array $mailer, string $fromAddress, string $fromName, string $to): void
    {
        Mail::build($mailer)->send(
            ['mail.test', 'mail.text'],
            ['textLines' => [__('Se leggi questo messaggio, Tracker riesce a spedire le email.'), __('Inviti, recupero password e notifiche partiranno da questo indirizzo.')]],
            fn (Message $message) => $message->from($fromAddress, $fromName)->to($to)->subject(__('Prova di invio da Tracker')),
        );
    }
}
