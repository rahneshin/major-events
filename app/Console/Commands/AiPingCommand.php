<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Llm\LlmException;
use App\Services\Ai\Llm\LlmRequest;
use Illuminate\Console\Command;

class AiPingCommand extends Command
{
    protected $signature = 'ai:ping';

    protected $description = 'بررسی اتصال به مدل AI (یک فراخوانی بسیار کوچک؛ هزینه‌ی ناچیز)';

    public function handle(LlmClient $llm): int
    {
        $this->line('درایور: ' . config('ai.driver') . ' | ارائه‌دهنده: ' . $llm->provider() . ' | مدل: ' . $llm->model());

        if (! $llm->isConfigured()) {
            $this->error('تنظیم نشده است (کلید API یا مدل خالی است).');

            return self::FAILURE;
        }

        $started = microtime(true);

        try {
            $response = $llm->generate(new LlmRequest(
                system: 'Reply only through the structured output.',
                user: 'Set ok to true.',
                schemaName: 'ping',
                schema: ['type' => 'object', 'required' => ['ok'], 'properties' => ['ok' => ['type' => 'boolean']]],
                maxTokens: 50,
            ));
        } catch (LlmException $e) {
            $this->error('ناموفق: ' . $e->reason . ' — ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'موفق | ok=%s | توکن ورودی/خروجی: %d/%d | %d ms',
            json_encode($response->data['ok'] ?? null),
            $response->inputTokens,
            $response->outputTokens,
            (int) round((microtime(true) - $started) * 1000),
        ));

        return self::SUCCESS;
    }
}
