<?php

declare(strict_types=1);

namespace App\Support\Mcp;

use App\Mcp\Tools\TrackerTool;
use App\Mcp\TrackerServer;
use Illuminate\Support\Collection;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use ReflectionClass;

/** Strumenti del server MCP descritti a una persona. */
final class ToolCatalog
{
    /** Cosa fa ogni strumento, detto a una persona: le descrizioni del server sono scritte per l'AI. */
    private const HELP = [
        'current-user' => 'Sapere per conto di chi lavora e con quali permessi',
        'list-projects' => 'Vedere i progetti, con categorie e versioni',
        'list-statuses' => 'Vedere gli stati possibili di un\'anomalia',
        'list-users' => 'Vedere le persone a cui si può assegnare un\'anomalia',
        'search-tickets' => 'Cercare anomalie, con gli stessi filtri dell\'elenco',
        'get-ticket' => 'Leggere un\'anomalia completa, con note e allegati',
        'get-note-versions' => 'Rileggere le versioni precedenti di una nota',
        'tracker-summary' => 'Vedere quante anomalie ci sono e in che stato',
        'read-attachment' => 'Aprire gli allegati: testi e immagini',
        'create-ticket' => 'Aprire una nuova anomalia',
        'update-ticket' => 'Modificare i campi di un\'anomalia',
        'change-status' => 'Cambiare stato, rispettando il workflow',
        'assign-ticket' => 'Assegnare un\'anomalia o togliere l\'assegnazione',
        'add-note' => 'Scrivere una nota',
        'update-note' => 'Correggere il testo di una nota',
        'manage-tags' => 'Aggiungere e togliere etichette',
        'link-tickets' => 'Collegare due anomalie tra loro',
        'watch-ticket' => 'Seguire un\'anomalia o smettere di seguirla',
        'add-attachment' => 'Allegare un file',
    ];

    /**
     * Strumenti registrati nel server, con nome, descrizione e tipo.
     *
     * @return Collection<int, array{name: string, title: string, description: string, read_only: bool}>
     */
    public static function all(): Collection
    {
        return collect(TrackerServer::toolClasses())->map(function (string $class): array {
            /** @var TrackerTool $tool */
            $tool = app($class);
            // La prima frase intera: il testo per l'AI va a capo anche a metà frase.
            $description = trim((string) preg_replace('/\s+/u', ' ', str_replace('`', '', (string) $tool->description())));
            $first = preg_split('/(?<=\.)\s+(?=\p{Lu})/u', $description, 2) ?: [$description];

            return [
                'name' => $tool->name(),
                'title' => $tool->title(),
                'description' => isset(self::HELP[$tool->name()]) ? (string) __(self::HELP[$tool->name()]) : rtrim($first[0], '.'),
                'read_only' => (new ReflectionClass($class))->getAttributes(IsReadOnly::class) !== [],
            ];
        });
    }

    /**
     * Strumenti che l'amministratore ha lasciato attivi.
     *
     * @return Collection<int, array{name: string, title: string, description: string, read_only: bool}>
     */
    public static function enabled(): Collection
    {
        $disabled = McpSettings::disabledTools();

        return self::all()->reject(fn (array $tool): bool => in_array($tool['name'], $disabled, true))->values();
    }
}
