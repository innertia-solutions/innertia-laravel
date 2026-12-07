<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Mode
    |--------------------------------------------------------------------------
    |
    | 'app'  — single-tenant. Settings are global (tenant_id = null).
    | 'saas' — multi-tenant. Settings resolve per active tenant with fallback
    |          to platform level. Tenancy is configured automatically.
    | 'open' — open SaaS. Same tenant machinery as saas (HasTenant, Innertia::tenant(),
    |          saas migrations) but tenant resolved by authenticated user selection,
    |          not by subdomain / X-Tenant header. Use InnertiaOpenProvider.
    | 'api'  — API product mode. No users/tenants. Authenticates via client
    |          API keys. Ideal for internal engines: Cognitia, billing, email.
    |
    */

    'mode' => 'app',

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | Discos cuya config se hidrata desde Settings (integración) en runtime,
    | en vez de env. Opt-in: si un disco no tiene todas sus keys en Settings se
    | deja intacta su config env (no-breaking). Vacío = no-op.
    |
    */

    'storage' => [
        // Mapa: disco => [ settingsKey => configKey del disco ]. Vacío = no-op.
        'from_settings' => [
            'r2' => [
                'integrations.r2.access_key_id'     => 'key',
                'integrations.r2.secret_access_key' => 'secret',
                'integrations.r2.bucket'            => 'bucket',
                'integrations.r2.endpoint'          => 'endpoint',
            ],
        ],
        'cloud_disk'    => 'r2',
        'fallback_disk' => 'public',

        // Disco "cloud" multi-proveedor configurable desde la UI (integraciones):
        // proveedor r2 | s3 | gcs + bucket + credenciales en Settings bajo
        // `settings_prefix` (provider, bucket, region, endpoint, access_key_id,
        // secret_access_key [encriptado], public_url). Completo → se registra el
        // disco y, con as_default, pasa a ser filesystems.default.
        'cloud' => [
            'enabled'         => env('INNERTIA_STORAGE_CLOUD', false),
            'disk'            => 'cloud',
            'settings_prefix' => 'integrations.storage',
            'as_default'      => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payments (motor de cobros a usuarios finales)
    |--------------------------------------------------------------------------
    | Opt-in como los demás features. Cuando está habilitado, se cargan las
    | migraciones del módulo (tablas charges/payments). Default OFF para no
    | imponer esas tablas a productos que no operan pagos reales.
    */
    'payments' => [
        'enabled' => env('INNERTIA_PAYMENTS_ENABLED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Billing (facturación de la plataforma a sus clientes)
    |--------------------------------------------------------------------------
    | Opt-in. Requiere saas.clients.enabled (modos saas/open). Al activarlo se
    | cargan las migraciones billing_* y se agendan el cierre de período y la
    | mora. Montos en enteros de la unidad mínima de la moneda (CLP = pesos).
    | Ver docs/billing.md.
    */
    'billing' => [
        'enabled'  => env('INNERTIA_BILLING_ENABLED', false),
        'currency' => 'CLP',
        // Zona de los períodos (fechas de cierre, vencimientos y días de consumo).
        'timezone' => 'America/Santiago',
        // Medidores que el producto activa (null = todos los registrados).
        'meters' => null,
        // Plan con el que el autoregistro abre una suscripción en trial (key de billing_plans; null = ninguna).
        'default_plan' => null,
        // Horas de los procesos diarios (zona de arriba).
        'close_at'   => '00:30',
        'dunning_at' => '08:00',
        // Proveedor de Innertia\Payments para el enlace de pago (flow | mercadopago; null = solo transferencia).
        'payment_provider' => null,
        // Tipo de cambio USD→CLP por defecto (se edita en platform: Settings billing.usd_clp_rate).
        'usd_clp_rate' => 950,
        // Rutas que siguen aceptando escrituras con el espacio suspendido (patrones de Request::is()).
        'suspended_allow' => ['*auth/*', '*billing/*', '*logout*'],
        // Numeración interna de facturas (F-000123) y ruta del backoffice para los avisos.
        'number_prefix'   => 'F-',
        'backoffice_path' => '/backoffice/billing',
        // Vista del PDF (sobrescribible) y respaldo de los datos editables en platform (Settings billing.*).
        'invoice_view'          => 'innertia::billing.invoice',
        'transfer_instructions' => null,
        'issuer'                => ['name' => null, 'tax_id' => null, 'address' => null],

        // ── Cobranza (etapa 3) ──────────────────────────────────────────────
        // Cola de las importaciones de cartola y de los recordatorios (UseCase con $timeout propio).
        'queue' => 'use-cases',
        // Numeración de notas de crédito (NC-000001).
        'credit_note_prefix' => 'NC-',
        // Recordatorios de pago (defaults; se editan en platform, Settings billing.reminder_*).
        'reminders_at' => '09:00',
        'reminders' => [
            'enabled'            => true,
            'days_before'        => '3',     // días antes del vencimiento, separados por coma ("7,3")
            'on_due'             => true,    // el día que vence
            'overdue_every_days' => 7,       // mientras siga vencida, cada N días
            'overdue_max'        => 6,       // máximo de recordatorios de vencida
            'escalate_after'     => 2,       // desde el (N+1)-ésimo recordatorio de vencida: copia a cobranza + aviso crítico
            'escalation_email'   => null,
        ],
        // Conciliación de cartolas: puntaje para aplicar solo y mínimo para sugerir.
        'reconciliation' => ['auto_score' => 85, 'min_score' => 30],
    ],

    /*
    |--------------------------------------------------------------------------
    | Demo mode
    |--------------------------------------------------------------------------
    |
    | Credenciales pre-cargadas en el login (app mode), expuestas por /status
    | como branding.demo. Setting global por environment. En producción dejar
    | enabled=false (demo => null).
    |
    */

    'demo' => [
        'enabled'  => env('INNERTIA_DEMO_ENABLED', false),
        'email'    => env('INNERTIA_DEMO_EMAIL'),
        'password' => env('INNERTIA_DEMO_PASSWORD'),

        // Login de plataforma (identidad separada). El usuario debe ser is_platform_admin.
        'platform' => [
            'enabled'  => env('INNERTIA_PLATFORM_DEMO_ENABLED', false),
            'email'    => env('INNERTIA_PLATFORM_DEMO_EMAIL'),
            'password' => env('INNERTIA_PLATFORM_DEMO_PASSWORD'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | API Product Mode
    |--------------------------------------------------------------------------
    |
    | Only relevant when mode = 'api'.
    |
    | key_prefix  — Prefix for generated organization API keys (e.g. 'cog_', 'bil_').
    |               Override per-product to distinguish keys across services.
    | key_header  — HTTP header used to pass the API key in requests.
    |               Matched by VerifyApiKey middleware (alias: verify.api.key).
    |
    */

    'api' => [
        'key_prefix'  => env('API_KEY_PREFIX', 'api_'),
        'key_header'  => 'X-Api-Key',
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | TTL in minutes for permission and app-access caches.
    | null = store forever (relies entirely on explicit invalidation).
    |
    | Cache is automatically busted when roles/permissions/apps are changed
    | via the library's traits and use cases.
    |
    */

    'cache' => [
        'ttl' => 60, // minutes — null for no expiry
    ],

    /*
    |--------------------------------------------------------------------------
    | Contexts
    |--------------------------------------------------------------------------
    |
    | Define the portals or contexts users can log into.
    | Each key is the context identifier sent in the login payload.
    | The value is a human-readable name (used in UIs and error messages).
    |
    | Access is controlled per-user via the user_contexts table.
    | Add HasContexts to your User model to enable access management:
    |   use Innertia\Auth\RBAC\Traits\HasContexts;
    |
    |   $user->grantContext('backoffice')
    |   $user->hasContext('backoffice')    // bool
    |   $user->contextKeys()               // ['backoffice', 'sales']
    |
    | Protect routes by context:
    |   Route::middleware('context:backoffice')->group(...)
    |
    */

    'contexts' => [
        'backoffice'  => 'Administración',
        // 'technicians' => 'Portal Técnicos',
        // 'sales'       => 'Portal Ventas',
    ],

    /*
    |--------------------------------------------------------------------------
    | Organizations (opt-in)
    |--------------------------------------------------------------------------
    |
    | Opt-in second-level scoping ON TOP of tenant. When `enabled = false`
    | the library behaves identically to versions before 0.3.0.
    |
    |   enabled    — Master switch. Until true, all Organization code paths
    |                are no-op and middleware/commands are not registered.
    |   tables     — Domain tables that must carry `organization_id`. The
    |                `innertia:organization:install` command will generate
    |                the migration for these tables (plus `roles` and
    |                `model_roles`, which are added automatically).
    |   column     — Column name used on every scoped table. Default
    |                `organization_id`. Almost never overridden.
    |   with_index — When true, the install command adds a composite index
    |                `(tenant_id, organization_id)` to each table that has
    |                a `tenant_id`, otherwise a single-column index.
    |   model      — FQCN of the Organization model. Defaults to the concrete
    |                model shipped by this library
    |                (Innertia\Platform\Organizations\Models\Organization).
    |                Apps MAY override this with their own class — typically a
    |                subclass that extends the library model, or any class
    |                implementing Innertia\Platform\Contracts\OrganizationContract.
    |                The middleware uses ::findByKey($slug) to resolve from the
    |                X-Organization header.
    |
    | See docs/organizations.md for adoption recipe.
    |
    */

    'organizations' => [
        'enabled'    => env('INNERTIA_ORGANIZATIONS_ENABLED', false),
        'tables'     => [],
        'column'     => 'organization_id',
        'with_index' => true,
        'model'      => \Innertia\Platform\Organizations\Models\Organization::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Teams — agrupación de usuarios para asignación de roles colectiva
    |--------------------------------------------------------------------------
    |
    | Independiente de Organizations. Cuando ambos están activos, teams pueden
    | scoperse por organización (teams.organization_id). Cuando solo teams está
    | activo, los teams son tenant-wide.
    |
    | Pasos para habilitar:
    |   1. INNERTIA_TEAMS_ENABLED=true
    |   2. php artisan innertia:teams:install
    |   3. php artisan migrate
    |
    */
    'teams' => [
        'enabled' => env('INNERTIA_TEAMS_ENABLED', false),
        'model'   => \Innertia\Platform\Teams\Models\Team::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Tags — polymorphic, tenant-scoped tagging system
    |--------------------------------------------------------------------------
    |
    | Opt-in feature for adding flexible tagging to any Eloquent model.
    | When `enabled = false` all Tags code paths are no-op.
    |
    | enabled  — Master switch. When false, tagging is disabled.
    | model    — FQCN of the Tag model. Defaults to the library model.
    | taggable_types — Map of type string → model FQN. Used by /taggables/{type}/...
    |                  routes to validate and resolve tagged entities.
    | authorize_attach — Hook callable(User $user, Model $entity): bool.
    |                    Determines who can attach/detach tags from an entity.
    |                    null = default Laravel policy 'update' on the entity.
    | slug_generator   — Hook callable(string $name): string.
    |                    Generates slug from tag name.
    |                    null = default Str::slug
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Event Bus
    |--------------------------------------------------------------------------
    |
    | Configuration for the internal DomainEvent bus.
    |
    | error_log_channel — Log channel for dispatch errors (null = default channel).
    | verbose_catalog   — When true, logs the full event catalog on boot.
    |                     Defaults to APP_DEBUG value.
    |
    */

    'events' => [
        'error_log_channel' => null,
        'verbose_catalog'   => env('APP_DEBUG', false),
    ],

    'files' => [
        'trash_retention_days' => env('INNERTIA_FILES_TRASH_RETENTION_DAYS', null),
        'max_upload_mb'        => (int) env('INNERTIA_FILES_MAX_UPLOAD_MB', 100),
        // Lifetime (minutes) of own-domain signed serving URLs (signedViewUrl / FileResource).
        'url_ttl'              => (int) env('INNERTIA_FILES_URL_TTL', 15),

        // Versionamiento de contenido (siempre activo). keep = versiones superadas a
        // conservar por archivo; vacío = todas.
        'versions' => [
            'keep' => env('INNERTIA_FILES_VERSIONS_KEEP'),
        ],

        // Importación desde Google Drive (Routes::registerDriveImport). El proceso corre en cola:
        // usar una cola/worker dedicado con retry_after MAYOR que job_timeout.
        'drive' => [
            'queue'           => env('INNERTIA_FILES_DRIVE_QUEUE'),
            // Timeout (s) del job de import/refresh. El `retry_after` de la conexión de cola DEBE
            // superarlo; si no, la cola reentrega el job mientras sigue corriendo.
            'job_timeout'     => (int) env('INNERTIA_FILES_DRIVE_JOB_TIMEOUT', 3600),
            // Espera (s) por el lock de un ítem/carpeta que otro import está escribiendo; al vencer
            // el ítem queda `skipped`. Los locks duran max(300, job_timeout). En multi-host el cache
            // store debe soportar locks atómicos compartidos (redis o database, no file/array).
            'lock_wait'       => (int) env('INNERTIA_FILES_DRIVE_LOCK_WAIT', 60),
            'max_items'       => (int) env('INNERTIA_FILES_DRIVE_MAX_ITEMS', 2000),
            'max_file_size'   => (int) env('INNERTIA_FILES_DRIVE_MAX_FILE_MB', 200) * 1024 * 1024,
            'list_max'        => (int) env('INNERTIA_FILES_DRIVE_LIST_MAX', 5000),
            'disk'            => env('INNERTIA_FILES_DRIVE_DISK'),      // null = filesystems.default
            // Key de Settings con el usuario a impersonar (vacío → workspace.google.admin_email).
            'subject_setting' => 'integrations.google.drive_subject',
            'native_exports'  => [
                'application/vnd.google-apps.document' => [
                    'office' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'docx'],
                    'pdf'    => ['application/pdf', 'pdf'],
                ],
                'application/vnd.google-apps.spreadsheet' => [
                    'office' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'xlsx'],
                    'pdf'    => ['application/pdf', 'pdf'],
                ],
                'application/vnd.google-apps.presentation' => [
                    'office' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'pptx'],
                    'pdf'    => ['application/pdf', 'pdf'],
                ],
                'application/vnd.google-apps.drawing' => [
                    'office' => ['application/pdf', 'pdf'],
                    'pdf'    => ['application/pdf', 'pdf'],
                ],
            ],
        ],

        'providers' => [
            'google_drive' => [
                'enabled'          => env('INNERTIA_GDRIVE_ENABLED', false),
                'driver'           => \Innertia\Files\Providers\GoogleDriveProvider::class,
                'client_id'        => env('INNERTIA_GDRIVE_CLIENT_ID'),
                'client_secret'    => env('INNERTIA_GDRIVE_CLIENT_SECRET'),
                'api_key'          => env('INNERTIA_GDRIVE_API_KEY'),
                'scopes'           => ['https://www.googleapis.com/auth/drive.file'],
                'app_folder_name'  => env('INNERTIA_GDRIVE_FOLDER', 'Innertia — Documentos'),
                'contexts'         => [
                    'default'  => ['scope' => 'user'],
                    'platform' => ['scope' => 'shared_drive', 'shared_drive_id' => env('INNERTIA_GDRIVE_PLATFORM_DRIVE_ID')],
                ],
                'service_account'  => env('INNERTIA_GDRIVE_SERVICE_ACCOUNT_JSON'),
            ],
        ],
    ],

    'directories' => [
        'enabled'              => env('INNERTIA_DIRECTORIES_ENABLED', false),
        'model'                => \Innertia\Files\Directories\Models\Directory::class,
        'max_depth'            => (int) env('INNERTIA_DIRECTORIES_MAX_DEPTH', 20),
        'trash_retention_days' => env('INNERTIA_DIRECTORIES_TRASH_RETENTION_DAYS') !== null
            ? (int) env('INNERTIA_DIRECTORIES_TRASH_RETENTION_DAYS')
            : null,
        'owner_types'          => [],
        'bulk_async_threshold' => 1000,
    ],

    'tags' => [
        'enabled' => env('INNERTIA_TAGS_ENABLED', false),
        'model'   => \Innertia\Tags\Models\Tag::class,

        // type-string → FQN of Eloquent model (used by /taggables/{type}/...)
        'taggable_types' => [],

        // Hook callable(User $user, Model $entity): bool. null = default Laravel policy 'update'.
        'authorize_attach' => null,

        // Hook callable(string $name): string. null = default Str::slug
        'slug_generator' => null,
    ],

    'ai' => [
        'enabled' => env('INNERTIA_AI_ENABLED', false),

        // Presupuesto de pasos (rondas de tools) del asistente. El default de
        // laravel/ai (1.5 × nº de tools) se queda corto para tareas como copiar
        // y clasificar varias preguntas: el loop se corta sin respuesta.
        'assistant' => [
            'max_steps' => 30,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | SaaS / Tenancy Settings
    |--------------------------------------------------------------------------
    |
    | Only relevant when mode = 'saas'. Configura el manager de tenants propio
    | de Innertia (sin dependencias externas). El modelo Tenant es Eloquent puro
    | con scope automático por X-Tenant header.
    |
    */

    'saas' => [
        // Eloquent model que representa un tenant. Default: \Innertia\Saas\Models\Tenant
        'tenant_model' => null,

        // 'single' — todos los tenants comparten una DB; modelos usan HasTenant + TenantScope
        // 'multi'  — cada tenant tiene su propia DB (requiere db_prefix)
        'db_strategy' => 'single',

        // Solo usado cuando db_strategy = 'multi'. Tenant DB name: {prefix}{tenant_id}
        // 'db_prefix' => 'tenant_',

        // Dominios que sirven la app central (landlord), sin scoping por tenant.
        'central_domains' => [
            'localhost',
            '127.0.0.1',
        ],

        // Dominio base para resolución de tenants vía subdominio API.
        // Setear al dominio del API para que solo sus subdominios resuelvan tenant.
        // ej. 'api.tuproducto.com' → acme.api.tuproducto.com resuelve tenant "acme"
        // null → usa primer segmento de subdominio de cualquier host (menos seguro, OK en dev)
        'api_domain' => env('INNERTIA_API_DOMAIN', null),

        // Clients → spaces: every tenant belongs to a client (contract and billing data).
        // Opt-in; only applies in saas/open modes.
        'clients' => [
            'enabled' => env('INNERTIA_CLIENTS_ENABLED', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Auth Defaults
    |--------------------------------------------------------------------------
    |
    | These are fallback values only. At runtime the auth layer reads from
    | the Settings system (database) so each app or tenant can override them
    | without a deployment. Set the live values via Settings::set():
    |
    |   Settings::set('auth.otp.enabled', true);
    |   Settings::set('auth.otp.ttl', 10);
    |   Settings::set('auth.2fa.enabled', true);
    |   Settings::set('auth.email_verification.enabled', true);
    |   Settings::set('auth.sessions.restrict_concurrent', true);
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Permissions
    |--------------------------------------------------------------------------
    |
    | Define application permissions. Two formats are supported (mix freely):
    |
    | 1. Classic array format:
    |    ['category' => 'users', 'category_alias' => 'Usuarios', 'permissions' => [
    |        'users.view'   => 'Ver lista de usuarios',
    |        'users.manage' => 'Crear, editar y eliminar usuarios',
    |    ]]
    |
    | 2. Enum class (recommended — type-safe, IDE-complete, carries descriptions):
    |    \App\Enums\UserPermissions::class
    |    Where the enum is a BackedEnum: string. Add an optional description()
    |    method and it will be stored in DB when you run the sync command:
    |
    |      enum UserPermissions: string
    |      {
    |          case View   = 'users.view';
    |          case Manage = 'users.manage';
    |
    |          public function description(): string
    |          {
    |              return match($this) {
    |                  self::View   => 'Ver lista de usuarios',
    |                  self::Manage => 'Crear, editar y eliminar usuarios',
    |              };
    |          }
    |      }
    |
    | The app works WITHOUT running the sync command — permissions are created
    | lazily when first used. The sync command is optional: run it during deploys
    | to keep descriptions in the DB in sync with the code definition:
    |
    |   php artisan innertia:permissions          — create/update descriptions
    |   php artisan innertia:permissions --prune  — also delete removed ones
    |
    | Add HasRoles to your User model to enable role-based checks:
    |   use Innertia\Traits\HasRoles;
    |
    */

    'permissions' => [
        // Classic format example:
        // [
        //     'category'       => 'users',
        //     'category_alias' => 'Usuarios',
        //     'permissions'    => [
        //         'users.view'   => 'Ver lista de usuarios',
        //         'users.manage' => 'Crear, editar y eliminar usuarios',
        //     ],
        // ],

        // Enum format example:
        // \App\Enums\UserPermissions::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Permission Hierarchy (optional)
    |--------------------------------------------------------------------------
    |
    | Declare which permissions implicitly grant others.
    | This is a domain concern — disabled by default.
    |
    | Example: a user with 'users.manage' also has 'users.view'.
    |
    | 'permissions_hierarchy' => [
    |     'users.manage' => ['users.view'],
    | ],
    |
    */

    'permissions_hierarchy' => [],

    /*
    |--------------------------------------------------------------------------
    | Mail / Email Branding
    |--------------------------------------------------------------------------
    |
    | Customise the appearance of transactional emails sent by the package
    | (OTP codes, email verification, etc.).
    |
    | logo_url    — Full URL to your logo image (PNG/SVG recommended, ~40px tall).
    |               If null, the app name is rendered as text instead.
    | brand_color — Primary hex color used for buttons, OTP codes, and accents.
    |               Override via env MAIL_BRAND_COLOR.
    |
    | Apps can also publish and fully override the Blade templates:
    |   php artisan vendor:publish --tag=innertia-mail-views
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Exports
    |--------------------------------------------------------------------------
    |
    | Storage disk used for tenant data exports (compliance / GDPR).
    | Defaults to the cloud disk (R2/S3). Exports are stored as encrypted ZIPs
    | at exports/{tenant_id}/{year}/{month}/{timestamp}.zip
    |
    */

    'exports' => [
        // Storage disk for export ZIPs (defaults to cloud disk: R2/S3)
        'disk' => env('EXPORT_DISK', env('FILESYSTEM_CLOUD', 'local')),

        // Your TenantExport subclass. When set, Olimpo's POST /olimpo/tenants/{id}/backups
        // will automatically queue an export using this class.
        // Example: \App\Exports\ExportTenantData::class
        'handler' => null,
    ],

    // ── Versiones (Innertia\Version) ─────────────────────────────────────────
    // GET /version (público: app/version/commit/build_date/environment) y
    // GET platform/version (detalle con runtime + paquetes; solo grupo platform).
    // Sin env, commit/fecha salen de build-info.json (escrito en el build Docker).
    'version' => [
        'app'        => env('APP_VERSION'),
        'commit'     => env('APP_COMMIT'),
        'build_date' => env('APP_BUILD_DATE'),
        'file'       => env('APP_BUILD_INFO_FILE'),   // null → base_path('build-info.json')
        'version_file' => env('APP_VERSION_FILE'),    // null → base_path('../VERSION') (raíz del monorepo, solo dev)
        'git'        => true,                         // fallback git rev-parse (dev local)
        'packages'   => \Innertia\Version\VersionInfo::DEFAULT_PACKAGES,
    ],

    'backups' => [
        // Driver mode-aware: 'app' (dump de BD completa) | 'saas' | 'open' (diferidos).
        'mode' => env('BACKUP_MODE', 'app'),

        // Disk dedicado para los artefactos de respaldo. SEPARADO del Drive/Files de usuario.
        'disk' => env('BACKUP_DISK', 'backups'),

        // Horarios y retención NO van aquí: son política editable desde /platform
        // (tabla settings, ver Innertia\Backups\Support\BackupSettings). El respaldo
        // automático corre siempre (03:00, 11:00, 19:00 America/Santiago por defecto).
    ],

    'mail' => [
        'logo_url'    => env('MAIL_LOGO_URL', null),
        'brand_color' => env('MAIL_BRAND_COLOR', '#6366f1'),

        // Path appended to APP_URL to build the login button in emails (e.g. /login)
        'login_path'  => env('MAIL_LOGIN_PATH', '/login'),

        // Tenant logos are checked (HEAD, cached 1 h) so a dead logo never renders broken.
        'verify_logo' => true,
    ],

    'exceptions' => [
        // Mensaje de los 404 (registro o ruta inexistente) que responde
        // InnertiaExceptionHandler. null = texto histórico en inglés
        // ("<Model> not found." / "Not found."). Ej.: 'No encontramos lo que buscas.'
        'not_found_message' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Platform (identidad de plataforma separada)
    |--------------------------------------------------------------------------
    |
    | Cuando 'separate_identity' está on, los platform-admins son una clase de
    | cuenta distinta de los usuarios de tenant: login de plataforma dedicado
    | SIN contexto, y el login de tenant RECHAZA platform-admins (409).
    | Default false → cero impacto en productos que no lo activen.
    |
    */
    'platform' => [
        'separate_identity' => env('INNERTIA_PLATFORM_SEPARATE', false),

        // Cuenta owner por defecto de /platform. Se crea sola tras `migrate` (si no
        // existe) con cambio de clave obligatorio al primer ingreso. Sin
        // default_password: 'Innertia1234!' en local, aleatoria fuera de local
        // (entrar con `php artisan platform:password`, que genera una temporal).
        'default_email'    => env('INNERTIA_PLATFORM_EMAIL', 'platform@innertia.cl'),
        'default_password' => env('INNERTIA_PLATFORM_DEFAULT_PASSWORD'),
    ],

    /*
    | Feature flags (Innertia\Features). Each product declares its own:
    |   'tests' => ['label' => '...', 'description' => '...', 'default' => false, 'scope' => 'platform'|'tenant'],
    | Values live in `settings` (features.<name>) and are toggled from /platform.
    */
    'features' => [],

    /*
    |--------------------------------------------------------------------------
    | Passkeys (WebAuthn)
    |--------------------------------------------------------------------------
    | Ingreso con huella/rostro/PIN del dispositivo como complemento de la contraseña
    | (salta OTP y 2FA). Encendido por defecto; el interruptor (y allow_subdomains) viven
    | en BD y se cambian desde /platform (Passkeys\Routes::platformSettings). Sin la tabla
    | `passkeys` (falta migrate) queda apagado. Lo de abajo son overrides avanzados.
    |
    | rp_id = dominio al que se amarra la passkey: por defecto el host de
    | app.frontend_url (o app.url). En productos con subdominios por tenant usar el
    | dominio padre.
    */
    'passkeys' => [
        'rp_id'         => env('PASSKEYS_RP_ID'),
        'rp_name'       => env('PASSKEYS_RP_NAME'),
        'origins'       => array_values(array_filter(explode(',', (string) env('PASSKEYS_ORIGINS', '')))),
        'challenge_ttl' => 300,
    ],

    'auth' => [
        /*
        |----------------------------------------------------------------------
        | User Model
        |----------------------------------------------------------------------
        |
        | The Eloquent model used for authentication. Innertia wires this into
        | auth.providers.users automatically — no need to touch config/auth.php.
        | Override here if your User model lives outside app/Models/User.php.
        |
        */

        'user_model' => \App\Models\User::class,

        'email_verification' => [
            'enabled' => false,
            'ttl'     => 60,           // minutes
        ],

        'otp' => [
            'enabled' => false,
            'ttl'     => 10,        // minutes
            // Exigir el código OTP (enviado por el login) en password/change del
            // cambio forzado. Recomendado; opt-in para no romper fronts antiguos.
            'require_on_password_change' => false,
        ],

        '2fa' => [
            'enabled' => false,
        ],

        'sessions' => [
            'restrict_concurrent' => false,
        ],

        // Account invitations (own broker, table invitation_tokens). Password reset stays at
        // auth.passwords.users.expire (60 min). Read with defaults in code: a product that
        // published an older config/innertia.php keeps working.
        'invitation_ttl_days'       => 7,
        'invitation_resend_per_hour' => 3,
        // Front paths for the emailed links (base: app.frontend_url, else app.url).
        'frontend_activation_path'  => '/backoffice/auth/set-password',
        'frontend_reset_path'       => '/backoffice/auth/reset-password',
        // Email change asks for the current password.
        'email_change_requires_password' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications engine (Innertia\Notifications\Notifier)
    |--------------------------------------------------------------------------
    | queue: where DeliverNotice runs (workers listen to 'use-cases' by default).
    | mail_tries / mail_backoff: retries of each notice email before it is 'failed'.
    */
    'notifications' => [
        'queue'        => 'use-cases',
        'mail_tries'   => 3,
        'mail_backoff' => [60, 300, 900],
    ],

    /*
    |--------------------------------------------------------------------------
    | Backoffice
    |--------------------------------------------------------------------------
    |
    | Built-in admin API for managing users, roles and permissions.
    | All routes are protected by auth by default.
    |
    | prefix     — URL prefix for all backoffice routes.
    |              Override via env BACKOFFICE_PREFIX.
    |
    | middleware — Extra middleware applied on top of auth.
    |              E.g. ['role:admin'] to restrict access to admins only.
    |
    | enabled    — Set to false to disable backoffice routes entirely.
    |              You can then implement your own controllers using the
    |              use cases provided by the library.
    |
    | users.allow_delete — Whether DELETE /backoffice/users/{id} is enabled.
    |                      Defaults to false (soft-delete via flag instead).
    |
    */

    /*
    |--------------------------------------------------------------------------
    | API Keys
    |--------------------------------------------------------------------------
    |
    | Client-facing API authentication via X-Api-Key header.
    | Two key types, distinguished by prefix:
    |
    |   inn_t_xxx — Tenant key: resolves tenant only. No user context.
    |               Ideal for ERP integrations, webhooks, server-to-server.
    |
    |   inn_u_xxx — User key: resolves tenant + authenticates a specific user.
    |               Ideal for personal developer access within a tenant.
    |
    | available_permissions defines the maximum set of permissions any key of
    | that type can be granted. Define them matching your app's permission names.
    |
    | Routes go in routes/api.clients.php (published with innertia-routes).
    | Protect them with: Route::middleware('apikey')->group(...)
    |                 or: Route::middleware('apikey:invoices.read')->get(...)
    |
    */

    'api_keys' => [
        'header' => 'X-Api-Key',

        'tenant' => [
            'available_permissions' => [
                // 'invoices.read'  => 'Consultar facturas',
                // 'invoices.write' => 'Crear y actualizar facturas',
                // 'products.read'  => 'Consultar productos',
                // 'products.write' => 'Crear y actualizar productos',
            ],
        ],

        'user' => [
            'available_permissions' => [
                // User keys typically get read-only access:
                // 'invoices.read'  => 'Consultar facturas',
                // 'products.read'  => 'Consultar productos',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Public API (integration keys pk_live_…) + Webhooks v2
    |--------------------------------------------------------------------------
    |
    | Opt-in: nothing is exposed until the product mounts \Innertia\PublicApi\Routes::manage()/docs()/
    | developers() and protects its /v1 routes with the `api.key` middleware. Scopes and webhook events
    | are registered by the product (ApiScopes::register / WebhookEvents::register). See docs/webhooks-api.md.
    |
    */

    'public_api' => [
        'title'                  => env('INNERTIA_PUBLIC_API_TITLE'),        // default "<app.name> API"
        'version'                => '1.0.0',
        'description'            => null,
        'server_url'             => env('INNERTIA_PUBLIC_API_URL'),          // default app.url
        'key_environment'        => env('INNERTIA_PUBLIC_API_KEY_ENV', 'live'), // live → pk_live_, test → pk_test_
        'scopes'                 => [],                                      // ['calls:read' => 'Consultar llamadas']
        'rate_limit'             => ['per_key' => 120, 'per_space' => 600],   // requests per minute
        'idempotency_hours'      => 24,
        'rotation_overlap_hours' => 24,
        'retention_days'         => 30,                                      // api_request_logs + webhook_logs
        'scalar_url'             => 'https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.76.4/dist/browser/standalone.js',
    ],

    'webhooks' => [
        'queue'                  => 'webhooks',
        'timeout'                => 10,                                      // seconds per delivery
        'backoff'                => [60, 300, 1800, 7200, 21600, 43200],     // 1 min, 5 min, 30 min, 2 h, 6 h, 12 h
        'disable_after_hours'    => 24,                                      // continuous failure → disable + notice
        'rotation_overlap_hours' => 24,                                      // previous secret keeps signing
        'notify_permission'      => 'settings.manage',                       // who gets `webhook.disabled`
        'manage_url'             => null,                                    // link in the notice (front route)
        'allow_http'             => env('INNERTIA_WEBHOOKS_ALLOW_HTTP', false),              // local dev only
        'allow_private_networks' => env('INNERTIA_WEBHOOKS_ALLOW_PRIVATE_NETWORKS', false),  // local dev only
        'user_agent'             => 'Innertia-Webhooks/1.0',
    ],

    'backoffice' => [
        'prefix'     => env('BACKOFFICE_PREFIX', 'backoffice'),
        'middleware' => [],  // e.g. ['role:admin'] or ['permission:backoffice.access']
        'enabled'    => true,

        'users' => [
            'allow_delete' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Telemetry (motor de observabilidad self-contained)
    |--------------------------------------------------------------------------
    |
    | Captura queries, logs, exceptions, events, requests, datatables, mail y
    | errores de cliente, correlacionados por trace_id de request, y los
    | persiste en la DB del propio producto. Las excepciones se agrupan en
    | "casos" por fingerprint y notifican a support_email. Expuesto por MCP.
    |
    */

    'telemetry' => [
        'enabled'             => env('TELEMETRY_ENABLED', false),
        'app_name'            => env('APP_NAME', 'app'),
        'queue'               => env('TELEMETRY_QUEUE', 'telemetry'),
        'retention_days'      => env('TELEMETRY_RETENTION_DAYS', 7),
        'case_retention_days' => env('TELEMETRY_CASE_RETENTION_DAYS', 90),
        'support_email'       => env('TELEMETRY_SUPPORT_EMAIL'),

        // Canales de log del panel de observabilidad. Cada producto puede añadir los suyos.
        'channels' => [
            ['key' => 'operational', 'label' => 'Logs operativos', 'icon' => 'IconFileText'],
        ],

        'capture' => [
            'queries'    => true,
            'logs'       => true,
            'exceptions' => true,
            'datatables' => true,
            'events'     => true,
            'requests'   => true,
            'mail'       => true, // captura correos salientes vía listener MessageSending
        ],

        'except' => [
            \Illuminate\Validation\ValidationException::class,
            \Illuminate\Auth\AuthenticationException::class,
            \Illuminate\Auth\Access\AuthorizationException::class,
            \Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class,
        ],

        // Llaves a redactar en payloads persistidos (case-insensitive, substring).
        'redact' => [
            'password', 'password_confirmation', 'token', 'secret',
            'authorization', 'api_key', 'access_token', 'refresh_token',
        ],

        'mcp' => [
            'enabled' => env('TELEMETRY_MCP_ENABLED', true),
            'web'     => env('TELEMETRY_MCP_WEB', false),
            // ⚠️ Middleware del endpoint HTTP /platform/mcp cuando web=true. El producto
            // DEBE poner aquí su guard de plataforma antes de exponerlo en prod.
            'web_middleware' => ['api'],
        ],

        'presence' => [
            'enabled' => env('TELEMETRY_PRESENCE_ENABLED', true),
            'ttl'     => env('TELEMETRY_PRESENCE_TTL', 60),
        ],
    ],

    'observability' => [
        // Prefijo por defecto de las rutas del panel (el producto puede pasar otro a Routes::register()).
        'prefix' => env('OBSERVABILITY_PREFIX', 'platform/observability'),
        // Límite por defecto de filas en los tops de BD.
        'top_limit' => (int) env('OBSERVABILITY_TOP_LIMIT', 20),
        // Umbral de recurrencia para marcar un caso de error como "crítico".
        'critical_threshold' => (int) env('OBSERVABILITY_CRITICAL_THRESHOLD', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Devtools
    |--------------------------------------------------------------------------
    |
    | Remote DB browser and interactive Tinker session accessible from Olimpo.
    | All endpoints are protected by olimpo.auth + devtools.guard.
    |
    | tinker.enabled — set to true to allow remote PHP eval. AUDIT LOGGED.
    |                  Never enable on production without explicit intent.
    | tinker.session_ttl — seconds before an idle Tinker session expires (Redis TTL).
    | tinker.cache_store — explicit cache store (never 'octane' — worker-local).
    |
    */

    'devtools' => [
        'enabled' => env('DEVTOOLS_ENABLED', false),

        'tinker' => [
            'enabled'     => env('DEVTOOLS_TINKER_ENABLED', false),
            'session_ttl' => (int) env('DEVTOOLS_TINKER_SESSION_TTL', 1800), // 30 min
            // Never use 'octane' — it's in-memory and not shared between workers
            'cache_store' => env('DEVTOOLS_TINKER_CACHE_STORE', 'redis'),
        ],
    ],

];
