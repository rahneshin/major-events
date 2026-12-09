<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ثبت نسخه‌ی مدل، پرامپت و منابع هر فراخوانی (بخش ۸ سند AI). متن کامل پرامپت ذخیره نمی‌شود. */
class AiCallLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'ai_plan_id',
        'user_id',
        'event_id',
        'module',
        'provider',
        'model',
        'prompt_version',
        'prompt_hash',
        'attempt',
        'status',
        'input_tokens',
        'output_tokens',
        'cost',
        'latency_ms',
        'evidence',
        'rejected_refs',
        'excluded_chunks',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost' => 'decimal:4',
            'latency_ms' => 'integer',
            'evidence' => 'array',
            'rejected_refs' => 'integer',
            'excluded_chunks' => 'integer',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AiPlan::class, 'ai_plan_id');
    }
}
