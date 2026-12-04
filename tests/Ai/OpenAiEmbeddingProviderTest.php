<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Innertia\Ai\Embeddings\MiniMaxEmbeddingProvider;
use Innertia\Ai\Embeddings\OpenAiEmbeddingProvider;
use Innertia\Ai\Facades\Ai;
use Innertia\Ai\Models\AiProvider;
use Innertia\Ai\Models\RagCollection;

$vectors = fn (int $n, int $dim = 3) => ['data' => array_map(fn ($i) => ['embedding' => array_fill(0, $dim, $i / 10)], range(1, $n))];

it('asks for the collection dimension', function () use ($vectors) {
    Http::fake(['*/embeddings' => Http::response($vectors(1))]);

    $provider = new OpenAiEmbeddingProvider('k', 'gemini-embedding-2', 'https://generativelanguage.googleapis.com/v1beta/openai', 1536);
    $provider->embedQuery('hola');

    Http::assertSent(fn (Request $r) => $r->url() === 'https://generativelanguage.googleapis.com/v1beta/openai/embeddings'
        && $r['dimensions'] === 1536 && $r['model'] === 'gemini-embedding-2' && $r['input'] === ['hola']);
});

it('does not send dimensions to ada-002 (fixed size)', function () use ($vectors) {
    Http::fake(['*/embeddings' => Http::response($vectors(1))]);

    (new OpenAiEmbeddingProvider('k', 'text-embedding-ada-002', 'https://api.openai.com/v1'))->embedQuery('hola');

    Http::assertSent(fn (Request $r) => ! isset($r['dimensions']));
});

it('sends large inputs in batches and keeps the order', function () {
    Http::fake(['*/embeddings' => fn (Request $r) => Http::response(['data' => array_map(fn ($t) => ['embedding' => [(float) $t]], $r['input'])])]);

    $texts = array_map('strval', range(1, 250));
    $out = (new OpenAiEmbeddingProvider('k', 'm', 'https://x.test/v1', 1))->embedDocuments($texts);

    Http::assertSentCount(3);
    expect(array_column($out, 0))->toEqual(range(1, 250));
});

it('retries a rate limit', function () use ($vectors) {
    Http::fakeSequence('*/embeddings')->push(['error' => 'quota'], 429)->push($vectors(1));

    $vector = (new OpenAiEmbeddingProvider('k', 'm', 'https://x.test/v1'))->embedQuery('hola');

    expect($vector)->toHaveCount(3);
    Http::assertSentCount(2);
});

describe('embedder()', function () {
    beforeEach(function () {
        config()->set('innertia.ai.enabled', true);
        $this->migrationsDir = sys_get_temp_dir() . '/innertia-ai-embedder-' . uniqid();
        File::ensureDirectoryExists($this->migrationsDir);
        $this->artisan('innertia:ai:install', ['--path' => $this->migrationsDir])->assertSuccessful();
        $this->aiMigration = require glob($this->migrationsDir . '/*_create_ai_tables*.php')[0];
        $this->aiMigration->up();
    });

    afterEach(function () {
        $this->aiMigration->down();
        File::deleteDirectory($this->migrationsDir);
    });

    $collection = function (string $key, string $baseUrl) {
        $provider = AiProvider::create(['key' => $key, 'name' => $key, 'type' => 'openai-compatible', 'base_url' => $baseUrl, 'api_key' => 'k', 'active' => true]);
        RagCollection::create(['key' => 'probe', 'name' => 'Probe', 'embedding_provider_id' => $provider->id, 'embedding_model' => 'm', 'dimension' => 1536, 'active' => true]);
    };

    it('uses the OpenAI adapter for an OpenAI-compatible provider like Gemini', function () use ($collection) {
        $collection('gemini', 'https://generativelanguage.googleapis.com/v1beta/openai');

        expect(Ai::embedder('probe'))->toBeInstanceOf(OpenAiEmbeddingProvider::class);
    });

    it('keeps the MiniMax adapter for MiniMax', function () use ($collection) {
        $collection('minimax', 'https://api.minimax.io/v1');

        expect(Ai::embedder('probe'))->toBeInstanceOf(MiniMaxEmbeddingProvider::class);
    });
});
