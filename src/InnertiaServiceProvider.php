<?php

namespace Innertia;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Innertia\Auth\AuthServiceProvider;
use Innertia\Backups\BackupsServiceProvider;
use Innertia\Ai\AiServiceProvider;
use Innertia\Payments\PaymentsServiceProvider;
use Innertia\Telemetry\TelemetryServiceProvider;
use Innertia\Auth\Middleware\ContextMiddleware;
use Innertia\Auth\Middleware\PermissionMiddleware;
use Innertia\Auth\Middleware\RoleMiddleware;
use Innertia\Console\Commands\Make\MakeControllerCommand;
use Innertia\Console\Commands\Make\MakeModelCommand;
use Innertia\Console\Commands\Make\MakeUseCaseCommand;
use Innertia\Console\Commands\SyncPermissionsCommand;
use Innertia\Saas\Console\Commands\CreateTenantCommand;
use Innertia\Saas\Console\Commands\DeleteTenantCommand;
use Innertia\Saas\Console\Commands\ListTenantsCommand;
use Innertia\Saas\Console\Commands\ShowTenantCommand;
use Innertia\DataTable\DataTableService;
use Innertia\Exports\ExportPipeline;
use Innertia\Platform\Events\DomainEvent;
use Innertia\Platform\Listeners\DomainEventRouter;
use Innertia\Platform\Organizations\OrganizationsFeature;
use Innertia\Webhooks\WebhookService;
use Innertia\Auth\RBAC\Models\EntityPermission;
use Innertia\Platform\Services\ActivityLogService;
use Innertia\Platform\Services\EntityHistoryService;
use Innertia\Auth\RBAC\Services\PermissionsService;
use Innertia\Settings\AppSettingsService;
use Innertia\Saas\Settings\SaasSettingsService;

class InnertiaServiceProvider extends ServiceProvider
{
    /**
     * Override in subclasses to lock in the mode.
     * InnertiaAppProvider  → isSaas: false, isApi: false
     * InnertiaSaasProvider → isSaas: true,  isApi: false
     * InnertiaApiProvider  → isSaas: false, isApi: true
     */
    protected function isSaas(): bool { return config('innertia.mode') === 'saas'; }
    protected function isOpen(): bool { return config('innertia.mode') === 'open'; }
    protected function isApi(): bool  { return config('innertia.mode') === 'api'; }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/innertia.php', 'innertia');
        $this->mergeConfigFrom(__DIR__ . '/../config/jwt.php', 'jwt');

        // Make the mode authoritative. Valid values: 'app' | 'saas' | 'open' | 'api'
        $mode = $this->isSaas() ? 'saas' : ($this->isOpen() ? 'open' : ($this->isApi() ? 'api' : 'app'));
        config(['innertia.mode' => $mode]);

        // TenantContext + InnertiaManager — siempre registrados; no-op en App mode.
        $this->app->singleton(\Innertia\Saas\TenantContext::class);

        if (OrganizationsFeature::isActive()) {
            $this->app->singleton(\Innertia\Platform\Organizations\OrganizationContext::class);
        }

        $this->app->singleton(\Innertia\InnertiaManager::class, function ($app) {
            return new \Innertia\InnertiaManager(
                $app->make(\Innertia\Saas\TenantContext::class),
                $this->isSaas() || $this->isOpen(),
                OrganizationsFeature::isActive()
                    ? $app->make(\Innertia\Platform\Organizations\OrganizationContext::class)
                    : null,
            );
        });

        $this->configureAuth();

        $this->app->singleton(DataTableService::class);
        $this->app->singleton(ExportPipeline::class);
        $this->app->singleton(ActivityLogService::class);
        $this->app->singleton(EntityHistoryService::class);
        $this->app->singleton(PermissionsService::class);
        $this->app->singleton(\Innertia\ApiKeys\Services\ApiKeyService::class);
        $this->app->singleton(\Innertia\Platform\Realtime\EntityChangeCollector::class);

        // Login social: por defecto NO crea usuarios (login-only). Las apps que
        // quieran registro social ligan su propia implementación del contrato.
        $this->app->bind(
            \Innertia\Auth\Social\SocialProvisioner::class,
            \Innertia\Auth\Social\DefaultSocialProvisioner::class,
        );

        $isSaas = $this->isSaas() || $this->isOpen();

        $this->app->singleton(
            AppSettingsService::class,
            $isSaas ? SaasSettingsService::class : AppSettingsService::class
        );

        $this->app->register(AuthServiceProvider::class);
        $this->app->register(BackupsServiceProvider::class);
        $this->app->register(TelemetryServiceProvider::class);
        $this->app->register(PaymentsServiceProvider::class);
        $this->app->register(\Innertia\Passkeys\PasskeysServiceProvider::class);
        $this->app->register(\Innertia\Features\FeaturesServiceProvider::class);
        $this->app->register(AiServiceProvider::class);
        $this->app->register(\Innertia\Billing\BillingServiceProvider::class);
        $this->app->register(\Innertia\PublicApi\PublicApiServiceProvider::class);
        $this->app->singleton(WebhookService::class);
        $this->app->singleton(\Innertia\Workflow\WorkflowEngine::class);
        $this->app->singleton(\Innertia\Platform\Events\EventBus::class);
        $this->app->singleton(\Innertia\Storage\StorageManager::class);
    }

    /**
     * Container key marking that the shared boot already ran for this application.
     *
     * Products get InnertiaServiceProvider auto-discovered AND register a mode provider (InnertiaOpenProvider,
     * InnertiaAppProvider, …) in bootstrap/providers.php. Laravel dedupes providers by exact class name, so a
     * subclass does not dedupe against its parent and both boot. Without this guard every listener (DomainEvent
     * router, EventBus bridge), Gate::before, model hook and route was registered twice → each DomainEvent was
     * routed twice (duplicated webhooks, mails, web notifications, EventBus listeners).
     *
     * register() stays safe to run twice (idempotent bindings; the mode provider sets innertia.mode, which is
     * authoritative by boot time), so the shared boot can run from whichever provider boots first.
     * Per application instance (container), not static: a fresh app (each test, each Octane worker) boots again.
     */
    public const BOOTED_KEY = 'innertia.provider.booted';

    public function boot(): void
    {
        if ($this->app->bound(self::BOOTED_KEY)) {
            return;
        }
        $this->app->instance(self::BOOTED_KEY, static::class);

        $isSaas = $this->isSaas() || $this->isOpen();

        // ── Migrations ────────────────────────────────────────────────────────
        // Each mode has its own clean migration set — no conditionals inside files.
        $mode           = config('innertia.mode');
        $migrationsPath = __DIR__ . '/../database/migrations/' . match($mode) {
            'saas', 'open' => 'saas',
            'api'          => 'api',
            default        => 'app',   // 'app' mode
        };

        // Load from vendor so migrate works out-of-the-box without publishing.
        $this->loadMigrationsFrom($migrationsPath);

        if (\Innertia\Saas\Clients\ClientsFeature::isActive()) {
            $this->loadMigrationsFrom(__DIR__ . '/../database/migrations/clients');
        }

        // Notifications/branded emails engine: additive, idempotent tables (no users in api mode).
        if ($mode !== 'api') {
            $this->loadMigrationsFrom(__DIR__ . '/../database/migrations/notifications');
        }

        // Also publishable — `php artisan vendor:publish --tag=innertia-migrations`
        $publishMap = [];
        foreach (glob($migrationsPath . '/*.php') as $f) {
            $publishMap[$f] = database_path('migrations/' . basename($f));
        }
        $this->publishes($publishMap, 'innertia-migrations');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'innertia');

        // Files: rutas de acceso/descarga de archivos (plataforma interna).
        // Use booted() to ensure these load after all providers, matching how
        // loadRoutesFrom() works but without requiring a procedural include file.
        // Driver de disco para Google Cloud Storage vía API XML (driver s3 sin ACL).
        \Innertia\Storage\StorageManager::registerGcsDriver();

        $this->booted(function () {
            if (! $this->app->routesAreCached()) {
                \Innertia\Files\Routes::registerFileServing();
            }

            // Hidratar discos desde Settings (integraciones). Guardado por filled()
            // → no-op si el producto no configura innertia.storage.from_settings.
            if (filled(config('innertia.storage.from_settings')) || config('innertia.storage.cloud.enabled')) {
                app(\Innertia\Storage\StorageManager::class)->hydrate();
            }

            // Workers (procesos largos): re-hidratar el disco cloud antes de cada job
            // para tomar cambios hechos desde la UI sin reiniciar el worker.
            if (config('innertia.storage.cloud.enabled')) {
                \Illuminate\Support\Facades\Event::listen(
                    \Illuminate\Queue\Events\JobProcessing::class,
                    fn () => app(\Innertia\Storage\StorageManager::class)->hydrateCloud(),
                );
            }
        });

        // Platform: history, files upload, notifications genéricas.
        $this->loadRoutesFrom(__DIR__ . '/Platform/routes.php');

        // Api mode: admin de organizaciones + API keys (delega en Api\Routes::register()).
        if ($mode === 'api') {
            $this->loadRoutesFrom(__DIR__ . '/Api/routes-loader.php');
        }

        // Auth y Backoffice NO se auto-cargan aquí.
        // El proyecto es dueño de routes/api.php (publicado con innertia-routes).
        // Esto evita rutas duplicadas y da control total al developer.

        // ── Blade components ──────────────────────────────────────────────────
        Blade::anonymousComponentPath(__DIR__ . '/../resources/views/components', 'innertia');

        // ── Facade aliases ────────────────────────────────────────────────────
        // Necesario cuando el paquete está en dont-discover (el proyecto registra
        // InnertiaSaasProvider / InnertiaAppProvider manualmente).
        \Illuminate\Foundation\AliasLoader::getInstance()->alias(
            'Innertia',
            \Innertia\Facades\Innertia::class
        );

        // ── Gate: check HasRoles::hasPermission() for all Gate checks ─────────
        // Returns null (falls through) if the user model doesn't use HasRoles.
        // This means the Gate keeps working for standard policy-based checks.
        Gate::before(function (Authenticatable $user, string $ability) {
            if (method_exists($user, 'hasPermission')) {
                if ($user->hasPermission($ability)) {
                    return true;
                }

                // Check optional hierarchy (config('innertia.permissions_hierarchy'))
                $service = app(PermissionsService::class);
                if ($service->check($user, $ability)) {
                    return true;
                }
            }

            return null; // fall through to policies
        });

        // ── ForceJsonResponse — global en todas las rutas de la API ──────────
        // Pone Accept: application/json en cada request para que el exception
        // handler y los middlewares de Laravel siempre devuelvan JSON.
        $this->app[\Illuminate\Contracts\Http\Kernel::class]
            ->pushMiddleware(\Innertia\Http\Middleware\ForceJsonResponse::class);

        // ── TraceId — genera X-Trace-Id por request ───────────────────────────
        $this->app[\Illuminate\Contracts\Http\Kernel::class]
            ->pushMiddleware(\Innertia\Http\Middleware\TraceId::class);

        // ── Monolog processor — añade trace_id a todos los logs ──────────────
        $this->app['log']->pushProcessor(function ($record) {
            $traceId = $this->app->bound('trace_id') ? $this->app->make('trace_id') : null;
            if ($traceId) {
                $extra             = $record->extra ?? [];
                $extra['trace_id'] = $traceId;
                return $record->with(extra: $extra);
            }
            return $record;
        });

        // ── Middleware aliases ─────────────────────────────────────────────────
        $router = $this->app['router'];
        $router->aliasMiddleware('context',        ContextMiddleware::class);
        $router->aliasMiddleware('role',           RoleMiddleware::class);
        $router->aliasMiddleware('permission',     PermissionMiddleware::class);
        $router->aliasMiddleware('tenant.resolve',    \Innertia\Saas\Middleware\ResolveTenantFromHeader::class);
        $router->aliasMiddleware('tenant.subdomain',  \Innertia\Saas\Middleware\ResolveTenantFromSubdomain::class);
        $router->aliasMiddleware('tenant.require',    \Innertia\Saas\Middleware\RequireTenant::class);
        $router->aliasMiddleware('tenant.member',     \Innertia\Saas\Middleware\ValidateTenantMembership::class);
        $router->aliasMiddleware('apikey',            \Innertia\ApiKeys\Middleware\ApiKeyMiddleware::class);
        $router->aliasMiddleware('platform.owner',    \Innertia\Http\Middleware\EnsurePlatformOwner::class);

        if (OrganizationsFeature::isActive()) {
            $router->aliasMiddleware(
                'organization.resolve',
                \Innertia\Platform\Organizations\Middleware\ResolveOrganizationFromHeader::class
            );
            $router->aliasMiddleware(
                'organization.require',
                \Innertia\Platform\Organizations\Middleware\RequireOrganization::class
            );
        }

        // ── Console commands ──────────────────────────────────────────────────
        if ($this->app->runningInConsole()) {
            $commands = [
                SyncPermissionsCommand::class,
                \Innertia\Storage\Console\MigrateFilesToCloudCommand::class,
                MakeModelCommand::class,
                MakeUseCaseCommand::class,
                MakeControllerCommand::class,
                \Innertia\Auth\Console\Commands\JwtSecretCommand::class,
                \Innertia\Auth\Console\Commands\PlatformPasswordCommand::class,
            ];

            if ($isSaas) {
                $commands = array_merge($commands, [
                    ListTenantsCommand::class,
                    ShowTenantCommand::class,
                    CreateTenantCommand::class,
                    DeleteTenantCommand::class,
                ]);
            }

            // Organizations install command — always registered in console so the
            // command's own guard (OrganizationsFeature::isActive()) is the
            // single source of truth and tests can flip the flag at runtime.
            $commands[] = \Innertia\Platform\Organizations\Console\OrganizationInstallCommand::class;
            $commands[] = \Innertia\Platform\Organizations\Console\OrganizationCheckCommand::class;
            $commands[] = \Innertia\Platform\Organizations\Console\CreateOrganizationCommand::class;
            $commands[] = \Innertia\Platform\Organizations\Console\ListOrganizationsCommand::class;

            // Teams install command — same pattern: registered always, guard runs at execution.
            $commands[] = \Innertia\Platform\Teams\Console\TeamsInstallCommand::class;
            $commands[] = \Innertia\Platform\Teams\Console\CreateTeamCommand::class;
            $commands[] = \Innertia\Platform\Teams\Console\ListTeamsCommand::class;

            // Tags install command — same pattern: registered always, guard runs at execution.
            $commands[] = \Innertia\Tags\Console\TagsInstallCommand::class;

            // Directories install command — same pattern: registered always, guard runs at execution.
            $commands[] = \Innertia\Files\Directories\Console\DirectoriesInstallCommand::class;
            $commands[] = \Innertia\Files\Directories\Console\PurgeTrashCommand::class;
            $commands[] = \Innertia\Files\Console\PurgeFilesTrashCommand::class;

            // Providers install command — provider_connections + link columns on files.
            $commands[] = \Innertia\Files\Providers\Console\ProvidersInstallCommand::class;

            // Ai install command — same pattern: registered always, guard runs at execution.
            $commands[] = \Innertia\Ai\Console\AiInstallCommand::class;
            $commands[] = \Innertia\Ai\Console\AiSeedCommand::class;
            $commands[] = \Innertia\Ai\Console\AiReembedCommand::class;

            // Claude Code skills installer — instala skills del paquete en .claude/skills/innertia/
            $commands[] = \Innertia\Console\SkillsInstallCommand::class;

            $this->commands($commands);
        }

        // ── Cuenta owner de /platform ─────────────────────────────────────────
        // Tras cada `migrate` (deploys incluidos) asegura platform@innertia.cl con
        // clave temporal y cambio obligatorio. Nunca pisa una cuenta existente.
        Event::listen(\Illuminate\Database\Events\MigrationsEnded::class, function () {
            if (! config('innertia.platform.separate_identity')) {
                return;
            }
            try {
                if (\Innertia\Auth\Platform\PlatformAccount::supported()) {
                    \Innertia\Auth\Platform\PlatformAccount::ensureDefault();
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });

        // ── Events ────────────────────────────────────────────────────────────
        // IsDomainEvent is a marker interface on DomainEvent. Laravel's dispatcher
        // fires interface listeners for all implementing subclasses — this ensures
        // both the router and the EventBus bridge receive every concrete DomainEvent
        // regardless of which subclass is dispatched.
        Event::listen(\Innertia\Platform\Events\IsDomainEvent::class, DomainEventRouter::class);

        // EventBus bridge — all DomainEvents emitted via Laravel event() flow through the bus.
        Event::listen(
            \Innertia\Platform\Events\IsDomainEvent::class,
            function (\Innertia\Platform\Events\DomainEvent $event) {
                app(\Innertia\Platform\Events\EventBus::class)->dispatch($event);
            }
        );

        // ── Notifications: broadcast al crear ────────────────────────────────
        \Innertia\Notifications\Models\Notification::created(function (\Innertia\Notifications\Models\Notification $n) {
            event(new \Innertia\Notifications\Events\NotificationSent($n));
        });

        // ── Publishables ──────────────────────────────────────────────────────
        $this->publishes([
            __DIR__ . '/../config/innertia.php' => config_path('innertia.php'),
        ], 'innertia-config');

        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/innertia'),
        ], 'innertia-mail-views');

        // Stubs de rutas: api.php + api.public.php + api.private.php
        // Se publican una sola vez durante el scaffold; el developer los edita libremente.
        $stub = match($mode) {
            'saas', 'open' => 'saas',
            'api'          => 'api',
            default        => 'app',
        };
        $routeStubs = [
            __DIR__ . "/../stubs/{$stub}/api.php"         => base_path('routes/api.php'),
            __DIR__ . "/../stubs/{$stub}/api.public.php"  => base_path('routes/api.public.php'),
            __DIR__ . "/../stubs/{$stub}/api.private.php" => base_path('routes/api.private.php'),
        ];

        if (file_exists(__DIR__ . "/../stubs/{$stub}/api.clients.php")) {
            $routeStubs[__DIR__ . "/../stubs/{$stub}/api.clients.php"] = base_path('routes/api.clients.php');
        }

        $this->publishes($routeStubs, 'innertia-routes');
    }

    protected function configureAuth(): void
    {
        // API mode has no users — it authenticates organizations via API keys
        // (verify.api.key middleware). No JWT guard, no users provider, no user
        // model. config/innertia.php is the single source of truth for the user
        // model in app/saas; in api mode none is declared because none exists,
        // so config/auth.php is unnecessary and the product ships without it.
        if ($this->isApi()) {
            return;
        }

        $userModel = config('innertia.auth.user_model', \App\Models\User::class);

        config([
            'auth.defaults.guard'     => 'jwt',
            'auth.defaults.passwords' => 'users',

            'auth.guards.jwt' => [
                'driver'   => 'jwt',
                'provider' => 'users',
            ],

            'auth.providers.users' => [
                'driver' => 'eloquent',
                'model'  => $userModel,
            ],

            'auth.passwords.users' => [
                'provider' => 'users',
                'table'    => 'password_reset_tokens',
                'expire'   => 60,
                'throttle' => 60,
            ],

            'auth.password_timeout' => 10800,
        ]);
    }

}
