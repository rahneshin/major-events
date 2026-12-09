<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiPlanStatus;
use App\Models\AiPlan;
use App\Services\Ai\PlanGenerator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Step 17 — تولید برنامه‌ی AI در پس‌زمینه. `PlanGenerator` خطای هر ماژول را خودش می‌گیرد و وضعیت طرح را
 * ثبت می‌کند؛ بنابراین Job retry نمی‌شود (دوباره‌کاری یعنی دوباره هزینه). اگر Job بمیرد (timeout و …)
 * `failed()` طرح را `failed` می‌کند تا رابط کاربر برای همیشه «در حال اجرا» نماند.
 */
class GenerateAiPlan implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public AiPlan $plan)
    {
        if (filled(config('ai.queue'))) {
            $this->onQueue((string) config('ai.queue'));
        }
    }

    public function handle(PlanGenerator $generator): void
    {
        $generator->generate($this->plan->fresh() ?? $this->plan);
    }

    public function failed(?Throwable $exception): void
    {
        $plan = AiPlan::query()->find($this->plan->id);

        if ($plan !== null && $plan->status->isActive()) {
            $plan->update([
                'status' => AiPlanStatus::Failed,
                'error' => 'job_failed',
                'finished_at' => now(),
            ]);
        }
    }
}
