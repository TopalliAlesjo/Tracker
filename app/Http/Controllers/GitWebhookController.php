<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Locales;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * POST /git/webhook: push da GitHub, GitLab o Gitea (config/tracker/git.php).
 */
final class GitWebhookController extends Controller
{
    private const FIX_WORDS = 'fix(?:es|ed)?|close[sd]?|resolve[sd]?|risolve|risolto|chiude|chiuso';

    public function __invoke(Request $request, TicketService $tickets): JsonResponse
    {
        $secret = (string) config('tracker.git.secret');
        abort_if($secret === '' || ! $this->verified($request, $secret), 404);

        $user = User::query()->where('username', (string) config('tracker.git.username'))->where('is_active', true)->first();
        abort_unless($user instanceof User, 503, __('Utente Git non configurato (TRACKER_GIT_USER).'));

        $payload = $request->json()->all();
        $repository = (string) ($payload['repository']['full_name'] ?? $payload['project']['path_with_namespace'] ?? $payload['repository']['name'] ?? 'repository');
        $branch = Str::after((string) ($payload['ref'] ?? ''), 'refs/heads/');
        $results = [];

        foreach (array_slice((array) ($payload['commits'] ?? []), 0, 100) as $commit) {
            if (! is_array($commit)) {
                continue;
            }
            $message = trim((string) ($commit['message'] ?? ''));
            $hash = Str::limit((string) ($commit['id'] ?? ''), 10, '');
            foreach ($this->references($message) as [$ticketId, $code, $fix]) {
                $ticket = Ticket::query()->with(['project', 'status'])->find($ticketId);
                if ($ticket === null || ! ProjectPermissions::canViewTicket($user, $ticket) || ($code !== null && $ticket->project->code !== $code)) {
                    continue;
                }
                // Lo stesso commit non si registra due volte (push ripetuti, più rami).
                if ($hash === '' || $ticket->notes()->where('body', 'like', '%`'.$hash.'`%')->exists()) {
                    continue;
                }
                $body = __('Commit `:hash` su :repository di :author:', [
                    'hash' => $hash, 'repository' => $repository.($branch !== '' ? ' ('.$branch.')' : ''), 'author' => (string) ($commit['author']['name'] ?? '?'),
                ], Locales::default())."\n\n".Str::limit($message, 2000)."\n\n".($commit['url'] ?? '');

                try {
                    $fixed = $tickets->batch(function () use ($tickets, $user, $ticket, $body, $fix): bool {
                        $fixStatus = $fix ? Status::query()->where('key', (string) config('tracker.git.fix_status'))->where('is_active', true)->first() : null;
                        if ($fixStatus !== null && $ticket->status_id !== $fixStatus->id) {
                            try {
                                $ticket = $tickets->changeStatus($user, $ticket, $fixStatus);
                                $tickets->addNote($user, $ticket->refresh(), trim($body), withStatusChange: true);

                                return true;
                            } catch (ValidationException) {
                                // Stato non raggiungibile secondo il workflow: resta almeno la nota del commit.
                            }
                        }
                        $tickets->addNote($user, $ticket, trim($body));

                        return $fixStatus !== null && $ticket->status_id === $fixStatus->id;
                    });
                    $results[] = ['issue' => $ticket->id, 'commit' => $hash, 'fixed' => $fixed];
                } catch (Throwable $e) {
                    $results[] = ['issue' => $ticket->id, 'commit' => $hash, 'error' => Str::limit($e->getMessage(), 200)];
                }
            }
        }

        return response()->json(['processed' => $results]);
    }

    /**
     * Riferimenti nel messaggio: «#123» o «PRT-123» (codice in maiuscolo). Una
     * parola chiave («fixes», «chiude»…) vale per tutto l'elenco che la segue:
     * «fixes #1, #2 e PRT-3». Le righe di merge di GitHub/GitLab («Merge pull
     * request #45», «See merge request !7») citano richieste, non anomalie.
     *
     * @return list<array{0: int, 1: string|null, 2: bool}> [anomalia, codice progetto, fix]
     */
    private function references(string $message): array
    {
        $message = (string) preg_replace('/^\s*(Merge (pull|merge) request\b.*|See merge request\b.*)$/mi', '', $message);
        // Riferimenti a pull request scritti nel testo: «PR #12», «pull request #12».
        $message = (string) preg_replace('/\b(PR|pull request|merge request)\s*[#!]\d+/i', '', $message);

        $ref = '(?:#\d+|\b(?-i:[A-Z][A-Z0-9]{1,9})-\d+)';
        $separator = '(?:\s*(?:,|&|\band\b|\be\b)\s*|\s+)';
        $fixed = [];
        preg_match_all('/\b(?:'.self::FIX_WORDS.')\b\s*:?\s+('.$ref.'(?:'.$separator.$ref.')*)/i', $message, $lists);
        foreach ($lists[1] as $list) {
            preg_match_all('/'.$ref.'/i', $list, $items);
            foreach ($items[0] as $item) {
                $fixed[strtoupper($item)] = true;
            }
        }

        preg_match_all('/(?<![\w&\/])#(\d+)\b|\b(?-i:([A-Z][A-Z0-9]{1,9}))-(\d+)\b/i', $message, $matches, PREG_SET_ORDER);
        $refs = [];
        foreach ($matches as $m) {
            $id = (int) (($m[1] ?? '') !== '' ? $m[1] : ($m[3] ?? 0));
            if ($id > 0) {
                $code = ($m[2] ?? '') !== '' ? $m[2] : null;
                $fix = isset($fixed[strtoupper($m[0])]);
                $refs[$id] = [$id, $code ?? $refs[$id][1] ?? null, ($refs[$id][2] ?? false) || $fix];
            }
        }

        return array_values($refs);
    }

    private function verified(Request $request, string $secret): bool
    {
        $body = $request->getContent();
        if ($request->hasHeader('X-Hub-Signature-256')) {
            return hash_equals('sha256='.hash_hmac('sha256', $body, $secret), (string) $request->header('X-Hub-Signature-256'));
        }
        if ($request->hasHeader('X-Gitea-Signature')) {
            return hash_equals(hash_hmac('sha256', $body, $secret), (string) $request->header('X-Gitea-Signature'));
        }
        if ($request->hasHeader('X-Gitlab-Token')) {
            return hash_equals($secret, (string) $request->header('X-Gitlab-Token'));
        }

        return false;
    }
}
