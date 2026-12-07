<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Step 16 — فعال‌سازی pgvector. روی دیتابیس‌های غیر از PostgreSQL (مثلاً SQLite قدیمی) بی‌اثر است.
 * کاربر دیتابیس باید اجازه‌ی CREATE EXTENSION داشته باشد (روی Railway کاربر `postgres` دارد).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
    }

    public function down(): void
    {
        // افزونه عمداً حذف نمی‌شود؛ ممکن است جدول‌های دیگر به آن وابسته باشند.
    }
};
