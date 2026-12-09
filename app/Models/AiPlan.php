<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiModule;
use App\Enums\AiPlanStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class AiPlan extends Model
{
    protected $fillable = [
        'uuid',
        'event_id',
        'created_by',
        'status',
        'revision',
        'modules',
        'input_snapshot',
        'module_summaries',
        'warnings',
        'prompt_version',
        'provider',
        'model',
        'tokens',
        'cost',
        'error',
        'quota_consumed_at',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => AiPlanStatus::class,
            'revision' => 'integer',
            'modules' => 'array',
            'input_snapshot' => 'array',
            'module_summaries' => 'array',
            'warnings' => 'array',
            'tokens' => 'integer',
            'cost' => 'decimal:4',
            'quota_consumed_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AiPlan $plan) {
            if (empty($plan->uuid)) {
                $plan->uuid = (string) Str::uuid();
            }
        });
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(AiRecommendation::class)->orderBy('module')->orderBy('position');
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(AiCallLog::class);
    }

    /** @return list<AiModule> */
    public function moduleEnums(): array
    {
        return array_values(array_filter(array_map(
            fn ($value) => AiModule::tryFrom((string) $value),
            (array) $this->modules,
        )));
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
