<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\KnowledgeReviewStatus;
use App\Enums\KnowledgeScope;
use App\Models\KnowledgeSource;
use App\Models\Organization;
use App\Models\User;
use App\Services\EntitlementService;

/**
 * Knowledge Admin = ادمین سیستم (super admin) ← مدیریت کتابخانه‌ی global.
 * کتابخانه‌ی سازمان: فقط owner/admin همان سازمان مدیریت می‌کنند.
 * ادمین سیستم به کتابخانه‌ی خصوصی سازمان‌ها دسترسی ندارد (جداسازی tenant).
 */
class KnowledgeSourcePolicy
{
    public function __construct(private readonly EntitlementService $entitlement) {}

    private function hasAccess(User $user): bool
    {
        return $user->isActive()
            && ($user->isSuperAdmin() || $this->entitlement->can($user, 'knowledge_base'));
    }

    public function viewAny(User $user): bool
    {
        return $this->hasAccess($user);
    }

    public function view(User $user, KnowledgeSource $source): bool
    {
        if (! $this->hasAccess($user)) {
            return false;
        }

        if ($source->scope === KnowledgeScope::Global) {
            return $user->isSuperAdmin() || $source->review_status === KnowledgeReviewStatus::Approved;
        }

        $organization = $source->organization;
        $role = $organization?->roleOf($user);

        if ($role === null) {
            return false;
        }

        return $source->review_status === KnowledgeReviewStatus::Approved || $role->canUpdateOrganization();
    }

    /** آپلود: بدون سازمان ← کتابخانه‌ی global؛ با سازمان ← کتابخانه‌ی همان سازمان */
    public function create(User $user, ?Organization $organization = null): bool
    {
        if (! $this->hasAccess($user)) {
            return false;
        }

        if ($organization === null) {
            return $user->isSuperAdmin();
        }

        if (! $organization->isActive()) {
            return false;
        }

        return $organization->roleOf($user)?->canUpdateOrganization() === true;
    }

    /** ویرایش، بازبینی، تأیید/رد، پردازش مجدد، نسخه‌ی جدید و حذف */
    public function manage(User $user, KnowledgeSource $source): bool
    {
        if (! $this->hasAccess($user)) {
            return false;
        }

        if ($source->scope === KnowledgeScope::Global) {
            return $user->isSuperAdmin();
        }

        return $source->organization?->roleOf($user)?->canUpdateOrganization() === true;
    }

    public function update(User $user, KnowledgeSource $source): bool
    {
        return $this->manage($user, $source);
    }

    public function delete(User $user, KnowledgeSource $source): bool
    {
        return $this->manage($user, $source);
    }

    /** دانلود فایل اصلی (به‌دلیل مجوز استفاده) فقط برای مدیران منبع */
    public function download(User $user, KnowledgeSource $source): bool
    {
        return $this->manage($user, $source);
    }
}
