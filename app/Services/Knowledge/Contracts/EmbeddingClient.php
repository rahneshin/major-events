<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Contracts;

interface EmbeddingClient
{
    /**
     * @param  list<string>  $texts
     * @param  'passage'|'query'  $kind
     * @return list<list<float>>
     */
    public function embed(array $texts, string $kind = 'passage'): array;

    public function model(): string;

    public function dimensions(): int;
}
