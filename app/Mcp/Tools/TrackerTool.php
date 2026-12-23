<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Mcp\McpSettings;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;

/**
 * Base degli strumenti di Tracker: si possono disattivare da Gestisci → AI e MCP
 * e agiscono sempre come l'utente del token, con i controlli dell'interfaccia.
 */
abstract class TrackerTool extends Tool
{
    public function shouldRegister(): bool
    {
        return McpSettings::toolEnabled($this->name());
    }

    protected function actor(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw ValidationException::withMessages(['user' => 'Utente non autenticato.']);
        }

        return $user;
    }

    /**
     * Ticket visibile all'utente; per gli altri la risposta è la stessa di un
     * ticket inesistente, così l'AI non scopre ticket che l'utente non vede.
     */
    protected function ticket(User $user, mixed $id): Ticket
    {
        $ticket = is_numeric($id) ? Ticket::query()->with(['project', 'status', 'category', 'handler', 'reporter'])->find((int) $id) : null;
        if (! $ticket instanceof Ticket || ! ProjectPermissions::canViewTicket($user, $ticket)) {
            throw ValidationException::withMessages(['id' => sprintf('Ticket #%s non trovato o non visibile.', is_scalar($id) ? (string) $id : '?')]);
        }

        return $ticket;
    }

    /**
     * Progetto visibile per id, codice (es. "PRT") o nome, senza distinguere maiuscole.
     */
    protected function project(User $user, mixed $ref): Project
    {
        $ref = is_array($ref) ? ($ref['id'] ?? $ref['code'] ?? $ref['name'] ?? '') : $ref;
        $text = mb_strtolower(trim(is_scalar($ref) ? (string) $ref : ''));
        $projects = ProjectPermissions::visibleProjectList($user);
        $project = ctype_digit($text) ? $projects->firstWhere('id', (int) $text) : null;
        $project ??= $projects->first(fn (Project $p): bool => $p->code !== null && mb_strtolower($p->code) === $text);
        $project ??= $projects->first(fn (Project $p): bool => mb_strtolower($p->name) === $text);
        if (! $project instanceof Project) {
            throw self::fail('project', sprintf('Progetto «%s» non trovato. Progetti visibili: %s.', trim(is_scalar($ref) ? (string) $ref : ''), $projects->map(fn (Project $p): string => $p->name.($p->code ? ' ('.$p->code.', id '.$p->id.')' : ' (id '.$p->id.')'))->implode(', ')));
        }

        return $project;
    }

    /** Scadenza scritta dall'AI: vuota = nessuna, scritta male = errore (non una scadenza tolta in silenzio). */
    protected static function dueDate(?string $value): ?Carbon
    {
        $date = LocalTime::parse($value);
        if ($date === null && trim((string) $value) !== '') {
            throw self::fail('due_date', sprintf('due_date «%s» non è una data valida: usa «AAAA-MM-GG HH:MM» o «AAAA-MM-GG».', $value));
        }

        return $date;
    }

    protected static function fail(string $field, string $message): ValidationException
    {
        return ValidationException::withMessages([$field => $message]);
    }
}
