<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\KnowledgePage;
use App\Models\KnowledgeSource;
use App\Observers\KnowledgePageIndexObserver;
use App\Observers\KnowledgeSourceIndexObserver;
use Illuminate\Support\ServiceProvider;

class KnowledgeIndexServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        KnowledgeSource::observe(KnowledgeSourceIndexObserver::class);
        KnowledgePage::observe(KnowledgePageIndexObserver::class);
    }
}
