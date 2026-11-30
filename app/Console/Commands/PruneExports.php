<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ExportService;
use Illuminate\Console\Command;

class PruneExports extends Command
{
    protected $signature = 'exports:prune';

    protected $description = 'Delete expired export files, old failed exports and mark stuck ones as failed.';

    public function handle(ExportService $service): int
    {
        $result = $service->prune();

        $this->info(sprintf(
            'Exports pruned — expired: %d, failed: %d, stuck marked failed: %d.',
            $result['expired'],
            $result['failed'],
            $result['stuck'],
        ));

        return self::SUCCESS;
    }
}
