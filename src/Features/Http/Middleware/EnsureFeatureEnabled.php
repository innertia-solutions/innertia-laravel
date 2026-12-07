<?php
// src/Features/Http/Middleware/EnsureFeatureEnabled.php

namespace Innertia\Features\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Innertia\Features\Features;

/** `feature:<name>` — 404 while the flag is off: the feature "does not exist". */
class EnsureFeatureEnabled
{
    public function handle(Request $request, Closure $next, string $feature)
    {
        abort_unless(Features::enabled($feature), 404);

        return $next($request);
    }
}
