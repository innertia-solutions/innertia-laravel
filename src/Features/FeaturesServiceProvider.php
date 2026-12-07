<?php
// src/Features/FeaturesServiceProvider.php

namespace Innertia\Features;

use Illuminate\Support\ServiceProvider;
use Innertia\Features\Http\Middleware\EnsureFeatureEnabled;
use Innertia\Settings\Models\Setting;

class FeaturesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app['router']->aliasMiddleware('feature', EnsureFeatureEnabled::class);

        // Any write under `features.` (Features::set, Settings::set, tinker…) drops the cached value.
        $invalidate = function (Setting $setting): void {
            $key = (string) $setting->key;
            if (! str_starts_with($key, Features::KEY_PREFIX)) {
                return;
            }

            $tenantId = $setting->getAttribute('tenant_id');
            Features::forget(substr($key, strlen(Features::KEY_PREFIX)), $tenantId === null ? null : (string) $tenantId);
        };

        Setting::saved($invalidate);
        Setting::deleted($invalidate);
    }
}
