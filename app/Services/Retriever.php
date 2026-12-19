<?php

namespace App\Services;

use App\Contracts\AiClient;
use App\Models\Chunk;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Finds the document chunks most similar to a question, for the CURRENT tenant only.
 * Returns [['chunk' => Chunk, 'score' => 0..1], ...] best first (score = cosine similarity).
 */
class Retriever
{
    public function __construct(
        private readonly AiClient $ai,
        private readonly TenantContext $tenant,
    ) {}

    public function search(string $question, ?int $limit = null): array
    {
        $limit ??= (int) config('support_ai.top_k');

        if ($this->tenant->id() === null) {
            // Never run a vector search without a tenant: it would search every company's data.
            throw new LogicException('Retriever requires a tenant in context.');
        }

        $embedding = $this->ai->embedQuery($question);

        return DB::getDriverName() === 'pgsql'
            ? $this->searchPostgres($embedding, $limit)
            : $this->searchInPhp($embedding, $limit);
    }

    /** Production path: pgvector does the similarity search inside the database. */
    private function searchPostgres(array $embedding, int $limit): array
    {
        $vector = '['.implode(',', $embedding).']';

        // The tenant global scope adds "chunks.tenant_id = ?" to this query automatically.
        $rows = Chunk::query()
            ->select('chunks.id', 'chunks.document_id', 'chunks.position', 'chunks.content')
            ->selectRaw('1 - (chunks.embedding <=> ?::vector) as score', [$vector])
            ->whereNotNull('chunks.embedding')
            ->orderByRaw('chunks.embedding <=> ?::vector', [$vector])
            ->limit($limit)
            ->get();

        return $rows->map(fn (Chunk $chunk) => [
            'chunk' => $chunk,
            'score' => (float) $chunk->score,
        ])->all();
    }

    /** Fallback used by the sqlite test database (no vector type there). */
    private function searchInPhp(array $embedding, int $limit): array
    {
        $scored = [];

        foreach (Chunk::query()->whereNotNull('embedding')->get() as $chunk) {
            $scored[] = ['chunk' => $chunk, 'score' => $this->cosine($embedding, $chunk->embedding)];
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, $limit);
    }

    private function cosine(array $a, array $b): float
    {
        $dot = $normA = $normB = 0.0;

        foreach ($a as $i => $value) {
            $other = $b[$i] ?? 0.0;
            $dot += $value * $other;
            $normA += $value * $value;
            $normB += $other * $other;
        }

        return ($normA > 0 && $normB > 0) ? $dot / (sqrt($normA) * sqrt($normB)) : 0.0;
    }
}
