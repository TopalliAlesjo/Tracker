<?php

declare(strict_types=1);

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Support\Locales;
use App\Support\LocalTime;
use App\Support\Roles;
use Closure;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $username
 * @property string $name
 * @property string $email
 * @property string $role
 * @property bool $all_projects
 * @property bool $is_active
 * @property bool $must_change_password
 * @property string|null $legacy_password
 * @property array<string, string>|null $notification_settings
 * @property Carbon|null $last_login_at
 * @property int|null $legacy_id
 * @property int|null $current_project_id
 * @property array<string, mixed>|null $preferences
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step
 * @property Carbon|null $absent_until
 * @property int|null $substitute_id
 */
#[Fillable(['username', 'name', 'email', 'password', 'role', 'all_projects', 'is_active', 'must_change_password', 'legacy_password', 'notification_settings', 'last_login_at', 'legacy_id', 'current_project_id', 'preferences'])]
#[Hidden(['password', 'legacy_password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $attributes = ['all_projects' => false, 'is_active' => true, 'must_change_password' => false, 'legacy_password' => null, 'notification_settings' => null, 'last_login_at' => null, 'legacy_id' => null, 'current_project_id' => null, 'preferences' => null, 'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'absent_until' => null, 'substitute_id' => null];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'all_projects' => 'boolean',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'notification_settings' => 'array',
            'last_login_at' => 'datetime',
            'current_project_id' => 'integer',
            'preferences' => 'array',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
            'absent_until' => 'date',
            'substitute_id' => 'integer',
        ];
    }

    /**
     * Progetti assegnati esplicitamente, con le limitazioni di accesso.
     *
     * @return BelongsToMany<Project, $this, ProjectAccess>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->using(ProjectAccess::class)
            ->withPivot(['id', 'role', 'can_view_private_notes', 'only_own_tickets', 'version_id'])
            ->withTimestamps();
    }

    /** Assente oggi (fino ad absent_until compreso). */
    public function isAbsent(): bool
    {
        // Utenti caricati con poche colonne (elenchi): l'assenza non è nota.
        if (! array_key_exists('absent_until', $this->getAttributes())) {
            return false;
        }

        return $this->absent_until !== null && $this->absent_until->toDateString() >= LocalTime::now()->toDateString();
    }

    /**
     * Dopo un cambio di password chi era entrato con la vecchia resta fuori:
     * chiude le sessioni (tranne quella indicata) e revoca le chiavi AI e API.
     *
     * @return int chiavi revocate
     */
    public function revokeAccess(?string $exceptSession = null): int
    {
        DB::table('sessions')->where('user_id', $this->id)
            ->when($exceptSession !== null, fn ($q) => $q->where('id', '!=', $exceptSession))->delete();

        return (int) $this->tokens()->delete();
    }

    /** Verifica in due passaggi attiva (segreto confermato con un codice). */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * Come ricevere le email per un evento: immediate, digest o never.
     */
    public function notificationMode(string $event): string
    {
        $default = (string) config("tracker.notifications.events.$event.default", 'never');

        return $this->notification_settings[$event] ?? $default;
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function hasPermission(string $permission): bool
    {
        return Roles::allows($this->role, $permission);
    }

    /** Lingua delle pagine e delle email di questo utente (Preferenze → Lingua). */
    public function preferredLocale(): string
    {
        return Locales::valid($this->preferences['account']['language'] ?? null) ?? Locales::default();
    }

    public function roleLabel(): string
    {
        return Roles::label($this->role);
    }

    /**
     * Modifica le preferenze partendo da quelle salvate in questo momento, non da
     * quelle lette a inizio richiesta: due pagine aperte insieme non si cancellano
     * le modifiche a vicenda.
     *
     * @param  Closure(array<string, mixed>): array<string, mixed>  $change
     */
    public function updatePreferences(Closure $change): void
    {
        $preferences = DB::transaction(function () use ($change): array {
            $row = self::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $row->forceFill(['preferences' => $change($row->preferences ?? [])])->save();

            return $row->preferences ?? [];
        });

        $this->setAttribute('preferences', $preferences);
        $this->syncOriginalAttribute('preferences');
    }
}
