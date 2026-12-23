<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Statuses\StatusSetRepository;
use App\Support\Tickets\TicketService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Dati di prova: progetto
 * «Tracker UI Demo», utenti per ogni livello, tre anomalie con note
 * pubbliche e private ed etichetta. Solo per lo sviluppo locale.
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Password di tutti gli utenti di prova: dev-only-local.
 */
final class DemoSeeder extends Seeder
{
    public const PASSWORD = 'dev-only-local';

    public function run(TicketService $tickets, StatusSetRepository $statuses): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Il seeder di prova non si esegue in produzione.');
        }

        // Stati del preset con i nomi italiani del vecchio tracker, se mancano.
        if (Status::query()->doesntExist()) {
            $statuses->save($statuses->fromPreset(), null);
        }

        DB::transaction(function () use ($tickets): void {
            $admin = User::query()->firstOrCreate(['username' => 'administrator'], [
                'name' => '', 'email' => 'root@localhost', 'password' => self::PASSWORD,
                'role' => 'administrator', 'all_projects' => true,
            ]);

            $project = Project::query()->firstOrCreate(['name' => 'Tracker UI Demo'], ['description' => 'Isolated fixtures for Light/Dark UI validation.']);
            $category = Category::query()->firstOrCreate(['project_id' => $project->id, 'name' => 'Interfaccia']);
            Category::query()->firstOrCreate(['project_id' => null, 'name' => 'General']);

            $users = [];
            foreach ([
                'demo.manager' => ['Paolo Neri', 'manager', true],
                'demo.developer' => ['Elena Rossi', 'developer', true],
                'demo.updater' => ['Luca Bruni', 'updater', false],
                'demo.reporter' => ['Marco Bianchi', 'reporter', false],
                'demo.viewer' => ['Giulia Verdi', 'viewer', false],
                'demo.cliente' => ['Sara Gialli', 'reporter', false],
            ] as $username => [$name, $role, $internal]) {
                $user = User::query()->firstOrCreate(['username' => $username], [
                    'name' => $name, 'email' => $username.'@example.test', 'password' => self::PASSWORD,
                    'role' => $role, 'all_projects' => $internal,
                ]);
                if (! $internal) {
                    $user->projects()->syncWithoutDetaching([$project->id => ['only_own_tickets' => $username === 'demo.cliente']]);
                }
                $users[$username] = $user;
            }

            ProjectVersion::query()->firstOrCreate(['project_id' => $project->id, 'name' => '1.0'], ['is_released' => true, 'released_at' => now()->subMonth(), 'description' => 'Versione pubblicata']);
            $next = ProjectVersion::query()->firstOrCreate(['project_id' => $project->id, 'name' => '1.1'], ['is_released' => false, 'released_at' => now(), 'description' => 'Prossimo rilascio']);

            if (Ticket::query()->where('project_id', $project->id)->exists()) {
                return;
            }

            $created = [];
            foreach ([
                'Il filtro assegnatario non mantiene la selezione',
                'Verificare il caricamento degli allegati da dispositivo mobile',
                'Uniformare i messaggi di conferma del progetto',
            ] as $index => $summary) {
                $ticket = $tickets->create($users['demo.reporter'], [
                    'project_id' => $project->id,
                    'category_id' => $category->id,
                    'is_private' => false,
                    'summary' => $summary,
                    'description' => "Dati dimostrativi per verificare la leggibilità e il comportamento dell'interfaccia.\n\nControllare i campi, le azioni e la cronologia in entrambi i temi, senza modificare i workflow originali.",
                    'steps_to_reproduce' => "1. Aprire la pagina del progetto.\n2. Selezionare un assegnatario.\n3. Verificare il risultato con tastiera e mouse.",
                    'priority' => $index === 0 ? 40 : 30,
                    'severity' => $index === 0 ? 60 : 50,
                    'reproducibility' => $index === 0 ? 10 : 70,
                ]);
                $tickets->update($admin, $ticket, ['target_version_id' => $next->id]);
                if ($index === 0) {
                    $tickets->assign($admin, $ticket->refresh(), $users['demo.developer']->id);
                }
                $created[] = $ticket->refresh();
            }

            $first = $created[0];
            $tickets->addNote($users['demo.reporter'], $first, 'Ho riprodotto il comportamento. Verifichiamo anche la ricerca per username e la navigazione da tastiera.');
            $tickets->addNote($users['demo.developer'], $first, "La selezione deve utilizzare esclusivamente gli utenti assegnabili al progetto.\n\nVerificare la persistenza del tema dopo un aggiornamento della pagina e mantenere leggibili i testi lunghi e i collegamenti: https://www.example.org/");
            $tickets->addNote($users['demo.developer'], $first, 'Nota privata di prova: visibile soltanto ai ruoli autorizzati.', private: true);
            $tickets->attachTags($admin, $first, 'ui-demo');
        });
    }
}
