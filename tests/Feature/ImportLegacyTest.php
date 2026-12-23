<?php

use App\Models\Attachment;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\Status;
use App\Models\Ticket;
use App\Models\TicketNote;
use App\Models\User;
use App\Support\CustomFields\CustomFields;
use App\Support\Projects\ProjectPermissions;
use App\Support\Tickets\HistoryLabels;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    installTracker();
    legacyFixture();
});

it('con --dry-run controlla e conta senza scrivere', function () {
    $this->artisan('tracker:import', ['--dry-run' => true])->assertSuccessful();

    expect(Ticket::query()->count())->toBe(0)->and(User::query()->count())->toBe(1);
});

it('si ferma se uno stato usato non ha legacy_id', function () {
    Status::query()->where('legacy_id', 71)->update(['legacy_id' => null]);

    $this->artisan('tracker:import', ['--force' => true])->assertFailed();
    expect(Ticket::query()->count())->toBe(0);
});

it('importa utenti, accessi, ticket, note, cronologia, allegati e relazioni', function () {
    $this->artisan('tracker:import', ['--force' => true])->assertSuccessful();

    $elena = User::query()->where('username', 'elena')->firstOrFail();
    $client = User::query()->where('username', 'cliente')->firstOrFail();
    $portale = Project::query()->where('name', 'Portale')->firstOrFail();
    $interno = Project::query()->where('name', 'Interno')->firstOrFail();

    // Utenti e accessi.
    expect($elena->role)->toBe('developer')
        ->and($elena->all_projects)->toBeFalse()
        ->and(ProjectPermissions::canAccess($elena, $portale))->toBeTrue()
        ->and(ProjectPermissions::canAccess($elena, $interno))->toBeFalse()
        ->and($client->email)->toEndWith('@import.invalid')
        ->and(ProjectPermissions::roleIn($client, $portale))->toBe('updater')
        ->and(User::query()->where('username', 'ex')->value('is_active'))->toBeFalsy()
        ->and(User::query()->where('username', 'administrator')->value('all_projects'))->toBeTruthy();

    // Ticket con lo stesso numero, testo e campi.
    $first = Ticket::query()->findOrFail(1);
    expect($first->summary)->toBe('Primo ticket')
        ->and($first->description)->toBe('Vedi #2 e ~1, **importante**')
        ->and($first->status->legacy_id)->toBe(50)
        ->and($first->handler_id)->toBe($elena->id)
        ->and($first->version?->name)->toBe('1.0')
        ->and($first->targetVersion?->name)->toBe('1.1')
        ->and($first->category?->name)->toBe('Interfaccia')
        ->and($first->due_date?->toDateString())->toBe('2026-01-08')
        ->and($first->status_changed_at?->timestamp)->toBe(1767225600 + 3600);

    $private = Ticket::query()->findOrFail(2);
    expect($private->is_private)->toBeTrue()
        ->and($private->reporter->username)->toBe('utente.sconosciuto')
        ->and($private->category?->project_id)->toBeNull();

    // Note, cronologia, allegati, relazioni, osservatori.
    expect(TicketNote::query()->findOrFail(1)->revisions()->pluck('body')->all())->toBe(['Prima stesura', 'Nota pubblica']);
    expect(TicketNote::query()->findOrFail(2)->is_private)->toBeTrue()
        ->and($first->history()->pluck('field')->all())->toContain('created', 'status', 'note_added')
        ->and($first->history()->where('field', 'status')->value('new_value'))->toBe($first->status->key)
        ->and(Attachment::query()->pluck('filename')->all())->toBe(['log.txt'])
        ->and(Storage::disk('local')->get(Attachment::query()->firstOrFail()->path))->toBe('ciao!')
        ->and(DB::table('ticket_relations')->where('source_id', 2)->value('type'))->toBe('duplicate_of')
        ->and($first->watchers()->pluck('username')->all())->toBe(['elena']);

    // I link nei testi puntano agli stessi numeri.
    $this->actingAs($elena)->get('/tickets/1')->assertOk()->assertSee('href="/tickets/2"', false)->assertSee('href="/notes/1"', false);

    // Password del vecchio tracker ancora valida.
    $this->post('/logout');
    $this->post('/login', ['username' => 'elena', 'password' => 'segreta-elena'])->assertRedirect('/');
});

it('si può rieseguire senza duplicare', function () {
    $this->artisan('tracker:import', ['--force' => true])->assertSuccessful();
    DB::connection('legacy')->table('legacy_bug_table')->where('id', 1)->update(['summary' => 'Titolo aggiornato']);
    $this->artisan('tracker:import', ['--force' => true])->assertSuccessful();

    expect(Ticket::query()->count())->toBe(2)
        ->and(Ticket::query()->find(1)->summary)->toBe('Titolo aggiornato')
        ->and(User::query()->where('username', 'elena')->count())->toBe(1)
        ->and(DB::table('ticket_history')->where('ticket_id', 1)->count())->toBe(3)
        ->and(TicketNote::query()->count())->toBe(2)
        ->and(Attachment::query()->count())->toBe(1);
});

it('riconosce un utente già creato in Tracker senza toccarne la password', function () {
    $existing = User::factory()->create(['username' => 'elena', 'password' => 'password-del-tracker', 'role' => 'manager', 'all_projects' => true]);

    $this->artisan('tracker:import', ['--force' => true])->assertSuccessful();

    $existing->refresh();
    expect($existing->legacy_id)->toBe(2)
        ->and($existing->legacy_password)->toBeNull()
        ->and(Hash::check('password-del-tracker', $existing->password))->toBeTrue()
        ->and(Ticket::query()->find(1)->handler_id)->toBe($existing->id);
});

it('importa anche riproducibilità, motivazione, primo piano, sottoprogetti, versioni ed etichette', function () {
    $s = Schema::connection('legacy');
    $s->table('legacy_bug_table', function (Blueprint $t) {
        $t->integer('reproducibility')->default(70);
        $t->integer('resolution')->default(10);
        $t->boolean('sticky')->default(false);
    });
    $s->table('legacy_project_table', fn (Blueprint $t) => $t->integer('status')->default(10));
    $s->table('legacy_project_version_table', function (Blueprint $t) {
        $t->text('description')->default('');
        $t->integer('date_order')->default(1);
        $t->boolean('obsolete')->default(false);
    });
    $s->create('legacy_project_hierarchy_table', function (Blueprint $t) {
        $t->integer('child_id');
        $t->integer('parent_id');
    });
    $s->create('legacy_tag_table', function (Blueprint $t) {
        $t->increments('id');
        $t->integer('user_id')->default(0);
        $t->string('name');
        $t->text('description')->default('');
        $t->integer('date_created')->default(1);
        $t->integer('date_updated')->default(1);
    });
    $s->create('legacy_bug_tag_table', function (Blueprint $t) {
        $t->integer('bug_id');
        $t->integer('tag_id');
        $t->integer('user_id')->default(0);
        $t->integer('date_attached')->default(1);
    });

    $m = DB::connection('legacy');
    $m->table('legacy_bug_table')->where('id', 1)->update(['reproducibility' => 10, 'resolution' => 20, 'sticky' => 1]);
    $m->table('legacy_bug_table')->where('id', 2)->update(['reproducibility' => 999]);
    $m->table('legacy_project_table')->where('id', 2)->update(['status' => 50]);
    $m->table('legacy_project_version_table')->where('id', 1)->update(['description' => 'Prima versione', 'date_order' => 1767225600]);
    $m->table('legacy_project_hierarchy_table')->insert(['child_id' => 2, 'parent_id' => 1]);
    $m->table('legacy_tag_table')->insert([['id' => 5, 'name' => 'ui-demo', 'user_id' => 2], ['id' => 6, 'name' => 'orfana', 'user_id' => 0]]);
    $m->table('legacy_bug_tag_table')->insert([['bug_id' => 1, 'tag_id' => 5, 'user_id' => 2], ['bug_id' => 77, 'tag_id' => 5, 'user_id' => 2]]);

    // Due volte: l'import si può rieseguire senza duplicare.
    $this->artisan('tracker:import', ['--force' => true])->assertSuccessful();
    $this->artisan('tracker:import', ['--force' => true])->assertSuccessful();

    $first = Ticket::query()->findOrFail(1);
    $interno = Project::query()->where('name', 'Interno')->firstOrFail();
    expect([$first->reproducibility, $first->resolution, $first->is_sticky])->toBe([10, 20, true])
        ->and(Ticket::query()->findOrFail(2)->reproducibility)->toBe(70) // valore sconosciuto → predefinito
        ->and($interno->parent_id)->toBe(Project::query()->where('name', 'Portale')->value('id'))
        ->and([$interno->is_private, $interno->status])->toBe([true, 50])
        ->and(DB::table('project_versions')->where('name', '1.0')->value('description'))->toBe('Prima versione')
        ->and(DB::table('project_versions')->where('name', '1.0')->value('released_at'))->toStartWith('2026-01-01')
        ->and($first->tags()->pluck('name')->all())->toBe(['ui-demo'])
        ->and(DB::table('tags')->count())->toBe(2)
        ->and(DB::table('ticket_tag')->count())->toBe(1);
});

it('importa i campi personalizzati con progetti, valori, soglie e cronologia', function () {
    $s = Schema::connection('legacy');
    $s->create('legacy_custom_field_table', function (Blueprint $t) {
        $t->increments('id');
        $t->string('name');
        $t->integer('type');
        $t->string('possible_values')->default('');
        $t->string('default_value')->default('');
        $t->string('valid_regexp')->default('');
        $t->integer('access_level_r')->default(10);
        $t->integer('access_level_rw')->default(25);
        $t->integer('length_min')->default(0);
        $t->integer('length_max')->default(0);
        foreach (['report', 'update', 'resolved', 'closed'] as $context) {
            $t->boolean('display_'.$context)->default(false);
            $t->boolean('require_'.$context)->default(false);
        }
    });
    $s->create('legacy_custom_field_project_table', function (Blueprint $t) {
        $t->integer('field_id');
        $t->integer('project_id');
        $t->integer('sequence')->default(0);
    });
    $s->create('legacy_custom_field_string_table', function (Blueprint $t) {
        $t->integer('field_id');
        $t->integer('bug_id');
        $t->string('value')->default('');
        $t->text('text')->nullable();
    });
    $m = DB::connection('legacy');
    $m->table('legacy_custom_field_table')->insert([
        ['id' => 1, 'name' => 'Ambiente', 'type' => 3, 'possible_values' => 'Test|Produzione', 'access_level_r' => 55, 'access_level_rw' => 55, 'display_report' => true, 'require_report' => true],
        ['id' => 2, 'name' => 'Moduli', 'type' => 5, 'possible_values' => 'Ordini|Fatture', 'access_level_r' => 10, 'access_level_rw' => 25, 'display_report' => false, 'require_report' => false],
        ['id' => 3, 'name' => 'Rilascio', 'type' => 8, 'possible_values' => '', 'access_level_r' => 10, 'access_level_rw' => 25, 'display_report' => false, 'require_report' => false],
    ]);
    $m->table('legacy_custom_field_project_table')->insert([['field_id' => 1, 'project_id' => 1, 'sequence' => 2], ['field_id' => 2, 'project_id' => 1, 'sequence' => 1]]);
    $m->table('legacy_custom_field_string_table')->insert([
        ['field_id' => 1, 'bug_id' => 1, 'value' => 'Produzione', 'text' => null],
        ['field_id' => 2, 'bug_id' => 1, 'value' => '|Ordini|Fatture|', 'text' => null],
        ['field_id' => 3, 'bug_id' => 1, 'value' => '1767225600', 'text' => null],
    ]);
    $m->table('legacy_bug_history_table')->insert([
        ['user_id' => 2, 'bug_id' => 1, 'field_name' => 'Ambiente', 'old_value' => 'Test', 'new_value' => 'Produzione', 'type' => 0, 'date_modified' => 1767225600 + 10000],
    ]);

    $this->artisan('tracker:import', ['--force' => true])->assertSuccessful();
    // Rieseguibile senza duplicare.
    $this->artisan('tracker:import', ['--force' => true])->assertSuccessful();

    $ambiente = CustomField::query()->where('name', 'Ambiente')->firstOrFail();
    $portale = Project::query()->where('name', 'Portale')->firstOrFail();
    expect(CustomField::query()->count())->toBe(3)
        ->and($ambiente->type)->toBe('enum')
        ->and($ambiente->read_role)->toBe('developer')
        ->and($ambiente->require_report)->toBeTrue()
        ->and($portale->customFields()->pluck('name')->all())->toBe(['Moduli', 'Ambiente'])
        ->and(CustomFields::values(Ticket::query()->findOrFail(1)))->toEqualCanonicalizing([
            $ambiente->id => 'Produzione',
            CustomField::query()->where('name', 'Moduli')->value('id') => '|Ordini|Fatture|',
            CustomField::query()->where('name', 'Rilascio')->value('id') => '2026-01-01',
        ])
        ->and(DB::table('ticket_history')->where('field', 'cf:'.$ambiente->id)->value('new_value'))->toBe('Produzione');
});

it('importa gli eventi di cronologia con i nomi di Tracker e i giorni giusti', function () {
    $row = fn (int $type, string $old = '', string $new = '', string $field = ''): array => ['user_id' => 2, 'bug_id' => 1, 'field_name' => $field, 'old_value' => $old, 'new_value' => $new, 'type' => $type, 'date_modified' => 1767225600];
    // Mezzanotte del 20 gennaio 2026 a Roma, come la salva il vecchio tracker.
    $midnight = (string) Carbon\Carbon::parse('2026-01-20', 'Europe/Rome')->getTimestamp();
    DB::connection('legacy')->table('legacy_bug_history_table')->insert([
        $row(11, '50', '0000002'), $row(12, '3'), $row(13, '3'), $row(20, '', '2'), $row(21, '', '2'), $row(25, 'ui-demo'), $row(26, 'ui-demo'),
        $row(27, 'ui', 'grafica'), $row(0, '1', $midnight, 'due_date'),
    ]);
    $this->artisan('tracker:import', ['--force' => true])->assertSuccessful();

    $labels = Ticket::query()->findOrFail(1)->history()->reorder()->orderBy('id')->get()
        ->map(fn ($r): string => rtrim(implode(' | ', HistoryLabels::row($r)), ' |'))->all();
    expect($labels)->toContain(
        'Visibilità della nota: 0000002: privato', 'Anomalia sotto controllo: cliente', 'Anomalia non più sotto controllo: cliente',
        'Anomalia duplicata: 0000002', 'Anomalia generata da: 0000002', 'Etichetta assegnata: ui-demo', 'Etichetta rimossa: ui-demo',
        'Etichetta rinominata | ui => grafica', 'Data di scadenza |  => 2026-01-20',
    );
});
