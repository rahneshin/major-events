<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\AiInputIncompleteException;
use App\Exceptions\AiNotAllowedException;
use App\Exceptions\LimitExceededException;
use App\Models\Event;
use App\Models\User;
use App\Services\Ai\AiPlanService;
use Illuminate\Console\Command;

class AiPlanCommand extends Command
{
    protected $signature = 'ai:plan
        {event : شناسه‌ی عددی یا uuid رویداد}
        {--user= : شناسه‌ی کاربر (پیش‌فرض: سازنده‌ی رویداد)}
        {--modules=* : ماژول‌ها (strategy, operations, budget, …)؛ پیش‌فرض: بر اساس هدف اصلی رویداد}
        {--ack : ادامه با فرض‌ها (برای خلأهای غیرضروری)}';

    protected $description = 'آزمون سریع برنامه‌ریز AI از خط فرمان (هم‌زمان اجرا می‌شود و همان قواعد دسترسی و سهمیه را دارد)';

    public function handle(AiPlanService $service): int
    {
        $argument = (string) $this->argument('event');
        $event = ctype_digit($argument)
            ? Event::query()->find((int) $argument)
            : Event::query()->where('uuid', $argument)->first();

        if ($event === null) {
            $this->error('رویداد پیدا نشد.');

            return self::INVALID;
        }

        $user = $this->option('user') !== null
            ? User::query()->find((int) $this->option('user'))
            : User::query()->find($event->created_by);

        if ($user === null) {
            $this->error('کاربر پیدا نشد؛ --user=ID بدهید.');

            return self::INVALID;
        }

        $modules = (array) $this->option('modules');

        if ($modules === []) {
            $modules = $service->defaultModules($event);
        }

        config(['ai.run_inline' => true]); // اجرای هم‌زمان؛ بدون نیاز به queue:work

        $this->info('ماژول‌ها: ' . implode(', ', $modules) . ' | درایور: ' . config('ai.driver'));

        try {
            $plan = $service->request($event, $user, $modules, [], (bool) $this->option('ack'));
        } catch (AiInputIncompleteException $e) {
            $this->warn('اطلاعات رویداد ناقص است:');

            foreach ($e->gaps as $gap) {
                $this->line(($gap->blocking ? '  [ضروری] ' : '  [اختیاری] ') . $gap->question());
            }

            $this->line('برای ادامه با فرض‌ها (فقط اگر خلأها اختیاری‌اند) --ack بزنید.');

            return self::FAILURE;
        } catch (AiNotAllowedException|LimitExceededException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line(sprintf(
            'طرح #%d | وضعیت: %s | توکن: %d | هزینه: %s | خطا: %s',
            $plan->revision,
            $plan->status->value,
            $plan->tokens,
            $plan->cost ?? '—',
            $plan->error ?? '—',
        ));

        foreach ((array) $plan->warnings as $warning) {
            $this->warn('  هشدار: ' . $warning);
        }

        $rows = [];

        foreach ($plan->recommendations as $rec) {
            $rows[] = [
                $rec->module->value,
                $rec->local_id,
                mb_substr($rec->title, 0, 50),
                $rec->evidence_status->value,
                $rec->needs_expert_review ? 'بله' : '—',
                count((array) $rec->evidence_refs),
            ];
        }

        if ($rows !== []) {
            $this->table(['ماژول', 'شناسه', 'عنوان', 'شواهد', 'متخصص', 'ارجاع'], $rows);
        }

        return $plan->status->value === 'completed' ? self::SUCCESS : self::FAILURE;
    }
}
