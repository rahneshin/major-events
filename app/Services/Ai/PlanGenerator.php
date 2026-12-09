<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiModule;
use App\Enums\AiPlanStatus;
use App\Models\AiCallLog;
use App\Models\AiPlan;
use App\Models\AiRecommendation;
use App\Models\Event;
use App\Models\User;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Llm\LlmException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * مجری یک AiPlan: برای هر ماژول به‌ترتیب «بازیابی ← ساخت پرامپت ← فراخوانی مدل ← اعتبارسنجی Schema ←
 * کنترل پس از تولید ← ذخیره» را انجام می‌دهد. شکست یک ماژول بقیه را نمی‌شکند؛ نتیجه‌ی هر ماژول
 * بلافاصله ذخیره می‌شود. همه‌ی پیشنهادها `pending` ساخته می‌شوند؛ هیچ Task/بودجه/ریسکی ساخته نمی‌شود (Step 18).
 */
final class PlanGenerator
{
    public function __construct(
        private readonly LlmClient $llm,
        private readonly EvidenceCollector $collector,
        private readonly PromptComposer $composer,
        private readonly RecommendationChecker $checker,
    ) {}

    public function generate(AiPlan $plan): AiPlan
    {
        $plan->loadMissing(['event', 'creator']);

        // idempotent: طرحِ تمام‌شده دوباره اجرا نمی‌شود
        if (! $plan->status->isActive()) {
            return $plan;
        }

        $event = $plan->event;
        $user = $plan->creator;

        if ($event === null || $user === null) {
            return $this->fail($plan, 'plan_context_missing');
        }

        if (! $this->llm->isConfigured()) {
            return $this->fail($plan, 'ai_not_configured');
        }

        $plan->update([
            'status' => AiPlanStatus::Running,
            'started_at' => now(),
            'provider' => $this->llm->provider(),
            'model' => $this->llm->model(),
        ]);

        $snapshot = (array) $plan->input_snapshot;
        $profile = (array) ($snapshot['profile'] ?? []);
        $answers = array_map('strval', (array) ($snapshot['answers'] ?? []));

        $summaries = [];
        $warnings = [];
        $components = [];
        $tokens = 0;
        $cost = 0.0;
        $hasCost = false;
        $okCount = 0;
        $lastError = null;
        $modelName = null;

        foreach ($plan->moduleEnums() as $module) {
            try {
                $result = $this->runModule($plan, $event, $user, $module, $profile, $answers);
            } catch (Throwable $e) {
                report($e);
                $warnings[] = $module->value . ':module_failed';
                $lastError = 'module_failed';

                continue;
            }

            $tokens += $result['tokens'];
            $cost += $result['cost'];
            $hasCost = $hasCost || $result['has_cost'];
            $components[$module->value] = $result['components'];
            $modelName ??= $result['model'];

            foreach ($result['warnings'] as $warning) {
                $warnings[] = $module->value . ':' . $warning;
            }

            if ($result['checked'] === null) {
                $warnings[] = $module->value . ':failed:' . $result['error'];
                $lastError = $result['error'];

                continue;
            }

            $this->persist($plan, $event, $result['checked']);
            $summaries[$module->value] = $result['checked']->summary;
            $okCount++;
        }

        $plan->update([
            'status' => $okCount > 0 ? AiPlanStatus::Completed : AiPlanStatus::Failed,
            'module_summaries' => $summaries === [] ? null : $summaries,
            'warnings' => $warnings === [] ? null : $warnings,
            'prompt_version' => 'pc-' . substr(sha1((string) json_encode($components)), 0, 12),
            'model' => $modelName ?? $plan->model,
            'tokens' => $tokens,
            'cost' => $hasCost ? round($cost, 4) : null,
            'error' => $okCount > 0 ? null : mb_substr((string) ($lastError ?? 'no_result'), 0, 300),
            'finished_at' => now(),
        ]);

        return $plan->refresh();
    }

    /**
     * @param  array<string, mixed>  $profile
     * @param  array<string, string>  $answers
     * @return array{checked: ?CheckedOutput, error: string, tokens: int, cost: float, has_cost: bool, warnings: list<string>, components: array<string, int>, model: ?string}
     */
    private function runModule(AiPlan $plan, Event $event, User $user, AiModule $module, array $profile, array $answers): array
    {
        $evidence = $this->collector->collect($user, $event, $module, $profile);
        $prompt = $this->composer->compose($module, $profile, $answers, $evidence);
        $request = $prompt->toRequest((int) config('ai.max_output_tokens', 6000), $this->temperature());
        $byChunk = $evidence->byChunkId();

        $warnings = [];

        if ($evidence->error !== null) {
            $warnings[] = $evidence->error;
        } elseif ($evidence->items === []) {
            $warnings[] = 'no_evidence';
        }

        if ($evidence->excluded > 0) {
            $warnings[] = 'excluded_chunks:' . $evidence->excluded;
        }

        $maxAttempts = max(1, (int) config('ai.max_attempts', 2));
        $checked = null;
        $error = 'unknown';
        $tokens = 0;
        $cost = 0.0;
        $hasCost = false;
        $model = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $this->consumeQuota($plan);
            $started = microtime(true);

            try {
                $response = $this->llm->generate($request);
            } catch (LlmException $e) {
                $this->log($plan, $user, $prompt, $attempt, 'failed', 0, 0, null, $started, $evidence, 0, $e->getMessage());
                $error = $e->reason;

                if (! $e->isRetryable() || $attempt === $maxAttempts) {
                    break;
                }

                $this->pause();

                continue;
            }

            $model ??= $response->model;
            $tokens += $response->inputTokens + $response->outputTokens;
            $callCost = $this->cost($response->inputTokens, $response->outputTokens);
            $cost += (float) $callCost;
            $hasCost = $hasCost || $callCost !== null;

            $errors = OutputSchema::errors($response->data);

            if ($errors !== []) {
                $this->log($plan, $user, $prompt, $attempt, 'invalid_output', $response->inputTokens, $response->outputTokens, $callCost, $started, $evidence, 0, implode('; ', array_slice($errors, 0, 3)));
                $error = 'invalid_output';
                $request = $request->withUser($prompt->user . "\n\n" . $this->correction($errors));

                continue;
            }

            $checked = $this->checker->check($response->data, $module, $event, $byChunk);
            $this->log($plan, $user, $prompt, $attempt, 'success', $response->inputTokens, $response->outputTokens, $callCost, $started, $evidence, $checked->rejectedRefs, null);

            break;
        }

        return [
            'checked' => $checked,
            'error' => $error,
            'tokens' => $tokens,
            'cost' => $cost,
            'has_cost' => $hasCost,
            'warnings' => [...$warnings, ...($checked?->warnings ?? [])],
            'components' => $prompt->components,
            'model' => $model,
        ];
    }

    private function persist(AiPlan $plan, Event $event, CheckedOutput $checked): void
    {
        DB::transaction(function () use ($plan, $event, $checked): void {
            foreach ($checked->recommendations as $attributes) {
                AiRecommendation::query()->create($attributes + [
                    'ai_plan_id' => $plan->id,
                    'event_id' => $event->id,
                ]);
            }
        });
    }

    private function consumeQuota(AiPlan $plan): void
    {
        if ($plan->quota_consumed_at === null) {
            $plan->forceFill(['quota_consumed_at' => now()])->save();
        }
    }

    private function fail(AiPlan $plan, string $error): AiPlan
    {
        $plan->update([
            'status' => AiPlanStatus::Failed,
            'error' => $error,
            'finished_at' => now(),
        ]);

        return $plan->refresh();
    }

    private function temperature(): ?float
    {
        $value = config('ai.temperature');

        return $value === null ? null : (float) $value;
    }

    private function pause(): void
    {
        $ms = (int) config('ai.retry_delay_ms', 1500);

        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }

    /** @param  list<string>  $errors */
    private function correction(array $errors): string
    {
        return "# اصلاح لازم\nخروجی قبلی با ساختار تعریف‌شده سازگار نبود. دوباره و فقط مطابق ساختار تولید کن. خطاها:\n- "
            . implode("\n- ", array_slice($errors, 0, 8));
    }

    private function cost(int $inputTokens, int $outputTokens): ?string
    {
        $inputPrice = config('ai.pricing.input_per_mtok');
        $outputPrice = config('ai.pricing.output_per_mtok');

        if ($inputPrice === null || $inputPrice === '' || $outputPrice === null || $outputPrice === '') {
            return null;
        }

        return number_format(($inputTokens * (float) $inputPrice + $outputTokens * (float) $outputPrice) / 1_000_000, 4, '.', '');
    }

    private function log(
        AiPlan $plan,
        User $user,
        ComposedPrompt $prompt,
        int $attempt,
        string $status,
        int $inputTokens,
        int $outputTokens,
        ?string $cost,
        float $started,
        EvidenceSet $evidence,
        int $rejectedRefs,
        ?string $error,
    ): void {
        try {
            AiCallLog::query()->create([
                'ai_plan_id' => $plan->id,
                'user_id' => $user->id,
                'event_id' => $plan->event_id,
                'module' => $prompt->module->value,
                'provider' => $this->llm->provider(),
                'model' => $this->llm->model(),
                'prompt_version' => 'pc-' . substr(sha1((string) json_encode($prompt->components)), 0, 12),
                'prompt_hash' => $prompt->hash,
                'attempt' => $attempt,
                'status' => $status,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
                'cost' => $cost,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000),
                'evidence' => $evidence->summary(),
                'rejected_refs' => $rejectedRefs,
                'excluded_chunks' => $evidence->excluded,
                'error' => $error !== null ? mb_substr($error, 0, 300) : null,
            ]);
        } catch (Throwable $e) {
            report($e); // خطای لاگ هرگز تولید را نمی‌شکند
        }
    }
}
