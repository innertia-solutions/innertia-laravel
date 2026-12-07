<?php
// src/Features/Routes.php

namespace Innertia\Features;

use Illuminate\Support\Facades\Route;
use Innertia\Features\Http\Controllers\FeatureFlagsController;

final class Routes
{
    /**
     * Platform console API. The product MUST mount it inside its platform-owner group
     * (e.g. \Innertia\Features\Routes::platformSettings('')); mounted outside, anyone
     * could toggle features.
     */
    public static function platformSettings(string $prefix = ''): void
    {
        $base = ltrim($prefix . '/features', '/');

        Route::get($base, [FeatureFlagsController::class, 'index']);
        Route::put($base . '/{name}', [FeatureFlagsController::class, 'update'])->where('name', '[a-z0-9_]+');
    }
}
