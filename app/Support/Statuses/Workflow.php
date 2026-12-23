<?php

declare(strict_types=1);

namespace App\Support\Statuses;

use App\Enums\StatusType;
use App\Models\Status;
use App\Models\User;
use App\Support\Roles;
use App\Support\Tickets\TicketService;
use Illuminate\Database\Eloquent\Collection;

/**
 * Unico punto che decide in quali stati un utente può portare un ticket.
 * Pagine, componenti e API devono passare da qui.
 *
 * @phpstan-import-type StatusRow from StatusSetRepository
 */
final class Workflow
{
    public function initial(): ?Status
    {
        return Status::query()->where('is_initial', true)->where('is_active', true)->first();
    }

    /**
     * Stati raggiungibili da $from per l'utente, nell'ordine configurato.
     * $role: ruolo nel progetto del ticket; se null quello dell'utente.
     *
     * @return Collection<int, Status>
     */
    public function targetsFor(User $user, Status $from, ?string $role = null): Collection
    {
        $role ??= $user->role;

        return $from->nextStatuses()
            ->where('statuses.is_active', true)
            ->whereHas('roles', fn ($query) => $query->where('role', $role))
            ->orderBy('statuses.position')
            ->get();
    }

    /**
     * $role: ruolo dell'utente nel progetto del ticket (ProjectPermissions::roleIn).
     */
    public function canMove(User $user, Status $from, Status $to, ?string $role = null): bool
    {
        return $this->targetsFor($user, $from, $role)->contains('id', $to->id);
    }

    /**
     * Come targetsFor(), ma sulle righe dell'editor non ancora salvate: per ogni
     * altro stato attivo dice se il passaggio è permesso e che cosa manca. Conta
     * anche i limiti di TicketService::changeStatus() sulle anomalie non aperte.
     *
     * @param  array<int, StatusRow>  $rows
     * @return array<string, array{allowed: bool, transition: bool, role: bool, limit: 'reopen'|'readonly'|null}> per uid, nell'ordine configurato
     */
    public static function preview(array $rows, string $fromUid, string $role): array
    {
        $from = array_find($rows, static fn (array $row): bool => $row['uid'] === $fromUid);
        $result = [];

        foreach ($rows as $row) {
            if ($from === null || ! $row['is_active'] || $row['uid'] === $fromUid) {
                continue;
            }

            $transition = in_array($row['uid'], $from['next'], true);
            $allowedRole = in_array($role, $row['roles'], true);
            $limit = self::limit((string) $from['type'], (string) $row['type'], $role);
            $result[$row['uid']] = ['allowed' => $transition && $allowedRole && $limit === null, 'transition' => $transition, 'role' => $allowedRole, 'limit' => $limit];
        }

        return $result;
    }

    /**
     * Permesso del ruolo che manca oltre al workflow. Chi ha segnalato l'anomalia
     * può riaprirla se la configurazione lo consente: dipende dalla persona, non dal ruolo.
     *
     * @return 'reopen'|'readonly'|null
     */
    private static function limit(string $from, string $to, string $role): ?string
    {
        $type = StatusType::tryFrom($from);

        return match (true) {
            $type === null || $type === StatusType::Open => null,
            $to === StatusType::Open->value => Roles::allows($role, 'tickets.reopen') || (bool) config('tracker.fields.allow_reporter_reopen', true) ? null : 'reopen',
            $to === StatusType::Resolved->value => TicketService::isReadOnlyType($type) && ! Roles::allows($role, 'tickets.update_readonly') ? 'readonly' : null,
            default => null,
        };
    }
}
