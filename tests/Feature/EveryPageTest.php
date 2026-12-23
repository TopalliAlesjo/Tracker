<?php

declare(strict_types=1);

use App\Livewire\Admin\ProjectManager;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\NoteTemplate;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\SavedFilter;
use App\Models\Status;
use App\Models\Tag;
use App\Models\User;
use App\Models\Webhook;
use App\Support\Audit;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
 * Apre ogni pagina dell'applicazione. L'elenco viene dalle rotte: una pagina
 * nuova è controllata da sola. I dati di prova sono in inglese, così ciò che
 * resta in italiano è un testo non tradotto.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portal', 'code' => 'PRT', 'description' => 'Main website']);
    $category = Category::query()->create(['project_id' => $this->project->id, 'name' => 'Interface']);
    $released = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '1.0', 'is_released' => true, 'released_at' => now()->subMonth()]);
    $next = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '1.1', 'is_released' => false, 'released_at' => now()->addMonth()]);
    $field = CustomField::query()->create(['name' => 'Browser', 'type' => 'string', 'default_value' => '']);
    $this->project->customFields()->attach($field->id, ['sequence' => 10]);

    $service = app(TicketService::class);
    $this->ticket = openTicket($this->admin, $this->project, [
        'summary' => 'Login is slow', 'description' => 'See #2', 'category_id' => $category->id,
        'version_id' => $released->id, 'target_version_id' => $next->id, 'due_date' => now()->subDay(),
    ]);
    $this->other = openTicket($this->admin, $this->project, ['summary' => 'Export fails', 'description' => 'Empty file', 'is_private' => true]);
    $service->assign($this->admin, $this->ticket, $this->admin->id);
    $service->update($this->admin, $this->ticket->refresh(), ['priority' => 50, 'severity' => 70, 'fixed_in_version_id' => $next->id]);
    $this->note = $service->addNote($this->admin, $this->ticket->refresh(), 'First answer');
    $service->attachTags($this->admin, $this->ticket, 'backend');
    $this->actingAs($this->admin)->put("/notes/{$this->note->id}", ['bugnote_text' => 'Second answer'])->assertSessionHasNoErrors();
    $this->post("/tickets/{$this->ticket->id}/notes", ['bugnote_text' => 'With a file', 'ufile' => [fakePng('screen.png')]])->assertSessionHasNoErrors();
    $this->post("/tickets/{$this->ticket->id}/relations", ['rel_type' => 1, 'dest_bug_id' => (string) $this->other->id]);

    $this->filter = SavedFilter::query()->create(['user_id' => $this->admin->id, 'name' => 'Mine', 'criteria' => [], 'is_public' => true]);
    NoteTemplate::query()->create(['user_id' => $this->admin->id, 'name' => 'Thanks', 'body' => 'Thank you']);
    Webhook::query()->create(['name' => 'Chat', 'url' => 'https://hooks.example.test/x', 'format' => 'slack', 'events' => ['ticket_created'], 'is_active' => true, 'last_called_at' => now(), 'last_status' => 404]);
    foreach (array_keys(Audit::actions()) as $action) {
        Audit::log($action, $this->project, ['nome' => 'Portal']);
    }
});

/** @return array<string, string> nome o indirizzo della rotta => indirizzo da aprire */
function everyPage(object $test): array
{
    $values = [
        'ticket' => $test->ticket->id, 'note' => $test->note->id, 'user' => $test->admin->id, 'tag' => Tag::query()->value('id'),
        'attachment' => Attachment::query()->value('id'), 'token' => 'x', 'locale' => 'en', 'page' => 'my_view_page',
    ];
    $pages = [];
    foreach (Route::getRoutes() as $route) {
        $uri = $route->uri();
        // Non sono pagine: API e file. Le notifiche, i feed e l'SSO hanno test propri.
        if (! in_array('GET', $route->methods(), true) || preg_match('#^(api/|livewire|storage|mcp$|up$|install$|rss/|attachments/\{attachment\}/source|login/sso|tickets/\{ticket\}/status|session/|_|notifications/\{)#', $uri) === 1) {
            continue;
        }
        $pages[$uri] = '/'.ltrim((string) preg_replace_callback('/\{(\w+)\??\}/', fn (array $m) => (string) $values[$m[1]], $uri), '/');
    }
    foreach (['collegare', 'strumenti', 'token', 'registro'] as $tab) {
        $pages["admin/mcp $tab"] = "/admin/mcp?vista=$tab";
    }

    foreach (array_keys(ProjectManager::TABS) as $tab) {
        $pages["admin/projects $tab"] = "/admin/projects?project={$test->project->id}&tab=$tab";
    }

    return $pages + [
        'notes di un\'anomalia privata' => "/tickets/{$test->other->id}",
        'cambio stato' => "/tickets/{$test->ticket->id}/status?new_status=".Status::query()->where('key', 'feedback')->value('id'), 'ricerca' => '/search?q=login',
        'webhook nuovo' => '/admin/webhooks?id=nuovo', 'campo nuovo' => '/admin/custom-fields?id=nuovo', 'pagina che non c\'è' => '/missing-page', 'anomalia che non c\'è' => '/tickets/99999',
    ];
}

it('apre ogni pagina con ogni ruolo senza errori', function (string $role) {
    $user = $role === 'administrator' ? $this->admin : User::factory()->role($role)->create(['all_projects' => true]);

    $broken = [];
    foreach (everyPage($this) as $page => $url) {
        $status = $this->actingAs($user->fresh())->get($url)->getStatusCode();
        $expected = str_contains($page, 'che non c\'è') ? [404] : ($role === 'administrator' ? [200, 301, 302] : [200, 301, 302, 403, 404]);
        if (! in_array($status, $expected, true)) {
            $broken[] = "$url → $status";
        }
    }
    expect($broken)->toBe([]);
})->with(fn () => ['viewer', 'reporter', 'updater', 'developer', 'manager', 'administrator']);

it('in inglese non resta niente in italiano', function () {
    config(['tracker.general.locale' => 'en']);
    $this->admin->forceFill(['preferences' => ['account' => ['language' => 'en']]])->save();

    $left = [];
    foreach (everyPage($this) as $url) {
        $response = $this->actingAs($this->admin->fresh())->get($url);
        if (str_contains((string) $response->headers->get('content-type'), 'html') && ! $response->isRedirect()) {
            foreach (italianTexts((string) $response->getContent()) as $text) {
                $left[$text] = $url;
            }
        }
    }
    expect($left)->toBe([]);
});

it('chi non è entrato arriva all\'accesso da ogni pagina riservata', function () {
    auth()->logout();
    $open = ['login', 'login/password', 'login/two-factor', 'forgot-password', 'reset-password/{token}', 'language/{locale}', '{page}.php', 'pagina che non c\'è'];
    foreach (array_diff_key(everyPage($this), array_flip($open)) as $url) {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($url)->assertRedirect(route('login'));
    }
});

it('le pagine aperte da un modulo si possono anche ricaricare', function () {
    $this->actingAs($this->admin)->post('/tickets/bulk', ['action' => 'CLOSE', 'bug_arr' => [$this->ticket->id]])->assertOk();
    // Cambio progetto o errore in un campo: si torna alla pagina di prima.
    $this->from('/tickets/bulk')->get("/set-project?project_id={$this->project->id}")->assertRedirect();
    $this->get('/tickets/bulk')->assertRedirect('/tickets');
    $this->get('/tickets/bulk/apply')->assertRedirect('/tickets');
});
