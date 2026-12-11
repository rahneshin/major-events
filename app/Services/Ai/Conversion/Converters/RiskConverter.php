<?php

declare(strict_types=1);

namespace App\Services\Ai\Conversion\Converters;

use App\Enums\AiModule;
use App\Enums\RiskCategory;
use App\Enums\RiskLevel;
use App\Enums\RiskResponse;
use App\Enums\RiskStatus;
use App\Models\AiRecommendation;
use App\Models\User;
use App\Services\Ai\Conversion\AbstractConverter;
use App\Services\Ai\Conversion\ConversionField;
use App\Services\Ai\Conversion\ConversionPreview;
use App\Services\RiskService;
use Illuminate\Database\Eloquent\Model;

/**
 * پیشنهاد AI ← ریسک (رجیستر ریسک Step 10).
 *
 * مدل «احتمال/اثر» نمی‌دهد؛ فقط `risk_level` دارد. احتمال و اثر را کد از سطح نگاشت می‌کند
 * (مقدار پیش‌فرض، قابل‌تغییر در پیش‌نمایش) به‌طوری‌که امتیاز در همان بازه‌ی سطح بیفتد.
 * دسته‌ی ریسک از واژه‌های حساس کانفیگ حدس زده می‌شود و همیشه قابل‌تغییر است.
 */
class RiskConverter extends AbstractConverter
{
    public const KEY = 'risk';

    /** سطح ← [احتمال، اثر]؛ امتیاز: ۴ کم، ۹ متوسط، ۱۲ زیاد، ۱۶ بحرانی (مطابق `RiskLevel::fromScore`) */
    private const LEVEL_RATINGS = [
        'low' => [2, 2],
        'medium' => [3, 3],
        'high' => [4, 3],
        'critical' => [4, 4],
    ];

    public function __construct(private RiskService $risks) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('ai.review.target.risk');
    }

    public function tab(): string
    {
        return 'risk';
    }

    /** @return list<AiModule> */
    public function modules(): array
    {
        return [AiModule::Risk, AiModule::Competitions];
    }

    public function supports(AiRecommendation $rec): bool
    {
        return in_array($rec->module, $this->modules(), true);
    }

    public function preview(AiRecommendation $rec, array $overrides = []): ConversionPreview
    {
        $data = $this->payload($rec, $overrides);
        $level = $this->riskLevel($rec);
        [$defaultLikelihood, $defaultImpact] = self::LEVEL_RATINGS[$level->value];
        $ratingOptions = array_combine(['1', '2', '3', '4', '5'], ['۱', '۲', '۳', '۴', '۵']);

        $category = RiskCategory::from($data['category']);
        $score = $data['likelihood'] * $data['impact'];

        return new ConversionPreview(self::KEY, $this->label(), [
            $this->field('title', $this->fieldLabel('title'), $data['title'], null, $this->sourceOf($rec, 'title')),
            $this->field('description', $this->fieldLabel('description'), $data['description'], null, ConversionField::SOURCE_MODEL),
            $this->field(
                'category',
                $this->fieldLabel('category'),
                $data['category'],
                $category->label(),
                ConversionField::SOURCE_DEFAULT,
                $this->options(RiskCategory::cases()),
            ),
            $this->field(
                'likelihood',
                $this->fieldLabel('likelihood'),
                $data['likelihood'],
                null,
                $data['likelihood'] === $defaultLikelihood ? ConversionField::SOURCE_CODE : ConversionField::SOURCE_EDITED,
                $ratingOptions,
            ),
            $this->field(
                'impact',
                $this->fieldLabel('impact'),
                $data['impact'],
                null,
                $data['impact'] === $defaultImpact ? ConversionField::SOURCE_CODE : ConversionField::SOURCE_EDITED,
                $ratingOptions,
            ),
            $this->field('score', $this->fieldLabel('score'), $score, RiskLevel::fromScore($score)->label() . ' (' . $this->show($score) . ')', ConversionField::SOURCE_CODE),
            $this->field('control_actions', $this->fieldLabel('control_actions'), $data['control_actions'], null, $this->sourceOf($rec, 'action_description')),
            $this->field('review_date', $this->fieldLabel('review_date'), $data['review_date'], $this->dateDisplay($this->date($rec, 'suggested_due')), $this->sourceOf($rec, 'suggested_due', ConversionField::SOURCE_CODE)),
        ]);
    }

    public function convert(AiRecommendation $rec, User $actor, array $overrides = []): Model
    {
        return $this->risks->create($rec->event, $actor, $this->payload($rec, $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(AiRecommendation $rec, array $overrides): array
    {
        [$likelihood, $impact] = self::LEVEL_RATINGS[$this->riskLevel($rec)->value];

        $category = $this->chosen(
            $overrides,
            'category',
            array_map(fn (RiskCategory $c): string => $c->value, RiskCategory::cases()),
            $this->guessCategory($rec)->value,
        );

        return [
            'title' => mb_substr($this->text($rec, 'title'), 0, RiskService::MAX_TITLE_LENGTH),
            'description' => mb_substr(trim((string) $rec->rationale), 0, RiskService::MAX_TEXT_LENGTH),
            'category' => (string) $category,
            'likelihood' => (int) $this->chosen($overrides, 'likelihood', [1, 2, 3, 4, 5], $likelihood),
            'impact' => (int) $this->chosen($overrides, 'impact', [1, 2, 3, 4, 5], $impact),
            'response' => RiskResponse::Reduce->value,
            'status' => RiskStatus::Open->value,
            'control_actions' => mb_substr($this->text($rec, 'action_description'), 0, RiskService::MAX_TEXT_LENGTH),
            'review_date' => $this->date($rec, 'suggested_due')?->toDateString(),
        ];
    }

    /** حدس دسته از واژه‌های حساس کانفیگ؛ در نبود تطبیق، «فنی» */
    private function guessCategory(AiRecommendation $rec): RiskCategory
    {
        $haystack = mb_strtolower($rec->title . ' ' . $rec->action_description . ' ' . $rec->rationale);
        $map = ['safety' => RiskCategory::Safety, 'medical' => RiskCategory::Medical, 'legal' => RiskCategory::Legal, 'financial' => RiskCategory::Financial];

        foreach ($map as $group => $category) {
            foreach ((array) config('ai.sensitive_terms.' . $group, []) as $term) {
                if ($term !== '' && str_contains($haystack, mb_strtolower((string) $term))) {
                    return $category;
                }
            }
        }

        return RiskCategory::Technical;
    }

    /**
     * @param  list<RiskCategory>  $cases
     * @return array<string, string>
     */
    private function options(array $cases): array
    {
        $options = [];

        foreach ($cases as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
