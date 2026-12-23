<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Mail\InboundMail;
use Illuminate\Console\Command;
use Throwable;

/**
 * Legge un'email grezza (MIME) dallo standard input o da --file e la
 * trasforma in anomalia o nota (vedi config/tracker/mail.php).
 */
final class MailIn extends Command
{
    protected $signature = 'tracker:mail-in {--file= : file .eml da leggere al posto dello standard input}';

    protected $description = 'Crea un\'anomalia o una nota da un\'email';

    public function handle(InboundMail $mail): int
    {
        $file = (string) $this->option('file');
        $raw = $file !== '' ? @file_get_contents($file) : stream_get_contents(STDIN);
        if ($raw === false || trim($raw) === '') {
            $this->error('Nessun messaggio da leggere.');

            return self::FAILURE;
        }

        try {
            $result = $mail->handle($raw);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($result['ticket'] === null) {
            $this->info('Messaggio automatico ignorato.');

            return self::SUCCESS;
        }

        $this->info(($result['action'] === 'note' ? 'Nota aggiunta all\'anomalia ' : 'Creata l\'anomalia ').$result['ticket']->displayId());

        return self::SUCCESS;
    }
}
