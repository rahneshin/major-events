<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Support\Facades\Validator;

/**
 * قالب خروجی (جزء G): JSON Schema که به مدل داده می‌شود + قواعد اعتبارسنجی سمت سرور.
 * اعتبارسنجی همیشه سمت سرور انجام می‌شود؛ به «structured output» ارائه‌دهنده اتکا نمی‌کنیم.
 */
final class OutputSchema
{
    public const NAME = 'event_plan_module';

    /** @return array<string, mixed> */
    public static function schema(): array
    {
        $stringList = fn (string $description): array => [
            'type' => 'array',
            'description' => $description,
            'items' => ['type' => 'string'],
        ];

        return [
            'type' => 'object',
            'required' => ['summary', 'recommendations'],
            'properties' => [
                'summary' => ['type' => 'string', 'description' => 'خلاصه‌ی مدیریتی همین ماژول (چند جمله)'],
                'known_facts' => $stringList('اطلاعات قطعی که از داده‌ی رویداد یا شواهد آمده'),
                'assumptions' => $stringList('فرض‌هایی که برای ادامه لازم بود'),
                'information_gaps' => $stringList('اطلاعات یا منابعی که کم است و باید تکمیل شود'),
                'recommendations' => [
                    'type' => 'array',
                    'description' => 'پیشنهادهای قابل تبدیل به وظیفه (حداکثر ۱۰)',
                    'items' => [
                        'type' => 'object',
                        'required' => [
                            'local_id', 'title', 'rationale', 'action_description', 'phase', 'risk_level',
                            'evidence_status', 'evidence_refs', 'assumptions', 'needs_expert_review',
                        ],
                        'properties' => [
                            'local_id' => ['type' => 'string', 'description' => 'شناسه‌ی یکتا مثل R1'],
                            'title' => ['type' => 'string'],
                            'rationale' => ['type' => 'string', 'description' => 'چرا این پیشنهاد'],
                            'goal_link' => ['type' => ['string', 'null'], 'description' => 'اتصال به هدف/محدودیت همین رویداد'],
                            'action_description' => ['type' => 'string', 'description' => 'اقدام اجرایی مشخص'],
                            'target_group' => ['type' => ['string', 'null']],
                            'owner_role' => ['type' => ['string', 'null'], 'description' => 'کمیته یا نقش مسئول پیشنهادی'],
                            'phase' => ['type' => 'string', 'enum' => ['pre', 'during', 'post']],
                            'start_offset_days' => ['type' => ['integer', 'null'], 'description' => 'روز شروع نسبت به شروع رویداد (منفی = قبل)'],
                            'due_offset_days' => ['type' => ['integer', 'null'], 'description' => 'روز موعد نسبت به شروع رویداد'],
                            'depends_on' => $stringList('local_id پیشنهادهای پیش‌نیاز همین پاسخ'),
                            'resource_requirements' => ['type' => ['string', 'null']],
                            'estimated_cost_rial' => ['type' => ['integer', 'null'], 'description' => 'ریال؛ فقط اگر مبنا دارید'],
                            'cost_basis' => ['type' => ['string', 'null'], 'description' => 'مبنا و فرض‌های محاسبه‌ی هزینه'],
                            'risk_level' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'critical']],
                            'kpi' => [
                                'type' => ['object', 'null'],
                                'properties' => [
                                    'name' => ['type' => 'string'],
                                    'measure' => ['type' => 'string'],
                                    'target' => ['type' => 'string'],
                                ],
                            ],
                            'assumptions' => $stringList('فرض‌های همین پیشنهاد'),
                            'evidence_status' => [
                                'type' => 'string',
                                'enum' => ['documented', 'inferred', 'design_suggestion', 'needs_review'],
                            ],
                            'evidence_refs' => [
                                'type' => 'array',
                                'description' => 'فقط chunk_id هایی که در بخش دانش بازیابی‌شده آمده',
                                'items' => [
                                    'type' => 'object',
                                    'required' => ['chunk_id'],
                                    'properties' => [
                                        'chunk_id' => ['type' => 'integer'],
                                        'note' => ['type' => ['string', 'null']],
                                    ],
                                ],
                            ],
                            'needs_expert_review' => ['type' => 'boolean'],
                            'expert_review_reason' => ['type' => ['string', 'null']],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        $r = 'recommendations.*.';

        return [
            'summary' => ['required', 'string', 'max:3000'],
            'known_facts' => ['nullable', 'array', 'max:40'],
            'known_facts.*' => ['string', 'max:800'],
            'assumptions' => ['nullable', 'array', 'max:40'],
            'assumptions.*' => ['string', 'max:800'],
            'information_gaps' => ['nullable', 'array', 'max:40'],
            'information_gaps.*' => ['string', 'max:800'],
            'recommendations' => ['present', 'array'],
            $r . 'local_id' => ['required', 'string', 'max:60'],
            $r . 'title' => ['required', 'string', 'max:500'],
            $r . 'rationale' => ['required', 'string', 'max:4000'],
            $r . 'goal_link' => ['nullable', 'string', 'max:2000'],
            $r . 'action_description' => ['required', 'string', 'max:5000'],
            $r . 'target_group' => ['nullable', 'string', 'max:500'],
            $r . 'owner_role' => ['nullable', 'string', 'max:300'],
            $r . 'phase' => ['required', 'in:pre,during,post'],
            $r . 'start_offset_days' => ['nullable', 'integer', 'between:-3000,3000'],
            $r . 'due_offset_days' => ['nullable', 'integer', 'between:-3000,3000'],
            $r . 'depends_on' => ['nullable', 'array', 'max:20'],
            $r . 'depends_on.*' => ['string', 'max:60'],
            $r . 'resource_requirements' => ['nullable', 'string', 'max:3000'],
            $r . 'estimated_cost_rial' => ['nullable', 'integer', 'min:0'],
            $r . 'cost_basis' => ['nullable', 'string', 'max:2000'],
            $r . 'risk_level' => ['required', 'in:low,medium,high,critical'],
            $r . 'kpi' => ['nullable', 'array'],
            $r . 'kpi.name' => ['nullable', 'string', 'max:500'],
            $r . 'kpi.measure' => ['nullable', 'string', 'max:1000'],
            $r . 'kpi.target' => ['nullable', 'string', 'max:500'],
            $r . 'assumptions' => ['nullable', 'array', 'max:30'],
            $r . 'assumptions.*' => ['string', 'max:800'],
            $r . 'evidence_status' => ['required', 'in:documented,inferred,design_suggestion,needs_review'],
            $r . 'evidence_refs' => ['present', 'array', 'max:20'],
            $r . 'evidence_refs.*.chunk_id' => ['required', 'integer'],
            $r . 'evidence_refs.*.note' => ['nullable', 'string', 'max:1000'],
            $r . 'needs_expert_review' => ['required', 'boolean'],
            $r . 'expert_review_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string> پیام‌های خطا؛ خالی = معتبر
     */
    public static function errors(array $data): array
    {
        $validator = Validator::make($data, self::rules());

        if (! $validator->fails()) {
            return [];
        }

        return array_values($validator->errors()->all());
    }
}
