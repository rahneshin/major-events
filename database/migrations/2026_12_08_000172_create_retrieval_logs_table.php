<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retrieval_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('query', 600);
            $table->jsonb('filters')->nullable();
            // [{chunk_id, source_id, score, vector_rank, text_rank}, ...]
            $table->jsonb('results')->nullable();
            $table->unsignedSmallInteger('result_count')->default(0);
            $table->string('mode', 20)->default('hybrid');
            $table->unsignedInteger('latency_ms')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retrieval_logs');
    }
};
