<?php
// tests/Features/HttpTest.php

use Illuminate\Support\Facades\Route;
use Innertia\Features\Features;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    featuresDeclare();
    featuresSettingsTable();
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
