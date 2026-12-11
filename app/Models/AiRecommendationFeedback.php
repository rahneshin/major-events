<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiFeedbackRating;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRecommendationFeedback extends Model
{
    protected $table = 'ai_recommendation_feedback';

    protected $fillable = [
        'ai_recommendation_id',
        'user_id',
        'rating',
        'comment',
    ];

    protected function casts(): array
    {
        return [
            'rating' => AiFeedbackRating::class,
        ];
    }

    public function recommendation(): BelongsTo
    {
        return $this->belongsTo(AiRecommendation::class, 'ai_recommendation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
