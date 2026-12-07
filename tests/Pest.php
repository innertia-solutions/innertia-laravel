<?php

use Orchestra\Testbench\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class and all PHPUnit lifecycle hooks (setUp, tearDown, etc.) are called
| automatically by PHPUnit.
|
*/

class BaseTestCase extends TestCase
{
    /**
     * Innertia providers to register instead of the auto-discovered one (null = default).
     * Lets a test reproduce real product setups, e.g. auto-discovered InnertiaServiceProvider
     * + InnertiaOpenProvider in bootstrap/providers.php. Call refreshApplication() after setting it.
     *
     * @var array<int, class-string>|null
     */
    public static ?array $innertiaProviders = null;

    protected function getPackageProviders($app)
    {
        return [
            \Laravel\Socialite\SocialiteServiceProvider::class,
            // En apps reales laravel/mcp se auto-descubre; en Testbench hay que
            // registrarlo a mano para que el Request de MCP reciba sus argumentos.
            \Laravel\Mcp\Server\McpServiceProvider::class,
            ...(static::$innertiaProviders ?? [\Innertia\InnertiaServiceProvider::class]),
        ];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('broadcasting.default', 'log');
        // Generate a 32-byte key for AES-256-CBC
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        $app['config']->set('app.cipher', 'AES-256-CBC');
        // The Payments engine is opt-in (default OFF). Enable it here — before the
        // package providers boot — so PaymentsServiceProvider::boot() loads the
        // charges/payments migrations and the Payments test suite finds its tables.
        $app['config']->set('innertia.payments.enabled', true);
        $app['config']->set('innertia.ai.enabled', true);
    }
}

uses(BaseTestCase::class)->in(__DIR__);

/*
|--------------------------------------------------------------------------
| Helpers compartidos
|--------------------------------------------------------------------------
*/

if (! function_exists('seedServiceAccount')) {
    /** Siembra una service account de test con una RSA key real (para que JWT::encode RS256 funcione). */
    function seedServiceAccount(): void
    {
        $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($res, $priv);
        $json = json_encode([
            'client_email' => 'sa@proj.iam.gserviceaccount.com',
            'private_key'  => $priv,
            'token_uri'    => 'https://oauth2.googleapis.com/token',
        ]);
        \Innertia\Facades\Settings::set('workspace.google.service_account_json', $json, 'string', encrypted: true);
        \Innertia\Facades\Settings::set('workspace.google.admin_email', 'admin@dominio.cl');
    }
}

if (! function_exists('bootOrgOpenMode')) {
    /** Modo open + organizations ON + schema post-install + tenant 'rancagua' activo. */
    function bootOrgOpenMode(\Illuminate\Foundation\Application $app): void
    {
        config()->set('innertia.mode', 'open');
        config()->set('innertia.organizations.enabled', true);
        config()->set('innertia.contexts', ['backoffice' => 'Administración']);
        config()->set('innertia.saas.tenant_model', \Innertia\Saas\Models\Tenant::class);
        config()->set('auth.providers.users.model', \Innertia\Tests\Organizations\Support\OrgTestUser::class);
        config()->set('database.default', 'testbench');
        config()->set('database.connections.testbench', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app->singleton(\Innertia\Platform\Organizations\OrganizationContext::class);
        $app->forgetInstance(\Innertia\InnertiaManager::class);
        \Innertia\Facades\Innertia::clearResolvedInstance(\Innertia\InnertiaManager::class);
        \Innertia\Tests\Organizations\Support\OrgSchema::create();
        \Innertia\Saas\Models\Tenant::create(['key' => 'rancagua', 'name' => 'Rancagua', 'status' => 'active']);
        \Innertia\Facades\Innertia::activate('rancagua');
    }
}

require_once __DIR__ . '/Passkeys/Support/passkeys-helpers.php';
require_once __DIR__ . '/Features/Support/features-helpers.php';
require_once __DIR__ . '/Saas/Clients/Support/clients-helpers.php';
require_once __DIR__ . '/Notifications/Support/notice-helpers.php';
require_once __DIR__ . '/PublicApi/Support/public-api-helpers.php';
require_once __DIR__ . '/Billing/Support/billing-helpers.php';
