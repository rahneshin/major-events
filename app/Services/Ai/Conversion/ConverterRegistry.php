<?php

declare(strict_types=1);

namespace App\Services\Ai\Conversion;

use App\Exceptions\AiConversionException;
use App\Models\AiRecommendation;
use InvalidArgumentException;

/**
 * رجیستری تبدیل‌گرها؛ فقط از فهرست `config('ai.converters')` می‌خواند.
 */
class ConverterRegistry
{
    /** @var array<string, RecommendationConverter>|null */
    private ?array $resolved = null;

    /**
     * @param  list<class-string<RecommendationConverter>>|null  $classes  null = از کانفیگ
     */
    public function __construct(private ?array $classes = null) {}

    /** @return array<string, RecommendationConverter> کلید ← تبدیل‌گر */
    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $resolved = [];

        foreach ($this->classes ?? (array) config('ai.converters', []) as $class) {
            $converter = app($class);

            if (! $converter instanceof RecommendationConverter) {
                throw new InvalidArgumentException($class . ' must implement ' . RecommendationConverter::class);
            }

            if (isset($resolved[$converter->key()])) {
                throw new InvalidArgumentException('Duplicate converter key: ' . $converter->key());
            }

            $resolved[$converter->key()] = $converter;
        }

        return $this->resolved = $resolved;
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /** @throws AiConversionException */
    public function get(string $key): RecommendationConverter
    {
        return $this->all()[$key] ?? throw AiConversionException::converterUnknown($key);
    }

    /**
     * تبدیل‌گرهای مناسب این پیشنهاد (به ترتیب فهرست کانفیگ؛ اولی پیش‌فرض است).
     *
     * @return array<string, RecommendationConverter>
     */
    public function forRecommendation(AiRecommendation $rec): array
    {
        return array_filter(
            $this->all(),
            fn (RecommendationConverter $converter): bool => $converter->supports($rec),
        );
    }

    /** کلید‌های هدفی که این پیشنهاد قبلاً به آن‌ها تبدیل شده است */
    public function convertedKeys(AiRecommendation $rec): array
    {
        return $rec->conversions()->pluck('target_type')->all();
    }
}
