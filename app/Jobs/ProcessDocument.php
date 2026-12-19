<?php

namespace App\Jobs;

use App\Contracts\AiClient;
use App\Models\Document;
use App\Services\Chunker;
use App\Services\TextExtractor;
use App\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Reads an uploaded file, chunks it, embeds every chunk and stores the vectors.
 * Runs on a queue worker so the upload request returns instantly.
 */
class ProcessDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $documentId, public int $tenantId) {}

    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(TextExtractor $extractor, Chunker $chunker, AiClient $ai, TenantContext $tenant): void
    {
        // A worker serves many companies, so the tenant is set explicitly for this job.
        $tenant->run($this->tenantId, function () use ($extractor, $chunker, $ai) {
            $document = Document::findOrFail($this->documentId);
            $document->update(['status' => 'processing', 'error' => null]);

            $text = $extractor->extract($document->path, $document->mime);
            $pieces = $chunker->split($text);

            if ($pieces === []) {
                throw new RuntimeException('No readable text found (a scanned PDF needs OCR first).');
            }

            $embeddings = $ai->embedDocuments($pieces);
            $now = now();

            $rows = [];
            foreach ($pieces as $i => $piece) {
                $rows[] = [
                    'tenant_id' => $document->tenant_id,
                    'document_id' => $document->id,
                    'position' => $i,
                    'content' => $piece,
                    'embedding' => '['.implode(',', $embeddings[$i]).']',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            // all-or-nothing: a re-run replaces the old chunks instead of duplicating them
            DB::transaction(function () use ($document, $rows) {
                DB::table('chunks')->where('document_id', $document->id)->delete();

                foreach (array_chunk($rows, 100) as $batch) {
                    DB::table('chunks')->insert($batch);
                }

                $document->update(['status' => 'ready', 'chunk_count' => count($rows)]);
            });
        });
    }

    /** Called after the last retry: surface the failure to the owner. */
    public function failed(Throwable $e): void
    {
        Document::withoutGlobalScopes()
            ->whereKey($this->documentId)
            ->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)]);
    }
}
