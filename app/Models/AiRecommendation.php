<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiApprovalStatus;
use App\Enums\AiEvidenceStatus;
use App\Enums\AiModule;
use App\Enums\RiskLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiRecommendation extends Model
{
    protected $fillable = [
        'uuid',
        'ai_plan_id',
        'event_id',
        'module',
        'local_id',
        'position',
        'title',
        'rationale',
        'goal_link',
        'action_description',
        'target_group',
        'owner_role',
        'phase',
        'start_offset_days',
        'due_offset_days',
        'suggested_start',
        'suggested_due',
        'dependencies',
        'resource_requirements',
        'estimated_cost',
        'cost_basis',
        'risk_level',
        'kpi',
        'evidence_refs',
        'assumptions',
        'evidence_status',
        'needs_expert_review',
        'expert_review_reason',
        'approval_status',
        'revision',
    ];

    protected function casts(): array
    {
        return [
            'module' => AiModule::class,
            'position' => 'integer',
            'start_offset_days' => 'integer',
            'due_offset_days' => 'integer',
            'suggested_start' => 'date',
            'suggested_due' => 'date',
            'dependencies' => 'array',
            'estimated_cost' => 'integer',
            'risk_level' => RiskLevel::class,
            'kpi' => 'array',
            'evidence_refs' => 'array',
            'assumptions' => 'array',
            'evidence_status' => AiEvidenceStatus::class,
            'needs_expert_review' => 'boolean',
            'approval_status' => AiApprovalStatus::class,
            'revision' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AiRecommendation $recommendation) {
            if (empty($recommendation->uuid)) {
                $recommendation->uuid = (string) Str::uuid();
            }
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AiPlan::class, 'ai_plan_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
