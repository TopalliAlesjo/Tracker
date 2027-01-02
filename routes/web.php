<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\ReauthenticateController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\ChangelogController;
use App\Http\Controllers\GitWebhookController;
use App\Http\Controllers\InboundMailController;
use App\Http\Controllers\LegacyUrlController;
use App\Http\Controllers\Manage\AppearanceController;
use App\Http\Controllers\Manage\ManageController;
use App\Http\Controllers\MarkdownPreviewController;
use App\Http\Controllers\MentionSuggestionController;
use App\Http\Controllers\MyViewController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\NoteRedirectController;
use App\Http\Controllers\NoteTemplateController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\RecapController;
use App\Http\Controllers\RssController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SimilarTicketsController;
use App\Http\Controllers\SituationController;
use App\Http\Controllers\SummaryController;
use App\Http\Controllers\SystemStatusController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TicketActionController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\TicketExportController;
use App\Http\Controllers\TicketListController;
use App\Http\Controllers\TicketRelationController;
use App\Http\Controllers\TimeReportController;
use App\Http\Controllers\UserProfileController;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureTwoFactor;
use App\Livewire\Account\AiAccess;
use App\Livewire\Account\ChangePassword;
use App\Livewire\Admin\AuditLog;
use App\Livewire\Admin\CustomFieldManager;
use App\Livewire\Admin\GeneralSettings;
use App\Livewire\Admin\McpManager;
use App\Livewire\Admin\ProjectManager;
use App\Livewire\Admin\StatusManager;
use App\Livewire\Admin\UserEditor;
use App\Livewire\Admin\UserList;
use App\Livewire\Admin\WebhookManager;
use App\Livewire\Install\Installer;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

Route::livewire('/install', Installer::class)->name('install');

// Lingua scelta prima di entrare (pagina di accesso e installazione).
Route::get('/language/{locale}', [SessionController::class, 'setLanguage'])->name('language');

Route::middleware(EnsureInstalled::class)->group(function (): void {
    // Indirizzi del vecchio tracker (segnalibri, link nelle email e nei testi).
    Route::get('/{page}.php', LegacyUrlController::class)->where('page', '[a-z_]+')->name('legacy');

    // Email in entrata inoltrate via HTTP (config/tracker/mail.php).
    Route::post('/mail/inbound', InboundMailController::class)->middleware('throttle:60,1')->withoutMiddleware([PreventRequestForgery::class])->name('mail.inbound');

    // Push da GitHub, GitLab o Gitea (config/tracker/git.php).
    Route::post('/git/webhook', GitWebhookController::class)->middleware('throttle:60,1')->withoutMiddleware([PreventRequestForgery::class])->name('git.webhook');

    // Feed RSS: nome utente e chiave RSS al posto della sessione (issues_rss.php).
    Route::get('/rss/issues', [RssController::class, 'issues'])->middleware('throttle:60,1')->name('rss.issues');

    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [LoginController::class, 'show'])->name('login');
        Route::match(['get', 'post'], '/login/password', [LoginController::class, 'password'])->name('login.password');
        Route::post('/login', [LoginController::class, 'store'])->name('login.store');
        Route::get('/login/sso', [SsoController::class, 'redirect'])->middleware('throttle:20,1')->name('login.sso');
        Route::get('/login/sso/callback', [SsoController::class, 'callback'])->middleware('throttle:20,1')->name('login.sso.callback');
        Route::get('/login/two-factor', [TwoFactorController::class, 'challenge'])->name('login.two-factor');
        Route::post('/login/two-factor', [TwoFactorController::class, 'verify'])->middleware('throttle:10,1')->name('login.two-factor.verify');

        Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
        Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
        Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
        Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('password.update');
    });

    Route::middleware(['auth', EnsureActiveUser::class, EnsurePasswordChanged::class, EnsureTwoFactor::class])->group(function (): void {
        Route::get('/', MyViewController::class)->name('home');
        Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
        Route::get('/session/keepalive', [SessionController::class, 'keepalive'])->name('session.keepalive');
        Route::get('/set-project', [SessionController::class, 'setProject'])->name('project.set');

        // Account
        Route::get('/account', [AccountController::class, 'show'])->name('account');
        Route::post('/account', [AccountController::class, 'update'])->name('account.update');
        Route::get('/account/preferences', [AccountController::class, 'preferences'])->name('account.prefs');
        Route::post('/account/preferences', [AccountController::class, 'updatePreferences'])->name('account.prefs.update');
        Route::post('/account/rss', [AccountController::class, 'resetRss'])->name('account.rss.reset');
        Route::post('/account/absence', [AccountController::class, 'updateAbsence'])->name('account.absence');
        Route::post('/account/preferences/reset', [AccountController::class, 'resetPreferences'])->name('account.prefs.reset');
        Route::get('/account/columns', [AccountController::class, 'columns'])->name('account.columns');
        Route::post('/account/columns', [AccountController::class, 'updateColumns'])->name('account.columns.update');
        Route::livewire('/account/password', ChangePassword::class)->name('account.password');
        Route::get('/account/note-templates', [NoteTemplateController::class, 'index'])->name('account.note-templates');
        Route::post('/account/note-templates', [NoteTemplateController::class, 'store'])->name('account.note-templates.store');
        Route::delete('/account/note-templates/{template}', [NoteTemplateController::class, 'destroy'])->whereNumber('template')->name('account.note-templates.destroy');
        Route::get('/account/two-factor', [TwoFactorController::class, 'show'])->name('account.two-factor');
        Route::post('/account/two-factor', [TwoFactorController::class, 'enable'])->middleware('throttle:10,1')->name('account.two-factor.enable');
        Route::delete('/account/two-factor', [TwoFactorController::class, 'disable'])->middleware('throttle:10,1')->name('account.two-factor.disable');
        Route::livewire('/account/ai', AiAccess::class)->middleware('can:mcp.use')->name('account.ai');

        // Anomalie
        Route::get('/tickets', TicketListController::class)->name('tickets.index');
        Route::get('/tickets/filter', [TicketListController::class, 'apply'])->name('tickets.filter');
        Route::post('/tickets/filter', [TicketListController::class, 'apply'])->name('tickets.filter.post');
        Route::get('/tickets/filters/save', [TicketListController::class, 'saveForm'])->name('tickets.filters.create');
        Route::post('/tickets/filters', [TicketListController::class, 'save'])->name('tickets.filters.store');
        Route::get('/tickets/filters', [TicketListController::class, 'manage'])->name('tickets.filters.index');
        Route::get('/tickets/filters/permalink', [TicketListController::class, 'permalink'])->name('tickets.filters.permalink');
        Route::delete('/tickets/filters/{filter}', [TicketListController::class, 'destroyFilter'])->whereNumber('filter')->name('tickets.filters.destroy');
        Route::get('/tickets/export/csv', [TicketExportController::class, 'csv'])->name('tickets.export.csv');
        Route::get('/tickets/export/excel', [TicketExportController::class, 'excel'])->name('tickets.export.excel');
        Route::get('/tickets/export/word', [TicketExportController::class, 'word'])->name('tickets.export.word');
        Route::match(['get', 'post'], '/tickets/print', [TicketExportController::class, 'print'])->name('tickets.print');
        Route::post('/tickets/jump', [TicketController::class, 'jump'])->name('tickets.jump');
        Route::get('/tickets/bulk', [TicketActionController::class, 'expired']);
        Route::get('/tickets/bulk/apply', [TicketActionController::class, 'expired']);
        Route::post('/tickets/bulk', [TicketActionController::class, 'confirm'])->name('tickets.bulk');
        Route::post('/tickets/bulk/apply', [TicketActionController::class, 'apply'])->name('tickets.bulk.apply');

        Route::get('/tickets/new', [TicketController::class, 'create'])->name('tickets.create');
        Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
        Route::get('/tickets/{ticket}/edit', [TicketController::class, 'edit'])->whereNumber('ticket')->name('tickets.edit');
        Route::put('/tickets/{ticket}', [TicketController::class, 'update'])->whereNumber('ticket')->name('tickets.update');
        Route::get('/tickets/{ticket}/status', [TicketController::class, 'statusForm'])->whereNumber('ticket')->name('tickets.status');
        Route::post('/tickets/{ticket}/status', [TicketController::class, 'changeStatus'])->whereNumber('ticket')->name('tickets.status.update');
        Route::post('/tickets/{ticket}/assign', [TicketController::class, 'assign'])->whereNumber('ticket')->name('tickets.assign');
        Route::post('/tickets/{ticket}/quick', [TicketController::class, 'quick'])->whereNumber('ticket')->name('tickets.quick');
        Route::post('/tickets/{ticket}/vote', [TicketController::class, 'vote'])->whereNumber('ticket')->name('tickets.vote');
        Route::post('/tickets/{ticket}/collaborators', [TicketController::class, 'addCollaborator'])->whereNumber('ticket')->name('tickets.collaborators.add');
        Route::delete('/tickets/{ticket}/collaborators/{collaborator}', [TicketController::class, 'removeCollaborator'])->whereNumber(['ticket', 'collaborator'])->name('tickets.collaborators.remove');
        Route::post('/tickets/{ticket}/monitor', [TicketController::class, 'monitor'])->whereNumber('ticket')->name('tickets.monitor');
        Route::post('/tickets/{ticket}/monitor/others', [TicketController::class, 'addMonitor'])->whereNumber('ticket')->name('tickets.monitor.add');
        Route::delete('/tickets/{ticket}/monitor/{user}', [TicketController::class, 'removeMonitor'])->whereNumber(['ticket', 'user'])->name('tickets.monitor.remove');
        Route::get('/tickets/{ticket}/reminder', [TicketController::class, 'reminderForm'])->whereNumber('ticket')->name('tickets.reminder');
        Route::post('/tickets/{ticket}/reminder', [TicketController::class, 'sendReminder'])->whereNumber('ticket')->name('tickets.reminder.send');
        Route::post('/tickets/{ticket}/sticky', [TicketController::class, 'sticky'])->whereNumber('ticket')->name('tickets.sticky');

        Route::post('/tickets/{ticket}/notes', [NoteController::class, 'store'])->whereNumber('ticket')->name('notes.store');
        Route::get('/notes/{note}', NoteRedirectController::class)->whereNumber('note')->name('notes.show');
        Route::get('/notes/{note}/edit', [NoteController::class, 'edit'])->whereNumber('note')->name('notes.edit');
        Route::get('/notes/{note}/revisions', [NoteController::class, 'revisions'])->whereNumber('note')->name('notes.revisions');
        Route::put('/notes/{note}', [NoteController::class, 'update'])->whereNumber('note')->name('notes.update');
        Route::post('/notes/{note}/visibility', [NoteController::class, 'toggleVisibility'])->whereNumber('note')->name('notes.visibility');
        Route::get('/notes/{note}/delete', [NoteController::class, 'confirmDelete'])->whereNumber('note')->name('notes.delete.confirm');
        Route::delete('/notes/{note}', [NoteController::class, 'destroy'])->whereNumber('note')->name('notes.destroy');

        Route::post('/tickets/{ticket}/relations', [TicketRelationController::class, 'store'])->whereNumber('ticket')->name('relations.store');
        Route::delete('/tickets/{ticket}/relations/{relation}', [TicketRelationController::class, 'destroy'])->whereNumber(['ticket', 'relation'])->name('relations.destroy');

        Route::post('/tickets/{ticket}/tags', [TagController::class, 'attach'])->whereNumber('ticket')->name('tags.attach');
        Route::delete('/tickets/{ticket}/tags/{tag}', [TagController::class, 'detach'])->whereNumber(['ticket', 'tag'])->name('tags.detach');
        Route::get('/tags/{tag}', [TagController::class, 'show'])->whereNumber('tag')->name('tags.show');

        Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->whereNumber('attachment')->name('attachments.show');
        Route::get('/attachments/{attachment}/download', [AttachmentController::class, 'download'])->whereNumber('attachment')->name('attachments.download');
        Route::get('/attachments/{attachment}/preview', [AttachmentController::class, 'preview'])->whereNumber('attachment')->name('attachments.preview');
        Route::get('/attachments/{attachment}/source', [AttachmentController::class, 'source'])->whereNumber('attachment')->name('attachments.source');
        Route::post('/attachments', [AttachmentController::class, 'upload'])->middleware('throttle:60,1')->name('attachments.upload');
        Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])->whereNumber('attachment')->name('attachments.destroy');

        Route::post('/markdown/preview', MarkdownPreviewController::class)->middleware('throttle:120,1')->name('markdown.preview');
        Route::get('/time', TimeReportController::class)->name('time.report');
        Route::get('/search', SearchController::class)->middleware('throttle:60,1')->name('search');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/{notification}', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
        Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::get('/tickets/similar', SimilarTicketsController::class)->middleware('throttle:120,1')->name('tickets.similar');
        Route::get('/mentions/users', MentionSuggestionController::class)->middleware('throttle:120,1')->name('mentions.users');

        Route::get('/users/{user}', UserProfileController::class)->whereNumber('user')->name('users.show');

        // Pagine di progetto
        Route::get('/situation', SituationController::class)->name('situation');
        Route::get('/recap', RecapController::class)->name('recap');
        Route::get('/changelog', [ChangelogController::class, 'changelog'])->name('changelog');
        Route::get('/roadmap', [ChangelogController::class, 'roadmap'])->name('roadmap');
        Route::get('/summary', SummaryController::class)->name('summary');

        Route::get('/reauthenticate', [ReauthenticateController::class, 'show'])->name('password.confirm');
        Route::post('/reauthenticate', [ReauthenticateController::class, 'store'])->middleware('throttle:10,1')->name('password.confirm.store');

        // Gestisci: come il vecchio tracker chiede di nuovo la password dopo 5 minuti.
        Route::middleware('password.confirm')->group(function (): void {
            Route::get('/manage', [ManageController::class, 'overview'])->middleware('can:manage.view')->name('manage');
            Route::get('/manage/appearance', [AppearanceController::class, 'edit'])->middleware('can:config.set')->name('manage.appearance');
            Route::post('/manage/appearance', [AppearanceController::class, 'update'])->middleware('can:config.set')->name('manage.appearance.update');
            // Etichette: chi ha tags.manage (tag_edit_threshold) anche senza il menu Gestisci.
            Route::get('/manage/tags', [TagController::class, 'index'])->name('manage.tags');
            Route::post('/manage/tags', [TagController::class, 'store'])->middleware('can:tags.manage')->name('manage.tags.store');
            Route::put('/manage/tags/{tag}', [TagController::class, 'update'])->whereNumber('tag')->middleware('can:tags.manage')->name('manage.tags.update');
            Route::delete('/manage/tags/{tag}', [TagController::class, 'destroy'])->whereNumber('tag')->middleware('can:tags.manage')->name('manage.tags.destroy');

            Route::livewire('/admin/statuses', StatusManager::class)->middleware('can:statuses.manage')->name('admin.statuses');

            Route::middleware('can:users.manage')->group(function (): void {
                Route::livewire('/admin/users', UserList::class)->name('admin.users');
                Route::livewire('/admin/users/new', UserEditor::class)->name('admin.users.create');
                Route::livewire('/admin/users/{user}', UserEditor::class)->name('admin.users.edit');
            });

            Route::livewire('/admin/projects', ProjectManager::class)->middleware('can:projects.manage')->name('admin.projects');
            Route::livewire('/admin/webhooks', WebhookManager::class)->middleware('can:webhooks.manage')->name('admin.webhooks');
            Route::livewire('/admin/mcp', McpManager::class)->middleware('can:mcp.manage')->name('admin.mcp');
            Route::get('/admin/system', SystemStatusController::class)->middleware('can:system.view')->name('admin.system');
            Route::livewire('/admin/custom-fields', CustomFieldManager::class)->middleware('can:custom_fields.manage')->name('admin.custom-fields');
            Route::livewire('/admin/settings', GeneralSettings::class)->middleware('can:config.set')->name('admin.settings');
            Route::livewire('/admin/audit', AuditLog::class)->middleware('can:audit.view')->name('admin.audit');
        });
    });
});
