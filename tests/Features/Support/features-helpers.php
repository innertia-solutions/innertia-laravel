<?php
// tests/Features/Support/features-helpers.php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Innertia\Features\Features;

if (! function_exists('featuresSettingsTable')) {
    /** Clean `settings` table (with tenant_id if requested) and empty caches. */
    function featuresSettingsTable(bool $withTenant = false): void
    {
        Schema::dropIfExists('settings');
        Schema::create('settings', function ($t) use ($withTenant) {
            $t->id();
            if ($withTenant) {
                $t->string('tenant_id')->nullable();
                $t->string('key');
            } else {
                $t->string('key')->unique();
            }
            $t->string('value_type')->default('string');
            $t->text('value')->nullable();
            $t->boolean('is_encrypted')->default(false);
            $t->timestamps();
        });
        Cache::flush();
        Features::flushCache();
    }
}

if (! function_exists('featuresDeclare')) {
    function featuresDeclare(): void
    {
        config()->set('innertia.features', [
            'reports'    => ['label' => 'Reportes', 'description' => 'Informes PDF', 'default' => false],
            'beta'       => ['label' => 'Beta', 'default' => true],
            'per_tenant' => ['label' => 'Por tenant', 'default' => false, 'scope' => 'tenant'],
        ]);
    }
}

if (! function_exists('featuresTearDown')) {
    function featuresTearDown(): void
    {
        Schema::dropIfExists('settings');
        Cache::flush();
        Features::flushCache();
    }
}
