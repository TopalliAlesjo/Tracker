<?php

use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Install\Installation;
use App\Support\Statuses\StatusSetRepository;
use App\Support\Tickets\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

require_once __DIR__.'/LegacyFixture.php';

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Unit');

/**
 * Installa l'applicazione con il preset predefinito e restituisce l'amministratore.
 */
function installTracker(): User
{
    $admin = User::factory()->administrator()->create(['username' => 'admin', 'name' => 'Admin']);
    app(StatusSetRepository::class)->save(app(StatusSetRepository::class)->fromPreset(), null);
    app(Installation::class)->markComplete();

    return $admin;
}

/**
 * @return list<array<string, mixed>>
 */
function presetRows(): array
{
    return app(StatusSetRepository::class)->fromPreset();
}

function rowIndex(array $rows, string $key): int
{
    $index = array_search($key, array_column($rows, 'key'), true);

    if ($index === false) {
        throw new RuntimeException("Stato $key non trovato");
    }

    return $index;
}

/**
 * Ticket aperto da $reporter nel progetto, tramite TicketService (come l'interfaccia).
 *
 * @param  array<string, mixed>  $data
 */
function openTicket(User $reporter, Project $project, array $data = []): Ticket
{
    return app(TicketService::class)->create($reporter, array_merge([
        'project_id' => $project->id,
        'summary' => 'Problema di prova',
        'description' => 'Descrizione',
        'is_private' => false,
    ], $data));
}

/**
 * Cliente con accesso al progetto (e opzioni della riga di accesso).
 *
 * @param  array<string, mixed>  $access
 */
function clientOf(Project $project, array $access = [], array $attributes = []): User
{
    $user = User::factory()->create(array_merge(['all_projects' => false, 'role' => 'reporter'], $attributes));
    $user->projects()->attach($project, $access);

    return $user;
}

/**
 * PNG 1×1 reale (senza estensione GD).
 */
function fakePng(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
}

/** @return list<string> testi italiani visibili nella pagina */
function italianTexts(string $html): array
{
    $html = (string) preg_replace(['#<!--.*?-->#s', '#<(style|script)\b.*?</\1>#s', '#\swire:(snapshot|effects)="[^"]*"#', '#<details class="language-menu.*?</details>#s'], '', $html);
    preg_match_all('#>([^<>]+)<|\s(?:title|placeholder|aria-label|value|alt|wire:confirm|data-confirm)="([^"]*)"#u', $html, $found, PREG_SET_ORDER);
    $words = '/\b(anomali[ae]|dell[aeo]|degli|nell[aeo]|quest[aoei]|sono|nessun[oa]?|stat[oi]|puoi|scegli|modifica|salva|elimina\w*|cancellat[oa]|errore|progett[oi]|utent[ei]|aggiung\w+|cerca|assegnat[aeo]|che|con|non|tutt[ie]|il|gli|una|dal|alla|giorni|oggi|priorità|gravità|versione|categori[ae]|nota|privat[oa]|pubblic[oa]|è|più|perché|apert[oa]|chius[oa]|risolt[oa]|nuov[oa]|mostra|vai|apri|chiudi|annulla|senza|quando|attività|riepilogo|dopo|azienda)\b/iu';
    // Un testo identico a una chiave del vocabolario non è passato da __().
    $english = json_decode((string) file_get_contents(lang_path('en.json')), true);
    $untranslated = array_diff_key(array_filter($english, fn (string $value, string $key): bool => $value !== $key, ARRAY_FILTER_USE_BOTH), array_flip($english));
    $texts = [];
    foreach ($found as $match) {
        $text = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(($match[2] ?? '') !== '' ? $match[2] : $match[1], ENT_QUOTES)));
        // «Italiano» è il nome della lingua, «e» un tasto, «Nome» una città (fuso orario), «altro» e «gruppo:» valori interni.
        if ((isset($untranslated[$text]) || preg_match($words, $text) === 1) && ! in_array($text, ['Italiano', 'e', 'Nome', 'altro'], true) && ! str_starts_with($text, 'gruppo:')) {
            $texts[] = mb_substr($text, 0, 120);
        }
    }

    return array_values(array_unique($texts));
}
