<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\Status;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Support\Install\Installation;
use App\Support\Locales;
use App\Support\Statuses\StatusSetRepository;
use App\Support\Tickets\TicketService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->admin = installTracker();
    $this->project = Project::query()->create(['name' => 'Portale']);
});

/** @return list<string> testi scritti dentro __() e trans_choice() */
function sourceTexts(): array
{
    $texts = [];
    foreach ([...File::allFiles(app_path()), ...File::allFiles(resource_path('views'))] as $file) {
        preg_match_all('/(?<![\w>])(?:__|trans_choice)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/', $file->getContents(), $found, PREG_SET_ORDER);
        foreach ($found as $match) {
            $texts[] = isset($match[2]) ? stripcslashes($match[2]) : str_replace(["\\'", '\\\\'], ["'", '\\'], $match[1]);
        }
        preg_match_all('/#\[Title\(\'([^\']+)\'\)\]/', $file->getContents(), $titles);
        $texts = [...$texts, ...$titles[1]];
    }

    // Solo i testi veri: «:from → :to» non ha niente da tradurre.
    return array_values(array_filter(array_unique($texts), fn (string $text) => preg_match('/\pL/u', (string) preg_replace('/:\w+/', '', $text)) === 1));
}

/** @return list<string> */
function placeholders(string $text): array
{
    preg_match_all('/(?<!\w):[a-z]\w*|%[sd]|<[^>]+>/', $text, $found);
    $list = array_unique($found[0]);
    sort($list);

    return $list;
}

it('ha ogni testo tradotto in tutte le lingue, con gli stessi segnaposto', function () {
    foreach (array_diff(array_keys(Locales::all()), ['it']) as $locale) {
        $translations = json_decode(File::get(lang_path("$locale.json")), true, flags: JSON_THROW_ON_ERROR);

        expect(array_values(array_diff(sourceTexts(), array_keys($translations))))->toBe([], "Testi senza traduzione in lang/$locale.json");

        foreach ($translations as $italian => $translated) {
            expect($translated)->not->toBe('')
                ->and(placeholders($translated))->toBe(placeholders($italian), "Segnaposto diversi: $italian")
                ->and(substr_count($translated, '|'))->toBe(substr_count($italian, '|'), "Plurali diversi: $italian");
        }
    }
});

it('traduce anche le etichette di configurazione', function () {
    app()->setLocale('en');
    $labels = [
        ...array_values(config('tracker.fields.priorities')), ...array_values(config('tracker.fields.severities')),
        ...array_values(config('tracker.fields.resolutions')), ...array_values(config('tracker.fields.reproducibilities')),
        ...array_column(config('tracker.notifications.events'), 'label'),
    ];
    foreach ($labels as $label) {
        expect(trans()->hasForLocale($label, 'en'))->toBeTrue("«{$label}» senza traduzione");
    }
});

it('mostra le pagine nella lingua scelta dall\'utente', function () {
    $user = User::factory()->role('administrator')->create();
    $this->actingAs($user)->get('/')->assertSee('<html lang="it"', false)->assertSee('Nuova anomalia');

    $this->post('/account/preferences', [
        'refresh_delay' => 30, 'redirect_delay' => 2, 'bugnote_order' => 'ASC', 'timezone' => 'Europe/Rome', 'font_family' => 'Open Sans', 'language' => 'en',
    ])->assertSessionHasNoErrors();

    $this->actingAs($user->fresh())->get('/')->assertSee('<html lang="en"', false)->assertSee('New issue')->assertDontSee('Nuova anomalia');
});

it('rifiuta una lingua che non c\'è', function () {
    $this->actingAs(User::factory()->role('developer')->create())->post('/account/preferences', [
        'refresh_delay' => 30, 'redirect_delay' => 2, 'bugnote_order' => 'ASC', 'timezone' => 'Europe/Rome', 'font_family' => 'Open Sans', 'language' => 'xx',
    ])->assertSessionHasErrors('language');
    $this->get('/language/xx')->assertNotFound();
});

it('prima di entrare ricorda la lingua scelta, altrimenti usa quella predefinita', function () {
    $this->get('/login')->assertSee('<html lang="it"', false)->assertSee('Nome utente');
    $this->get('/language/en')->assertRedirect()->assertCookie(Locales::COOKIE, 'en');
    $this->withCookie(Locales::COOKIE, 'en')->get('/login')->assertSee('<html lang="en"', false)->assertSee('Username');

    config(['tracker.general.locale' => 'en']);
    $this->withCookie(Locales::COOKIE, '')->get('/login')->assertSee('<html lang="en"', false);
});

it('tiene in italiano ciò che salva e lo traduce quando lo mostra', function () {
    $this->admin->forceFill(['preferences' => ['account' => ['language' => 'en']]])->save();
    $ticket = openTicket($this->admin, $this->project);
    app()->setLocale('en');
    app(TicketService::class)->update($this->admin, $ticket, ['priority' => 50]);

    $this->assertDatabaseHas('ticket_history', ['ticket_id' => $ticket->id, 'new_value' => 'urgente']);
    $this->actingAs($this->admin)->get("/tickets/{$ticket->id}")->assertOk()->assertSee('urgent')->assertDontSee('urgente');
});

it('scrive le email nella lingua di chi le riceve', function () {
    $reader = User::factory()->role('developer')->create(['preferences' => ['account' => ['language' => 'en']]]);
    expect($reader->preferredLocale())->toBe('en')->and($this->admin->preferredLocale())->toBe('it');

    app()->setLocale($reader->preferredLocale());
    $html = (string) (new ResetPasswordNotification('x', true))->toMail($reader)->render();
    expect($html)->toContain('<html lang="en"')->toContain('Set the password')->not->toContain('Imposta');
});

it('ha i messaggi di errore in inglese', function () {
    app()->setLocale('en');
    expect(validator(['name' => ''], ['name' => 'required'])->errors()->first())->toBe('The full name field is required.');
});

it('nell\'editor degli stati il nome principale è nella lingua predefinita', function () {
    config(['tracker.general.locale' => 'en']);
    app()->setLocale('en');
    $rows = app(StatusSetRepository::class)->load();
    expect(collect($rows)->firstWhere('key', 'new')['labels']['en'])->toBe('New');

    // Uno stato scritto solo in italiano resta utilizzabile.
    Status::query()->where('key', 'new')->update(['labels' => ['it' => 'Nuovo']]);
    $new = Status::query()->where('key', 'new')->firstOrFail();
    expect($new->label())->toBe('Nuovo');
    expect(collect(app(StatusSetRepository::class)->load())->firstWhere('key', 'new')['labels']['en'])->toBe('Nuovo');
});

it('cambia lingua mentre si inserisce la password, senza perdere il nome utente', function () {
    $this->get('/login/password')->assertRedirect('/login');

    $this->post('/login/password', ['username' => 'chiunque'])->assertOk()->assertSee("Inserisci la password per 'chiunque'");
    $this->from('/login/password')->get('/language/en')->assertRedirect('/login/password');
    $this->withCookie(Locales::COOKIE, 'en')->get('/login/password')->assertOk()->assertSee("Enter the password for 'chiunque'");
});

it('ogni pagina con il menu della lingua si può riaprire dopo la scelta', function () {
    $this->get('/forgot-password')->assertOk()->assertSee('language-menu');
    $this->get('/reset-password/x?email=a@example.test')->assertOk()->assertSee('language-menu');

    // Chi è entrato usa la lingua delle Preferenze: il menu non avrebbe effetto.
    $this->actingAs($this->admin)->get('/reauthenticate')->assertOk()->assertDontSee('language-menu');
});

it('durante l\'installazione segue la lingua del browser, inglese se non c\'è', function (string $header, string $expected) {
    DB::table('settings')->where('key', 'installed_at')->delete();
    app()->forgetInstance(Installation::class);
    $this->withHeaders(['Accept-Language' => $header])->get('/install')->assertSee('<html lang="'.$expected.'"', false);
})->with([['it-IT,it;q=0.9', 'it'], ['en-US', 'en'], ['de-DE,de;q=0.9', 'en'], ['fr,it;q=0.5', 'it']]);

it('scrive date e numeri come si usa nella lingua', function () {
    $day = Carbon::parse('2026-12-05');
    expect(Locales::date($day, 'd/m/Y H:i'))->toBe('05/12/2026 00:00')->and(Locales::date($day, 'd/m'))->toBe('05/12')
        ->and(Locales::number(1234.5, 1))->toBe('1.234,5')->and(Locales::date(null, 'd/m'))->toBeNull();

    app()->setLocale('en');
    expect(Locales::date($day, 'd/m/Y H:i'))->toBe('2026-12-05 00:00')->and(Locales::date($day, 'd/m'))->toBe('Dec 5')
        ->and(Locales::number(1234.5, 1))->toBe('1,234.5');
});

it('mesi delle statistiche e data di rilascio seguono la lingua', function (string $locale, string $month, string $released) {
    $this->admin->forceFill(['preferences' => ['account' => ['language' => $locale]]])->save();
    $version = ProjectVersion::query()->create(['project_id' => $this->project->id, 'name' => '1.0', 'is_released' => true, 'released_at' => '2026-07-10']);
    $this->travelTo('2026-07-15 10:00:00');
    $ticket = openTicket($this->admin, $this->project);
    app(TicketService::class)->changeStatus($this->admin, $ticket, Status::query()->where('key', 'suspended')->sole());
    $ticket->refresh()->forceFill(['fixed_in_version_id' => $version->id])->save();
    $this->actingAs($this->admin)->get('/changelog?version_id='.$version->id)->assertOk()->assertSee($released.' 2026-07-10');
    $this->get('/summary')->assertOk()->assertSee($month);
})->with([['it', 'lug 26', 'Rilasciata'], ['en', 'Jul 26', 'Released']]);
