<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Embedding;

use App\Services\Knowledge\Contracts\EmbeddingClient;
use App\Support\Knowledge\VectorLiteral;
use Illuminate\Support\Facades\DB;

/** Embedding دسته‌ایِ chunkهایی که هنوز (یا با مدل دیگری) embed نشده‌اند. */
final class ChunkEmbedder
{
    public function __construct(private readonly EmbeddingClient $client) {}

    public static function input(?string $heading, string $text): string
    {
        return ($heading !== null && $heading !== '' ? $heading . "\n" : '') . $text;
    }

    /** @return int تعداد chunk embed‌شده */
    public function embedPending(?int $sourceId = null, int $limit = 0): int
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new EmbeddingException('pgvector_required');
        }

        $model = $this->client->model();
        $batch = max(1, (int) config('retrieval.embedding.batch_size', 16));
        $total = 0;

        while (true) {
            $rows = DB::table('knowledge_chunks')
                ->select('id', 'heading_path', 'text')
                ->when($sourceId !== null, fn ($query) => $query->where('knowledge_source_id', $sourceId))
                ->where(function ($query) use ($model) {
                    $query->whereNull('embedded_at')->orWhere('embedding_model', '!=', $model);
                })
                ->orderBy('id')
                ->limit($batch)
                ->get();

            if ($rows->isEmpty()) {
                break;
            }

            $vectors = $this->client->embed(
                $rows->map(fn ($row) => self::input($row->heading_path, (string) $row->text))->values()->all(),
                'passage',
            );

            foreach ($rows->values() as $i => $row) {
                DB::update(
                    'UPDATE knowledge_chunks SET embedding = ?::vector, embedding_model = ?, embedded_at = ? WHERE id = ?',
                    [VectorLiteral::from($vectors[$i]), $model, now()->toDateTimeString(), $row->id],
                );
            }

            $total += $rows->count();

            if ($limit > 0 && $total >= $limit) {
                break;
            }
        }

        return $total;
    }
}
