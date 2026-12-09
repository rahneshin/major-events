<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\PromptTemplate;

/** نسخه‌ی فعالِ هر قالب؛ اگر دیتابیس نداشت، قالب پایه‌ی داخل کد. */
final class PromptTemplateRepository
{
    /** @return array{key: string, version: int, body: string, source: string}|null */
    public function resolve(string $key): ?array
    {
        $row = PromptTemplate::query()
            ->where('key', $key)
            ->active()
            ->orderByDesc('version')
            ->first();

        if ($row !== null) {
            return ['key' => $key, 'version' => (int) $row->version, 'body' => (string) $row->body, 'source' => 'db'];
        }

        $default = DefaultPrompts::all()[$key] ?? null;

        if ($default === null) {
            return null;
        }

        return ['key' => $key, 'version' => $default['version'], 'body' => $default['body'], 'source' => 'builtin'];
    }
}
