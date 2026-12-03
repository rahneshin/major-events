<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\KnowledgeAuthorityLevel;
use App\Enums\KnowledgeLicenseStatus;
use App\Enums\KnowledgeProcessingStatus;
use App\Enums\KnowledgeReviewStatus;
use App\Enums\KnowledgeScope;
use App\Enums\KnowledgeSourceType;
use App\Services\EntitlementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class KnowledgeSource extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'scope',
        'organization_id',
        'title',
        'author',
        'publisher',
        'year',
        'edition',
        'source_type',
        'language',
        'domain_tags',
        'jurisdiction',
        'authority_level',
        'valid_from',
        'valid_until',
        'license_status',
        'review_status',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'acceptance_checklist',
        'current_version',
        'file_path',
        'file_hash',
        'processing_status',
        'processing_error',
        'processed_at',
        'page_count',
        'flagged_page_count',
        'char_count',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'scope' => KnowledgeScope::class,
            'source_type' => KnowledgeSourceType::class,
            'authority_level' => KnowledgeAuthorityLevel::class,
            'license_status' => KnowledgeLicenseStatus::class,
            'review_status' => KnowledgeReviewStatus::class,
            'processing_status' => KnowledgeProcessingStatus::class,
            'domain_tags' => 'array',
            'acceptance_checklist' => 'array',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'reviewed_at' => 'datetime',
            'processed_at' => 'datetime',
            'year' => 'integer',
            'current_version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (KnowledgeSource $source) {
            if (empty($source->uuid)) {
                $source->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(KnowledgeSourceVersion::class)->orderByDesc('version');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(KnowledgePage::class)->orderBy('number');
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(KnowledgeTopic::class, 'knowledge_source_topic');
    }

    public function currentVersionRecord(): ?KnowledgeSourceVersion
    {
        return $this->versions()->reorder()->where('version', $this->current_version)->first();
    }

    /** صفحه‌های نسخه‌ی جاری */
    public function pagesQuery(): HasMany
    {
        $versionId = $this->currentVersionRecord()?->id ?? 0;

        return $this->pages()->where('knowledge_source_version_id', $versionId);
    }

    public function isGlobal(): bool
    {
        return $this->scope === KnowledgeScope::Global;
    }

    public function isApproved(): bool
    {
        return $this->review_status === KnowledgeReviewStatus::Approved;
    }

    /**
     * منابع قابل‌مشاهده برای کاربر (جداسازی tenant):
     * - global: فقط تأییدشده‌ها (ادمین سیستم همه)
     * - organization: فقط سازمان‌هایی که کاربر عضو آن‌هاست؛ غیرتأییدشده‌ها فقط برای owner/admin
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $allowed = $user->isSuperAdmin() || app(EntitlementService::class)->can($user, 'knowledge_base');

        if (! $allowed) {
            return $query->whereRaw('1 = 0');
        }

        $memberOrgIds = $user->organizations()->pluck('organizations.id')->all();
        $adminOrgIds = $user->organizations()->wherePivotIn('role', ['owner', 'admin'])->pluck('organizations.id')->all();
        $isSuper = $user->isSuperAdmin();

        return $query->where(function (Builder $outer) use ($memberOrgIds, $adminOrgIds, $isSuper) {
            $outer->where(function (Builder $global) use ($isSuper) {
                $global->where('scope', KnowledgeScope::Global->value);
                if (! $isSuper) {
                    $global->where('review_status', KnowledgeReviewStatus::Approved->value);
                }
            })->orWhere(function (Builder $org) use ($memberOrgIds, $adminOrgIds) {
                $org->where('scope', KnowledgeScope::Organization->value)
                    ->whereIn('organization_id', $memberOrgIds)
                    ->where(function (Builder $status) use ($adminOrgIds) {
                        $status->where('review_status', KnowledgeReviewStatus::Approved->value)
                            ->orWhereIn('organization_id', $adminOrgIds);
                    });
            });
        });
    }
}
