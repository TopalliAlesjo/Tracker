<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Jobs\SendWebhook;
use App\Models\Project;
use App\Models\Webhook;
use App\Support\Audit;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Gestisci → Webhook: chiamate verso Slack, Teams o qualunque URL a ogni
 * evento sulle anomalie (solo anomalie e note pubbliche).
 */
#[Layout('layouts.app')]
#[Title('Webhook')]
final class WebhookManager extends Component
{
    /** Secondi dopo i quali una prova senza esito fa pensare alla coda ferma. */
    private const TEST_TIMEOUT = 20;

    /** Modulo aperto: '' = elenco, «nuovo» o l'id del webhook. */
    #[Url(as: 'id', history: true, except: '')]
    public string $open = '';

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public bool $showForm = false;

    public string $name = '';

    public string $url = '';

    public string $format = 'slack';

    public string $secret = '';

    /** @var list<string> */
    public array $events = ['ticket_created', 'ticket_updated', 'note_added'];

    public string $projectId = '';

    public bool $isActive = true;

    /** Prova in corso: id del webhook e ora di partenza. */
    #[Locked]
    public ?int $testingId = null;

    #[Locked]
    public int $testedAt = 0;

    public function mount(): void
    {
        $this->authorize('webhooks.manage');
        $this->openFromUrl();
    }

    /** Indietro e avanti del browser. */
    public function updatedOpen(): void
    {
        $this->authorize('webhooks.manage');
        $this->openFromUrl();
    }

    public function create(): void
    {
        $this->authorize('webhooks.manage');
        $this->resetForm();
        $this->secret = Str::random(40);
        $this->showForm = true;
        $this->open = 'nuovo';
    }

    public function edit(int $id): void
    {
        $this->authorize('webhooks.manage');
        $hook = Webhook::query()->findOrFail($id);
        $this->resetForm();
        $this->editingId = $hook->id;
        $this->open = (string) $hook->id;
        $this->showForm = true;
        $this->name = $hook->name;
        $this->url = $hook->url;
        $this->format = $hook->format;
        $this->secret = (string) $hook->secret;
        $this->events = $hook->events;
        $this->projectId = $hook->project_id !== null ? (string) $hook->project_id : '';
        $this->isActive = $hook->is_active;
    }

    public function save(): void
    {
        $hook = $this->store();
        $this->resetForm();
        session()->now('webhook-status', __('Webhook «:name» salvato.', ['name' => $hook->name]));
    }

    /** Salva e prova: si prova sempre ciò che è scritto nel modulo. */
    public function saveAndTest(): void
    {
        $hook = $this->store();
        $this->editingId = $hook->id;
        $this->open = (string) $hook->id;
        $this->test($hook->id);
    }

    /** Chiamata di prova con un'anomalia finta. */
    public function test(int $id): void
    {
        $this->authorize('webhooks.manage');
        $hook = Webhook::query()->findOrFail($id);
        if (! $hook->is_active) {
            // La coda ignora i webhook spenti: la prova non partirebbe mai.
            session()->now('webhook-warning', __('Il webhook «:name» è spento: accendilo per poterlo provare.', ['name' => $hook->name]));

            return;
        }
        $this->testingId = $hook->id;
        $this->testedAt = now()->getTimestamp();
        SendWebhook::dispatch($hook->id, [
            'event' => 'test', 'issue' => null, 'actor' => auth()->user()?->username, 'changes' => [], 'note' => null,
            'text' => __('Prova del webhook «:name» da :app', ['name' => $hook->name, 'app' => config('app.name')]),
            'sent_at' => now()->toIso8601String(),
        ]);
        $this->checkTest();
    }

    /** Richiamato dalla pagina finché la prova non ha un esito. */
    public function checkTest(): void
    {
        $this->authorize('webhooks.manage');
        $hook = $this->testingId === null ? null : Webhook::query()->find($this->testingId);
        if (! $hook instanceof Webhook) {
            $this->testingId = null;

            return;
        }

        if ($hook->last_called_at !== null && $hook->last_called_at->getTimestamp() >= $this->testedAt) {
            $this->testingId = null;
            $outcome = self::outcome($hook);
            session()->now($outcome['state'] === 'ok' ? 'webhook-status' : 'webhook-warning', $outcome['state'] === 'ok'
                ? __('Prova di «:name» riuscita: il messaggio è arrivato.', ['name' => $hook->name])
                : __('Prova di «:name» non riuscita. :reason', ['name' => $hook->name, 'reason' => $outcome['label'].'. '.$outcome['help']]));
        } elseif (now()->getTimestamp() - $this->testedAt > self::TEST_TIMEOUT) {
            $this->testingId = null;
            session()->now('webhook-warning', __('La prova è ancora in attesa: controlla in «Stato» che la coda dei lavori sia in funzione.'));
        }
    }

    public function delete(): void
    {
        $this->authorize('webhooks.manage');
        $hook = Webhook::query()->findOrFail((int) $this->editingId);
        Audit::log('webhook.deleted', $hook, ['nome' => $hook->name]);
        $hook->delete();
        $this->resetForm();
        session()->now('webhook-status', __('Webhook «:name» eliminato.', ['name' => $hook->name]));
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    /**
     * Esito dell'ultima chiamata in parole semplici.
     *
     * @return array{state: 'none'|'ok'|'bad', label: string, help: string}
     */
    public static function outcome(Webhook $hook): array
    {
        $code = $hook->last_status;
        if ($hook->last_called_at === null) {
            return ['state' => 'none', 'label' => __('Mai usato'), 'help' => __('Invia una prova per controllare che arrivi.')];
        }
        if ($code === null) {
            return ['state' => 'bad', 'label' => __('Non raggiungibile'), 'help' => __('Il server non ha risposto: controlla l\'indirizzo e la rete.')];
        }
        if ($code >= 200 && $code < 300) {
            return ['state' => 'ok', 'label' => __('Funziona'), 'help' => ''];
        }

        return ['state' => 'bad', 'label' => __('Errore :code', ['code' => $code]), 'help' => match (true) {
            $code >= 300 && $code < 400 => __('L\'indirizzo rimanda a un altro: usa quello finale.'),
            $code === 401, $code === 403 => __('Il servizio rifiuta la chiamata: l\'indirizzo o la chiave non sono più validi.'),
            $code === 404, $code === 410 => __('L\'indirizzo non esiste: creane uno nuovo nel servizio e incollalo qui.'),
            $code === 429 => __('Troppi messaggi in poco tempo: riprova più tardi.'),
            $code >= 500 => __('Il servizio ha un problema: di solito si risolve da solo.'),
            default => __('Il servizio non accetta il messaggio: controlla il formato scelto.'),
        }];
    }

    public function render(): View
    {
        $this->authorize('webhooks.manage');

        return view('livewire.admin.webhook-manager', $this->showForm ? [
            'projects' => Project::query()->orderBy('name')->get(['id', 'name', 'is_private']),
            'current' => $this->editingId !== null ? Webhook::query()->find($this->editingId) : null,
        ] : [
            'hooks' => Webhook::query()->with('project')->orderBy('name')->get(),
        ]);
    }

    private function store(): Webhook
    {
        $this->authorize('webhooks.manage');
        $this->name = trim($this->name);
        $this->url = trim($this->url);
        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            // Solo http(s): niente file://, gopher:// e simili.
            'url' => ['required', 'url:http,https', 'max:500'],
            'format' => ['required', Rule::in(array_keys(Webhook::FORMATS))],
            'secret' => ['nullable', 'string', 'max:200'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(array_keys(Webhook::EVENTS))],
            'projectId' => ['nullable', Rule::exists('projects', 'id')],
        ], ['events.required' => __('Scegli almeno un evento.')], ['name' => __('nome'), 'url' => __('indirizzo'), 'events' => __('eventi'), 'secret' => __('segreto'), 'projectId' => __('progetto')]);

        $hook = $this->editingId === null ? new Webhook : Webhook::query()->findOrFail($this->editingId);
        $hook->fill([
            'name' => $this->name, 'url' => $this->url, 'format' => $this->format,
            'secret' => $this->secret !== '' ? $this->secret : null, 'events' => $this->events,
            'project_id' => $this->projectId !== '' ? (int) $this->projectId : null, 'is_active' => $this->isActive,
        ]);
        // Con un altro indirizzo o formato l'esito precedente non dice più nulla.
        if ($hook->exists && $hook->isDirty(['url', 'format'])) {
            $hook->fill(['last_status' => null, 'last_error' => null, 'last_called_at' => null]);
        }
        $hook->save();
        // Solo il server: l'indirizzo completo di Slack e Teams è una chiave segreta.
        Audit::log('webhook.saved', $hook, ['nome' => $hook->name, 'server' => (string) parse_url($hook->url, PHP_URL_HOST)]);

        return $hook;
    }

    private function openFromUrl(): void
    {
        if ($this->open === 'nuovo') {
            $this->create();
        } elseif (ctype_digit($this->open) && Webhook::query()->whereKey((int) $this->open)->exists()) {
            $this->edit((int) $this->open);
        } else {
            $this->resetForm();
        }
    }

    private function resetForm(): void
    {
        $this->resetValidation();
        $this->reset('open', 'editingId', 'showForm', 'name', 'url', 'format', 'secret', 'events', 'projectId', 'isActive', 'testingId', 'testedAt');
    }
}
