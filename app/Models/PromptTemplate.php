<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** قالب نسخه‌دار پرامپت؛ برای هر `key` فقط نسخه‌ی فعالِ بالاترین شماره استفاده می‌شود. */
class PromptTemplate extends Model
{
    protected $fillable = [
        'key',
        'module',
        'version',
        'title',
        'body',
        'variables',
        'output_schema',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'variables' => 'array',
            'output_schema' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
