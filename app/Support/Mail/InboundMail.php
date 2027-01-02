<?php

declare(strict_types=1);

namespace App\Support\Mail;

use App\Models\Category;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\AttachmentStore;
use App\Support\Tickets\TicketService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\Message;

/**
 * Email in entrata (mail_reporting del vecchio tracker / plugin EmailReporting):
 * - risposta a una notifica («[Progetto #123]» nell'oggetto) → nota sull'anomalia;
 * - altrimenti → nuova anomalia nel progetto di config/tracker/mail.php.
 * Il mittente deve essere un utente attivo: valgono i suoi permessi, come
 * nell'interfaccia. Gli allegati passano dagli stessi controlli dei caricamenti.
 */
final readonly class InboundMail
{
    public function __construct(private TicketService $tickets, private AttachmentStore $store) {}

    /**
     * @return array{action: 'note'|'ticket'|'ignored', ticket: Ticket|null}
     */
    public function handle(string $raw): array
    {
        $message = Message::from($raw, false);
        // «Sono in ferie», ricevute, mancate consegne: diventerebbero note, che avvisano
        // altri, che rispondono da soli… all'infinito.
        if (self::isAutomatic($message)) {
            return ['action' => 'ignored', 'ticket' => null];
        }
        $from = $message->getHeader('From');
        $email = mb_strtolower(trim($from instanceof AddressHeader ? (string) $from->getEmail() : ''));
        $user = $email === '' ? null : User::query()->whereRaw('lower(email) = ?', [$email])->where('is_active', true)->first();
        if (! $user instanceof User) {
            throw new AuthorizationException(__('Mittente sconosciuto o disattivato: :email', ['email' => $email]));
        }
        if ((bool) config('tracker.mail.require_authentication', true) && blank(config('tracker.mail.authserv_id'))) {
            throw new AuthorizationException(__('Email in entrata non configurate: manca TRACKER_MAIL_IN_AUTHSERV_ID, il nome del proprio server di posta in Authentication-Results.'));
        }
        if ((bool) config('tracker.mail.require_authentication', true) && ! self::authenticated($message, $email)) {
            throw new AuthorizationException(__('Mittente non autenticato dal server di posta (DMARC, DKIM o SPF): :email', ['email' => $email]));
        }

        $subject = trim((string) $message->getSubject());
        $body = self::cleanBody((string) ($message->getTextContent() ?? strip_tags((string) $message->getHtmlContent())));
        $files = $this->files($message);

        try {
            $ticket = $this->replyTarget($user, $subject);
            if ($ticket !== null) {
                // L'email non dice se risponde a una nota privata, e può citarla: se ce ne sono
                // e il mittente le vede, la risposta resta privata (si può rendere pubblica dopo).
                $private = ProjectPermissions::canViewPrivateNotes($user, $ticket->project)
                    && $ticket->notes()->where('is_private', true)->exists();
                $this->tickets->batch(function () use ($user, $ticket, $body, $files, $private): void {
                    $note = $this->tickets->addNote($user, $ticket, $body !== '' ? $body : __('(email senza testo)'), $private);
                    $this->attach($user, $ticket, $files, $note);
                });

                return ['action' => 'note', 'ticket' => $ticket];
            }

            $project = $this->project($user);
            $ticket = $this->tickets->batch(function () use ($user, $project, $subject, $body, $files): Ticket {
                $ticket = $this->tickets->create($user, [
                    'project_id' => $project->id,
                    'category_id' => $this->category($project),
                    'summary' => Str::limit($subject !== '' ? $subject : __('Segnalazione via email'), 128, ''),
                    'description' => $body !== '' ? $body : ($subject !== '' ? $subject : __('(email senza testo)')),
                ]);
                $this->attach($user, $ticket, $files);

                return $ticket;
            });

            return ['action' => 'ticket', 'ticket' => $ticket];
        } finally {
            foreach ($files as $file) {
                @unlink($file->getPathname());
            }
        }
    }

    /**
     * Testo della risposta senza la parte citata («> …», «Il giorno … ha scritto:») e la firma «-- ».
     */
    public static function cleanBody(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = [];
        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^(-- ?|_{5,})$/', rtrim($line)) === 1
                || preg_match('/^(Il giorno .+ ha scritto:|On .+ wrote:|-----\s*(Messaggio originale|Original Message)\s*-----)$/iu', trim($line)) === 1) {
                break;
            }
            if (! str_starts_with(ltrim($line), '>')) {
                $lines[] = rtrim($line);
            }
        }

        return trim(implode("\n", $lines));
    }

    /**
     * Il server di posta ha verificato che il mittente è chi dice di essere?
     * Si legge solo l'Authentication-Results del proprio server (authserv_id, il
     * primo dall'alto): gli altri può scriverli chiunque. Senza authserv_id non si
     * può sapere qual è, quindi non si accetta nulla.
     */
    public static function authenticated(IMessage $message, string $email): bool
    {
        $domain = mb_strtolower((string) substr((string) strrchr($email, '@'), 1));
        $authservId = mb_strtolower(trim((string) config('tracker.mail.authserv_id')));
        if ($domain === '' || $authservId === '') {
            return false;
        }

        $results = null;
        foreach ($message->getAllHeadersByName('Authentication-Results') as $header) {
            $segments = self::resultSegments($header->getRawValue());
            // «mx.azienda.it» oppure «mx.azienda.it 1» (con la versione).
            if ($segments !== [] && strtok($segments[0], ' ') === $authservId) {
                $results = array_slice($segments, 1);
                break;
            }
        }
        if ($results === null) {
            return false;
        }

        $sameDomain = fn (string $d): bool => $d === $domain || str_ends_with($domain, '.'.$d);
        $dmarc = self::passed($results, 'dmarc', 'header.from');
        if ($dmarc !== []) {
            return $sameDomain($dmarc[0]);
        }
        foreach (self::passed($results, 'dkim', 'header.d') as $d) {
            if ($sameDomain($d)) {
                return true;
            }
        }
        foreach (self::passed($results, 'spf', 'smtp.mailfrom') as $from) {
            if ($sameDomain(str_contains($from, '@') ? substr((string) strrchr($from, '@'), 1) : $from)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Parti di un Authentication-Results (RFC 8601) divise da «;», minuscole. I commenti
     * si tolgono e i testi tra virgolette diventano una parola sola: dentro ci può essere
     * l'indirizzo scritto da chi invia, che non deve sembrare un risultato del server.
     *
     * @return list<string>
     */
    private static function resultSegments(string $value): array
    {
        $out = '';
        $comment = 0;
        $quoted = false;
        $length = strlen($value);
        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];
            if ($char === '\\' && ($quoted || $comment > 0)) {
                $i++;
                $out .= $comment > 0 ? '' : '_';
            } elseif ($quoted) {
                $quoted = $char !== '"';
                $out .= $quoted ? (preg_match('/[\w.@+\-]/', $char) === 1 ? $char : '_') : '';
            } elseif ($char === '(') {
                $comment++;
            } elseif ($char === ')' && $comment > 0) {
                $comment--;
                $out .= ' ';
            } elseif ($comment === 0) {
                $quoted = $char === '"';
                $out .= $quoted ? '' : $char;
            }
        }
        // Virgolette o parentesi mai chiuse: non si sa dove finisce il testo altrui.
        if ($quoted || $comment > 0) {
            return [];
        }

        return array_map(static fn (string $part): string => trim((string) preg_replace('/\s+/', ' ', $part)), explode(';', mb_strtolower($out)));
    }

    /**
     * Valori di una proprietà nei risultati «metodo=pass».
     *
     * @param  list<string>  $results
     * @return list<string>
     */
    private static function passed(array $results, string $method, string $property): array
    {
        $values = [];
        foreach ($results as $result) {
            $words = explode(' ', (string) preg_replace('/ ?= ?/', '=', $result));
            if (preg_match('/^'.$method.'(?:\/\d+)?=pass$/', $words[0]) !== 1) {
                continue;
            }
            foreach (array_slice($words, 1) as $word) {
                if (str_starts_with($word, $property.'=')) {
                    $values[] = trim(substr($word, strlen($property) + 1), '<>');
                }
            }
        }

        return $values;
    }

    /** Messaggio scritto da un programma (RFC 3834), non da una persona. */
    private static function isAutomatic(IMessage $message): bool
    {
        $value = static fn (string $name): string => mb_strtolower(trim((string) $message->getHeader($name)?->getRawValue()));
        $auto = $value('Auto-Submitted');

        return ($auto !== '' && preg_match('/^no\b/', $auto) !== 1)
            || in_array($value('Precedence'), ['bulk', 'junk', 'list', 'auto_reply', 'auto-reply'], true)
            || $value('X-Autoreply') !== '' || $value('X-Autorespond') !== ''
            || $value('Return-Path') === '<>';
    }

    private function replyTarget(User $user, string $subject): ?Ticket
    {
        // «[Progetto #123]» di Tracker o «[Progetto 0000123]» del vecchio tracker (7 cifre): «[Errore 500]» non è un'anomalia.
        if (preg_match('/\[[^\]]*?(?|#(\d+)|(?<!\d)(\d{7,}))\]/u', $subject, $m) !== 1) {
            return null;
        }
        $ticket = Ticket::query()->with('project')->find((int) $m[1]);

        return $ticket !== null && ProjectPermissions::canViewTicket($user, $ticket) ? $ticket : null;
    }

    private function project(User $user): Project
    {
        $id = (int) config('tracker.mail.project_id');
        $project = $id > 0 ? Project::query()->find($id) : null;
        if (! $project instanceof Project || ! ProjectPermissions::can($user, $project, 'tickets.report')) {
            throw ValidationException::withMessages(['project' => __('Nessun progetto configurato per le segnalazioni via email, o il mittente non può segnalare in quel progetto.')]);
        }

        return $project;
    }

    private function category(Project $project): ?int
    {
        $name = (string) config('tracker.mail.category');
        $categories = Category::query()->forProject($project->id);

        return ($name !== '' ? (clone $categories)->where('name', $name)->value('id') : null) ?? $categories->orderBy('name')->value('id');
    }

    /**
     * @return list<UploadedFile>
     */
    private function files(IMessage $message): array
    {
        $files = [];
        foreach ($message->getAllAttachmentParts() as $part) {
            $name = trim((string) $part->getFilename());
            if ($name === '' || count($files) >= 10) {
                continue;
            }
            $path = (string) tempnam(sys_get_temp_dir(), 'mail');
            file_put_contents($path, (string) $part->getContent());
            $files[] = new UploadedFile($path, $name, null, null, true);
        }

        return $files;
    }

    /**
     * Allegati rifiutati (estensione, dimensione) o senza permesso vengono saltati: la nota o l'anomalia restano.
     *
     * @param  list<UploadedFile>  $files
     */
    private function attach(User $user, Ticket $ticket, array $files, ?TicketNote $note = null): void
    {
        if (! ProjectPermissions::can($user, $ticket->project, 'attachments.upload')) {
            return;
        }
        foreach ($files as $file) {
            try {
                $this->tickets->attach($user, $ticket, $file, $this->store, $note);
            } catch (ValidationException) {
                continue;
            }
        }
    }
}
