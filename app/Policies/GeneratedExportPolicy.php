<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\GeneratedExport;
use App\Models\User;
use App\Services\EntitlementService;
use App\Services\ExportService;

/**
 * دسترسی به خروجی‌ها (Step 14): فقط خودِ درخواست‌دهنده، و فقط تا وقتی هنوز عضو/دارای دسترسی
 * همان گزارش است (حذف از رویداد یا کاهش نقش، دانلود را هم می‌بندد). با قرارداد نام کشف می‌شود.
 */
class GeneratedExportPolicy
{
    public function view(User $user, GeneratedExport $export): bool
    {
        return $export->user_id === $user->id
            && $export->event !== null
            && $user->can('view', $export->event);
    }

    public function download(User $user, GeneratedExport $export): bool
    {
        if (! $this->view($user, $export)) {
            return false;
        }

        return app(ExportService::class)->canExport($user, $export->event, $export->report)
            && app(EntitlementService::class)->can($user, $export->format->feature());
    }

    public function delete(User $user, GeneratedExport $export): bool
    {
        return $export->user_id === $user->id;
    }
}
