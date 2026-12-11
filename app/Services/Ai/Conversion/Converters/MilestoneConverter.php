<?php

declare(strict_types=1);

namespace App\Services\Ai\Conversion\Converters;

use App\Enums\AiModule;
use App\Models\AiRecommendation;
use App\Models\User;
use App\Services\Ai\Conversion\AbstractConverter;
use App\Services\Ai\Conversion\ConversionField;
use App\Services\Ai\Conversion\ConversionPreview;
use App\Services\MilestoneService;
use Illuminate\Database\Eloquent\Model;

/**
 * پیشنهاد راهبردی/ارزیابی ← نقطه‌ی عطف. فقط وقتی تاریخ پیشنهادی (موعد) داریم قابل‌تبدیل است؛
 * تاریخ را کد از آفست ساخته (نه مدل).
 */
class MilestoneConverter extends AbstractConverter
{
    public const KEY = 'milestone';

    public function __construct(private MilestoneService $milestones) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('ai.review.target.milestone');
    }

    public function tab(): string
    {
        return 'tasks';
    }

    /** @return list<AiModule> */
    public function modules(): array
    {
        return [AiModule::Strategy, AiModule::Evaluation];
    }

    public function supports(AiRecommendation $rec): bool
    {
        return in_array($rec->module, $this->modules(), true)
            && ($this->date($rec, 'suggested_due') ?? $this->date($rec, 'suggested_start')) !== null;
    }

    public function preview(AiRecommendation $rec, array $overrides = []): ConversionPreview
    {
        $data = $this->payload($rec);

        return new ConversionPreview(self::KEY, $this->label(), [
            $this->field('title', $this->fieldLabel('title'), $data['title'], null, $this->sourceOf($rec, 'title')),
            $this->field('description', $this->fieldLabel('description'), $data['description'], null, $this->sourceOf($rec, 'action_description')),
            $this->field('due_at', $this->fieldLabel('due'), $data['due_at'], $this->dateDisplay($this->date($rec, 'suggested_due') ?? $this->date($rec, 'suggested_start')), $this->sourceOf($rec, 'suggested_due', ConversionField::SOURCE_CODE)),
        ]);
    }

    public function convert(AiRecommendation $rec, User $actor, array $overrides = []): Model
    {
        return $this->milestones->create($rec->event, $this->payload($rec));
    }

    /** @return array{title: string, description: string, due_at: ?string} */
    private function payload(AiRecommendation $rec): array
    {
        $due = $this->date($rec, 'suggested_due') ?? $this->date($rec, 'suggested_start');

        return [
            'title' => mb_substr($this->text($rec, 'title'), 0, MilestoneService::MAX_TITLE_LENGTH),
            'description' => $this->text($rec, 'action_description'),
            'due_at' => $due?->toDateString(),
        ];
    }
}
