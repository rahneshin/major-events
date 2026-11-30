<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExportFormat;
use App\Enums\ExportReportType;
use App\Enums\ExportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * یک خروجی تولیدشده (Step 14). فایل روی دیسک خصوصی می‌ماند و فقط با لینک امضاشده‌ی
 * موقت و Policy قابل دانلود است؛ بعد از `expires_at` توسط `exports:prune` پاک می‌شود.
 */
class GeneratedExport extends Model
{
    protected $fillable = [
        'uuid',
        'event_id',
        'user_id',
        'report',
        'format',
        'status',
        'options',
        'disk',
        'path',
        'filename',
        'size',
        'error',
        'completed_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'report' => ExportReportType::class,
            'format' => ExportFormat::class,
            'status' => ExportStatus::class,
            'options' => 'array',
            'size' => 'integer',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (GeneratedExport $export): void {
            $export->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForUserEvent(Builder $query, User $user, Event $event): Builder
    {
        return $query->where('user_id', $user->id)->where('event_id', $event->id);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isDownloadable(): bool
    {
        return $this->status === ExportStatus::Ready
            && $this->path !== null
            && ! $this->isExpired();
    }
}
