<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('path');                         // storage path of the uploaded file
            $table->string('mime')->nullable();
            $table->string('status')->default('pending');   // pending|processing|ready|failed
            $table->text('error')->nullable();
            $table->unsignedInteger('chunk_count')->default(0);
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('content');
            $table->timestamps();

            $table->index('tenant_id');
        });

        $dimensions = (int) config('support_ai.gemini.embed_dimensions', 768);

        if (DB::getDriverName() === 'pgsql') {
            // Real database: pgvector column + HNSW index for fast cosine search.
            DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
            DB::statement("ALTER TABLE chunks ADD COLUMN embedding vector({$dimensions})");
            DB::statement('CREATE INDEX chunks_embedding_idx ON chunks USING hnsw (embedding vector_cosine_ops)');
        } else {
            // Tests run on sqlite, which has no vector type: store the embedding as JSON text.
            Schema::table('chunks', function (Blueprint $table) {
                $table->longText('embedding')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chunks');
        Schema::dropIfExists('documents');
    }
};
