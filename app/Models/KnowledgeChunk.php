<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KnowledgeChunk extends Model
{
    protected $fillable = [
        'knowledge_source_id',
        'knowledge_source_version_id',
        'chunk_index',
        'page_start',
        'page_end',
        'heading_path',
        'text',
        'token_estimate',
        'content_hash',
        'language',
        'topic_tags',
        'embedding_model',
        'embedded_at',
    ];

    /** ستون‌های سنگین/داخلی هرگز سریالایز نمی‌شوند */
    protected $hidden = ['embedding', 'tsv'];

    protected function casts(): array
    {
        return [
            'chunk_index' => 'integer',
            'page_start' => 'integer',
            'page_end' => 'integer',
            'token_estimate' => 'integer',
            'topic_tags' => 'array',
            'embedded_at' => 'datetime',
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
}
