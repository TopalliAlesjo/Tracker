<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Concerns\EditsStatusSet;
use App\Support\Audit;
use App\Support\LocalTime;
use App\Support\Statuses\StatusSetRepository;
use App\Support\Statuses\StatusSetRules;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * @phpstan-import-type StatusRow from StatusSetRepository
 */
#[Layout('layouts.app')]
#[Title('Stati e workflow')]
final class StatusManager extends Component
{
    use EditsStatusSet;

    #[Locked]
    public int $revision = 0;

    #[Locked]
    public bool $dirty = false;

    /** Un altro amministratore ha salvato mentre la pagina era aperta. */
    #[Locked]
    public bool $conflict = false;

    /** Ora dell'ultimo salvataggio riuscito. */
    #[Locked]
    public ?string $savedAt = null;

    /**
     * Impronta e nome degli stati come sono nel database, nell'ordine salvato:
     * serve a dire che cosa è cambiato senza rimandare tutto due volte.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    #[Locked]
    public array $saved = [];

    public function mount(StatusSetRepository $repository): void
    {
        $this->authorize('statuses.manage');
        $this->reload($repository);
    }

    public function save(StatusSetRepository $repository): void
    {
        $this->authorize('statuses.manage');

        // Pulsante premuto senza modifiche: niente scritture né voci di registro inutili.
        if (! $this->dirty) {
            return;
        }

        try {
            $repository->save($this->rows, $this->revision);
        } catch (ValidationException $e) {
            $this->conflict = $repository->revision() !== $this->revision;

            throw $e;
        }

        Audit::log('statuses.saved', null, ['stati' => count($this->rows)]);

        // Gli stati nuovi cambiano uid al salvataggio: resta aperto lo stesso.
        $open = array_find($this->rows, fn (array $row): bool => $row['uid'] === $this->selected);
        $this->selected = $open['key'] ?? '';

        $this->reload($repository);
        $this->savedAt = LocalTime::format(now(), 'H:i');
    }

    public function discard(StatusSetRepository $repository): void
    {
        $this->authorize('statuses.manage');
        $this->reload($repository);
    }

    public function render(): View
    {
        return view('livewire.admin.status-manager', [
            ...$this->editorViewData(),
            'changes' => $this->changes(),
        ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function queryString(): array
    {
        return [
            'tab' => ['as' => 'vista', 'except' => 'stati', 'history' => false],
            'selected' => ['as' => 'stato', 'except' => '', 'history' => false],
        ];
    }

    protected function statusSetChanged(): void
    {
        $this->dirty = $this->changes() !== [];
        $this->savedAt = null;
    }

    /**
     * @return list<string>
     */
    protected function changedUids(): array
    {
        return array_column(array_filter(
            $this->rows,
            fn (array $row): bool => ($this->saved[$row['uid']][0] ?? null) !== $this->fingerprint($row),
        ), 'uid');
    }

    /**
     * Che cosa verrà salvato, in parole: «Nuovo», «Sospesa (eliminato)», «ordine degli stati».
     *
     * @return list<string>
     */
    private function changes(): array
    {
        $changed = $this->changedUids();
        $changes = [];

        foreach ($this->rows as $row) {
            if (in_array($row['uid'], $changed, true)) {
                $changes[] = '«'.StatusSetRules::displayLabel($row).'»'.($row['id'] === null ? ' '.__('(nuovo)') : '');
            }
        }

        $uids = array_column($this->rows, 'uid');

        foreach (array_diff_key($this->saved, array_flip($uids)) as [, $name]) {
            $changes[] = "«{$name}» ".__('(eliminato)');
        }

        $kept = array_values(array_intersect($uids, array_keys($this->saved)));

        if ($kept !== array_values(array_intersect(array_keys($this->saved), $uids))) {
            $changes[] = __('ordine degli stati');
        }

        return $changes;
    }

    /**
     * @param  StatusRow  $row
     */
    private function fingerprint(array $row): string
    {
        $next = $row['next'];
        $roles = $row['roles'];
        sort($next);
        sort($roles);

        return hash('xxh32', (string) json_encode([
            $row['key'], array_map(static fn (mixed $label): string => trim((string) $label), $row['labels']),
            $row['color'], $row['type'], (bool) $row['is_initial'], (bool) $row['is_active'], $next, $roles,
        ]));
    }

    private function reload(StatusSetRepository $repository): void
    {
        $this->rows = $repository->load();
        $this->revision = $repository->revision();
        $this->saved = [];

        foreach ($this->rows as $row) {
            $this->saved[$row['uid']] = [$this->fingerprint($row), StatusSetRules::displayLabel($row)];
        }

        $this->dirty = false;
        $this->conflict = false;
        $this->savedAt = null;
        $this->resetErrorBag();
    }
}
