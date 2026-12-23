<?php

declare(strict_types=1);

namespace App\Support\Tickets;

use App\Models\Project;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Validation\ValidationException;

/**
 * Tempo impiegato sulle note (time_tracking_api.php del vecchio tracker): si scrive
 * «H:MM» o in minuti e si salva in minuti.
 */
final class TimeTracking
{
    public static function enabled(): bool
    {
        return (bool) config('tracker.fields.time_tracking', true);
    }

    public static function canTrack(User $user, Project $project): bool
    {
        return self::enabled() && ProjectPermissions::can($user, $project, 'time.track');
    }

    /** «1:30», «1.5» (ore) o «90» (minuti) → minuti. */
    public static function parse(?string $value, string $field = 'time_tracking'): int
    {
        $value = trim((string) $value);
        if ($value === '') {
            return 0;
        }
        if (preg_match('/^(\d{1,4}):([0-5]?\d)$/', $value, $m) === 1) {
            return (int) $m[1] * 60 + (int) $m[2];
        }
        if (preg_match('/^\d{1,6}$/', $value) === 1) {
            return (int) $value;
        }
        if (preg_match('/^\d{1,4}[.,]\d{1,2}$/', $value) === 1) {
            return (int) round((float) str_replace(',', '.', $value) * 60);
        }

        throw ValidationException::withMessages([$field => __('Tempo non valido: scrivi ore:minuti (es. 1:30) o i minuti.')]);
    }

    public static function format(int $minutes): string
    {
        return intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
