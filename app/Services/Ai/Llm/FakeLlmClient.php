<?php

declare(strict_types=1);

namespace App\Services\Ai\Llm;

use App\Services\Ai\Contracts\LlmClient;
use Closure;

/**
 * مدل ساختگی برای تست و توسعه‌ی بدون کلید API.
 * پاسخ‌ها را می‌شود پشت‌سرهم با push() صف کرد؛ صف که خالی شد، خروجی آزمایشیِ معتبر برمی‌گردد.
 * هر درخواست در `$requests` ثبت می‌شود تا تست بتواند پرامپت واقعی را بررسی کند.
 */
final class FakeLlmClient implements LlmClient
{
    /** @var list<LlmRequest> */
    public array $requests = [];

    /** @var list<array<string, mixed>|Closure|LlmException> */
    private array $queue = [];

    public function __construct(private readonly bool $configured = true) {}

    /** @param  array<string, mixed>|Closure|LlmException  $item  Closure(LlmRequest): array */
    public function push(array|Closure|LlmException $item): self
    {
        $this->queue[] = $item;

        return $this;
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function provider(): string
    {
        return 'fake';
    }

    public function model(): string
    {
        return 'fake-model';
    }

    public function generate(LlmRequest $request): LlmResponse
    {
        $this->requests[] = $request;

        $item = array_shift($this->queue);

        if ($item instanceof LlmException) {
            throw $item;
        }

        $data = match (true) {
            $item === null => $this->defaultFor($request),
            $item instanceof Closure => $item($request),
            default => $item,
        };

        return new LlmResponse(
            data: $data,
            rawText: (string) json_encode($data, JSON_UNESCAPED_UNICODE),
            inputTokens: 1000,
            outputTokens: 500,
            model: $this->model(),
            stopReason: 'end_turn',
        );
    }

    /** @return array<string, mixed> */
    private function defaultFor(LlmRequest $request): array
    {
        $module = (string) ($request->meta['module'] ?? 'strategy');

        return [
            'summary' => 'خروجی آزمایشی (Fake) برای ماژول ' . $module . '؛ این متن را مدل واقعی تولید نکرده است.',
            'known_facts' => [],
            'assumptions' => ['این خروجی فقط برای آزمایش رابط است.'],
            'information_gaps' => [],
            'recommendations' => [[
                'local_id' => 'R1',
                'title' => 'پیشنهاد آزمایشی ' . $module,
                'rationale' => 'این پیشنهاد برای دیدن رابط ساخته شده و ارزش کارشناسی ندارد.',
                'goal_link' => null,
                'action_description' => 'برای دریافت پیشنهاد واقعی، AI_DRIVER و کلید API را در تنظیمات محیط فعال کنید.',
                'target_group' => null,
                'owner_role' => 'مدیر رویداد',
                'phase' => 'pre',
                'start_offset_days' => -30,
                'due_offset_days' => -20,
                'depends_on' => [],
                'resource_requirements' => null,
                'estimated_cost_rial' => null,
                'cost_basis' => null,
                'risk_level' => 'low',
                'kpi' => ['name' => 'آزمایشی', 'measure' => '—', 'target' => '—'],
                'assumptions' => [],
                'evidence_status' => 'design_suggestion',
                'evidence_refs' => [],
                'needs_expert_review' => false,
                'expert_review_reason' => null,
            ]],
        ];
    }
}
