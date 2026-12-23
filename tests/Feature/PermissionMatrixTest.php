<?php

use App\Models\Status;
use App\Models\User;
use App\Support\Roles;
use App\Support\Statuses\Workflow;

/*
 * Matrice dei permessi: ogni permesso di Tracker corrisponde a una soglia del
 * vecchio tracker (config_defaults_inc.php + config/config_inc.php della versione
 * personale). Livello minimo => il permesso vale da quel ruolo in su.
 */

const LEGACY_LEVELS = ['viewer' => 10, 'reporter' => 25, 'updater' => 40, 'developer' => 55, 'manager' => 70, 'administrator' => 90];

dataset('legacy_thresholds', [
    'report_bug_threshold' => ['tickets.report', 25],
    'add_bugnote_threshold' => ['notes.add', 25],
    'monitor_bug_threshold' => ['tickets.monitor', 25],
    'upload_bug_file_threshold' => ['attachments.upload', 25],
    'tag_attach_threshold' => ['tags.attach', 25],
    'update_bug_threshold' => ['tickets.update', 40],
    'change_view_status_threshold' => ['tickets.set_private', 40],
    'print_reports_threshold' => ['tickets.print', 40],
    'handle_bug_threshold' => ['tickets.assign', 55],
    'private_bug_threshold' => ['tickets.view_private', 55],
    'private_bugnote_threshold' => ['notes.private', 55],
    'update_bugnote_threshold' => ['notes.edit_any', 55],
    'bugnote_user_edit_threshold' => ['notes.edit_own', 55],
    'delete_bug_threshold' => ['tickets.delete', 55],
    'move_bug_threshold' => ['tickets.move', 55],
    'monitor_add_others_bug_threshold' => ['tickets.monitor_others', 55],
    'reopen_bug_threshold' => ['tickets.reopen', 55],
    'view_history_threshold (personale)' => ['history.view', 55],
    'delete_attachments_threshold' => ['attachments.delete', 55],
    'tag_detach_threshold' => ['tags.detach', 55],
    'tag_edit_threshold' => ['tags.manage', 55],
    'stored_query_create_threshold' => ['filters.create', 55],
    'due_date_update_threshold (personale)' => ['due_date.update', 70],
    'recap_view_threshold' => ['recap.view', 70],
    'view_summary_threshold' => ['summary.view', 70],
    'manage_site_threshold' => ['manage.view', 70],
    'set_bug_sticky_threshold' => ['tickets.sticky', 70],
    'stored_query_create_shared_threshold' => ['filters.share', 70],
    'manage_configuration_threshold' => ['config.manage', 70],
    'manage_user_threshold' => ['users.manage', 90],
    'create_project_threshold' => ['projects.manage', 90],
    'set_configuration_threshold' => ['config.set', 90],
]);

it('concede ogni permesso dalla stessa soglia del vecchio tracker', function (string $permission, int $minimum) {
    foreach (LEGACY_LEVELS as $role => $level) {
        expect(Roles::allows($role, $permission))->toBe($level >= $minimum, "$role / $permission");
    }
})->with('legacy_thresholds');

it('usa per ruoli e livelli gli stessi nomi del vecchio tracker', function () {
    expect(collect(Roles::all())->map(fn ($r) => $r['legacy_level'])->all())->toBe(LEGACY_LEVELS)
        ->and(Roles::label('developer'))->toBe('sviluppatore')
        ->and(Roles::label('reporter'))->toBe('segnalatore');
});

it('il workflow coincide con il preset per ogni ruolo, stato di partenza e di arrivo', function () {
    installTracker();
    $workflow = app(Workflow::class);
    $preset = config('tracker.statuses.presets.tracker_completo.statuses');
    $statuses = Status::query()->get()->keyBy('key');
    $checked = 0;

    foreach (array_keys(LEGACY_LEVELS) as $role) {
        $user = User::factory()->role($role)->make();
        foreach ($preset as $fromKey => $from) {
            foreach ($preset as $toKey => $to) {
                if ($fromKey === $toKey) {
                    continue;
                }
                $expected = in_array($toKey, $from['next'] ?? [], true) && in_array($role, $to['set_by'] ?? [], true);
                expect($workflow->canMove($user, $statuses[$fromKey], $statuses[$toKey], $role))->toBe($expected, "$role: $fromKey → $toKey");
                $checked++;
            }
        }
    }

    expect($checked)->toBe(6 * 15 * 14);
});
