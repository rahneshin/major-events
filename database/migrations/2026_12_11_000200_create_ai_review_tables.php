<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 18A — بازبینی پیشنهادهای AI و ردیابی تبدیل به اشیای اجرایی.
 *
 * - ستون‌های بازبینی روی `ai_recommendations` (متن اصلی مدل هرگز تغییر نمی‌کند؛ ویرایش مدیر در `edited_payload` است).
 * - `ai_recommendation_conversions`: یکتا روی (پیشنهاد، نوع هدف) ← idempotency تبدیل.
 * - `ai_recommendation_feedback`: بازخورد کاربر (مفید / نادرست / نامرتبط)، یک رأی برای هر کاربر و پیشنهاد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_recommendations', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->jsonb('edited_payload')->nullable()->after('reviewed_at');
            // تیک «تأیید متخصص» برای پیشنهادهای needs_expert_review
            $table->timestamp('expert_confirmed_at')->nullable()->after('edited_payload');
        });

        Schema::create('ai_recommendation_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_recommendation_id')->constrained('ai_recommendations')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            // کلید تبدیل‌گر در رجیستری (task, risk, budget_line, …)
            $table->string('target_type', 40);
            $table->unsignedBigInteger('target_id');
            $table->foreignId('converted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('converted_at');
            $table->timestamps();

            $table->unique(['ai_recommendation_id', 'target_type'], 'ai_conv_rec_target_unique');
            $table->index(['target_type', 'target_id']);
            $table->index('event_id');
        });

        Schema::create('ai_recommendation_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_recommendation_id')->constrained('ai_recommendations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('rating', 20);
            $table->string('comment', 500)->nullable();
            $table->timestamps();

            $table->unique(['ai_recommendation_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_recommendation_feedback');
        Schema::dropIfExists('ai_recommendation_conversions');

        Schema::table('ai_recommendations', function (Blueprint $table) {
            $table->dropForeign(['reviewed_by']);
            $table->dropColumn(['reviewed_by', 'reviewed_at', 'edited_payload', 'expert_confirmed_at']);
        });
    }
};
