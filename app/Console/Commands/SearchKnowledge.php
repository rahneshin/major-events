<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Knowledge\Retrieval\RetrievalRequest;
use App\Services\Knowledge\Retrieval\RetrievalService;
use Illuminate\Console\Command;

class SearchKnowledge extends Command
{
    protected $signature = 'knowledge:search {query : متن جست‌وجو} {--user= : شناسه‌ی کاربر (برای رعایت tenant)} {--limit=5}';

    protected $description = 'آزمون سریع بازیابی دانش از خط فرمان (همان قواعد دسترسی کاربر)';

    public function handle(RetrievalService $retrieval): int
    {
        $user = User::query()->find((int) $this->option('user'));

        if ($user === null) {
            $this->error('گزینه‌ی --user=ID لازم است (جست‌وجو همیشه با دسترسی یک کاربر انجام می‌شود).');

            return self::INVALID;
        }

        $results = $retrieval->retrieve($user, new RetrievalRequest((string) $this->argument('query'), (int) $this->option('limit')));

        if ($results === []) {
            $this->warn('نتیجه‌ای پیدا نشد.');

            return self::SUCCESS;
        }

        foreach ($results as $i => $evidence) {
            $this->line(sprintf(
                '#%d  %.4f  [%s] %s — %s (ص %d–%d)  v=%s t=%s',
                $i + 1,
                $evidence->score,
                $evidence->authority ?? '?',
                $evidence->sourceTitle,
                $evidence->heading ?? '-',
                $evidence->pageStart,
                $evidence->pageEnd,
                $evidence->vectorRank ?? '-',
                $evidence->textRank ?? '-',
            ));
            $this->line('    ' . mb_substr(str_replace("\n", ' ', $evidence->text), 0, 140));
        }

        return self::SUCCESS;
    }
}
