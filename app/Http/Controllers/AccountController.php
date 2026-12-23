<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Locales;
use App\Support\LocalTime;
use App\Support\Projects\ProjectPermissions;
use App\Support\Roles;
use App\Support\Rss;
use App\Support\Tickets\Columns;
use App\Support\Ui\CurrentProject;
use App\Support\Ui\Navigation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * account_page.php, account_prefs_page.php e account_manage_columns_page.php.
 */
final class AccountController extends Controller
{
    public const FONTS = ['Arial', 'Montserrat', 'Open Sans', 'Poppins', 'Verdana'];

    public function show(Request $request): View
    {
        $user = $this->user($request);
        $current = CurrentProject::get($user);

        return view('account.show', [
            'title' => __('Account'),
            'user' => $user,
            'globalRole' => Roles::label($user->role),
            'projectRole' => Roles::label($current !== null ? ProjectPermissions::roleIn($user, $current) : $user->role),
            'projects' => ProjectPermissions::isUnrestricted($user) ? null : $user->projects()->orderBy('name')->get(),
            'rssUrl' => Rss::url($user, $current?->id),
            'substitutes' => ProjectPermissions::usersAllowedIn(ProjectPermissions::visibleProjectList($user)->pluck('id')->all(), 'tickets.assign')
                ->where('id', '!=', $user->id)->sortBy('name')->values(),
        ]);
    }

    /** Assenza: fino a quando e chi riceve al posto mio le nuove assegnazioni. */
    public function updateAbsence(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'absent_until' => ['nullable', 'date', 'after_or_equal:'.LocalTime::now()->toDateString()],
            'substitute_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true), Rule::notIn([$user->id])],
        ], ['absent_until.after_or_equal' => __('La data di rientro non può essere passata.'), 'substitute_id.not_in' => __('Non puoi sostituire te stesso.')]);

        $user->forceFill([
            'absent_until' => $data['absent_until'] ?? null,
            'substitute_id' => ($data['absent_until'] ?? null) !== null ? ($data['substitute_id'] ?? null) : null,
        ])->save();

        return redirect()->route('account')->with('status', ($data['absent_until'] ?? null) !== null ? __('Assenza salvata.') : __('Assenza annullata.'));
    }

    /** Nuova chiave RSS: gli indirizzi del feed dati finora smettono di funzionare. */
    public function resetRss(Request $request): RedirectResponse
    {
        Rss::reset($this->user($request));

        return redirect()->route('account')->with('status', __('Nuova chiave RSS creata: aggiorna l\'indirizzo nel lettore di feed.'));
    }

    /** account_update.php */
    public function update(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'realname' => ['nullable', 'string', 'max:255'],
            'password_current' => ['nullable', 'string'],
            'password' => ['nullable', 'string', Password::min(12), 'same:password_confirm'],
            'password_confirm' => ['nullable', 'string'],
        ], [
            'password.same' => __('La password non corrisponde alla verifica.'),
        ]);

        $messages = [];
        // Email e password proteggono l'account (il recupero password passa
        // dall'email): per cambiarle serve la password attuale.
        $emailChanged = mb_strtolower($data['email']) !== mb_strtolower($user->email);
        if (($emailChanged || filled($data['password'] ?? null))
            && ! Hash::check((string) ($data['password_current'] ?? ''), $user->password)) {
            throw ValidationException::withMessages(['password_current' => $emailChanged && ! filled($data['password'] ?? null)
                ? __('Per cambiare l\'email inserisci la password attuale.')
                : __('La password attuale non è corretta.')]);
        }
        if (filled($data['password'] ?? null)) {
            $user->forceFill(['password' => $data['password'], 'must_change_password' => false]);
            $messages[] = __('La password è stata aggiornata.');
            if ($user->revokeAccess($request->session()->getId()) > 0) {
                $messages[] = __('Le tue chiavi per gli assistenti AI e le API sono state revocate: creane di nuove da «Assistenti AI».');
            }
        }

        $user->forceFill(['email' => $data['email'], 'name' => trim((string) ($data['realname'] ?? ''))])->save();
        // La sessione corrente resta valida dopo il cambio password (AuthenticateSession).
        $request->session()->put('password_hash_'.Auth::getDefaultDriver(), $user->getAuthPassword());
        Auth::guard('web')->setUser($user->fresh() ?? $user);
        $messages[] = __('Operazione completata con successo.');

        return redirect()->route('account')->with('status', implode(' ', $messages));
    }

    public function preferences(Request $request): View
    {
        $user = $this->user($request);

        return view('account.preferences', [
            'title' => __('Modifica preferenze'),
            'user' => $user,
            'prefs' => self::prefs($user),
            'projects' => Navigation::projectTree($user),
            'events' => config('tracker.notifications.events', []),
            'notificationsEnabled' => (bool) config('tracker.notifications.enabled'),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'languages' => Locales::all(),
            'fonts' => self::FONTS,
        ]);
    }

    /** account_prefs_update.php */
    public function updatePreferences(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $events = array_keys(config('tracker.notifications.events', []));
        $data = $request->validate([
            'default_project' => ['nullable', 'integer'],
            'refresh_delay' => ['required', 'integer', 'min:0', 'max:9999'],
            'redirect_delay' => ['required', 'integer', 'min:0', 'max:999'],
            'bugnote_order' => ['required', Rule::in(['ASC', 'DESC'])],
            'timezone' => ['required', Rule::in(\DateTimeZone::listIdentifiers())],
            'language' => ['sometimes', Rule::in(array_keys(Locales::all()))],
            'font_family' => ['required', Rule::in(self::FONTS)],
            'notifications' => ['array'],
            'notifications.*' => ['required', Rule::in(['immediate', 'digest', 'app', 'never'])],
            'boxes' => ['array'],
            'boxes.*.on' => ['nullable', 'boolean'],
            'boxes.*.position' => ['nullable', 'integer', 'min:0', 'max:99'],
        ]);

        $default = (int) ($data['default_project'] ?? 0);
        // 0 = «Tutti i progetti».
        CurrentProject::set($user, $default > 0 ? $default : null);

        $changes = [];
        $changes['account'] = [
            'default_project' => $default,
            'refresh_delay' => (int) $data['refresh_delay'],
            'redirect_delay' => (int) $data['redirect_delay'],
            'bugnote_order' => $data['bugnote_order'],
            'timezone' => $data['timezone'],
            'language' => $data['language'] ?? $user->preferredLocale(),
            'font_family' => $data['font_family'],
        ];
        // Riquadri della mia vista: quelli spuntati, ordinati per posizione.
        if (isset($data['boxes'])) {
            $boxes = array_intersect_key($data['boxes'], MyViewController::BOXES);
            $on = array_filter($boxes, fn (array $b): bool => ! empty($b['on']));
            uksort($on, fn (string $a, string $b): int => [(int) ($on[$a]['position'] ?? 0), array_search($a, array_keys(MyViewController::BOXES), true)]
                <=> [(int) ($on[$b]['position'] ?? 0), array_search($b, array_keys(MyViewController::BOXES), true)]);
            $changes['my_view_boxes'] = array_keys($on);
        }
        $user->updatePreferences(static fn (array $preferences): array => $changes + $preferences);
        $user->forceFill([
            'notification_settings' => array_intersect_key((array) ($data['notifications'] ?? []), array_flip($events)) ?: $user->notification_settings,
        ])->save();

        app()->setLocale($user->preferredLocale());

        return redirect()->route('account.prefs')->with('status', __('Operazione completata con successo.'));
    }

    /** account_prefs_reset.php */
    public function resetPreferences(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $user->updatePreferences(static fn (array $preferences): array => Arr::except($preferences, 'account'));
        $user->forceFill(['notification_settings' => null])->save();

        return redirect()->route('account.prefs')->with('status', __('Operazione completata con successo.'));
    }

    public function columns(Request $request): View
    {
        $user = $this->user($request);

        return view('account.columns', [
            'title' => __('Gestisci colonne'),
            'all' => array_keys(Columns::all()),
            'targets' => [
                'view' => [__('Colonne anomalia in visualizzazione'), 'view_issues_columns', Columns::for($user, 'view')],
                'print' => [__('Colonne anomalia in Stampa'), 'print_issues_columns', Columns::for($user, 'print')],
                'csv' => [__('Colonne CSV'), 'csv_columns', Columns::for($user, 'csv')],
                'excel' => [__('Colonne Excel'), 'excel_columns', Columns::for($user, 'excel')],
            ],
        ]);
    }

    /** manage_config_columns_set.php / manage_config_columns_reset.php */
    public function updateColumns(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $chosen = [];

        if (! $request->boolean('reset')) {
            foreach (['view' => 'view_issues_columns', 'print' => 'print_issues_columns', 'csv' => 'csv_columns', 'excel' => 'excel_columns'] as $target => $field) {
                $columns = Columns::parse($request->string($field)->toString());
                if ($columns === []) {
                    throw ValidationException::withMessages([$field => __('Indica almeno una colonna valida.')]);
                }
                $chosen[$target] = $columns;
            }
        }

        $user->updatePreferences(static fn (array $preferences): array => $chosen === []
            ? Arr::except($preferences, 'columns')
            : ['columns' => $chosen + (array) ($preferences['columns'] ?? [])] + $preferences);

        return redirect()->route('account.columns')->with('status', __('Operazione completata con successo.'));
    }

    /**
     * Preferenze con i valori predefiniti del vecchio tracker.
     *
     * @return array{default_project: int, refresh_delay: int, redirect_delay: int, bugnote_order: string, timezone: string, language: string, font_family: string}
     */
    public static function prefs(User $user): array
    {
        $saved = $user->preferences['account'] ?? [];

        return [
            'default_project' => (int) ($saved['default_project'] ?? ($user->current_project_id ?? 0)),
            'refresh_delay' => (int) ($saved['refresh_delay'] ?? 30),
            'redirect_delay' => (int) ($saved['redirect_delay'] ?? 2),
            'bugnote_order' => (string) ($saved['bugnote_order'] ?? 'ASC'),
            'timezone' => (string) ($saved['timezone'] ?? config('tracker.general.timezone', 'Europe/Rome')),
            'language' => $user->preferredLocale(),
            'font_family' => (string) ($saved['font_family'] ?? 'Open Sans'),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        assert($user instanceof User);

        return $user;
    }
}
