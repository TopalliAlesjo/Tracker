<?php

declare(strict_types=1);

namespace App\Support\Import;

use App\Enums\StatusType;
use App\Support\Statuses\StatusSetRepository;
use Illuminate\Support\Str;

/**
 * Stati di Tracker proposti a chi arriva dal vecchio tracker: l'insieme che somiglia di
 * più al suo, con in aggiunta gli stati personali che l'insieme non prevede.
 *
 * @phpstan-import-type StatusRow from StatusSetRepository
 * @phpstan-import-type SourceStatus from LegacySource
 */
final class LegacyStatusRows
{
    public const STANDARD = 'tracker_standard';

    /** Da questi numeri in su il vecchio tracker considera l'anomalia risolta e chiusa. */
    private const RESOLVED = 80;

    private const CLOSED = 90;

    public function __construct(private StatusSetRepository $repository) {}

    /** @param  list<SourceStatus>  $statuses */
    public function suggestPreset(array $statuses): string
    {
        $best = self::STANDARD;
        $bestScore = $this->score(self::STANDARD, $statuses);
        foreach (array_keys($this->repository->presets()) as $preset) {
            // A parità vince l'insieme standard: gli stessi numeri possono avere significati diversi.
            if (($score = $this->score((string) $preset, $statuses)) > $bestScore) {
                [$best, $bestScore] = [(string) $preset, $score];
            }
        }

        return $best;
    }

    /**
     * @param  list<SourceStatus>  $statuses
     * @return array<int, StatusRow>
     */
    public function rows(string $preset, array $statuses): array
    {
        $rows = $this->repository->fromPreset($preset);
        $known = array_filter(array_column($rows, 'legacy_id'), is_int(...));
        $keys = array_column($rows, 'key');
        $added = [];

        foreach ($statuses as $status) {
            $number = $status['number'];
            if (in_array($number, $known, true)) {
                continue;
            }
            $label = $status['name'] !== null ? Str::ucfirst(str_replace('_', ' ', $status['name'])) : "Stato del vecchio tracker $number";
            $key = Str::slug($status['name'] ?? '', '_');
            if ($key === '' || in_array($key, $keys, true) || ! ctype_alpha($key[0])) {
                $key = "legacy_$number";
            }
            $keys[] = $key;
            $row = $this->repository->newRow();
            $row['uid'] = 'legacy:'.$number;
            $row['key'] = $key;
            $row['key_auto'] = false;
            $row['labels'] = array_map(fn (): string => Str::limit($label, 50, ''), $row['labels']);
            $row['color'] = strtolower($status['color'] ?? '#cccccc');
            $row['type'] = ($number >= self::CLOSED ? StatusType::Closed : ($number >= self::RESOLVED ? StatusType::Resolved : StatusType::Open))->value;
            $row['legacy_id'] = $number;
            $added[$number] = $row;
        }

        if ($added === []) {
            return $rows;
        }

        // Gli stati aggiunti si raggiungono da ogni stato aperto e portano a tutti
        // gli altri, come nel workflow predefinito del vecchio tracker.
        $all = [...$rows, ...array_values($added)];
        $uids = array_column($all, 'uid');
        $addedUids = array_column($added, 'uid');
        foreach ($all as $i => $row) {
            if (in_array($row['uid'], $addedUids, true)) {
                $all[$i]['next'] = array_values(array_diff($uids, [$row['uid']]));
            } elseif ($row['type'] === StatusType::Open->value) {
                $all[$i]['next'] = array_values(array_unique([...$row['next'], ...$addedUids]));
            }
        }
        usort($all, fn (array $a, array $b): int => ($a['legacy_id'] ?? 0) <=> ($b['legacy_id'] ?? 0));

        return $all;
    }

    /** @param  list<SourceStatus>  $statuses */
    private function score(string $preset, array $statuses): int
    {
        $keys = array_column($this->repository->fromPreset($preset), 'key', 'legacy_id');
        $score = 0;
        foreach ($statuses as $status) {
            if (isset($keys[$status['number']])) {
                $score += $status['name'] === null || $keys[$status['number']] === $status['name'] ? 2 : 1;
            }
        }

        return $score;
    }
}
