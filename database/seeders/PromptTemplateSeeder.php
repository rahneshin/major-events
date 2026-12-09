<?php

namespace Database\Seeders;

use App\Models\PromptTemplate;
use App\Services\Ai\DefaultPrompts;
use Illuminate\Database\Seeder;

/**
 * قالب‌های پایه‌ی نسخه‌ی ۱ را در دیتابیس می‌گذارد (idempotent؛ نسخه‌ی موجود را دست نمی‌زند).
 * اجرا: php artisan db:seed --class=PromptTemplateSeeder
 */
class PromptTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach (DefaultPrompts::all() as $key => $template) {
            PromptTemplate::query()->firstOrCreate(
                ['key' => $key, 'version' => $template['version']],
                [
                    'module' => $template['module'],
                    'title' => $template['title'],
                    'body' => $template['body'],
                    'variables' => [],
                    'output_schema' => null,
                    'is_active' => true,
                ],
            );
        }
    }
}
