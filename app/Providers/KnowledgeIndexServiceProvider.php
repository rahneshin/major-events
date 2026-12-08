<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\KnowledgePage;
use App\Models\KnowledgeSource;
use App\Observers\KnowledgePageIndexObserver;
use App\Observers\KnowledgeSourceIndexObserver;
use App\Services\Knowledge\Contracts\EmbeddingClient;
use App\Services\Knowledge\Embedding\FakeEmbeddingClient;
use App\Services\Knowledge\Embedding\HttpEmbeddingClient;
use Illuminate\Support\ServiceProvider;

class KnowledgeIndexServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EmbeddingClient::class, fn () => match (config('retrieval.embedding.driver')) {
            'fake' => new FakeEmbeddingClient,
            default => new HttpEmbeddingClient,
        });
    }

    public function boot(): void
    {
        KnowledgeSource::observe(KnowledgeSourceIndexObserver::class);
        KnowledgePage::observe(KnowledgePageIndexObserver::class);
    }
}
