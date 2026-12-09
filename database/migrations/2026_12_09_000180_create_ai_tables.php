<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 17 — جدول‌های برنامه‌ریز AI: قالب‌های پرامپت، طرح‌ها، پیشنهادها و لاگ فراخوانی.
 * FK ستون `tasks.ai_recommendation_id` (که در Step 08 بدون FK ساخته شد) اینجا اضافه می‌شود.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prompt_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80);
            $table->string('module', 30)->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('title', 150)->nullable();
            $table->text('body');
            $table->jsonb('variables')->nullable();
            $table->jsonb('output_schema')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['key', 'version']);
            $table->index(['key', 'is_active']);
        });

        Schema::create('ai_plans', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('revision')->default(1);
            $table->jsonb('modules');
            // پروفایل رویداد + پاسخ‌های تکمیلی (بدون نام و مشخصات افراد)
            $table->jsonb('input_snapshot')->nullable();
            // {module: {summary, known_facts[], assumptions[], information_gaps[]}}
            $table->jsonb('module_summaries')->nullable();
            $table->jsonb('warnings')->nullable();
            $table->string('prompt_version', 80)->nullable();
            $table->string('provider', 30)->nullable();
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('tokens')->default(0);
            $table->decimal('cost', 12, 4)->nullable();
            $table->string('error', 300)->nullable();
            // اولین فراخوانی مدل؛ سهمیه‌ی ماهانه فقط با این مهر مصرف‌شده حساب می‌شود
            $table->timestamp('quota_consumed_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'status']);
            $table->index(['created_by', 'quota_consumed_at']);
        });

        Schema::create('ai_recommendations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('ai_plan_id')->constrained('ai_plans')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('module', 30);
            // شناسه‌ی محلی داخل همان ماژول (برای نگاشت وابستگی‌ها در Step 18)
            $table->string('local_id', 30);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('title', 255);
            $table->text('rationale');
            $table->text('goal_link')->nullable();
            $table->text('action_description');
            $table->string('target_group', 255)->nullable();
            $table->string('owner_role', 120)->nullable();
            $table->string('phase', 10)->nullable();
            // آفست نسبت به شروع رویداد (منفی = قبل)؛ تاریخ‌ها را کد حساب می‌کند نه مدل
            $table->smallInteger('start_offset_days')->nullable();
            $table->smallInteger('due_offset_days')->nullable();
            $table->date('suggested_start')->nullable();
            $table->date('suggested_due')->nullable();
            $table->jsonb('dependencies')->nullable();
            $table->text('resource_requirements')->nullable();
            // ریال (عدد صحیح، قانون ۷ MASTER) + مبنا و فرض محاسبه
            $table->unsignedBigInteger('estimated_cost')->nullable();
            $table->text('cost_basis')->nullable();
            $table->string('risk_level', 10)->default('medium');
            $table->jsonb('kpi')->nullable();
            // [{chunk_id, source_id, source_uuid, source_title, heading, page_start, page_end, year, note}]
            $table->jsonb('evidence_refs')->nullable();
            $table->jsonb('assumptions')->nullable();
            $table->string('evidence_status', 20)->default('needs_review');
            $table->boolean('needs_expert_review')->default(false);
            $table->string('expert_review_reason', 500)->nullable();
            $table->string('approval_status', 20)->default('pending');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->unique(['ai_plan_id', 'module', 'local_id']);
            $table->index(['event_id', 'approval_status']);
            $table->index(['ai_plan_id', 'module']);
        });

        Schema::create('ai_call_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_plan_id')->nullable()->constrained('ai_plans')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('module', 30)->nullable();
            $table->string('provider', 30)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('prompt_version', 80)->nullable();
            $table->string('prompt_hash', 40)->nullable();
            $table->unsignedSmallInteger('attempt')->default(1);
            // success | invalid_output | failed
            $table->string('status', 20);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost', 12, 4)->nullable();
            $table->unsignedInteger('latency_ms')->default(0);
            // منابع فرستاده‌شده به مدل: [{chunk_id, source_id}]
            $table->jsonb('evidence')->nullable();
            $table->unsignedSmallInteger('rejected_refs')->default(0);
            $table->unsignedSmallInteger('excluded_chunks')->default(0);
            $table->string('error', 300)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ai_plan_id', 'module']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreign('ai_recommendation_id')->references('id')->on('ai_recommendations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['ai_recommendation_id']);
        });

        Schema::dropIfExists('ai_call_logs');
        Schema::dropIfExists('ai_recommendations');
        Schema::dropIfExists('ai_plans');
        Schema::dropIfExists('prompt_templates');
    }
};
