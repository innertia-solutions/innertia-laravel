<?php
// tests/Features/HttpTest.php

use Illuminate\Support\Facades\Route;
use Innertia\Features\Features;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    featuresDeclare();
    featuresSettingsTable();
    Route::prefix('platform')->group(fn () => \Innertia\Features\Routes::platformSettings(''));
    Route::middleware('feature:reports')->get('gated', fn () => response()->json(['ok' => true]));
});
afterEach(fn () => featuresTearDown());

it('feature middleware answers 404 while the flag is off', function () {
    $this->getJson('gated')->assertNotFound();
});

it('feature middleware lets the request through when the flag is on', function () {
    Features::set('reports', true);

    $this->getJson('gated')->assertOk()->assertJsonPath('ok', true);
});

it('GET platform/features lists the declared flags with their global value', function () {
    $this->getJson('platform/features')->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.name', 'reports')
        ->assertJsonPath('data.0.label', 'Reportes')
        ->assertJsonPath('data.0.enabled', false)
        ->assertJsonPath('data.1.enabled', true);
});

it('PUT platform/features/{name} validates and persists', function () {
    $this->putJson('platform/features/reports', [])->assertStatus(422);
    $this->putJson('platform/features/reports', ['enabled' => 'x'])->assertStatus(422);
    $this->putJson('platform/features/nope', ['enabled' => true])->assertNotFound();

    $this->putJson('platform/features/reports', ['enabled' => true])
        ->assertOk()->assertJsonPath('data.0.enabled', true);

    expect(Features::enabled('reports'))->toBeTrue();
});

it('/status exposes only the declared flags as booleans', function () {
    Route::get('status', [\Innertia\App\Http\Controllers\StatusController::class, 'status']);
    Features::set('reports', true);

    $this->getJson('status')->assertOk()
        ->assertJsonPath('features.flags', ['reports' => true, 'beta' => true, 'per_tenant' => false]);
});
