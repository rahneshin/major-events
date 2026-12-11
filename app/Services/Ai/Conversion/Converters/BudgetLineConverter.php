<?php

declare(strict_types=1);

namespace App\Services\Ai\Conversion\Converters;

use App\Enums\AiModule;
use App\Enums\BudgetCategory;
use App\Models\AiRecommendation;
use App\Models\User;
use App\Services\Ai\Conversion\AbstractConverter;
use App\Services\Ai\Conversion\ConversionField;
use App\Services\Ai\Conversion\ConversionPreview;
use App\Services\BudgetService;
use Illuminate\Database\Eloquent\Model;

/**
 * پیشنهاد AI ← خط بودجه. فقط پیشنهادی که برآورد هزینه‌ی مثبت (ریال صحیح) دارد قابل‌تبدیل است.
 * مبلغ را کد از `estimated_cost` برمی‌دارد، نه متن مدل. دسته‌ی پیش‌فرض از ماژول می‌آید و قابل‌تغییر است؛
 * نوع خط (هزینه/درآمد) از دسته مشتق می‌شود. بودجه‌ی قفل‌شده ← تبدیل مسدود.
 */
class BudgetLineConverter extends AbstractConverter
{
    public const KEY = 'budget_line';

    public function __construct(private BudgetService $budget) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('ai.review.target.budget_line');
    }

    public function tab(): string
    {
        return 'budget';
    }

    /** @return list<AiModule> */
    public function modules(): array
    {
        return AiModule::cases();
    }

    public function supports(AiRecommendation $rec): bool
    {
        return ($this->cost($rec) ?? 0) > 0;
    }

    public function preview(AiRecommendation $rec, array $overrides = []): ConversionPreview
    {
        $data = $this->payload($rec, $overrides);
        $category = BudgetCategory::from($data['category']);
        $options = [];
        foreach (BudgetCategory::cases() as $case) {
            $options[$case->value] = $case->label() . ' — ' . $case->type()->label();
        }

        $blocked = $this->budget->isLocked($rec->event) ? __('budget.locked') : null;

        return new ConversionPreview(self::KEY, $this->label(), [
            $this->field('name', $this->fieldLabel('name'), $data['name'], null, $this->sourceOf($rec, 'title')),
            $this->field('category', $this->fieldLabel('budget_category'), $data['category'], $category->label(), ConversionField::SOURCE_DEFAULT, $options),
            $this->field('type', $this->fieldLabel('budget_type'), $data['type'], $category->type()->label(), ConversionField::SOURCE_CODE),
            $this->field('planned_amount', $this->fieldLabel('planned_amount'), $data['planned_amount'], $this->money($data['planned_amount']), $this->sourceOf($rec, 'estimated_cost')),
            $this->field('assumption', $this->fieldLabel('assumption'), $data['assumption'], null, ConversionField::SOURCE_MODEL),
        ], [], $blocked);
    }

    public function convert(AiRecommendation $rec, User $actor, array $overrides = []): Model
    {
        return $this->budget->addLine($rec->event, $actor, $this->payload($rec, $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(AiRecommendation $rec, array $overrides): array
    {
        $category = BudgetCategory::from((string) $this->chosen(
            $overrides,
            'category',
            array_map(fn (BudgetCategory $c): string => $c->value, BudgetCategory::cases()),
            $this->defaultCategory($rec)->value,
        ));

        return [
            'type' => $category->type()->value,
            'category' => $category->value,
            'name' => mb_substr($this->text($rec, 'title'), 0, 160),
            'planned_amount' => $this->cost($rec),
            'assumption' => $rec->cost_basis !== null ? mb_substr((string) $rec->cost_basis, 0, 1000) : null,
        ];
    }

    private function defaultCategory(AiRecommendation $rec): BudgetCategory
    {
        return match ($rec->module) {
            AiModule::Marketing => BudgetCategory::Marketing,
            AiModule::Sponsorship => BudgetCategory::SponsorObligations,
            AiModule::Operations => BudgetCategory::Staff,
            AiModule::Logistics => BudgetCategory::Transport,
            default => BudgetCategory::Contingency,
        };
    }
}
