<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\KnowledgeProcessingStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KnowledgeSourceVersion extends Model
{
    protected $fillable = [
        'knowledge_source_id',
        'version',
        'disk',
        'path',
        'original_name',
        'extension',
        'mime',
        'size',
        'file_hash',
        'processing_status',
        'processing_error',
        'processed_at',
        'extracted_meta',
        'page_count',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'processing_status' => KnowledgeProcessingStatus::class,
            'processed_at' => 'datetime',
            'extracted_meta' => 'array',
            'size' => 'integer',
            'version' => 'integer',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(KnowledgeSource::class, 'knowledge_source_id');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(KnowledgePage::class, 'knowledge_source_version_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
