<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ۱۳ فصل/موضوع برای برچسب‌گذاری موضوعی (داده از config/knowledge.php همگام می‌شود)
        Schema::create('knowledge_topics', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->unsignedTinyInteger('chapter')->nullable();
            $table->string('title_en');
            $table->string('title_fa');
            $table->json('tags')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('knowledge_sources', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();

            // global = کتابخانه‌ی مشترک (Knowledge Admin)؛ organization = کتابخانه‌ی خصوصی سازمان
            $table->string('scope', 20)->default('global');
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();

            // فراداده‌ی منبع (مقدار نامشخص = null؛ حدس زده نمی‌شود)
            $table->string('title');
            $table->string('author')->nullable();
            $table->string('publisher')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('edition', 60)->nullable();
            $table->string('source_type', 20)->default('other');
            $table->string('language', 8)->nullable();
            $table->json('domain_tags')->nullable();
            $table->string('jurisdiction', 16)->nullable();
            $table->string('authority_level', 1)->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('license_status', 20)->nullable();

            // بازبینی انسانی
            $table->string('review_status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->json('acceptance_checklist')->nullable();

            // فایل فعلی (آینه‌ی نسخه‌ی جاری)
            $table->unsignedInteger('current_version')->default(1);
            $table->string('file_path')->nullable();
            $table->string('file_hash', 64)->nullable();

            // وضعیت پردازش
            $table->string('processing_status', 20)->default('pending');
            $table->string('processing_error', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->unsignedInteger('page_count')->default(0);
            $table->unsignedInteger('flagged_page_count')->default(0);
            $table->unsignedBigInteger('char_count')->default(0);

            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['scope', 'organization_id', 'review_status']);
            $table->index('file_hash');
            $table->index('processing_status');
        });

        Schema::create('knowledge_source_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_source_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('disk', 40)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('extension', 10);
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->string('file_hash', 64);
            $table->string('processing_status', 20)->default('pending');
            $table->string('processing_error', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->json('extracted_meta')->nullable();
            $table->unsignedInteger('page_count')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['knowledge_source_id', 'version']);
            $table->index('file_hash');
        });

        Schema::create('knowledge_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_source_id')->constrained()->cascadeOnDelete();
            $table->foreignId('knowledge_source_version_id')->constrained('knowledge_source_versions')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('kind', 16)->default('page');
            $table->string('chapter', 500)->nullable();
            $table->string('title', 500)->nullable();
            $table->longText('text');
            $table->text('notes')->nullable();
            $table->unsignedInteger('char_count')->default(0);

            // پرچم‌های کنترل کیفیت: {"outdated": {...}, "irrelevant": {...}}
            $table->json('flags')->nullable();
            $table->boolean('has_flags')->default(false);
            $table->json('suggested_topics')->nullable();

            // پیشنهادهای AI (خلاصه/موضوع/ارتباط)؛ تا تأیید یا ویرایش انسان اعمال نمی‌شوند
            // ساختار: {"summary": "...", "topics": ["budgeting"], "status": "pending|accepted|edited|rejected"}
            $table->json('ai_suggestions')->nullable();

            // ویرایش دستی متن/عنوان توسط انسان (متن اصلی استخراج‌شده نگه داشته می‌شود)
            $table->boolean('is_edited')->default(false);
            $table->longText('original_text')->nullable();

            // تصمیم انسان: حذف از ایندکس / بررسی‌شده
            $table->boolean('is_excluded')->default(false);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['knowledge_source_version_id', 'number']);
            $table->index(['knowledge_source_id', 'has_flags', 'is_excluded']);
        });

        Schema::create('knowledge_source_topic', function (Blueprint $table) {
            $table->foreignId('knowledge_source_id')->constrained()->cascadeOnDelete();
            $table->foreignId('knowledge_topic_id')->constrained()->cascadeOnDelete();
            $table->primary(['knowledge_source_id', 'knowledge_topic_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_source_topic');
        Schema::dropIfExists('knowledge_pages');
        Schema::dropIfExists('knowledge_source_versions');
        Schema::dropIfExists('knowledge_sources');
        Schema::dropIfExists('knowledge_topics');
    }
};
