<?php

declare(strict_types=1);

namespace App\Support\Statuses;

use App\Enums\StatusType;
use App\Models\Status;
use App\Models\StatusRole;
use App\Support\Color;
use App\Support\Locales;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * Carica e salva l'insieme completo degli stati come elenco di righe modificabili.
 *
 * Una riga è la forma usata dall'editor (installazione e pannello). Le
 * transizioni puntano all'"uid" della riga, così funzionano anche per stati
 * non ancora salvati.
 *
 * @phpstan-type StatusRow array{
 *     uid: string,
 *     id: int|null,
 *     key: string,
 *     key_auto: bool,
 *     labels: array<string, string|null>,
 *     color: string,
 *     type: string,
 *     is_initial: bool,
 *     is_active: bool,
 *     legacy_id: int|null,
 *     roles: array<int, string>,
 *     next: array<int, string>,
 * }
 */
final class StatusSetRepository
{
    private const string REVISION = 'statuses.revision';

    /**
     * @return array<int, StatusRow>
     */
    public function load(): array
    {
        $statuses = Status::query()->ordered()->with(['nextStatuses', 'roles'])->get();

        return $statuses->map(fn (Status $status): array => [
            'uid' => 'id:'.$status->id,
            'id' => $status->id,
            'key' => $status->key,
            'key_auto' => false,
            'labels' => $this->labelsFor($status->labels),
            'color' => $status->color,
            'type' => $status->type->value,
            'is_initial' => $status->is_initial,
            'is_active' => $status->is_active,
            'legacy_id' => $status->legacy_id,
            'roles' => $status->roles->pluck('role')->values()->all(),
            'next' => $statuses
                ->whereIn('id', $status->nextStatuses->pluck('id'))
                ->map(fn (Status $next): string => 'id:'.$next->id)
                ->values()
                ->all(),
        ])->values()->all();
    }

    public function revision(): int
    {
        return (int) Settings::get(self::REVISION, '0');
    }

    /**
     * Quante anomalie si trovano in ciascuno stato (solo quelli usati).
     *
     * @return array<int, int> id dello stato => numero di anomalie
     */
    public function ticketCounts(): array
    {
        return DB::table('tickets')
            ->groupBy('status_id')
            ->selectRaw('status_id, count(*) as total')
            ->pluck('total', 'status_id')
            ->map(static fn (mixed $total): int => (int) $total)
            ->all();
    }

    public static function inUseMessage(string $status, int $count): string
    {
        return $count === 1
            ? __('Lo stato «:status» non si può eliminare: è usato da 1 anomalia. Spostala in un altro stato oppure disattivalo.', ['status' => $status])
            : __('Lo stato «:status» non si può eliminare: è usato da :count anomalie. Spostale in un altro stato oppure disattivalo.', ['status' => $status, 'count' => $count]);
    }

    /**
     * @return array<string, string>
     */
    public function presets(): array
    {
        return array_map(
            static fn (array $preset): string => __((string) $preset['label']),
            config('tracker.statuses.presets', []),
        );
    }

    /**
     * @return array<int, StatusRow>
     */
    public function fromPreset(?string $name = null): array
    {
        $name ??= (string) config('tracker.statuses.default_preset');
        $preset = config("tracker.statuses.presets.$name");

        if (! is_array($preset)) {
            throw new InvalidArgumentException("Preset di stati sconosciuto: $name");
        }

        $rows = [];

        foreach ($preset['statuses'] as $key => $status) {
            $rows[] = [
                'uid' => 'preset:'.$key,
                'id' => null,
                'key' => (string) $key,
                'key_auto' => false,
                'labels' => $this->labelsFor($status['label'] ?? []),
                'color' => Color::normalize((string) ($status['color'] ?? '')) ?? (string) ($status['color'] ?? ''),
                'type' => (string) ($status['type'] ?? StatusType::Open->value),
                'is_initial' => (bool) ($status['initial'] ?? false),
                'is_active' => (bool) ($status['active'] ?? true),
                'legacy_id' => isset($status['legacy_id']) ? (int) $status['legacy_id'] : null,
                'roles' => array_values(array_unique($status['set_by'] ?? [])),
                'next' => array_map(static fn (string $next): string => 'preset:'.$next, $status['next'] ?? []),
            ];
        }

        return $rows;
    }

    /**
     * @return StatusRow
     */
    public function newRow(): array
    {
        return [
            'uid' => 'new:'.Str::random(10),
            'id' => null,
            'key' => '',
            'key_auto' => true,
            'labels' => $this->labelsFor([]),
            'color' => '#cccccc',
            'type' => StatusType::Open->value,
            'is_initial' => false,
            'is_active' => true,
            'legacy_id' => null,
            'roles' => array_values(array_filter(
                ['developer', 'manager', 'administrator'],
                Roles::exists(...),
            )),
            'next' => [],
        ];
    }

    /**
     * Valida e salva l'intero insieme in un'unica transazione.
     *
     * Le righe assenti vengono eliminate. La chiave e l'id legacy degli stati
     * esistenti non cambiano mai, qualunque valore arrivi dall'editor.
     *
     * @param  array<int, StatusRow>  $rows
     * @param  int|null  $expectedRevision  revisione letta all'apertura dell'editor;
     *                                      null solo durante l'installazione
     *
     * @throws ValidationException
     */
    public function save(array $rows, ?int $expectedRevision): void
    {
        DB::transaction(function () use ($rows, $expectedRevision): void {
            $current = (int) (Settings::getForUpdate(self::REVISION) ?? '0');

            if ($expectedRevision !== null && $current !== $expectedRevision) {
                throw ValidationException::withMessages([
                    'rows' => __('Gli stati sono stati modificati da un altro amministratore. Ricarica la pagina e riprova.'),
                ]);
            }

            $existing = Status::query()->get()->keyBy('id');

            foreach ($rows as $index => $row) {
                if ($row['id'] === null) {
                    continue;
                }

                $status = $existing->get($row['id']) ?? throw ValidationException::withMessages([
                    'rows' => __('Uno degli stati non esiste più. Ricarica la pagina e riprova.'),
                ]);

                // Per gli stati salvati valgono la chiave e il numero del vecchio tracker del
                // database, non quelli arrivati dall'editor: così la validazione
                // controlla i valori che resteranno davvero.
                $rows[$index]['key'] = $status->key;
                $rows[$index]['legacy_id'] = $status->legacy_id;
            }

            StatusSetRules::validate($rows);

            $keptIds = array_values(array_filter(array_column($rows, 'id')));

            $counts = $this->ticketCounts();
            $inUse = $existing->reject(static fn (Status $status): bool => in_array($status->id, $keptIds, true) || ! isset($counts[$status->id]));

            // Il database rifiuterebbe comunque l'eliminazione, ma con un errore illeggibile.
            if ($inUse->isNotEmpty()) {
                throw ValidationException::withMessages(['rows' => $inUse
                    ->map(static fn (Status $status): string => self::inUseMessage($status->label(), $counts[$status->id]))
                    ->values()->all()]);
            }

            Status::query()->whereNotIn('id', $keptIds)->delete();

            $idByUid = [];

            foreach ($rows as $position => $row) {
                $status = $row['id'] === null
                    ? new Status(['key' => $row['key'], 'legacy_id' => $row['legacy_id']])
                    : ($existing->get($row['id']) ?? throw new LogicException("Stato {$row['id']} non trovato"));

                $status->fill([
                    'labels' => $this->labelsFor($row['labels']),
                    'color' => $row['color'],
                    'type' => $row['type'],
                    'position' => $position + 1,
                    'is_initial' => (bool) $row['is_initial'],
                    'is_active' => (bool) $row['is_active'],
                ])->save();

                $idByUid[$row['uid']] = $status->id;
            }

            $statusIds = array_values($idByUid);
            DB::table('status_transitions')->whereIn('from_status_id', $statusIds)->delete();
            StatusRole::query()->whereIn('status_id', $statusIds)->delete();

            $transitions = [];
            $roles = [];

            foreach ($rows as $row) {
                $from = $idByUid[$row['uid']];

                foreach (array_unique($row['next']) as $nextUid) {
                    $transitions[] = ['from_status_id' => $from, 'to_status_id' => $idByUid[$nextUid]];
                }

                foreach (array_unique($row['roles']) as $role) {
                    $roles[] = ['status_id' => $from, 'role' => $role];
                }
            }

            DB::table('status_transitions')->insert($transitions);
            StatusRole::query()->insert($roles);

            Settings::put(self::REVISION, (string) ($current + 1));
        });

        // Gli stati letti in questa richiesta (filtro predefinito, colori) non valgono più.
        ProjectPermissions::flush();
    }

    /**
     * Allinea le etichette alle lingue configurate, scartando quelle non previste.
     *
     * @param  array<string, mixed>  $labels
     * @return array<string, string|null>
     */
    private function labelsFor(array $labels): array
    {
        $result = [];

        foreach (array_keys(Locales::all()) as $locale) {
            $value = trim((string) ($labels[$locale] ?? ''));
            $result[$locale] = $value === '' ? null : $value;
        }

        // Il nome principale è nella lingua predefinita: se manca (lingua cambiata dopo), vale quello che c'è.
        $result[Locales::default()] ??= array_values(array_filter($result))[0] ?? null;

        return $result;
    }
}
