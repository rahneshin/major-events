<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ردیابی: کدام پیشنهاد AI به کدام شیء اجرایی تبدیل شد (Step 18A). */
class AiRecommendationConversion extends Model
{
    protected $fillable = [
        'ai_recommendation_id',
        'event_id',
        'target_type',
        'target_id',
        'converted_by',
        'converted_at',
    ];

    protected function casts(): array
    {
        return [
            'target_id' => 'integer',
            'converted_at' => 'datetime',
        ];
    }

    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(AiRecommendation::class, 'ai_recommendation_id');
    }

    public function converter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_by');
    }
}
