<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Embedding;

use App\Services\Knowledge\Contracts\EmbeddingClient;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Embedding از طریق سرویس Python (`knowledge-extractor/embedder.py`).
 * قرارداد POST /embed: { "texts": [...], "kind": "passage|query" } ←
 * { "model": "...", "dimensions": N, "embeddings": [[...], ...] }
 */
final class HttpEmbeddingClient implements EmbeddingClient
{
    public function embed(array $texts, string $kind = 'passage'): array
    {
        if ($texts === []) {
            return [];
        }

        $config = (array) config('retrieval.embedding.http');
        $url = rtrim((string) ($config['url'] ?? ''), '/');

        if ($url === '') {
            throw new EmbeddingException('embedder_unavailable');
        }

        $batchSize = max(1, (int) config('retrieval.embedding.batch_size', 16));
        $expected = $this->dimensions();
        $vectors = [];

        foreach (array_chunk(array_values($texts), $batchSize) as $part) {
            try {
                $request = Http::timeout((int) ($config['timeout'] ?? 120))->acceptJson()->asJson();

                if (filled($config['token'] ?? null)) {
                    $request = $request->withToken((string) $config['token']);
                }

                $response = $request->post($url . '/embed', ['texts' => $part, 'kind' => $kind]);
            } catch (Throwable $e) {
                throw new EmbeddingException('embedder_unavailable', 0, $e);
            }

            if (! $response->successful()) {
                throw new EmbeddingException('embedder_failed:' . $response->status());
            }

            $data = $response->json();
            $rows = is_array($data) ? ($data['embeddings'] ?? null) : null;

            if (! is_array($rows) || count($rows) !== count($part)) {
                throw new EmbeddingException('embedder_bad_response');
            }

            foreach ($rows as $row) {
                if (! is_array($row) || count($row) !== $expected) {
                    throw new EmbeddingException('embedder_dimension_mismatch');
                }

                $vectors[] = array_map('floatval', array_values($row));
            }
        }

        return $vectors;
    }

    public function model(): string
    {
        return (string) config('retrieval.embedding.model');
    }

    public function dimensions(): int
    {
        return (int) config('retrieval.embedding.dimensions', 1024);
    }
}
