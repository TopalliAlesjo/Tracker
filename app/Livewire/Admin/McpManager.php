<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Livewire\Concerns\ConnectsAssistant;
use App\Models\McpCall;
use App\Support\Audit;
use App\Support\Mcp\McpSettings;
use App\Support\Mcp\ToolCatalog;
use Illuminate\Contracts\View\View;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Gestisci → AI e MCP: il server MCP integrato di Tracker. Interruttore,
 * strumenti attivi, token di tutti gli utenti, registro delle chiamate e
 * configurazione pronta per Claude, Cursor e gli altri client.
 */
#[Layout('layouts.app')]
#[Title('AI e MCP')]
final class McpManager extends Component
{
    use ConnectsAssistant;

    public const TABS = ['collegare' => 'Collegare', 'strumenti' => 'Strumenti', 'token' => 'Chiavi', 'registro' => 'Registro chiamate'];

    #[Url(as: 'vista', history: true, except: 'collegare')]
    public string $tab = 'collegare';

    public function mount(): void
    {
        $this->authorize('mcp.manage');
    }

    /** Lo stato voluto arriva dalla pagina: se è vecchia, «spegni» non deve riaccendere. */
    public function toggleEnabled(bool $enabled): void
    {
        $this->authorize('mcp.manage');
        McpSettings::setEnabled($enabled);
        Audit::log($enabled ? 'mcp.enabled' : 'mcp.disabled');
        session()->now('mcp-status', $enabled ? __('Accesso AI acceso.') : __('Accesso AI spento: nessun assistente può usare il server MCP.'));
    }

    public function toggleTool(string $name, bool $enabled): void
    {
        $this->authorize('mcp.manage');
        abort_unless(ToolCatalog::all()->contains('name', $name), 404);
        McpSettings::setToolEnabled($name, $enabled);
        Audit::log('mcp.tool_'.($enabled ? 'enabled' : 'disabled'), null, ['strumento' => $name]);
        session()->now('mcp-status', $enabled ? __('Strumento «:name» attivato.', ['name' => $name]) : __('Strumento «:name» disattivato.', ['name' => $name]));
    }

    public function revoke(int $tokenId): void
    {
        $this->authorize('mcp.manage');
        $token = PersonalAccessToken::query()->find($tokenId);
        if ($token instanceof PersonalAccessToken) {
            Audit::log('mcp.token_revoked', null, ['token' => $token->name, 'utente' => $token->tokenable_id]);
            $token->delete();
            session()->now('mcp-status', __('Chiave «:name» revocata.', ['name' => $token->name]));
        }
    }

    public function render(): View
    {
        $this->authorize('mcp.manage');
        if (! isset(self::TABS[$this->tab])) {
            $this->tab = 'collegare';
        }
        $since = now()->subDays(7);
        $tokens = PersonalAccessToken::query()->with('tokenable')->latest('id')->get()->filter(fn (PersonalAccessToken $t): bool => $t->can('mcp'));
        $disabled = McpSettings::disabledTools();
        $tools = ToolCatalog::all()->map(fn (array $tool): array => $tool + ['enabled' => ! in_array($tool['name'], $disabled, true)]);

        $data = [
            'configEnabled' => (bool) config('tracker.mcp.enabled'),
            'enabled' => McpSettings::enabled(),
            'rateLimit' => (int) config('tracker.mcp.requests_per_minute'),
            'tools' => $tools,
            'tokens' => $tokens,
            ...$this->guideData(),
            'totals' => [
                'calls' => McpCall::query()->where('created_at', '>=', $since)->count(),
                'errors' => McpCall::query()->where('created_at', '>=', $since)->where('ok', false)->count(),
                'users' => McpCall::query()->where('created_at', '>=', $since)->distinct()->count('user_id'),
            ],
        ];

        if ($this->tab === 'strumenti') {
            $stats = McpCall::query()->where('created_at', '>=', $since)->whereNotNull('tool')
                ->selectRaw('tool, count(*) as calls, sum(case when ok then 0 else 1 end) as errors')
                ->groupBy('tool')->get()->keyBy('tool');
            $data['tools'] = $tools->map(fn (array $tool): array => $tool + [
                'calls' => (int) ($stats[$tool['name']]->calls ?? 0),
                'errors' => (int) ($stats[$tool['name']]->errors ?? 0),
            ]);
        }
        if ($this->tab === 'registro') {
            $data['calls'] = McpCall::query()->with('user')->latest('id')->limit(40)->get();
        }

        return view('livewire.admin.mcp-manager', $data);
    }
}
