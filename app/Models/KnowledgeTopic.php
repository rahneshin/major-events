<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class KnowledgeTopic extends Model
{
    protected $fillable = ['key', 'chapter', 'title_en', 'title_fa', 'tags', 'sort_order'];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
        ];
    }

    public function sources(): BelongsToMany
    {
        return $this->belongsToMany(KnowledgeSource::class, 'knowledge_source_topic');
    }

    /** همگام‌سازی ۱۳ فصل از config/knowledge.php (idempotent) */
    public static function syncFromConfig(): void
    {
        foreach ((array) config('knowledge.topics', []) as $index => $topic) {
            static::query()->updateOrCreate(
                ['key' => $topic['key']],
                [
                    'chapter' => $topic['chapter'] ?? null,
                    'title_en' => $topic['title_en'],
                    'title_fa' => $topic['title_fa'],
                    'tags' => $topic['tags'] ?? [],
                    'sort_order' => $index,
                ],
            );
        }
    }

    /** اگر جدول خالی بود، یک‌بار از config پر می‌شود (بدون نیاز به اجرای seeder دستی) */
    public static function ensureSeeded(): void
    {
        if (! static::query()->exists()) {
            static::syncFromConfig();
        }
    }
}
