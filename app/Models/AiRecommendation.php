<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiApprovalStatus;
use App\Enums\AiEvidenceStatus;
use App\Enums\AiModule;
use App\Enums\RiskLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        'reviewed_by',
        'reviewed_at',
        'edited_payload',
        'expert_confirmed_at',
        'revision',
    ];

    /**
     * فیلدهایی که مدیر می‌تواند پیش از تأیید ویرایش کند (متن اصلی مدل دست‌نخورده می‌ماند و
     * ویرایش در `edited_payload` می‌نشیند). مقدارها همیشه در سرویس بازبینی اعتبارسنجی می‌شوند.
     *
     * @var list<string>
     */
    public const EDITABLE = [
        'title',
        'action_description',
        'phase',
        'suggested_start',
        'suggested_due',
        'estimated_cost',
        'risk_level',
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
            'reviewed_at' => 'datetime',
            'edited_payload' => 'array',
            'expert_confirmed_at' => 'datetime',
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

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function conversions(): HasMany
    {
        return $this->hasMany(AiRecommendationConversion::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(AiRecommendationFeedback::class);
    }

    /**
     * مقدار مؤثر یک فیلد: ویرایش مدیر اگر باشد، وگرنه مقدار اصلی مدل/کد.
     * فقط فیلدهای `EDITABLE` از `edited_payload` خوانده می‌شوند.
     */
    public function effective(string $field): mixed
    {
        if (in_array($field, self::EDITABLE, true)
            && is_array($this->edited_payload)
            && array_key_exists($field, $this->edited_payload)) {
            return $this->edited_payload[$field];
        }

        return $this->getAttribute($field);
    }

    public function isEdited(string $field): bool
    {
        return in_array($field, self::EDITABLE, true)
            && is_array($this->edited_payload)
            && array_key_exists($field, $this->edited_payload);
    }

    public function isConverted(): bool
    {
        return $this->conversions()->exists();
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
