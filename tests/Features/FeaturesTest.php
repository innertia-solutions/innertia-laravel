<?php
// tests/Features/FeaturesTest.php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Innertia\Features\Features;
use Innertia\Settings\AppSettingsService;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    featuresDeclare();
    featuresSettingsTable();
});
afterEach(fn () => featuresTearDown());

it('an undeclared flag is off', function () {
    expect(Features::enabled('nope'))->toBeFalse();
});

it('falls back to the declared default', function () {
    expect(Features::enabled('reports'))->toBeFalse()
        ->and(Features::enabled('beta'))->toBeTrue();
});

it('a stored global value wins over the default', function () {
    Features::set('reports', true);
    Features::set('beta', false);

    expect(Features::enabled('reports'))->toBeTrue()
        ->and(Features::enabled('beta'))->toBeFalse();
});

it('without a settings table the defaults apply', function () {
    Schema::dropIfExists('settings');
    Features::flushCache();

    expect(Features::enabled('reports'))->toBeFalse()
        ->and(Features::enabled('beta'))->toBeTrue();
});

it('caches the resolved value, including a missing one, until set() writes', function () {
    expect(Features::enabled('reports'))->toBeFalse();

    DB::table('settings')->insert(['key' => 'features.reports', 'value_type' => 'boolean', 'value' => '1']);
    expect(Features::enabled('reports'))->toBeFalse();

    Features::set('reports', true);
    expect(Features::enabled('reports'))->toBeTrue();
});

it('a write through Settings also invalidates the cache', function () {
    expect(Features::enabled('reports'))->toBeFalse();

    (new AppSettingsService())->set('features.reports', true, 'boolean');

    expect(Features::enabled('reports'))->toBeTrue();
});

it('set() rejects undeclared flags and tenant values on platform-scoped flags', function () {
    expect(fn () => Features::set('nope', true))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Features::set('reports', true, '7'))->toThrow(InvalidArgumentException::class);
});

it('all() returns every declared flag resolved', function () {
    Features::set('reports', true);

    expect(Features::all())->toBe(['reports' => true, 'beta' => true, 'per_tenant' => false]);
});

it('definitions() lists declaration plus the global value', function () {
    Features::set('reports', true);

    expect(Features::definitions())->toBe([
        ['name' => 'reports', 'label' => 'Reportes', 'description' => 'Informes PDF', 'default' => false, 'scope' => 'platform', 'enabled' => true],
        ['name' => 'beta', 'label' => 'Beta', 'description' => '', 'default' => true, 'scope' => 'platform', 'enabled' => true],
        ['name' => 'per_tenant', 'label' => 'Por tenant', 'description' => '', 'default' => false, 'scope' => 'tenant', 'enabled' => false],
    ]);
});

it('with no declared flags it never touches the database', function () {
    config()->set('innertia.features', []);
    Schema::dropIfExists('settings');

    DB::enableQueryLog();
    expect(Features::all())->toBe([]);
    expect(DB::getQueryLog())->toBe([]);
});

it('a tenant value overrides the global one only for tenant-scoped flags', function () {
    config()->set('innertia.mode', 'saas');
    app()->forgetInstance(\Innertia\InnertiaManager::class);
    \Illuminate\Support\Facades\Facade::clearResolvedInstance(\Innertia\InnertiaManager::class);
    \Illuminate\Database\Eloquent\Model::clearBootedModels();
    featuresSettingsTable(withTenant: true);

    Features::set('per_tenant', true, '7');
    Features::set('reports', true);

    expect(Features::enabled('per_tenant', '7'))->toBeTrue()
        ->and(Features::enabled('per_tenant', '8'))->toBeFalse()
        ->and(Features::enabled('reports', '7'))->toBeTrue()
        ->and(DB::table('settings')->where('key', 'features.reports')->value('tenant_id'))->toBeNull();

    \Illuminate\Database\Eloquent\Model::clearBootedModels();
    config()->set('innertia.mode', 'app');
    app()->forgetInstance(\Innertia\InnertiaManager::class);
    \Illuminate\Support\Facades\Facade::clearResolvedInstance(\Innertia\InnertiaManager::class);
});
