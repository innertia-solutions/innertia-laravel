<?php

namespace Innertia\Ai\Console;

use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Innertia\Ai\AiFeature;
use Innertia\Ai\Facades\Ai;
use Innertia\Ai\Models\DocChunk;
use Innertia\Ai\Models\RagCollection;

/**
 * Vuelve a calcular el embedding de cada fragmento con el embedder actual de su colección. Se corre
 * al cambiar de proveedor o de modelo de embeddings: los vectores de modelos distintos no se pueden
 * comparar, así que la búsqueda queda ciega hasta re-embeber. El texto y la metadata no se tocan.
 * Ante la cuota por minuto de una capa gratuita (429) espera y reintenta el mismo lote.
 */
class AiReembedCommand extends Command
{
    protected $signature = 'innertia:ai:reembed
        {--collection= : Solo esta colección (key)}
        {--batch=50 : Fragmentos por llamada}
        {--wait=65 : Segundos de espera ante un 429 (cuota por minuto)}';

    protected $description = 'Re-embed every RAG chunk with its collection\'s current embeddings provider.';

    public function handle(): int
    {
        if (! AiFeature::isActive()) {
            $this->error('Refusing to run: config(innertia.ai.enabled) is not true.');

            return self::FAILURE;
        }

        $batch = max(1, (int) $this->option('batch'));
        $isPg = DB::connection()->getDriverName() === 'pgsql';
        $collections = RagCollection::query()
            ->when($this->option('collection'), fn ($q, $key) => $q->where('key', $key))
            ->get();

        foreach ($collections as $collection) {
            $embedder = Ai::embedder($collection->key);
            $total = DocChunk::where('collection_id', $collection->id)->count();
            $done = 0;
            $this->info("{$collection->key}: {$total} fragmentos ({$collection->embedding_model})");

            DocChunk::where('collection_id', $collection->id)->select(['id', 'content'])->orderBy('id')
                ->chunkById($batch, function ($chunks) use ($embedder, $isPg, &$done, $total) {
                    $vectors = $this->withQuota(fn () => $embedder->embedDocuments($chunks->pluck('content')->all()));
                    DB::transaction(function () use ($chunks, $vectors, $isPg) {
                        foreach ($chunks->values() as $i => $chunk) {
                            $literal = '[' . implode(',', array_map(fn ($v) => (float) $v, $vectors[$i] ?? [])) . ']';
                            $isPg
                                ? DB::update('UPDATE ai_doc_chunks SET embedding = ?::vector WHERE id = ?', [$literal, $chunk->id])
                                : DocChunk::whereKey($chunk->id)->update(['embedding' => $literal]);
                        }
                    });
                    $done += $chunks->count();
                    $this->line("  {$done}/{$total}");
                });
        }

        return self::SUCCESS;
    }

    /** Runs the call, waiting out per-minute quota errors (429) of free tiers. */
    private function withQuota(callable $call): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $call();
            } catch (RequestException $e) {
                if ($e->response->status() !== 429 || $attempt >= 6) {
                    throw $e;
                }
                $wait = max(1, (int) $this->option('wait'));
                $this->warn("  Cuota agotada, esperando {$wait} s…");
                Sleep::for($wait)->seconds();
            }
        }
    }
}
