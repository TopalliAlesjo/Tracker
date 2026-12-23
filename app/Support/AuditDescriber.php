<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AuditEntry;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Webhook;
use App\Support\CustomFields\CustomFields;
use App\Support\Ui\Appearance;
use Illuminate\Support\Collection;

/**
 * Trasforma le righe del registro in frasi: «Elena ha modificato il progetto
 * «Portale»», con i nomi al posto degli id. I nomi si leggono una volta per pagina.
 */
final class AuditDescriber
{
    /** Verbo e oggetto di ogni azione; :s è il nome dell'elemento. */
    private const PHRASES = [
        'user.created' => 'ha creato l\'utente :s',
        'user.updated' => 'ha modificato l\'utente :s',
        'user.access_changed' => 'ha cambiato i progetti accessibili a :s',
        'user.deactivated' => 'ha disattivato l\'utente :s',
        'user.activated' => 'ha riattivato l\'utente :s',
        'user.password_reset' => 'ha generato una nuova password per :s',
        'user.invited' => 'ha inviato l\'invito a :s',
        'user.two_factor_enabled' => 'ha attivato la verifica in due passaggi per :s',
        'user.two_factor_disabled' => 'ha disattivato la verifica in due passaggi per :s',
        'user.two_factor_reset' => 'ha azzerato la verifica in due passaggi di :s',
        'project.created' => 'ha creato il progetto :s',
        'project.updated' => 'ha modificato il progetto :s',
        'category.created' => 'ha aggiunto la categoria :s',
        'category.updated' => 'ha modificato la categoria :s',
        'category.deleted' => 'ha eliminato la categoria :s',
        'version.created' => 'ha aggiunto la versione :s',
        'version.updated' => 'ha modificato la versione :s',
        'version.deleted' => 'ha eliminato la versione :s',
        'statuses.saved' => 'ha salvato stati e workflow',
        'custom_field.created' => 'ha creato il campo personalizzato :s',
        'custom_field.updated' => 'ha modificato il campo personalizzato :s',
        'custom_field.deleted' => 'ha eliminato il campo personalizzato :s',
        'tag.created' => 'ha creato l\'etichetta :s',
        'tag.updated' => 'ha modificato l\'etichetta :s',
        'tag.deleted' => 'ha eliminato l\'etichetta :s',
        'ticket.deleted' => 'ha eliminato l\'anomalia :s',
        'webhook.saved' => 'ha salvato il webhook :s',
        'webhook.deleted' => 'ha eliminato il webhook :s',
        'mcp.enabled' => 'ha acceso l\'accesso AI',
        'mcp.disabled' => 'ha spento l\'accesso AI',
        'mcp.tool_enabled' => 'ha attivato lo strumento AI :s',
        'mcp.tool_disabled' => 'ha disattivato lo strumento AI :s',
        'mcp.token_created' => 'ha creato un token AI per :s',
        'mcp.token_revoked' => 'ha revocato il token AI :s',
        'settings.updated' => 'ha cambiato le impostazioni di Tracker',
        'appearance.updated' => 'ha cambiato i colori di Tracker',
    ];

    /** Azioni che non compie la persona collegata: la frase parte dall'utente interessato. */
    private const PASSIVE = [
        'login.failed' => 'Accesso fallito per :s',
        'login.legacy_password' => 'Password del vecchio tracker convertita per :s',
        'user.two_factor_recovery' => ':s è entrato con un codice di recupero',
    ];

    /** Dettagli in cui cercare il nome quando l'elemento non esiste più. */
    private const NAME_KEYS = ['nome', 'versione', 'categoria', 'summary', 'strumento', 'token', 'login', 'username', 'email'];

    private const LABELS = [
        'username' => 'Nome utente', 'role' => 'Ruolo', 'ruolo' => 'Ruolo', 'all_projects' => 'Vede tutti i progetti', 'email' => 'Email', 'campi' => 'Campi cambiati',
        'prima' => 'Prima', 'dopo' => 'Dopo', 'nome' => 'Nome', 'attivo' => 'Attivo', 'progetto' => 'Progetto', 'project_id' => 'Progetto', 'versione' => 'Versione',
        'categoria' => 'Categoria', 'stati' => 'Numero di stati', 'url' => 'Server', 'server' => 'Server', 'tipo' => 'Tipo', 'valori' => 'Valori salvati eliminati', 'anomalie' => 'Anomalie collegate', 'summary' => 'Riassunto',
        'login' => 'Nome scritto', 'motivo' => 'Motivo', 'rimasti' => 'Codici rimasti', 'strumento' => 'Strumento', 'token' => 'Token', 'utente' => 'Utente',
        'palette' => 'Colori', 'note private' => 'Vede le note private', 'solo suoi' => 'Vede solo le proprie anomalie',
    ];

    private const USER_FIELDS = ['name' => 'nome', 'username' => 'nome utente', 'email' => 'email', 'role' => 'ruolo', 'all_projects' => 'accesso a tutti i progetti'];

    /** @var array<string, array<int, string>> tipo => id => nome */
    private array $names = [];

    /**
     * @param  Collection<int, AuditEntry>  $entries
     */
    public function __construct(Collection $entries)
    {
        $ids = [];
        foreach ($entries as $entry) {
            if ($entry->subject_type !== null && $entry->subject_id !== null) {
                $ids[$entry->subject_type][] = $entry->subject_id;
            }
            foreach (['progetto' => 'Project', 'project_id' => 'Project', 'utente' => 'User'] as $key => $type) {
                if (is_numeric($entry->details[$key] ?? null)) {
                    $ids[$type][] = (int) $entry->details[$key];
                }
            }
            foreach (['prima', 'dopo'] as $key) {
                $accesses = $entry->details[$key] ?? null;
                foreach (is_array($accesses) ? $accesses : [] as $access) {
                    if (is_array($access) && is_numeric($access['versione'] ?? null)) {
                        $ids['ProjectVersion'][] = (int) $access['versione'];
                    }
                }
            }
        }

        foreach ($ids as $type => $list) {
            $list = array_values(array_unique($list));
            $this->names[$type] = match ($type) {
                'User' => User::query()->whereKey($list)->get(['id', 'name', 'username'])->mapWithKeys(fn (User $u): array => [$u->id => $u->name ?: $u->username])->all(),
                'Project' => $this->pluck(Project::query()->whereKey($list)->pluck('name', 'id')),
                'ProjectVersion' => $this->pluck(ProjectVersion::query()->whereKey($list)->pluck('name', 'id')),
                'Category' => $this->pluck(Category::query()->whereKey($list)->pluck('name', 'id')),
                'CustomField' => $this->pluck(CustomField::query()->whereKey($list)->pluck('name', 'id')),
                'Tag' => $this->pluck(Tag::query()->whereKey($list)->pluck('name', 'id')),
                'Webhook' => $this->pluck(Webhook::query()->whereKey($list)->pluck('name', 'id')),
                'Ticket' => $this->pluck(Ticket::query()->whereKey($list)->pluck('summary', 'id')),
                default => [],
            };
        }
    }

    /**
     * La frase, divisa per poter evidenziare chi e che cosa.
     *
     * @return array{actor: string|null, before: string, subject: string|null, after: string, url: string|null}
     */
    public function sentence(AuditEntry $entry): array
    {
        $passive = isset(self::PASSIVE[$entry->action]);
        $phrase = self::PASSIVE[$entry->action] ?? self::PHRASES[$entry->action] ?? null;
        $phrase = $phrase === null ? null : (string) __($phrase);
        $actor = $passive ? null : ($entry->user !== null ? ($entry->user->name ?: $entry->user->username) : (string) __('Il sistema'));
        $subject = $this->subject($entry);

        // Chi agisce su sé stesso: «Elena ha attivato la verifica in due passaggi».
        if (! $passive && $entry->subject_type === 'User' && $entry->subject_id === $entry->user_id && $phrase !== null) {
            $phrase = match ($entry->action) {
                'user.updated' => __('ha modificato il proprio profilo'),
                'mcp.token_created' => __('ha creato un token AI per sé'),
                'user.two_factor_enabled' => __('ha attivato la verifica in due passaggi'),
                'user.two_factor_disabled' => __('ha disattivato la verifica in due passaggi'),
                default => $phrase,
            };
        }
        if ($phrase === null) {
            // Azione non ancora prevista qui: etichetta breve, mai un codice nudo.
            $phrase = '— '.Audit::label($entry->action).($subject !== null ? ': :s' : '');
        }

        /** @var string $phrase */
        [$before, $after] = array_pad(explode(':s', $phrase, 2), 2, null);

        return [
            'actor' => $actor,
            'before' => (string) $before,
            'subject' => $after === null ? null : ($subject ?? (string) __('un elemento non più presente')),
            'after' => (string) $after,
            'url' => $this->url($entry),
        ];
    }

    /**
     * Dettagli leggibili: etichetta => valore. Il nome già scritto nella frase non si ripete.
     *
     * @return array<string, string>
     */
    public function details(AuditEntry $entry): array
    {
        $rows = [];
        $subject = $this->subject($entry);
        foreach ($entry->details ?? [] as $key => $value) {
            $text = $this->value((string) $key, $value);
            if ($text === '' || $text === $subject) {
                continue;
            }
            $rows[self::label((string) $key)] = $text;
        }

        return $rows;
    }

    private function subject(AuditEntry $entry): ?string
    {
        if ($entry->subject_type !== null && $entry->subject_id !== null && isset($this->names[$entry->subject_type][$entry->subject_id])) {
            return $this->names[$entry->subject_type][$entry->subject_id];
        }
        foreach (self::NAME_KEYS as $key) {
            $value = $entry->details[$key] ?? null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        // Rinominato e poi eliminato: il nome che aveva è nei dettagli.
        $renamed = $entry->details['dopo'] ?? null;
        if (is_string($renamed) && $renamed !== '') {
            return $renamed;
        }

        return $entry->subject_id !== null ? (string) __('n. :id', ['id' => $entry->subject_id]) : null;
    }

    private function url(AuditEntry $entry): ?string
    {
        if ($entry->subject_id === null || ! isset($this->names[(string) $entry->subject_type][$entry->subject_id])) {
            return null;
        }
        [$permission, $route] = match ($entry->subject_type) {
            'User' => ['users.manage', 'admin.users.edit'],
            'CustomField' => ['custom_fields.manage', 'admin.custom-fields'],
            'Webhook' => ['webhooks.manage', 'admin.webhooks'],
            default => [null, null],
        };
        if ($permission === null || $route === null || ! (auth()->user()?->can($permission) ?? false)) {
            return null;
        }

        return $entry->subject_type === 'User' ? route($route, $entry->subject_id) : route($route, ['id' => $entry->subject_id]);
    }

    private function value(string $key, mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? __('sì') : __('no');
        }
        if ($value === null || $value === '') {
            return in_array($key, ['prima', 'dopo'], true) ? __('nessuno') : '';
        }
        if (is_array($value)) {
            if ($value === []) {
                return __('nessuno');
            }
            if ($key === 'palette' && array_is_list($value)) {
                return implode(' → ', array_map(fn ($p): string => isset(Appearance::PALETTE_LABELS[$p]) ? __(Appearance::PALETTE_LABELS[$p]) : (is_scalar($p) ? (string) $p : ''), $value));
            }
            if (array_is_list($value)) {
                return implode(', ', array_map(fn ($item): string => $this->value('', $item), $value));
            }

            // «Portale (Ruolo: segnalatore); Sito»
            return implode('; ', array_map(function (string|int $name, mixed $item): string {
                if (! is_array($item)) {
                    return self::label((string) $name).': '.$this->value((string) $name, $item);
                }

                return $name.($item === [] ? '' : ' ('.implode(', ', array_map(fn ($k, $v): string => $v === true ? self::label((string) $k) : self::label((string) $k).': '.$this->value((string) $k, $v), array_keys($item), $item)).')');
            }, array_keys($value), $value));
        }

        $text = is_scalar($value) ? (string) $value : '';

        return match ($key) {
            // Le righe vecchie hanno l'indirizzo completo, che per Slack e Teams è una chiave segreta.
            'url' => (string) (parse_url($text, PHP_URL_HOST) ?: $text),
            'role', 'ruolo' => Roles::exists($text) ? Roles::label($text) : $text,
            'tipo' => isset(CustomFields::TYPES[$text]) ? __(CustomFields::TYPES[$text]) : $text,
            'campi' => implode(', ', array_map(fn (string $f): string => __(self::USER_FIELDS[$f] ?? $f), explode(', ', $text))),
            // Un numero è un id; un testo è già il nome, anche se è «2026».
            'progetto', 'project_id' => is_int($value) ? ($this->names['Project'][(int) $value] ?? __('n. :id (eliminato)', ['id' => $text])) : $text,
            'utente' => is_numeric($value) ? ($this->names['User'][(int) $value] ?? __('n. :id (eliminato)', ['id' => $text])) : $text,
            'versione' => is_int($value) ? ($this->names['ProjectVersion'][$value] ?? __('n. :id (eliminata)', ['id' => $text])) : $text,
            // Motivo e stato della versione sono salvati in italiano.
            'motivo', 'stato' => __($text),
            default => $text,
        };
    }

    private static function label(string $key): string
    {
        return isset(self::LABELS[$key]) ? __(self::LABELS[$key]) : ucfirst(str_replace('_', ' ', $key));
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return array<int, string>
     */
    private function pluck(Collection $names): array
    {
        return $names->mapWithKeys(fn (mixed $name, int|string $id): array => [(int) $id => (string) $name])->all();
    }
}
