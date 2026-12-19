<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('public_token')->unique();         // what the widget stores in localStorage
            $table->string('status')->default('ai');        // ai | escalated
            $table->string('visitor_email')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role');                         // customer | assistant | agent
            $table->text('content');
            $table->json('sources')->nullable();            // [{document_id, title}] shown as citations
            $table->decimal('confidence', 5, 4)->nullable(); // best similarity score used for the answer
            $table->unsignedInteger('tokens')->default(0);  // LLM tokens spent (cost tracking)
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('subject');
            $table->string('status')->default('open');      // open | pending | resolved
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();           // why the AI escalated
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
