<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\AuditEntry;
use App\Models\User;
use App\Support\Audit;
use App\Support\AuditDescriber;
use App\Support\LocalTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Registro delle attività amministrative.
 */
#[Layout('layouts.app')]
#[Title('Registro attività')]
final class AuditLog extends Component
{
    use WithPagination;

    /** Periodi del filtro: giorni => testo. */
    public const PERIODS = ['1' => 'Oggi', '7' => 'Ultimi 7 giorni', '30' => 'Ultimi 30 giorni', '365' => 'Ultimo anno'];

    /** Un'azione («user.created») o un argomento («gruppo:Utenti»). */
    #[Url(except: '')]
    public string $action = '';

    /** Id di chi ha agito, «sistema» o ''. */
    #[Url(as: 'persona', except: '')]
    public string $person = '';

    #[Url(as: 'periodo', except: '')]
    public string $period = '';

    public function mount(): void
    {
        $this->authorize('audit.view');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['action', 'person', 'period'], true)) {
            $this->resetPage();
        }
    }

    public function clear(): void
    {
        $this->reset('action', 'person', 'period');
        $this->resetPage();
    }

    public function render(): View
    {
        $this->authorize('audit.view');

        $group = str_starts_with($this->action, 'gruppo:') ? array_keys(Audit::GROUPS[substr($this->action, 7)] ?? []) : null;
        $entries = AuditEntry::query()
            ->with('user')
            ->when($group !== null, fn ($q) => $q->whereIn('action', $group ?? []))
            ->when($group === null && $this->action !== '', fn ($q) => $q->where('action', $this->action))
            ->when($this->person === 'sistema', fn ($q) => $q->whereNull('user_id'))
            ->when(ctype_digit($this->person), fn ($q) => $q->where('user_id', (int) $this->person))
            ->when(isset(self::PERIODS[$this->period]), fn ($q) => $q->where('created_at', '>=', $this->since((int) $this->period)))
            ->latest('id')
            ->paginate(50);

        return view('livewire.admin.audit-log', [
            'entries' => $entries,
            'describer' => new AuditDescriber($entries->getCollection()),
            'groups' => Audit::GROUPS,
            'people' => User::query()->whereIn('id', AuditEntry::query()->select('user_id')->whereNotNull('user_id')->distinct())->orderBy('name')->get(['id', 'name', 'username']),
            'filtered' => $this->action !== '' || $this->person !== '' || $this->period !== '',
        ]);
    }

    /** Inizio del giorno nel fuso dell'utente: «Oggi» comincia a mezzanotte, non 24 ore fa. */
    private function since(int $days): Carbon
    {
        return now(LocalTime::zone())->startOfDay()->subDays($days - 1)->utc();
    }
}
