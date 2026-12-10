<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 17B — ثبت‌نام بسته:
 *  - users.can_host_events: اجازه‌ی ساخت رویداد/سازمان (پیش‌فرض true تا کاربران فعلی تغییری نکنند)
 *  - users.added_by: ادمینی که کاربر را اضافه کرده
 *  - impersonation_logs: ثبت هر «مشاهده به‌جای کاربر» (چه کسی، چه کسی را، کی، از کجا)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('can_host_events')->default(true)->after('is_super_admin');
            $table->foreignId('added_by')->nullable()->after('can_host_events')->constrained('users')->nullOnDelete();
        });

        Schema::create('impersonation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('users')->cascadeOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            // manual | expired
            $table->string('ended_reason', 20)->nullable();
            $table->timestamps();

            $table->index(['target_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impersonation_logs');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('added_by');
            $table->dropColumn('can_host_events');
        });
    }
};
