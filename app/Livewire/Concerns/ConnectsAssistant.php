<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Models\User;
use App\Support\Audit;
use App\Support\Mcp\ConnectionGuide;
use App\Support\Mcp\McpSettings;
use App\Support\Mcp\ToolCatalog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Attributes\Locked;

/**
 * Guida per collegare un assistente AI (livewire/mcp/guide.blade.php), usata da
 * Assistenti AI e da Gestisci → AI e MCP: programma, chiave, verifica dal vivo.
 */
trait ConnectsAssistant
{
    /** Programma scelto (ConnectionGuide::clients()). */
    public string $client = ConnectionGuide::DEFAULT;

    /** Nome della chiave; vuoto = nome del programma. */
    public string $name = '';

    public int $days = 0;

    /** Chiave appena creata: nel database resta solo l'hash, quindi si vede una volta sola. */
    #[Locked]
    public ?string $plainToken = null;

    /** Chiave di cui la pagina aspetta il primo uso. */
    #[Locked]
    public ?int $tokenId = null;

    public function mountConnectsAssistant(): void
    {
        $this->days = self::lifetimes()[0];
    }

    public function create(): void
    {
        $this->authorize('mcp.use');
        $this->plainToken = null;
        $this->tokenId = null;
        $user = $this->currentUser();
        // Livewire non applica TrimStrings: senza trim "Claude " e "Claude" sarebbero due nomi diversi.
        $this->name = trim($this->name);
        $automatic = $this->name === '';
        if ($automatic) {
            $this->name = $this->freeName($user);
        }

        try {
            $data = $this->validate([
                'name' => [
                    'required', 'string', 'max:60',
                    Rule::unique('personal_access_tokens', 'name')
                        ->where('tokenable_type', $user->getMorphClass())
                        ->where('tokenable_id', $user->id),
                ],
                'days' => ['required', 'integer', Rule::in(self::lifetimes())],
            ], attributes: ['name' => __('nome'), 'days' => __('durata')]);
        } finally {
            if ($automatic) {
                $this->name = '';
            }
        }

        $token = $user->createToken($data['name'], ['mcp', 'api'], now()->addDays((int) $data['days']));
        $this->plainToken = $token->plainTextToken;
        $this->tokenId = (int) $token->accessToken->getKey();
        $this->reset('name');
        Audit::log('mcp.token_created', $user);
    }

    public function dismissToken(): void
    {
        $this->plainToken = null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function guideData(): array
    {
        $clients = ConnectionGuide::clients();
        if (! isset($clients[$this->client])) {
            $this->client = ConnectionGuide::DEFAULT;
        }
        $endpoint = url('/mcp');
        $token = $this->tokenId !== null ? $this->currentUser()->tokens()->whereKey($this->tokenId)->first() : null;

        return [
            'endpoint' => $endpoint,
            'clients' => $clients,
            'guide' => ConnectionGuide::for($this->client, $endpoint, $this->plainToken),
            'lifetimes' => self::lifetimes(),
            'newToken' => $token,
            'connected' => $token instanceof PersonalAccessToken && $token->last_used_at !== null,
            'serverOn' => McpSettings::enabled(),
            'canDo' => ToolCatalog::enabled()->groupBy(fn (array $tool): string => $tool['read_only'] ? 'read' : 'write'),
        ];
    }

    /** «Claude Code», poi «Claude Code 2» e così via. */
    private function freeName(User $user): string
    {
        $base = ConnectionGuide::clients()[$this->client]['name'] ?? __('Assistente AI');
        $taken = $user->tokens()->pluck('name')->all();
        $name = $base;
        for ($i = 2; in_array($name, $taken, true); $i++) {
            $name = "$base $i";
        }

        return $name;
    }

    /**
     * @return non-empty-list<int>
     */
    private static function lifetimes(): array
    {
        /** @var non-empty-list<int> */
        return array_values(config('tracker.mcp.token_lifetimes'));
    }

    private function currentUser(): User
    {
        $user = Auth::user();
        assert($user instanceof User);

        return $user;
    }
}
