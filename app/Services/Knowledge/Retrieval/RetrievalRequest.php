<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Retrieval;

final class RetrievalRequest
{
    /**
     * @param  list<string>  $authorities  مثلاً ['A','B']؛ خالی = همه
     * @param  list<string>  $topics  کلید موضوع‌ها (۱۳ فصل)؛ خالی = همه
     */
    public function __construct(
        public readonly string $query,
        public readonly int $limit = 8,
        public readonly ?string $language = null,
        public readonly ?string $jurisdiction = null,
        public readonly array $authorities = [],
        public readonly array $topics = [],
        public readonly bool $includeExpired = false,
    ) {}

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return array_filter([
            'language' => $this->language,
            'jurisdiction' => $this->jurisdiction,
            'authorities' => $this->authorities ?: null,
            'topics' => $this->topics ?: null,
            'include_expired' => $this->includeExpired ?: null,
            'limit' => $this->limit,
        ], fn ($value) => $value !== null);
    }
}
