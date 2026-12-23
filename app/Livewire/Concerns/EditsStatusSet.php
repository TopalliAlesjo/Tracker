<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Enums\StatusType;
use App\Support\Color;
use App\Support\Locales;
use App\Support\Roles;
use App\Support\Statuses\AutomaticUse;
use App\Support\Statuses\StatusSetRepository;
use App\Support\Statuses\StatusSetRules;
use App\Support\Statuses\Workflow;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Editor dell'insieme di stati, condiviso da installazione e pannello.
 * La vista è resources/views/livewire/partials/status-editor.blade.php.
 *
 * @phpstan-import-type StatusRow from StatusSetRepository
 */
trait EditsStatusSet
{
    /** @var array<int, StatusRow> */
    public array $rows = [];

    /** stati | mappa | prova | tabella */
    public string $tab = 'stati';

    /** uid dello stato aperto; vuoto = nessuna scelta (vale lo stato iniziale). */
    public string $selected = '';

    /** Vista «Prova»: ruolo e stato di partenza (uid). */
    public string $simRole = '';

    public string $simFrom = '';

    public function showTab(string $tab): void
    {
        $this->tab = $tab;
    }

    /**
     * Apre lo stato nella vista «Stati», da qualunque punto dell'editor.
     */
    public function openStatus(string $uid): void
    {
        $this->tab = 'stati';
        $this->selected = $uid;
        $this->dispatch('wf-open');
    }

    /** Sugli schermi stretti: dal dettaglio di nuovo all'elenco. */
    public function closeStatus(): void
    {
        $this->selected = '';
    }

    public function addStatus(): void
    {
        $row = app(StatusSetRepository::class)->newRow();
        $this->rows[] = $row;
        $this->openStatus($row['uid']);
        $this->changed();
    }

    public function removeStatus(int $index): void
    {
        $row = $this->rows[$index] ?? null;

        if ($row === null) {
            return;
        }

        $tickets = $this->ticketsIn($row);

        if ($tickets > 0) {
            $this->addError("rows.$index.id", StatusSetRepository::inUseMessage(StatusSetRules::displayLabel($row), $tickets));

            return;
        }

        $removed = $row['uid'];
        unset($this->rows[$index]);

        $this->rows = array_values(array_map(static function (array $row) use ($removed): array {
            $row['next'] = array_values(array_diff($row['next'], [$removed]));

            return $row;
        }, $this->rows));

        $this->selected = '';
        $this->changed();
    }

    public function moveStatus(int $index, int $offset): void
    {
        $target = $index + $offset;

        if (! isset($this->rows[$index], $this->rows[$target])) {
            return;
        }

        [$this->rows[$index], $this->rows[$target]] = [$this->rows[$target], $this->rows[$index]];
        $this->changed();
    }

    public function setInitial(int $index): void
    {
        if (! isset($this->rows[$index])) {
            return;
        }

        foreach ($this->rows as $i => $row) {
            $this->rows[$i]['is_initial'] = $i === $index;
        }

        $this->changed();
    }

    /**
     * Scorciatoie «Tutti / Nessuno» dei gruppi di etichette.
     * $group: next (destinazioni) | previous (provenienze) | roles.
     */
    public function fillGroup(int $index, string $group, bool $on): void
    {
        $row = $this->rows[$index] ?? null;

        if ($row === null) {
            return;
        }

        $rows = $this->rows;

        $this->rows = array_map(static function (array $other) use ($rows, $row, $group, $on): array {
            if ($group === 'roles' && $other['uid'] === $row['uid']) {
                $other['roles'] = $on ? Roles::keys() : [];
            }

            // «Tutti» riguarda gli stati attivi; quelli disattivati restano come sono.
            if ($group === 'next' && $other['uid'] === $row['uid']) {
                $all = array_filter($rows, static fn (array $to): bool => $to['uid'] !== $row['uid']
                    && ($to['is_active'] || in_array($to['uid'], $row['next'], true)));
                $other['next'] = $on ? array_column($all, 'uid') : [];
            }

            if ($group === 'previous' && $other['uid'] !== $row['uid']) {
                $keep = $on && ($other['is_active'] || in_array($row['uid'], $other['next'], true));
                $other['next'] = [...array_values(array_diff($other['next'], [$row['uid']])), ...($keep ? [$row['uid']] : [])];
            }

            return $other;
        }, $rows);

        $this->changed();
    }

    /**
     * Normalizza i valori mentre l'utente scrive.
     */
    public function updatedRows(mixed $value, string $path): void
    {
        $parts = explode('.', $path);
        $index = (int) $parts[0];

        $row = $this->rows[$index] ?? null;

        if ($row === null) {
            return;
        }

        $field = $parts[1] ?? '';

        if ($field === 'color') {
            $row['color'] = Color::normalize((string) $value) ?? (string) $value;
        }

        if ($field === 'key') {
            $row['key_auto'] = false;
            $row['key'] = Str::of((string) $value)->lower()->replaceMatches('/[^a-z0-9_]/', '')->toString();
        }

        $isPrimaryLabel = $field === 'labels' && ($parts[2] ?? '') === Locales::default();

        if ($isPrimaryLabel && $row['id'] === null && $row['key_auto']) {
            $row['key'] = $this->keyFromLabel((string) $value);
        }

        $this->rows[$index] = $row;
        $this->changed();
    }

    /**
     * Salvataggio rifiutato: apre il primo stato con un errore.
     */
    public function exceptionEditsStatusSet(\Throwable $e): void
    {
        if (! $e instanceof ValidationException) {
            return;
        }

        foreach (array_keys($e->errors()) as $field) {
            if (preg_match('/^rows\.(\d+)\./', (string) $field, $match) === 1 && isset($this->rows[(int) $match[1]])) {
                $this->openStatus($this->rows[(int) $match[1]]['uid']);

                return;
            }
        }
    }

    /**
     * Chiamato a ogni modifica dell'insieme. Il pannello lo usa per segnalare
     * le modifiche non salvate.
     */
    protected function statusSetChanged(): void {}

    /**
     * uid degli stati con modifiche non ancora salvate.
     *
     * @return list<string>
     */
    protected function changedUids(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function statusWarnings(): array
    {
        return StatusSetRules::warnings($this->rows);
    }

    /**
     * Dati per la vista dell'editor; quelli di una singola vista solo quando è aperta.
     *
     * @return array<string, mixed>
     */
    protected function editorViewData(): array
    {
        $this->normalizeSelection();

        $roles = array_combine(Roles::keys(), array_map(Roles::label(...), Roles::keys()));
        $current = $this->currentIndex();

        return [
            'locales' => Locales::all(),
            'primaryLocale' => Locales::default(),
            'roles' => $roles,
            'types' => $this->typeChoices(),
            'names' => array_map(StatusSetRules::displayLabel(...), array_column($this->rows, null, 'uid')),
            'issues' => StatusSetRules::issues($this->rows),
            'rowErrors' => $this->rowErrors(),
            'current' => $current,
            'changedUids' => $this->changedUids(),
            'tickets' => $current !== null && $this->tab === 'stati' ? $this->ticketsIn($this->rows[$current]) : 0,
            'automaticUses' => $current !== null ? AutomaticUse::of($this->rows[$current]['key']) : [],
            'map' => $this->tab === 'mappa' ? $this->mapNodes($roles) : [],
            'preview' => $this->tab === 'prova' ? Workflow::preview($this->rows, $this->simFrom, $this->simRole) : [],
            'previewNotes' => $this->tab === 'prova' ? $this->previewNotes() : [],
        ];
    }

    /**
     * I valori possono arrivare dall'indirizzo della pagina o puntare a uno
     * stato eliminato: quelli non validi tornano al predefinito.
     */
    private function normalizeSelection(): void
    {
        if (! in_array($this->tab, ['stati', 'mappa', 'prova', 'tabella'], true)) {
            $this->tab = 'stati';
        }

        $uids = array_column($this->rows, 'uid');

        if ($this->selected !== '' && ! in_array($this->selected, $uids, true)) {
            // Nei collegamenti si può usare la chiave: ?stato=feedback.
            $byKey = array_find($this->rows, fn (array $row): bool => $row['key'] === $this->selected);
            $this->selected = $byKey['uid'] ?? '';
        }

        if ($this->tab !== 'prova') {
            return;
        }

        $current = $this->currentIndex();

        if (! in_array($this->simFrom, $uids, true)) {
            $this->simFrom = $current === null ? '' : $this->rows[$current]['uid'];
        }

        if (! Roles::exists($this->simRole)) {
            $this->simRole = Roles::exists('developer') ? 'developer' : (string) (Roles::ordered()[0] ?? '');
        }
    }

    /**
     * Stato aperto: quello scelto, altrimenti l'iniziale, altrimenti il primo.
     */
    private function currentIndex(): ?int
    {
        return array_find_key($this->rows, fn (array $row): bool => $row['uid'] === $this->selected)
            ?? array_find_key($this->rows, fn (array $row): bool => (bool) $row['is_initial'])
            ?? array_key_first($this->rows);
    }

    /**
     * @param  StatusRow  $row
     */
    private function ticketsIn(array $row): int
    {
        return $row['id'] === null ? 0 : (app(StatusSetRepository::class)->ticketCounts()[$row['id']] ?? 0);
    }

    /**
     * Errori di validazione riuniti per stato.
     *
     * @return array<string, list<string>> per uid
     */
    private function rowErrors(): array
    {
        $errors = [];

        foreach ($this->getErrorBag()->messages() as $field => $messages) {
            $parts = explode('.', (string) $field);
            $uid = $parts[0] === 'rows' && isset($parts[1]) ? ($this->rows[(int) $parts[1]]['uid'] ?? null) : null;

            // La chiave nasce dal nome: finché manca il nome basta quell'errore.
            if ($uid !== null && ($parts[2] ?? '') === 'key' && $this->rows[(int) $parts[1]]['key'] === '' && $this->rows[(int) $parts[1]]['key_auto']) {
                continue;
            }

            if ($uid !== null) {
                $errors[$uid] = array_values(array_unique([...($errors[$uid] ?? []), ...$messages]));
            }
        }

        return $errors;
    }

    /**
     * Dopo ogni modifica: gli errori già mostrati si aggiornano (spariscono
     * appena corretti), senza mostrarne prima del primo salvataggio.
     */
    private function changed(): void
    {
        $messages = $this->getErrorBag()->messages();
        $others = array_filter($messages, static fn (string $field): bool => $field !== 'rows' && ! str_starts_with($field, 'rows.'), ARRAY_FILTER_USE_KEY);

        if (count($others) !== count($messages)) {
            $this->setErrorBag([...$others, ...StatusSetRules::validator($this->rows)->errors()->messages()]);
        }

        $this->statusSetChanged();
    }

    /**
     * I tre tipi di stato con l'effetto reale su Tracker.
     *
     * @return list<array{value: string, label: string, band: string, text: string}>
     */
    private function typeChoices(): array
    {
        $readonly = __('Per modificarla va riaperta (salvo ai ruoli abilitati).');

        return array_map(fn (StatusType $type): array => [
            'value' => $type->value,
            'label' => $type->label(),
            'band' => match ($type) {
                StatusType::Open => __('Aperte'),
                StatusType::Resolved => __('Risolte'),
                StatusType::Closed => __('Chiuse'),
            },
            'text' => match ($type) {
                StatusType::Open => __('C\'è ancora da fare: conta tra le aperte e segue scadenze e solleciti.'),
                StatusType::Resolved => trim(__('Il lavoro è finito, manca la chiusura: resta in elenco ma senza scadenze.').' '.(TicketService::isReadOnlyType($type) ? $readonly : '')),
                StatusType::Closed => trim(__('Tutto concluso: l\'anomalia sparisce dall\'elenco normale.').' '.(TicketService::isReadOnlyType($type) ? $readonly : '')),
            },
        ], StatusType::cases());
    }

    /**
     * Stati attivi con i loro collegamenti, per la mappa.
     *
     * @param  array<string, string>  $roles
     * @return array<string, array{uid: string, name: string, color: string, type: string, initial: bool, next: list<string>, prev: list<string>, summary: string}>
     */
    private function mapNodes(array $roles): array
    {
        $active = array_column(array_filter($this->rows, static fn (array $row): bool => (bool) $row['is_active']), null, 'uid');
        $names = array_map(StatusSetRules::displayLabel(...), $active);
        $nodes = [];

        foreach ($active as $uid => $row) {
            $next = array_values(array_filter(array_keys($active), static fn (string $other): bool => $other !== $uid && in_array($other, $row['next'], true)));
            $prev = array_values(array_filter(array_keys($active), static fn (string $other): bool => $other !== $uid && in_array($uid, $active[$other]['next'], true)));
            $setBy = array_values(array_intersect_key($roles, array_flip($row['roles'])));

            $nodes[$uid] = [
                'uid' => $uid,
                'name' => $names[$uid],
                'color' => Color::normalize((string) $row['color']) ?? '#cccccc',
                'type' => $row['type'],
                'initial' => (bool) $row['is_initial'],
                'next' => $next,
                'prev' => $prev,
                'summary' => implode(' ', [
                    $next === []
                        ? __('Da «:status» non si passa a nessun altro stato.', ['status' => $names[$uid]])
                        : __('Da «:status» si può passare a :list.', ['status' => $names[$uid], 'list' => $this->sentenceList(array_map(static fn (string $other): string => $names[$other], $next))]),
                    match (true) {
                        $prev !== [] => __('Ci si arriva da :list.', ['list' => $this->sentenceList(array_map(static fn (string $other): string => $names[$other], $prev))]),
                        (bool) $row['is_initial'] => __('È il punto di partenza delle nuove anomalie.'),
                        default => __('Non ci si arriva da nessuno stato.'),
                    },
                    $setBy === []
                        ? __('Nessun ruolo lo può impostare.')
                        : __('Lo possono impostare: :list.', ['list' => $this->sentenceList($setBy)]),
                ]),
            ];
        }

        return $nodes;
    }

    /**
     * Che cosa conta, oltre al workflow, per il ruolo e lo stato in prova.
     *
     * @return list<string>
     */
    private function previewNotes(): array
    {
        $from = array_find($this->rows, fn (array $row): bool => $row['uid'] === $this->simFrom);

        $type = StatusType::tryFrom((string) ($from['type'] ?? ''));

        if ($type === null || $type === StatusType::Open) {
            return [];
        }

        $notes = [];

        if (TicketService::isReadOnlyType($type) && ! Roles::allows($this->simRole, 'tickets.update_readonly')) {
            $notes[] = __('In questo stato l\'anomalia è in sola lettura per il ruolo scelto: nella sua pagina ci sono solo «Chiudi» e «Riapri». Gli altri passaggi valgono negli elenchi, nell\'API e per gli assistenti AI.');
        }

        if (! Roles::allows($this->simRole, 'tickets.reopen')) {
            $notes[] = config('tracker.fields.allow_reporter_reopen', true)
                ? __('Questo ruolo può riportarla in uno stato aperto solo se è stato lui a segnalarla.')
                : __('Questo ruolo non ha il permesso di riportarla in uno stato aperto.');
        }

        return $notes;
    }

    /**
     * «A, B e C».
     *
     * @param  list<string>  $names
     */
    private function sentenceList(array $names): string
    {
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names).__(' e ').$last;
    }

    private function keyFromLabel(string $label): string
    {
        if (trim($label) === '') {
            return '';
        }

        $key = Str::of(Str::ascii($label))->lower()->snake()->replaceMatches('/[^a-z0-9_]/', '')->trim('_')->limit(50, '')->toString();

        if ($key === '' || ! ctype_alpha($key[0])) {
            $key = 's_'.$key;
        }

        return rtrim($key, '_');
    }
}
