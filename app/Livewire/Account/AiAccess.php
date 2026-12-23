<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Livewire\Concerns\ConnectsAssistant;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Assistenti AI: guida per collegare un programma al server MCP e chiavi
 * personali. Ogni assistente lavora con i permessi di chi ha creato la chiave.
 */
#[Layout('layouts.app')]
#[Title('Assistenti AI')]
final class AiAccess extends Component
{
    use ConnectsAssistant;

    public function mount(): void
    {
        $this->authorize('mcp.use');
    }

    public function revoke(int $tokenId): void
    {
        $this->authorize('mcp.use');
        if ($tokenId === $this->tokenId) {
            $this->plainToken = null;
            $this->tokenId = null;
        }
        $this->currentUser()->tokens()->whereKey($tokenId)->delete();
    }

    public function render(): View
    {
        $this->authorize('mcp.use');

        return view('livewire.account.ai-access', [
            ...$this->guideData(),
            'tokens' => $this->currentUser()->tokens()->latest('id')->get(),
        ]);
    }
}
