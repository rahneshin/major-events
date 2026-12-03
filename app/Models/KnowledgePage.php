<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\KnowledgePageFlag;
use App\Enums\KnowledgePageKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KnowledgePage extends Model
{
    protected $fillable = [
        'knowledge_source_id',
        'knowledge_source_version_id',
        'number',
        'kind',
        'chapter',
        'title',
        'text',
        'notes',
        'char_count',
        'flags',
        'has_flags',
        'suggested_topics',
        'ai_suggestions',
        'is_edited',
        'original_text',
        'is_excluded',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => KnowledgePageKind::class,
            'flags' => 'array',
            'has_flags' => 'boolean',
            'suggested_topics' => 'array',
            'ai_suggestions' => 'array',
            'is_edited' => 'boolean',
            'is_excluded' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(KnowledgeSource::class, 'knowledge_source_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(KnowledgeSourceVersion::class, 'knowledge_source_version_id');
    }

    /** پرچم‌دار، حذف‌نشده و هنوز بررسی‌نشده توسط انسان */
    public function scopeNeedsReview(Builder $query): Builder
    {
        return $query->where('has_flags', true)
            ->where('is_excluded', false)
            ->whereNull('reviewed_at');
    }

    /** @return list<KnowledgePageFlag> */
    public function flagEnums(): array
    {
        $result = [];

        foreach (array_keys((array) $this->flags) as $key) {
            $flag = KnowledgePageFlag::tryFrom((string) $key);
            if ($flag !== null) {
                $result[] = $flag;
            }
        }

        return $result;
    }
}
