<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Webhook;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Chiamata POST di un webhook, in coda, con tre tentativi. Nel formato JSON
 * il corpo è firmato: X-Tracker-Signature = sha256=HMAC(corpo, segreto).
 */
final class SendWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public int $webhookId, public array $payload) {}

    /** @return array<string, mixed> */
    private function body(string $format): array
    {
        return match ($format) {
            'slack' => ['text' => $this->payload['text'] ?? ''],
            'teams' => $this->teamsCard(),
            default => $this->payload,
        };
    }

    /**
     * Messaggio per i «Flussi di lavoro» di Teams (i vecchi connettori, che
     * accettavano un testo semplice, sono stati chiusi da Microsoft nel 2026).
     * TextRun e non TextBlock: il testo degli utenti non diventa Markdown.
     *
     * @return array<string, mixed>
     */
    private function teamsCard(): array
    {
        $url = data_get($this->payload, 'issue.url');
        $text = (string) ($this->payload['text'] ?? '');
        $card = [
            '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
            'type' => 'AdaptiveCard',
            'version' => '1.4',
            'body' => [['type' => 'RichTextBlock', 'inlines' => [['type' => 'TextRun', 'text' => is_string($url) ? Str::chopEnd($text, ' — '.$url) : $text]]]],
        ];
        if (is_string($url)) {
            $card['actions'] = [['type' => 'Action.OpenUrl', 'title' => __('Apri l\'anomalia'), 'url' => $url]];
        }

        return ['type' => 'message', 'attachments' => [['contentType' => 'application/vnd.microsoft.card.adaptive', 'contentUrl' => null, 'content' => $card]]];
    }

    public function handle(): void
    {
        $webhook = Webhook::query()->find($this->webhookId);
        if (! $webhook instanceof Webhook || ! $webhook->is_active) {
            return;
        }

        $body = (string) json_encode($this->body($webhook->format), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = ['Content-Type' => 'application/json', 'User-Agent' => 'Tracker-Webhook/1.0', 'X-Tracker-Event' => (string) ($this->payload['event'] ?? '')];
        if ($webhook->format === 'json' && filled($webhook->secret)) {
            $headers['X-Tracker-Signature'] = 'sha256='.hash_hmac('sha256', $body, (string) $webhook->secret);
        }

        try {
            $response = Http::withHeaders($headers)->timeout(10)->withoutRedirecting()->withBody($body, 'application/json')->post($webhook->url);
            $webhook->forceFill(['last_status' => $response->status(), 'last_error' => $response->successful() ? null : Str::limit($response->body(), 250), 'last_called_at' => now()])->save();
            if ($response->serverError()) {
                $this->release($this->backoff[min($this->attempts() - 1, 2)]);
            }
        } catch (Throwable $e) {
            $webhook->forceFill(['last_status' => null, 'last_error' => Str::limit($e->getMessage(), 250), 'last_called_at' => now()])->save();
            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff[min($this->attempts() - 1, 2)]);
            }
        }
    }
}
