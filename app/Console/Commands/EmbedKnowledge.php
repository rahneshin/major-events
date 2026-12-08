<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Knowledge\Embedding\ChunkEmbedder;
use Illuminate\Console\Command;

class EmbedKnowledge extends Command
{
    protected $signature = 'knowledge:embed {--source= : شناسه‌ی عددی منبع} {--limit=0 : حداکثر تعداد chunk}';

    protected $description = 'Embedding chunkهای پایگاه دانش که هنوز vector ندارند';

    public function handle(ChunkEmbedder $embedder): int
    {
        $source = $this->option('source');
        $count = $embedder->embedPending($source !== null ? (int) $source : null, (int) $this->option('limit'));

        $this->info($count . ' chunk embed شد.');

        return self::SUCCESS;
    }
}
