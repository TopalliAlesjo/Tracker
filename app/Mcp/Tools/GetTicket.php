<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Support\TicketPresenter;
use App\Support\CustomFields\CustomFields;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\HistoryLabels;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description(<<<'MD'
    Legge un ticket completo: campi, note visibili all'utente (dalla più vecchia, con tempo registrato
    e numero di versioni), allegati (id, nome, tipo, `readable` se read-attachment può leggerli),
    relazioni, etichette, campi personalizzati, `watching` (se l'utente lo segue) e `you_can`:
    cosa l'utente può fare ora, gli stati raggiungibili (`change_status_to`) e `path_to_resolved`,
    la sequenza di stati per arrivare a «risolto» (null se l'utente non può arrivarci da solo).
    Con `include_history` aggiunge la cronologia, dalla modifica più vecchia.
    MD)]
#[IsReadOnly]
#[IsIdempotent]
final class GetTicket extends TrackerTool
{
    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate(['id' => ['required', 'integer'], 'include_history' => ['sometimes', 'boolean']]);
        $user = $this->actor($request);
        $ticket = $this->ticket($user, $data['id']);
        $result = TicketPresenter::full($user, $ticket);

        if (($data['include_history'] ?? false) && ProjectPermissions::can($user, $ticket->project, 'history.view')) {
            // Dal più vecchio al più recente, come le note.
            $history = $ticket->history()->reorder();
            CustomFields::hideUnreadable($history, $user, $ticket->project);
            $result['history'] = $history->with('user')->orderBy('created_at')->orderBy('id')->limit(300)->get()->map(function ($row): array {
                [$label, $change] = HistoryLabels::row($row);

                return [
                    'date' => TicketPresenter::date($row->created_at),
                    'user' => $row->user?->username,
                    'type' => $row->field,
                    'description' => $label,
                    'change' => $change !== '' ? $change : null,
                ];
            })->all();
        }

        return Response::structured($result);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Numero del ticket.')->required(),
            'include_history' => $schema->boolean()->description('Includi la cronologia delle modifiche (se l\'utente può vederla).'),
        ];
    }
}
