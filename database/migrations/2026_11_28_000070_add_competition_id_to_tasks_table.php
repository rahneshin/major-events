<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Step 12F — وظیفه می‌تواند به یک ورزش (مسابقه) وصل باشد (نیازمندی‌های اجرایی ورزش؛ مصرف‌کننده‌ی Step 18).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('competition_id')->nullable()->after('committee_id')->constrained('competitions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('competition_id');
        });
    }
};
