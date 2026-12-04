<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Innertia\Ai\Models\AiProvider;
use Innertia\Ai\Models\DocChunk;
use Innertia\Ai\Models\RagCollection;

beforeEach(function () {
    config()->set('innertia.ai.enabled', true);
    $this->migrationsDir = sys_get_temp_dir() . '/innertia-ai-reembed-' . uniqid();
    File::ensureDirectoryExists($this->migrationsDir);
    $this->artisan('innertia:ai:install', ['--path' => $this->migrationsDir])->assertSuccessful();
    $this->aiMigration = require glob($this->migrationsDir . '/*_create_ai_tables*.php')[0];
    $this->aiMigration->up();

    $provider = AiProvider::create(['key' => 'gemini', 'name' => 'Gemini', 'type' => 'openai-compatible', 'base_url' => 'https://x.test/v1', 'api_key' => 'k', 'active' => true]);
    $this->collection = RagCollection::create(['key' => 'docs', 'name' => 'Docs', 'embedding_provider_id' => $provider->id, 'embedding_model' => 'gemini-embedding-2', 'dimension' => 2, 'active' => true]);
    foreach (['uno', 'dos', 'tres'] as $text) {
        DocChunk::create(['collection_id' => $this->collection->id, 'content' => $text, 'metadata' => ['source' => 'x'], 'token_count' => 3, 'embedding' => '[9,9]', 'created_at' => now()]);
    }
});

afterEach(function () {
    $this->aiMigration->down();
    File::deleteDirectory($this->migrationsDir);
});

$byLength = fn (Request $r) => Http::response(['data' => array_map(fn ($t) => ['embedding' => [mb_strlen($t), 0.5]], $r['input'])]);

it('replaces every vector with the current embedder and keeps text and metadata', function () use ($byLength) {
    Http::fake(['*/embeddings' => $byLength]);

    $this->artisan('innertia:ai:reembed', ['--batch' => 2])->assertSuccessful();

    Http::assertSentCount(2);
    $chunks = DocChunk::orderBy('content')->get();
    expect($chunks->pluck('embedding')->all())->toBe(['[3,0.5]', '[4,0.5]', '[3,0.5]'])
        ->and($chunks->pluck('metadata')->all())->each->toBe(['source' => 'x']);
});

it('waits out a per-minute quota and retries the same batch', function () use ($byLength) {
    Sleep::fake();
    $calls = 0;
    Http::fake(['*/embeddings' => function (Request $r) use (&$calls, $byLength) {
        return ++$calls <= 4 ? Http::response(['error' => 'quota'], 429) : $byLength($r);
    }]);

    $this->artisan('innertia:ai:reembed', ['--wait' => 30])
        ->expectsOutputToContain('esperando 30 s')
        ->assertSuccessful();

    expect(DocChunk::where('embedding', '[9,9]')->count())->toBe(0);
    Sleep::assertSlept(fn ($duration) => (int) $duration->totalSeconds === 30, 1);
});
