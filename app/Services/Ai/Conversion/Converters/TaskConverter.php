<?php

declare(strict_types=1);

namespace App\Services\Ai\Conversion\Converters;

use App\Enums\AiModule;
use App\Enums\RiskLevel;
use App\Enums\TaskPriority;
use App\Enums\TaskSource;
use App\Models\AiRecommendation;
use App\Models\AiRecommendationConversion;
use App\Models\Committee;
use App\Models\Task;
use App\Models\User;
use App\Services\Ai\Conversion\AbstractConverter;
use App\Services\Ai\Conversion\ConversionField;
use App\Services\Ai\Conversion\ConversionPreview;
use App\Services\TaskService;
use App\Support\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * پیشنهاد AI ← وظیفه (Task). برای هر ماژول مجاز است؛ پیش‌فرض عمومی همه‌ی پیشنهادهاست.
 *
 * - اولویت از سطح ریسک پیشنهاد (کد): critical=فوری، high=بالا، medium=متوسط، low=کم.
 * - کمیته: فقط اگر نام `owner_role` دقیقاً با نام یک کمیته‌ی همین رویداد یکی باشد (وگرنه خالی؛ مسئول انتخاب نمی‌شود).
 * - وابستگی‌ها: از `local_id` همان طرح و ماژول به وظیفه‌های قبلاً ساخته‌شده نگاشت می‌شود؛ هم پیش‌نیازهای
 *   این پیشنهاد و هم پیشنهادهایی که به این وابسته‌اند (اگر قبلاً تبدیل شده بودند). یال‌های حلقه‌ساز/نامعتبر
 *   رد می‌شوند و در لاگ فعالیت می‌مانند، نه اینکه کل تبدیل شکست بخورد.
 */
class TaskConverter extends AbstractConverter
{
    use LogsActivity;

    public const KEY = 'task';

    public function __construct(private TaskService $tasks) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('ai.review.target.task');
    }

    public function tab(): string
    {
        return 'tasks';
    }

    /** @return list<AiModule> */
    public function modules(): array
    {
        return AiModule::cases();
    }

    public function supports(AiRecommendation $rec): bool
    {
        return in_array($rec->module, $this->modules(), true);
    }

    public function preview(AiRecommendation $rec, array $overrides = []): ConversionPreview
    {
        $data = $this->payload($rec);
        $committee = $this->committeeFor($rec);
        $warnings = [];

        if ($rec->effective('owner_role') && $committee === null) {
            $warnings[] = __('ai.review.warn_no_committee', ['role' => (string) $rec->owner_role]);
        }

        return new ConversionPreview(self::KEY, $this->label(), [
            $this->field('title', $this->fieldLabel('title'), $data['title'], null, $this->sourceOf($rec, 'title')),
            $this->field('description', $this->fieldLabel('description'), $data['description'], null, ConversionField::SOURCE_CODE),
            $this->field('phase', $this->fieldLabel('phase'), $data['phase'], $this->phase($rec)->label(), $this->sourceOf($rec, 'phase')),
            $this->field('module', $this->fieldLabel('module'), $data['module'], $rec->module->label(), ConversionField::SOURCE_CODE),
            $this->field('priority', $this->fieldLabel('priority'), $data['priority'], TaskPriority::from($data['priority'])->label(), ConversionField::SOURCE_CODE),
            $this->field('committee_id', $this->fieldLabel('committee'), $committee?->id, $committee?->name, ConversionField::SOURCE_CODE),
            $this->field('start_at', $this->fieldLabel('start'), $data['start_at'], $this->dateDisplay($this->date($rec, 'suggested_start')), $this->sourceOf($rec, 'suggested_start', ConversionField::SOURCE_CODE)),
            $this->field('due_at', $this->fieldLabel('due'), $data['due_at'], $this->dateDisplay($this->date($rec, 'suggested_due')), $this->sourceOf($rec, 'suggested_due', ConversionField::SOURCE_CODE)),
        ], $warnings);
    }

    public function convert(AiRecommendation $rec, User $actor, array $overrides = []): Model
    {
        $event = $rec->event;

        $task = $this->tasks->create($event, $actor, $this->payload($rec) + [
            'committee_id' => $this->committeeFor($rec)?->id,
            'source' => TaskSource::Ai->value,
            'ai_recommendation_id' => $rec->id,
        ]);

        $this->linkDependencies($rec, $task);

        return $task;
    }

    /** @return array<string, mixed> */
    private function payload(AiRecommendation $rec): array
    {
        $description = $this->text($rec, 'action_description');
        $rationale = trim((string) $rec->rationale);

        if ($rationale !== '') {
            $description .= "\n\n" . __('ai.review.rationale_prefix') . ' ' . $rationale;
        }

        return [
            'title' => mb_substr($this->text($rec, 'title'), 0, TaskService::MAX_TITLE_LENGTH),
            'description' => $description,
            'phase' => $this->phase($rec)->value,
            'module' => $rec->module->toTaskModule()->value,
            'priority' => $this->priorityFor($this->riskLevel($rec))->value,
            'start_at' => $this->date($rec, 'suggested_start')?->toDateString(),
            'due_at' => $this->date($rec, 'suggested_due')?->toDateString(),
        ];
    }

    private function priorityFor(RiskLevel $level): TaskPriority
    {
        return match ($level) {
            RiskLevel::Critical => TaskPriority::Urgent,
            RiskLevel::High => TaskPriority::High,
            RiskLevel::Medium => TaskPriority::Medium,
            RiskLevel::Low => TaskPriority::Low,
        };
    }

    private function committeeFor(AiRecommendation $rec): ?Committee
    {
        $role = trim((string) $rec->effective('owner_role'));

        if ($role === '') {
            return null;
        }

        return Committee::query()
            ->where('event_id', $rec->event_id)
            ->where('name', $role)
            ->first();
    }

    private function linkDependencies(AiRecommendation $rec, Task $task): void
    {
        // پیش‌نیازهای این پیشنهاد: local_id های همین طرح و ماژول که قبلاً وظیفه شده‌اند
        foreach ((array) $rec->dependencies as $localId) {
            $prerequisite = $this->taskOfSibling($rec, (string) $localId);

            if ($prerequisite !== null) {
                $this->safeLink($task, $prerequisite);
            }
        }

        // پیشنهادهایی که به این وابسته‌اند و پیش‌تر وظیفه شده‌اند
        $dependents = AiRecommendation::query()
            ->where('ai_plan_id', $rec->ai_plan_id)
            ->where('module', $rec->module->value)
            ->where('id', '!=', $rec->id)
            ->get()
            ->filter(fn (AiRecommendation $other): bool => in_array($rec->local_id, array_map('strval', (array) $other->dependencies), true));

        foreach ($dependents as $other) {
            $dependent = $this->taskOfRecommendation($other);

            if ($dependent !== null) {
                $this->safeLink($dependent, $task);
            }
        }
    }

    private function taskOfSibling(AiRecommendation $rec, string $localId): ?Task
    {
        $sibling = AiRecommendation::query()
            ->where('ai_plan_id', $rec->ai_plan_id)
            ->where('module', $rec->module->value)
            ->where('local_id', $localId)
            ->first();

        return $sibling === null ? null : $this->taskOfRecommendation($sibling);
    }

    private function taskOfRecommendation(AiRecommendation $rec): ?Task
    {
        $targetId = AiRecommendationConversion::query()
            ->where('ai_recommendation_id', $rec->id)
            ->where('target_type', self::KEY)
            ->value('target_id');

        return $targetId === null ? null : Task::query()->find($targetId);
    }

    private function safeLink(Task $task, Task $dependsOn): void
    {
        try {
            $this->tasks->addDependency($task, $dependsOn);
        } catch (InvalidArgumentException $e) {
            // حلقه / تکراری / نامعتبر: یال رد می‌شود، تبدیل ادامه دارد
            self::logActivity('ai.dependency_skipped', $task, $task->event_id, [
                'depends_on' => $dependsOn->id,
                'reason' => $e->getMessage(),
            ]);
        }
    }
}
