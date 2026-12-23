<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\User;
use App\Support\LocalTime;
use App\Support\Roles;
use App\Support\Ui\RoleGuide;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Elenco utenti con ricerca e filtri per tipo, ruolo e stato.
 */
#[Layout('layouts.app')]
#[Title('Utenti')]
final class UserList extends Component
{
    use WithPagination;

    private const PER_PAGE = 25;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** '' tutti, internal, client. */
    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $role = '';

    /** '' tutti, active, inactive. */
    #[Url(except: '')]
    public string $state = '';

    public function boot(): void
    {
        $this->authorize('users.manage');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type', 'role', 'state'], true)) {
            $this->resetPage();
        }
    }

    public function showType(string $type): void
    {
        $this->type = in_array($type, ['internal', 'client'], true) ? $type : '';
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'type', 'role', 'state');
        $this->resetPage();
    }

    public function render(): View
    {
        $counts = $this->filtered()->toBase()->selectRaw('all_projects, count(*) as total')->groupBy('all_projects')->pluck('total', 'all_projects');
        $internal = (int) ($counts[1] ?? 0);
        $client = (int) ($counts[0] ?? 0);

        $users = $this->filtered()
            ->with(['projects' => fn ($q) => $q->select(['projects.id', 'projects.name', 'projects.is_active'])->where('projects.is_active', true)->orderBy('projects.name')])
            ->when($this->type === 'internal', fn (Builder $q) => $q->where('all_projects', true))
            ->when($this->type === 'client', fn (Builder $q) => $q->where('all_projects', false))
            ->orderByDesc('is_active')->orderBy('name')->orderBy('id')
            ->paginate(self::PER_PAGE);

        return view('livewire.admin.user-list', [
            'users' => $users,
            'rows' => array_map($this->row(...), $users->items()),
            'types' => ['' => [__('Tutti'), $internal + $client], 'internal' => [__('Interni'), $internal], 'client' => [__('Clienti'), $client]],
            'roles' => Roles::ordered(),
            'filtering' => $this->search !== '' || $this->type !== '' || $this->role !== '' || $this->state !== '',
        ]);
    }

    /** Iniziali per il tondo accanto al nome. */
    public static function initials(string $name): string
    {
        $words = preg_split('/[\s._\-]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];

        return mb_strtoupper(mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr($words[count($words) - 1], 0, 1) : ''));
    }

    /**
     * Ricerca, ruolo e stato: tutto tranne il tipo, che ha i suoi conteggi.
     *
     * @return Builder<User>
     */
    private function filtered(): Builder
    {
        $search = trim($this->search);

        return User::query()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('username', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($this->role !== '', fn (Builder $q) => $q->where('role', $this->role))
            ->when($this->state === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($this->state === 'inactive', fn (Builder $q) => $q->where('is_active', false));
    }

    /**
     * @return array{user: User, name: string, initials: string, sees: string, seesTitle: string, blind: bool, lastLogin: string, lastLoginTitle: string, editable: bool}
     */
    private function row(User $user): array
    {
        $name = $user->name !== '' ? $user->name : $user->username;
        $everything = $user->all_projects || Roles::allows($user->role, '*');
        $names = array_values(array_map(strval(...), $user->projects->pluck('name')->all()));

        return [
            'user' => $user,
            'name' => $name,
            'initials' => self::initials($name),
            'sees' => match (true) {
                $everything => __('Tutti i progetti'),
                $names === [] => __('Nessun progetto'),
                default => implode(', ', array_slice($names, 0, 2)).(count($names) > 2 ? ' +'.(count($names) - 2) : ''),
            },
            'seesTitle' => $everything ? '' : implode(', ', $names),
            'blind' => ! $everything && $names === [],
            'lastLogin' => $user->last_login_at === null ? __('mai') : Carbon::instance($user->last_login_at)->diffForHumans(),
            'lastLoginTitle' => (string) LocalTime::format($user->last_login_at),
            'editable' => RoleGuide::within($user->role, (string) Auth::user()?->role),
        ];
    }
}
