<?php

declare(strict_types=1);

namespace App\Services\Ai\Conversion\Converters;

use App\Enums\AiModule;
use App\Enums\CampaignChannel;
use App\Enums\KpiMetric;
use App\Models\AiRecommendation;
use App\Models\User;
use App\Services\Ai\Conversion\AbstractConverter;
use App\Services\Ai\Conversion\ConversionField;
use App\Services\Ai\Conversion\ConversionPreview;
use App\Services\MarketingService;
use Illuminate\Database\Eloquent\Model;

/**
 * پیشنهاد بازاریابی ← آیتم تقویم محتوا. کانال از متن پیشنهاد قابل‌اطمینان نیست؛ پیش‌فرض «سایر» و قابل‌انتخاب.
 * شاخص KPI فقط اگر کاربر شاخص را انتخاب کند و هدف مدل عدد صحیح مثبت باشد ثبت می‌شود؛ وگرنه KPI مدل در یادداشت می‌ماند.
 */
class CampaignItemConverter extends AbstractConverter
{
    public const KEY = 'campaign_item';

    public function __construct(private MarketingService $marketing) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('ai.review.target.campaign_item');
    }

    public function tab(): string
    {
        return 'marketing';
    }

    /** @return list<AiModule> */
    public function modules(): array
    {
        return [AiModule::Marketing];
    }

    public function supports(AiRecommendation $rec): bool
    {
        return in_array($rec->module, $this->modules(), true);
    }

    public function preview(AiRecommendation $rec, array $overrides = []): ConversionPreview
    {
        $data = $this->payload($rec, $overrides);
        $channelOptions = [];
        foreach (CampaignChannel::cases() as $case) {
            $channelOptions[$case->value] = $case->label();
        }
        $metricOptions = ['' => __('ai.review.none')];
        foreach (KpiMetric::cases() as $case) {
            $metricOptions[$case->value] = $case->label();
        }

        $warnings = [];
        if (! empty($rec->kpi['target']) && $data['kpi_metric'] === null) {
            $warnings[] = __('ai.review.warn_kpi_in_notes');
        }

        return new ConversionPreview(self::KEY, $this->label(), [
            $this->field('title', $this->fieldLabel('title'), $data['title'], null, $this->sourceOf($rec, 'title')),
            $this->field('phase', $this->fieldLabel('phase'), $data['phase'], $this->phase($rec)->label(), $this->sourceOf($rec, 'phase')),
            $this->field('channel', $this->fieldLabel('channel'), $data['channel'], CampaignChannel::from($data['channel'])->label(), ConversionField::SOURCE_DEFAULT, $channelOptions),
            $this->field('publish_at', $this->fieldLabel('publish_at'), $data['publish_at'], $this->dateDisplay($this->date($rec, 'suggested_start')), $this->sourceOf($rec, 'suggested_start', ConversionField::SOURCE_CODE)),
            $this->field('kpi_metric', $this->fieldLabel('kpi_metric'), $data['kpi_metric'] ?? '', $data['kpi_metric'] ? KpiMetric::from($data['kpi_metric'])->label() : '—', ConversionField::SOURCE_DEFAULT, $metricOptions),
            $this->field('kpi_target', $this->fieldLabel('kpi_target'), $data['kpi_target'], null, ConversionField::SOURCE_MODEL),
            $this->field('notes', $this->fieldLabel('notes'), $data['notes'], null, ConversionField::SOURCE_CODE),
        ], $warnings);
    }

    public function convert(AiRecommendation $rec, User $actor, array $overrides = []): Model
    {
        $data = $this->payload($rec, $overrides);

        // MarketingService بدون شاخص، هدف را رد می‌کند؛ پس کلیدها فقط وقتی شاخص هست می‌روند
        if ($data['kpi_metric'] === null) {
            unset($data['kpi_metric'], $data['kpi_target']);
        }

        return $this->marketing->createItem($rec->event, $actor, $data);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(AiRecommendation $rec, array $overrides): array
    {
        $channel = $this->chosen(
            $overrides,
            'channel',
            array_map(fn (CampaignChannel $c): string => $c->value, CampaignChannel::cases()),
            CampaignChannel::Other->value,
        );

        $metric = $this->chosen(
            $overrides,
            'kpi_metric',
            array_map(fn (KpiMetric $m): string => $m->value, KpiMetric::cases()),
            '',
        );

        $target = $rec->kpi['target'] ?? null;
        $target = is_string($target) && preg_match('/^\d{1,15}$/', trim($target)) === 1 && (int) trim($target) >= 1
            ? (int) trim($target)
            : null;

        $notes = $this->text($rec, 'action_description');
        if (! empty($rec->kpi['name'])) {
            $notes .= "\n\n" . __('ai.review.kpi_note', [
                'name' => (string) $rec->kpi['name'],
                'target' => (string) ($rec->kpi['target'] ?? '—'),
            ]);
        }

        return [
            'title' => mb_substr($this->text($rec, 'title'), 0, MarketingService::MAX_TITLE_LENGTH),
            'phase' => $this->phase($rec)->value,
            'channel' => (string) $channel,
            'publish_at' => $this->date($rec, 'suggested_start')?->toDateString(),
            'kpi_metric' => $metric === '' || $target === null ? null : (string) $metric,
            'kpi_target' => $target,
            'notes' => mb_substr($notes, 0, MarketingService::MAX_TEXT_LENGTH),
        ];
    }
}
