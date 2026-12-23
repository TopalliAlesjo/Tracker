<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Database del vecchio tracker di prova (SQLite in memoria) con lo schema essenziale.
 */
function legacyFixture(string $database = ':memory:'): void
{
    config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '']]);
    DB::purge('legacy');
    $s = Schema::connection('legacy');

    $s->create('legacy_user_table', function (Blueprint $t) {
        $t->increments('id');
        $t->string('username');
        $t->string('realname')->default('');
        $t->string('email')->default('');
        $t->string('password');
        $t->boolean('enabled')->default(true);
        $t->integer('access_level');
        $t->integer('date_created')->default(1);
    });
    $s->create('legacy_project_table', function (Blueprint $t) {
        $t->increments('id');
        $t->string('name');
        $t->boolean('enabled')->default(true);
        $t->integer('view_state')->default(10);
        $t->text('description')->default('');
    });
    $s->create('legacy_project_user_list_table', function (Blueprint $t) {
        $t->integer('project_id');
        $t->integer('user_id');
        $t->integer('access_level');
    });
    $s->create('legacy_project_version_table', function (Blueprint $t) {
        $t->increments('id');
        $t->integer('project_id');
        $t->string('version');
        $t->boolean('released')->default(true);
    });
    $s->create('legacy_category_table', function (Blueprint $t) {
        $t->increments('id');
        $t->integer('project_id');
        $t->string('name');
    });
    $s->create('legacy_bug_table', function (Blueprint $t) {
        $t->increments('id');
        $t->integer('project_id');
        $t->integer('reporter_id');
        $t->integer('handler_id')->default(0);
        $t->integer('priority')->default(30);
        $t->integer('severity')->default(50);
        $t->integer('status');
        $t->integer('category_id')->default(0);
        $t->integer('date_submitted');
        $t->integer('last_updated');
        $t->integer('due_date')->default(1);
        $t->integer('view_state')->default(10);
        $t->string('summary');
        $t->integer('bug_text_id');
        $t->string('version')->default('');
        $t->string('fixed_in_version')->default('');
        $t->string('target_version')->default('');
    });
    $s->create('legacy_bug_text_table', function (Blueprint $t) {
        $t->increments('id');
        $t->text('description');
        $t->text('steps_to_reproduce')->default('');
        $t->text('additional_information')->default('');
    });
    $s->create('legacy_bugnote_table', function (Blueprint $t) {
        $t->increments('id');
        $t->integer('bug_id');
        $t->integer('reporter_id');
        $t->integer('bugnote_text_id');
        $t->integer('view_state')->default(10);
        $t->integer('date_submitted');
        $t->integer('last_modified');
    });
    $s->create('legacy_bugnote_text_table', function (Blueprint $t) {
        $t->increments('id');
        $t->text('note');
    });
    $s->create('legacy_bug_revision_table', function (Blueprint $t) {
        $t->increments('id');
        $t->integer('bug_id');
        $t->integer('bugnote_id')->default(0);
        $t->integer('user_id');
        $t->integer('type');
        $t->text('value');
        $t->integer('timestamp');
    });
    $s->create('legacy_bug_history_table', function (Blueprint $t) {
        $t->increments('id');
        $t->integer('user_id');
        $t->integer('bug_id');
        $t->string('field_name')->default('');
        $t->string('old_value')->default('');
        $t->string('new_value')->default('');
        $t->integer('type')->default(0);
        $t->integer('date_modified');
    });
    $s->create('legacy_bug_file_table', function (Blueprint $t) {
        $t->increments('id');
        $t->integer('bug_id');
        $t->string('diskfile')->default('');
        $t->string('filename');
        $t->string('folder')->default('');
        $t->integer('filesize');
        $t->string('file_type')->default('');
        $t->binary('content')->nullable();
        $t->integer('date_added');
        $t->integer('user_id');
        $t->integer('bugnote_id')->default(0);
    });
    $s->create('legacy_bug_relationship_table', function (Blueprint $t) {
        $t->increments('id');
        $t->integer('source_bug_id');
        $t->integer('destination_bug_id');
        $t->integer('relationship_type');
    });
    $s->create('legacy_bug_monitor_table', function (Blueprint $t) {
        $t->integer('user_id');
        $t->integer('bug_id');
    });

    $m = DB::connection('legacy');
    $ts = 1767225600; // 2026-01-01
    $m->table('legacy_user_table')->insert([
        ['id' => 1, 'username' => 'administrator', 'realname' => 'Admin Import', 'email' => 'root@localhost', 'password' => md5('root'), 'access_level' => 90, 'enabled' => true],
        ['id' => 2, 'username' => 'elena', 'realname' => 'Elena Rossi', 'email' => 'elena@example.com', 'password' => md5('segreta-elena'), 'access_level' => 55, 'enabled' => true],
        ['id' => 3, 'username' => 'cliente', 'realname' => 'Cliente Srl', 'email' => '', 'password' => md5('cliente'), 'access_level' => 25, 'enabled' => true],
        ['id' => 4, 'username' => 'ex', 'realname' => 'Ex', 'email' => 'ex@example.com', 'password' => md5('x'), 'access_level' => 25, 'enabled' => false],
    ]);
    $m->table('legacy_project_table')->insert([
        ['id' => 1, 'name' => 'Portale', 'view_state' => 10],
        ['id' => 2, 'name' => 'Interno', 'view_state' => 50],
    ]);
    // Elena (sviluppatrice) non è iscritta al progetto privato: non diventa «tutti i progetti».
    $m->table('legacy_project_user_list_table')->insert([['project_id' => 1, 'user_id' => 3, 'access_level' => 40]]);
    $m->table('legacy_project_version_table')->insert([['id' => 1, 'project_id' => 1, 'version' => '1.0', 'released' => 1]]);
    $m->table('legacy_category_table')->insert([['id' => 1, 'project_id' => 0, 'name' => 'General'], ['id' => 2, 'project_id' => 1, 'name' => 'Interfaccia']]);
    $m->table('legacy_bug_text_table')->insert([
        ['id' => 1, 'description' => 'Vedi #2 e ~1, **importante**', 'steps_to_reproduce' => '1. Apri', 'additional_information' => ''],
        ['id' => 2, 'description' => 'Secondo', 'steps_to_reproduce' => '', 'additional_information' => ''],
    ]);
    $m->table('legacy_bug_table')->insert([
        ['id' => 1, 'project_id' => 1, 'reporter_id' => 3, 'handler_id' => 2, 'status' => 50, 'category_id' => 2, 'date_submitted' => $ts, 'last_updated' => $ts + 86400,
            'view_state' => 10, 'summary' => 'Primo ticket', 'bug_text_id' => 1, 'version' => '1.0', 'target_version' => '1.1', 'due_date' => $ts + 7 * 86400],
        ['id' => 2, 'project_id' => 1, 'reporter_id' => 99, 'handler_id' => 0, 'status' => 71, 'category_id' => 1, 'date_submitted' => $ts, 'last_updated' => $ts,
            'view_state' => 50, 'summary' => 'Ticket privato', 'bug_text_id' => 2, 'version' => '', 'target_version' => '', 'due_date' => 1],
    ]);
    $m->table('legacy_bugnote_text_table')->insert([['id' => 1, 'note' => 'Nota pubblica'], ['id' => 2, 'note' => 'Nota privata']]);
    $m->table('legacy_bugnote_table')->insert([
        ['id' => 1, 'bug_id' => 1, 'reporter_id' => 2, 'bugnote_text_id' => 1, 'view_state' => 10, 'date_submitted' => $ts, 'last_modified' => $ts],
        ['id' => 2, 'bug_id' => 1, 'reporter_id' => 2, 'bugnote_text_id' => 2, 'view_state' => 50, 'date_submitted' => $ts, 'last_modified' => $ts],
    ]);
    $m->table('legacy_bug_revision_table')->insert([
        ['bug_id' => 1, 'bugnote_id' => 1, 'user_id' => 2, 'type' => 4, 'value' => 'Prima stesura', 'timestamp' => $ts],
        ['bug_id' => 1, 'bugnote_id' => 1, 'user_id' => 3, 'type' => 4, 'value' => 'Nota pubblica', 'timestamp' => $ts + 60],
        ['bug_id' => 1, 'bugnote_id' => 0, 'user_id' => 3, 'type' => 1, 'value' => 'Descrizione vecchia', 'timestamp' => $ts + 60],
    ]);
    $m->table('legacy_bug_history_table')->insert([
        ['user_id' => 3, 'bug_id' => 1, 'field_name' => '', 'old_value' => '', 'new_value' => '', 'type' => 1, 'date_modified' => $ts],
        ['user_id' => 2, 'bug_id' => 1, 'field_name' => 'status', 'old_value' => '10', 'new_value' => '50', 'type' => 0, 'date_modified' => $ts + 3600],
        ['user_id' => 2, 'bug_id' => 1, 'field_name' => '', 'old_value' => '1', 'new_value' => '', 'type' => 2, 'date_modified' => $ts + 7200],
    ]);
    $m->table('legacy_bug_file_table')->insert([
        ['id' => 1, 'bug_id' => 1, 'filename' => 'log.txt', 'filesize' => 5, 'file_type' => 'text/plain', 'content' => 'ciao!', 'date_added' => $ts, 'user_id' => 3, 'bugnote_id' => 0],
        ['id' => 2, 'bug_id' => 1, 'filename' => 'manca.pdf', 'filesize' => 5, 'file_type' => 'application/pdf', 'content' => null, 'date_added' => $ts, 'user_id' => 3, 'bugnote_id' => 0],
    ]);
    $m->table('legacy_bug_relationship_table')->insert([['id' => 1, 'source_bug_id' => 2, 'destination_bug_id' => 1, 'relationship_type' => 0]]);
    $m->table('legacy_bug_monitor_table')->insert([['user_id' => 2, 'bug_id' => 1]]);
}
