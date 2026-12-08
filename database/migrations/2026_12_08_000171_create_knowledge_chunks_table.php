<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_source_id')->constrained()->cascadeOnDelete();
            $table->foreignId('knowledge_source_version_id')->constrained('knowledge_source_versions')->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');

            // ارجاع به صفحه/اسلاید (شماره‌ی صفحه‌ی همان نسخه؛ بدون FK چون صفحه‌ها در پردازش مجدد بازسازی می‌شوند)
            $table->unsignedInteger('page_start');
            $table->unsignedInteger('page_end');

            $table->string('heading_path', 1000)->nullable();
            $table->text('text');
            $table->unsignedInteger('token_estimate')->default(0);
            $table->char('content_hash', 64);
            $table->string('language', 8)->nullable();
            $table->jsonb('topic_tags')->nullable();

            $table->string('embedding_model', 120)->nullable();
            $table->timestamp('embedded_at')->nullable();
            $table->timestamps();

            $table->unique(['knowledge_source_version_id', 'chunk_index']);
            $table->index('knowledge_source_id');
            $table->index('content_hash');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $dimensions = (int) config('retrieval.embedding.dimensions', 1024);

        DB::statement("ALTER TABLE knowledge_chunks ADD COLUMN embedding vector({$dimensions})");
        DB::statement(
            'ALTER TABLE knowledge_chunks ADD COLUMN tsv tsvector GENERATED ALWAYS AS '
            . "(to_tsvector('simple', coalesce(heading_path, '') || ' ' || text)) STORED"
        );
        DB::statement('CREATE INDEX knowledge_chunks_tsv_gin ON knowledge_chunks USING gin (tsv)');
        DB::statement('CREATE INDEX knowledge_chunks_embedding_hnsw ON knowledge_chunks USING hnsw (embedding vector_cosine_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_chunks');
    }
};
