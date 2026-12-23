<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Mcp\Tools\AddAttachment;
use App\Mcp\Tools\AddNote;
use App\Mcp\Tools\AssignTicket;
use App\Mcp\Tools\ChangeStatus;
use App\Mcp\Tools\CreateTicket;
use App\Mcp\Tools\CurrentUser;
use App\Mcp\Tools\GetNoteVersions;
use App\Mcp\Tools\GetTicket;
use App\Mcp\Tools\LinkTickets;
use App\Mcp\Tools\ListProjects;
use App\Mcp\Tools\ListStatuses;
use App\Mcp\Tools\ListUsers;
use App\Mcp\Tools\ManageTags;
use App\Mcp\Tools\ReadAttachment;
use App\Mcp\Tools\SearchTickets;
use App\Mcp\Tools\TrackerSummary;
use App\Mcp\Tools\TrackerTool;
use App\Mcp\Tools\UpdateNote;
use App\Mcp\Tools\UpdateTicket;
use App\Mcp\Tools\WatchTicket;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * Server MCP di Tracker, esposto su /mcp (routes/ai.php).
 *
 * Ogni strumento agisce come l'utente proprietario del token: per decidere cosa
 * può vedere o fare usa gli stessi controlli dell'interfaccia (Workflow, ruoli).
 * Per aggiungere uno strumento: una classe in app/Mcp/Tools, registrata qui sotto.
 */
#[Name('Tracker')]
#[Version('1.0.0')]
#[Instructions(<<<'MD'
    Tracker è il gestionale delle segnalazioni (ticket/anomalie).
    Agisci con i permessi dell'utente proprietario del token: vedi e fai solo ciò che può fare lui nell'interfaccia.

    Come lavorare:
    1. `current-user` dice chi sei; `list-projects` i progetti, le categorie e cosa puoi fare in ognuno.
    2. Per trovare ticket usa `search-tickets` (filtri per stato, assegnatario, testo…); per i dettagli `get-ticket`.
       `get-ticket` → `you_can` dice cosa puoi fare su quel ticket, compresi gli stati raggiungibili.
    3. Per modificare: `create-ticket`, `update-ticket`, `change-status`, `assign-ticket`, `add-note`, `update-note`,
       `manage-tags`, `link-tickets`, `watch-ticket`, `add-attachment`. `get-note-versions` mostra i testi precedenti di una nota. Ogni modifica va in cronologia e notifica le persone coinvolte.
    4. `tracker-summary` dà i numeri (per stato, priorità, assegnatario, ritardi) senza scorrere gli elenchi.

    Regole: gli stati si indicano con la chiave (es. `resolved`) o il nome; priorità e gravità con il nome italiano
    (es. "alta", "maggiore"); gli utenti con il nome utente (o "me"). Le note private sono visibili solo ai ruoli
    autorizzati. I testi accettano Markdown, #123 per citare un ticket e @utente per menzionare.
    Prima di cambiare stato o assegnare, controlla `you_can`; se uno strumento risponde con un errore, leggi il messaggio:
    dice cosa correggere. Includi sempre il link (`url`) quando riferisci un ticket all'utente.
    MD)]
final class TrackerServer extends Server
{
    /** Tutti gli strumenti in una pagina: alcuni client non chiedono le successive. */
    public int $defaultPaginationLength = 50;

    protected array $tools = [
        CurrentUser::class,
        ListProjects::class,
        ListStatuses::class,
        ListUsers::class,
        SearchTickets::class,
        GetTicket::class,
        GetNoteVersions::class,
        TrackerSummary::class,
        ReadAttachment::class,
        CreateTicket::class,
        UpdateTicket::class,
        ChangeStatus::class,
        AssignTicket::class,
        AddNote::class,
        UpdateNote::class,
        ManageTags::class,
        LinkTickets::class,
        WatchTicket::class,
        AddAttachment::class,
    ];

    /**
     * Strumenti con il nome usato da MCP, per la pagina di amministrazione.
     *
     * @return list<class-string<TrackerTool>>
     */
    public static function toolClasses(): array
    {
        return (new \ReflectionClass(self::class))->getProperty('tools')->getDefaultValue();
    }
}
