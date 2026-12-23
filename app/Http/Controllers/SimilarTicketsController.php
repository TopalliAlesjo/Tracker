<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Projects\ProjectPermissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * «Anomalie simili» mentre si scrive il riassunto di una nuova segnalazione
 * (richiesta aperta del vecchio tracker: cercare i duplicati prima di inviare).
 * Solo anomalie che l'utente vede, nel progetto scelto.
 */
final class SimilarTicketsController extends Controller
{
    private const LIMIT = 5;

    /** Parole troppo comuni per distinguere un'anomalia da un'altra. */
    private const STOPWORDS = ['della', 'delle', 'dello', 'degli', 'nella', 'nelle', 'nello', 'quando', 'questo', 'questa', 'sono', 'anche', 'come', 'dopo', 'prima', 'senza', 'with', 'from', 'that', 'this', 'when', 'errore', 'problema'];

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:128'], 'project_id' => ['required', 'integer']]);
        $user = $request->user();
        assert($user instanceof User);

        $project = Project::query()->find((int) $data['project_id']);
        if ($project === null || ! ProjectPermissions::canAccess($user, $project)) {
            return response()->json([]);
        }

        $words = self::words($data['q']);
        if ($words === []) {
            return response()->json([]);
        }

        $candidates = ProjectPermissions::visibleTickets($user)
            ->where('tickets.project_id', $project->id)
            ->where(function (Builder $q) use ($words): void {
                foreach ($words as $word) {
                    $q->orWhere('tickets.summary', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word).'%');
                }
            })
            ->with('status')
            ->latest('tickets.updated_at')->limit(50)->get();

        // Più parole in comune nel riassunto = più simile; a parità, la più recente.
        $scored = $candidates->map(function (Ticket $ticket) use ($words): array {
            $summary = mb_strtolower($ticket->summary);
            $hits = count(array_filter($words, fn (string $w): bool => str_contains($summary, $w)));

            return [$ticket, $hits / count($words)];
        })->filter(fn (array $pair): bool => $pair[1] >= 0.5 || count($words) === 1)
            ->sortByDesc(fn (array $pair): float => $pair[1])->take(self::LIMIT);

        return response()->json($scored->map(fn (array $pair): array => [
            'id' => $pair[0]->displayId(),
            'summary' => $pair[0]->summary,
            'status' => $pair[0]->status->label(),
            'url' => route('tickets.show', $pair[0]),
        ])->values());
    }

    /**
     * @return list<string>
     */
    private static function words(string $text): array
    {
        $words = preg_split('/[^\pL\pN]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($words, fn (string $w): bool => mb_strlen($w) >= 4 && ! in_array($w, self::STOPWORDS, true))));
    }
}
