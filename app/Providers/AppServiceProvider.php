<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureTwoFactor;
use App\Models\CustomField;
use App\Models\Project;
use App\Models\ProjectAccess;
use App\Models\Status;
use App\Models\User;
use App\Support\Formatting\TextFormatter;
use App\Support\Install\Installation;
use App\Support\Projects\AccessCache;
use App\Support\Roles;
use App\Support\Statuses\StatusSetRepository;
use App\Support\Statuses\Workflow;
use App\Support\System\SystemSettings;
use App\Support\Tickets\ActivityRecorder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Prima dell'installazione l'indirizzo vero non si conosce ancora (vale quello
     * della richiesta) e la tabella delle sessioni può non esistere.
     */
    private function prepareInstaller(): void
    {
        if (config('session.driver') === 'database') {
            config(['session.driver' => 'file']);
        }
        if (request()->headers->get('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }
    }

    public function register(): void
    {
        $this->app->scoped(Installation::class);
        $this->app->scoped(TextFormatter::class);
        $this->app->singleton(StatusSetRepository::class);
        $this->app->singleton(Workflow::class);
        // Accessi letti una volta per richiesta (e per job nella coda).
        $this->app->scoped(AccessCache::class);
        // Eventi dei ticket uniti per salvataggio (una notifica per modulo).
        $this->app->scoped(ActivityRecorder::class);
    }

    public function boot(): void
    {
        // In sviluppo e nei test segnala lazy loading, attributi sconosciuti e accessi non validi.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Impostazioni salvate dall'installazione, poi l'indirizzo fisso dei link.
        if (SystemSettings::apply() || $this->app->runningInConsole()) {
            SystemSettings::forceUrl();
        } else {
            $this->prepareInstaller();
        }

        // Accessi e progetti in memoria non devono sopravvivere alle modifiche.
        $flush = static fn () => app(AccessCache::class)->flush();
        ProjectAccess::saved($flush);
        ProjectAccess::deleted($flush);
        Project::saved($flush);
        Project::deleted($flush);
        Status::saved($flush);
        Status::deleted($flush);
        CustomField::saved($flush);
        CustomField::deleted($flush);
        // Dell'utente contano solo i campi che decidono quali progetti vede.
        User::saved(static function (User $user) use ($flush): void {
            if ($user->wasRecentlyCreated || $user->wasChanged(['all_projects', 'role', 'is_active'])) {
                $flush();
            }
        });

        // Email scritte da un programma (RFC 3834): chi è in ferie non risponde in automatico.
        Event::listen(static function (MessageSending $event): void {
            $headers = $event->message->getHeaders();
            if (! $headers->has('Auto-Submitted')) {
                $headers->addTextHeader('Auto-Submitted', 'auto-generated');
                $headers->addTextHeader('X-Auto-Response-Suppress', 'OOF, AutoReply');
            }
        });

        // Livewire ripete sugli aggiornamenti solo i middleware che conosce: senza questi, da
        // una pagina già aperta continuerebbe ad agire anche chi è stato disattivato.
        Livewire::addPersistentMiddleware([EnsureActiveUser::class, EnsurePasswordChanged::class, EnsureTwoFactor::class]);

        // Un gate per ogni permesso dei ruoli, valutato sul ruolo generale dell'utente attivo
        // (per i permessi nei singoli progetti si usa ProjectPermissions).
        foreach (Roles::PERMISSIONS as $permission) {
            if ($permission !== 'mcp.use') {
                Gate::define($permission, static fn (User $user): bool => $user->is_active && $user->hasPermission($permission));
            }
        }
        Gate::define('mcp.use', static fn (User $user): bool => config('tracker.mcp.enabled') && $user->is_active && $user->hasPermission('mcp.use'));

        RateLimiter::for('mcp', static fn (Request $request): Limit => Limit::perMinute((int) config('tracker.mcp.requests_per_minute'))
            ->by('mcp:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
