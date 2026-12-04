<?php

namespace Innertia\Ai\Embeddings;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * OpenAI `/embeddings` (also every OpenAI-compatible provider: Gemini, Together, Ollama…).
 * Asks for `dimensions` = the collection dimension so a model with larger vectors (Gemini: 3072)
 * fits the pgvector column; sends texts in batches and retries rate limits / transient errors.
 */
class OpenAiEmbeddingProvider implements EmbeddingProvider
{
    /** Texts per request (Gemini rejects more than 100 per call). */
    public const BATCH = 100;

    public function __construct(
        private string $apiKey,
        private string $model,
        private string $baseUrl,
        private int $dim = 1536,
    ) {}

    public function embedDocuments(array $texts): array
    {
        $vectors = [];
        foreach (array_chunk(array_values($texts), self::BATCH) as $chunk) {
            array_push($vectors, ...$this->call($chunk));
        }

        return $vectors;
    }

    public function embedQuery(string $text): array
    {
        return $this->call([$text])[0] ?? [];
    }

    public function dimension(): int
    {
        return $this->dim;
    }

    /** @return array<int, array<int, float>> */
    private function call(array $texts): array
    {
        $payload = ['model' => $this->model, 'input' => $texts];
        // text-embedding-ada-002 has a fixed size and rejects the parameter.
        if (! str_starts_with($this->model, 'text-embedding-ada')) {
            $payload['dimensions'] = $this->dim;
        }

        $res = Http::withToken($this->apiKey)
            ->acceptJson()
            ->timeout(120)
            ->retry(3, fn (int $attempt) => 1000 * 2 ** $attempt, fn ($e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && in_array($e->response->status(), [429, 500, 502, 503], true)))
            ->post(rtrim($this->baseUrl ?: 'https://api.openai.com/v1', '/') . '/embeddings', $payload)
            ->throw()
            ->json();

        return array_map(fn ($d) => $d['embedding'], $res['data'] ?? []);
    }
}
