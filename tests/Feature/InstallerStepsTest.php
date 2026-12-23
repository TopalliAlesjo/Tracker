<?php

use App\Livewire\Admin\GeneralSettings;
use App\Livewire\Install\Installer;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Import\LegacyImport;
use App\Support\Import\LegacySource;
use App\Support\Import\LegacyStatusRows;
use App\Support\Install\Installation;
use App\Support\Mail\SmtpProbe;
use App\Support\Settings;
use App\Support\Statuses\StatusSetRepository;
use App\Support\System\SystemSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Server di posta finto: ricorda i collegamenti e può rifiutarli. */
function fakeSmtp(?string $error = null): SmtpProbe
{
    $probe = new class($error) extends SmtpProbe
    {
        /** @var list<array<string, mixed>> */
        public array $connected = [];

        /** @var list<string> */
        public array $sent = [];

        public function __construct(public ?string $error) {}

        public function connect(array $mailer): void
        {
            throw_if($this->error !== null, RuntimeException::class, (string) $this->error);
            $this->connected[] = $mailer;
        }

        public function send(array $mailer, string $fromAddress, string $fromName, string $to): void
        {
            $this->connect($mailer);
            $this->sent[] = $to;
        }
    };
    app()->instance(SmtpProbe::class, $probe);

    return $probe;
}

function installerAt(string $step)
{
    $component = Livewire::test(Installer::class)->call('prepareDatabase')
        ->set('siteUrl', 'https://tracker.example.test')->call('confirmSite')
        ->set('username', 'capo')->set('name', 'Il Capo')->set('email', 'capo@example.test')
        ->set('password', 'una-password-lunga')->set('password_confirmation', 'una-password-lunga')->call('confirmAdmin');

    return $step === 'mail' ? $component : $component->set('mailMode', 'none')->call('confirmMail');
}

/** il vecchio tracker di prova su file: l'installazione riapre il collegamento con i dati del modulo. */
function legacyFile(): string
{
    $file = (string) tempnam(sys_get_temp_dir(), 'legacy');
    legacyFixture($file);

    return $file;
}

function legacyForm($component, string $file)
{
    return $component->set('origin', 'legacy')
        ->set('legacyHost', 'db.example.test')->set('legacyDatabase', $file)
        ->set('legacyUsername', 'lettore')->set('legacyPassword', 'segreto-import');
}

it('rifiuta un indirizzo o un fuso orario non validi', function () {
    Livewire::test(Installer::class)->call('prepareDatabase')
        ->set('siteUrl', 'javascript:alert(1)')->set('timezone', 'Roma')->call('confirmSite')
        ->assertHasErrors(['siteUrl', 'timezone'])->assertSet('step', 'site');
});

it('prova il server di posta prima di proseguire e lo salva cifrato', function () {
    fakeSmtp('Connection refused');
    $component = installerAt('mail')->assertSet('mailFromAddress', 'capo@example.test')
        ->assertSet('mailMode', 'none')->assertDontSee('Server SMTP')->call('toggleMail', true)->assertSee('Server SMTP')
        ->set('mailHost', 'smtp.example.test')->set('mailUsername', 'utente')->set('mailPassword', 'segreto-smtp')
        ->call('confirmMail')->assertHasErrors('mail')->assertSee('Connection refused')->assertSet('step', 'mail');

    $probe = fakeSmtp();
    $component->call('testMail')->assertHasNoErrors()->assertSee('Email di prova spedita');
    expect($probe->sent)->toBe(['capo@example.test']);

    $component->call('confirmMail')->assertHasNoErrors()->assertSet('step', 'data')->assertSet('mailPassword', '');
    expect($probe->connected[1])->toMatchArray(['host' => 'smtp.example.test', 'port' => 587, 'password' => 'segreto-smtp', 'require_tls' => true])
        ->and(json_encode($component->snapshot))->not->toContain('segreto-smtp');

    $component->set('projectName', 'Portale')->call('confirmData')->call('install')->assertHasNoErrors()->assertRedirect(route('home'));

    expect((string) Settings::get('site.mail'))->not->toContain('segreto-smtp')
        ->and(SystemSettings::mail()['password'] ?? null)->toBe('segreto-smtp')
        ->and(config('mail.default'))->toBe('smtp')
        ->and(config('mail.from.address'))->toBe('capo@example.test');
});

it('propone la porta della cifratura scelta senza toccare quella personale', function () {
    installerAt('mail')->set('mailEncryption', 'tls')->assertSet('mailPort', '465')
        ->set('mailPort', '2465')->set('mailEncryption', 'none')->assertSet('mailPort', '2465');
});

it('non accetta i passi prima del database né dopo l\'installazione', function () {
    Livewire::test(Installer::class)->call('confirmSite')->assertNotFound();

    $component = installerAt('data')->set('projectName', 'Portale')->call('confirmData');
    $component->call('install')->assertRedirect(route('home'));
    $component->call('confirmMail')->assertNotFound();
});

it('chiede progetto e categorie a chi parte da zero', function () {
    installerAt('data')->set('categories', ' , ')->call('confirmData')->assertHasErrors('projectName')
        ->set('projectName', 'Portale')->call('confirmData')->assertHasErrors('categories')->assertSet('step', 'data');
});

it('importa dal vecchio tracker durante l\'installazione e apre Tracker solo alla fine', function () {
    Storage::fake('local');
    $file = legacyFile();

    $component = legacyForm(installerAt('data'), $file)->call('confirmData')
        ->assertHasNoErrors()->assertSet('step', 'data')->assertSee('Trovato il vecchio tracker')
        ->call('confirmData')->assertSet('step', 'statuses')->assertSee('Corrispondenza con il vecchio tracker');
    expect(array_keys($component->get('statusMap')))->toBe([50, 71])
        ->and(json_encode($component->snapshot))->not->toContain('segreto-import');

    $component->call('install')->assertHasNoErrors()->assertSet('step', 'import')->assertSee('In attesa di partire');
    $admin = User::query()->sole();
    expect(app(Installation::class)->isComplete())->toBeFalse()
        ->and(LegacyImport::isPending())->toBeTrue()
        ->and((string) Settings::get('legacy.import'))->not->toContain('segreto-import');
    $this->get('/')->assertRedirect('/install');

    $this->artisan('tracker:import-pending')->assertSuccessful();

    $component->call('$refresh')->assertSee('Tracker è pronto')->assertSee('avvisi da controllare');
    app()->forgetScopedInstances();
    expect(app(Installation::class)->isComplete())->toBeTrue()
        ->and(LegacyImport::state()['source'])->toBeNull()
        ->and(Ticket::query()->findOrFail(1)->status->legacy_id)->toBe(50)
        ->and(Ticket::query()->findOrFail(2)->status->legacy_id)->toBe(71)
        ->and($admin->refresh()->email)->toBe('capo@example.test');

    $this->actingAs($admin)->get('/admin/system')->assertOk()->assertSee('Import dal vecchio tracker');
    $this->get('/tickets/1')->assertOk()->assertSee('Primo ticket');
    $this->artisan('tracker:import-pending')->assertSuccessful()->expectsOutputToContain('Nessun import');
    unlink($file);
});

it('l\'amministratore resta tale anche se nel vecchio tracker è un altro ruolo', function (array $legacy) {
    Storage::fake('local');
    $file = legacyFile();
    DB::connection('legacy')->table('legacy_user_table')->where('id', 3)->update($legacy);

    legacyForm(installerAt('data'), $file)->call('confirmData')->call('confirmData')->call('install')->assertHasNoErrors();
    $this->artisan('tracker:import-pending')->assertSuccessful();

    $admin = User::query()->where('username', 'capo')->sole();
    expect($admin->role)->toBe('administrator')->and($admin->all_projects)->toBeTrue()
        ->and($admin->email)->toBe('capo@example.test')->and($admin->legacy_id)->toBe(3)
        ->and(Ticket::query()->findOrFail(1)->reporter_id)->toBe($admin->id);
    unlink($file);
})->with([
    'stesso nome utente' => [['username' => 'capo', 'email' => 'vecchia@example.test']],
    'stessa email' => [['username' => 'boss', 'email' => 'capo@example.test']],
]);

it('riunisce gli stati secondo la corrispondenza scelta', function () {
    Storage::fake('local');
    $file = legacyFile();
    $component = legacyForm(installerAt('data'), $file)->call('confirmData')->call('confirmData');
    $rows = $component->get('rows');
    $closed = $rows[rowIndex($rows, 'closed')]['uid'];

    $component->set('statusMap.71', '')->call('install')->assertHasErrors('statusMap.71')
        ->set('statusMap.71', $closed)->call('install')->assertHasNoErrors();
    $this->artisan('tracker:import-pending')->assertSuccessful();

    expect(Ticket::query()->findOrFail(2)->status->key)->toBe('closed');
    unlink($file);
});

it('propone gli stati standard e aggiunge quelli personali con il loro nome', function () {
    legacyFixture();
    Schema::connection('legacy')->create('legacy_config_table', function (Blueprint $t) {
        $t->string('config_id');
        $t->integer('project_id');
        $t->integer('user_id');
        $t->text('value');
    });
    $m = DB::connection('legacy');
    $m->table('legacy_config_table')->insert([
        ['config_id' => 'status_enum_string', 'project_id' => 0, 'user_id' => 0, 'value' => '10:new,50:assigned,55:in review,80:resolved,90:closed'],
        ['config_id' => 'status_colors', 'project_id' => 0, 'user_id' => 0, 'value' => '{"in review":"#AABBCC"}'],
    ]);
    $m->table('legacy_bug_table')->where('id', 2)->update(['status' => 55]);

    $statuses = LegacySource::analyse($m, null)['statuses'];
    $builder = app(LegacyStatusRows::class);
    expect($builder->suggestPreset($statuses))->toBe('tracker_standard');

    $rows = $builder->rows('tracker_standard', $statuses);
    $row = $rows[rowIndex($rows, 'in_review')];
    expect($row)->toMatchArray(['legacy_id' => 55, 'color' => '#aabbcc', 'type' => 'open'])
        ->and($row['labels']['it'])->toBe('In review');
    app(StatusSetRepository::class)->save($rows, null);
    expect(Status::query()->count())->toBe(8);
});

it('spiega perché non riesce a leggere il vecchio tracker', function () {
    $empty = (string) tempnam(sys_get_temp_dir(), 'vuoto');
    config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => $empty, 'prefix' => '']]);

    legacyForm(installerAt('data'), $empty)->call('confirmData')
        ->assertHasErrors('legacy')->assertSee('non ci sono le tabelle del vecchio tracker')->assertSet('step', 'data')
        ->set('legacyFiles', '/cartella/che/non/esiste')->call('confirmData')->assertHasErrors('legacyFiles');
    unlink($empty);
});

it('dopo un errore l\'amministratore può correggere, riprovare o rinunciare', function () {
    Storage::fake('local');
    $file = legacyFile();
    $component = legacyForm(installerAt('data'), $file)->call('confirmData')->call('confirmData')->call('install');

    rename($file, $file.'.via');
    $this->artisan('tracker:import-pending')->assertFailed();
    $component->call('$refresh')->assertSee('si è fermata')->assertSee('Riprova');
    expect(app(Installation::class)->isComplete())->toBeFalse();

    // Chi non è l'amministratore vede solo che si è fermato, e può accedere.
    $admin = User::query()->sole();
    auth()->logout();
    Livewire::test(Installer::class)->assertSet('step', 'import')->assertSee('Entra come amministratore')->assertDontSee('lettore')
        ->call('retryImport')->assertForbidden();
    $this->get('/login', ['Accept-Language' => 'it'])->assertOk();
    $this->actingAs($admin);

    rename($file.'.via', $file);
    Livewire::test(Installer::class)->assertSet('legacyUsername', 'lettore')->call('retryImport')->assertHasNoErrors()->assertSee('In attesa di partire')
        ->call('skipImport')->assertRedirect(route('home'));
    app()->forgetScopedInstances();
    expect(app(Installation::class)->isComplete())->toBeTrue()->and(Ticket::query()->count())->toBe(0);
    unlink($file);
});

it('non legge allegati fuori dalla cartella indicata', function () {
    legacyFixture();
    $dir = sys_get_temp_dir().'/legacy-'.uniqid();
    mkdir($dir.'/files', recursive: true);
    file_put_contents($dir.'/segreto.txt', 'no');
    file_put_contents($dir.'/files/ok.bin', 'si');
    $files = DB::connection('legacy')->table('legacy_bug_file_table');
    (clone $files)->where('id', 2)->update(['diskfile' => '../segreto.txt']);
    expect(LegacySource::analyse(DB::connection('legacy'), $dir.'/files'))->toMatchArray(['disk_files' => 1, 'missing_files' => 1]);
    (clone $files)->where('id', 2)->update(['diskfile' => 'ok.bin']);
    expect(LegacySource::analyse(DB::connection('legacy'), $dir.'/files')['missing_files'])->toBe(0);
    array_map(unlink(...), [$dir.'/segreto.txt', $dir.'/files/ok.bin']);
    rmdir($dir.'/files');
    rmdir($dir);
});

it('le impostazioni si cambiano da Gestisci, solo per chi può', function () {
    $admin = installTracker();
    $this->actingAs(User::factory()->create(['role' => 'developer', 'all_projects' => true]))->get('/admin/settings')->assertForbidden();

    $probe = fakeSmtp();
    $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Impostazioni');
    Livewire::test(GeneralSettings::class)
        ->assertDontSee('siteName')->set('siteUrl', 'https://nuovo.example.test/')->call('saveSite')->assertHasNoErrors()->assertSee('Impostazioni salvate')
        ->set('mailMode', 'smtp')->set('mailHost', 'smtp.example.test')->set('mailFromAddress', 'tracker@example.test')->set('mailFromName', 'Assistenza')
        ->call('saveMail')->assertHasNoErrors()->call('testMail')->assertHasNoErrors();
    expect($probe->sent)->toBe([$admin->email])->and(config('app.url'))->toBe('https://nuovo.example.test');

    // Al prossimo avvio valgono i valori salvati, a meno di ignorarli dal file .env.
    config(['app.url' => 'https://env.example.test']);
    config(['tracker.general.settings_from_env' => true]);
    expect(SystemSettings::apply())->toBeTrue()->and(config('app.url'))->toBe('https://env.example.test');
    config(['tracker.general.settings_from_env' => false]);
    // Il nome è sempre Tracker, anche se nel database ne è rimasto uno diverso.
    Settings::put('site.name', 'Altro');
    SystemSettings::apply();
    expect(config('app.url'))->toBe('https://nuovo.example.test')->and(config('app.name'))->toBe('Tracker');
});

it('raggruppa i requisiti e spiega che cosa manca', function () {
    config(['database.connections.rotta' => ['driver' => 'sqlite', 'database' => '/non/esiste.sqlite']]);
    $installation = new Installation;
    expect(array_column($installation->requirementGroups(), 'title'))->toBe(['PHP', 'Estensioni', 'Cartelle', 'Database'])
        ->and(array_column($installation->requirementGroups(), 'ok'))->toBe([true, true, true, true]);

    $default = config('database.default');
    config(['database.default' => 'rotta']);
    $groups = $installation->requirementGroups();
    config(['database.default' => $default]);
    expect($groups[3]['ok'])->toBeFalse()->and($groups[3]['problems'][0])->toContain('DB_*');
});

it('non mette le impostazioni salvate nella cache della configurazione', function () {
    installTracker();
    SystemSettings::saveSite('https://salvato.example.test', 'Europe/Rome', 'it');
    config(['app.url' => 'https://env.example.test']);

    $argv = $_SERVER['argv'];
    $_SERVER['argv'] = ['artisan', 'config:cache'];
    SystemSettings::apply();
    $_SERVER['argv'] = $argv;
    expect(config('app.url'))->toBe('https://env.example.test');

    SystemSettings::apply();
    expect(config('app.url'))->toBe('https://salvato.example.test');
});
