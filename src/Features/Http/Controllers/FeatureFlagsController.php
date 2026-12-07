<?php
// src/Features/Http/Controllers/FeatureFlagsController.php

namespace Innertia\Features\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Innertia\Features\Features;

class FeatureFlagsController
{
    /** GET {prefix}/features */
    public function index(): JsonResponse
    {
        return response()->json(['data' => Features::definitions()]);
    }

    /** PUT {prefix}/features/{name} — body { enabled: bool } (global value). */
    public function update(Request $request, string $name): JsonResponse
    {
        abort_unless(array_key_exists($name, Features::declared()), 404);

        $data = $request->validate(['enabled' => 'required|boolean']);
        Features::set($name, (bool) $data['enabled']);

        return response()->json(['data' => Features::definitions()]);
    }
}
