<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiApprovalStatus;
use App\Enums\AiFeedbackRating;
use App\Enums\RiskLevel;
use App\Enums\TaskPhase;
use App\Exceptions\AiConversionException;
use App\Exceptions\LimitExceededException;
use App\Models\AiRecommendation;
use App\Models\AiRecommendationConversion;
use App\Models\AiRecommendationFeedback;
use App\Models\User;
use App\Services\Ai\Conversion\ConverterRegistry;
use App\Support\LogsActivity;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Step 18A — بازبینی پیشنهادهای AI: تأیید / رد / ویرایش / به‌تعویق / تبدیل / بازخورد.
 *
 * مجوز در اینجا بررسی نمی‌شود (قاعده‌ی پروژه): صدا‌زننده باید `EventPolicy@useAiPlanner` را بررسی کند و
 * پیشنهاد را از همان رویداد بخواند. این سرویس قواعد داده را تضمین می‌کند:
 *  - هیچ تبدیلی بدون `approved` (و تیک متخصص برای `needs_expert_review`)؛
 *  - تبدیل idempotent (یکتا روی پیشنهاد+نوع هدف) و تراکنشی؛
 *  - بعد از تبدیل، وضعیت/ویرایش پیشنهاد قفل است (ردیابی منبع خراب نشود)؛
 *  - ویرایش مدیر فقط در `edited_payload` می‌نشیند و متن اصلی مدل دست‌نخورده می‌ماند.
 */
class RecommendationReviewService
{
    use LogsActivity;

    public const MAX_TITLE = 255;

    public const MAX_ACTION = 4000;

    public const MAX_COMMENT = 500;

    public function __construct(private ConverterRegistry $registry) {}

    // ------------------------------------------------------------ وضعیت

    /**
     * @throws AiConversionException
     */
    public function approve(AiRecommendation $rec, User $actor, bool $expertConfirmed = false): AiRecommendation
    {
        $this->assertNotConverted($rec);

        if ($rec->needs_expert_review && ! $expertConfirmed && $rec->expert_confirmed_at === null) {
            throw AiConversionException::expertConfirmationRequired();
        }

        $rec->forceFill([
            'approval_status' => AiApprovalStatus::Approved,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'expert_confirmed_at' => $rec->needs_expert_review
                ? ($rec->expert_confirmed_at ?? now())
                : null,
        ])->save();

        self::logActivity('ai.recommendation.approved', $rec, $rec->event_id, [
            'title' => $rec->title,
            'expert_confirmed' => $rec->needs_expert_review,
        ]);

        return $rec->refresh();
    }

    public function reject(AiRecommendation $rec, User $actor): AiRecommendation
    {
        return $this->setStatus($rec, $actor, AiApprovalStatus::Rejected, 'ai.recommendation.rejected');
    }

    public function defer(AiRecommendation $rec, User $actor): AiRecommendation
    {
        return $this->setStatus($rec, $actor, AiApprovalStatus::Deferred, 'ai.recommendation.deferred');
    }

    /** بازگشت به «در انتظار» (مثلاً رد/به‌تعویق‌افتاده دوباره بازبینی شود) */
    public function reopen(AiRecommendation $rec, User $actor): AiRecommendation
    {
        return $this->setStatus($rec, $actor, AiApprovalStatus::Pending, 'ai.recommendation.reopened');
    }

    /**
     * تأیید دسته‌ای با گام تأیید صریح. پیشنهادهای نیازمند متخصص فقط وقتی تأیید می‌شوند که uuid آن‌ها
     * در `$expertConfirmedUuids` باشد (تیک جدا برای هر کدام)؛ وگرنه رد می‌شوند و در گزارش می‌آیند.
     *
     * @param  iterable<AiRecommendation>  $recommendations
     * @param  list<string>  $expertConfirmedUuids
     * @return array{approved: list<string>, skipped: array<string, string>}
     *
     * @throws AiConversionException
     */
    public function approveMany(iterable $recommendations, User $actor, bool $confirmed, array $expertConfirmedUuids = []): array
    {
        if (! $confirmed) {
            throw AiConversionException::batchNotConfirmed();
        }

        $report = ['approved' => [], 'skipped' => []];

        foreach ($recommendations as $rec) {
            try {
                $this->approve($rec, $actor, in_array($rec->uuid, $expertConfirmedUuids, true));
                $report['approved'][] = $rec->uuid;
            } catch (AiConversionException $e) {
                $report['skipped'][$rec->uuid] = $e->getMessage();
            }
        }

        return $report;
    }

    // ------------------------------------------------------------ ویرایش

    /**
     * ویرایش مدیر پیش از تأیید. فقط فیلدهای `AiRecommendation::EDITABLE`. اگر پیشنهاد تأییدشده بود،
     * به «در انتظار» برمی‌گردد (تأییدِ مقدارِ ویرایش‌نشده نباید روی مقدار جدید بماند).
     *
     * @param  array<string, mixed>  $fields
     *
     * @throws AiConversionException
     */
    public function edit(AiRecommendation $rec, User $actor, array $fields): AiRecommendation
    {
        $this->assertNotConverted($rec);

        $payload = (array) $rec->edited_payload;

        foreach ($fields as $field => $raw) {
            if (! in_array($field, AiRecommendation::EDITABLE, true)) {
                throw AiConversionException::invalidEdit((string) $field);
            }

            $value = $this->normalize($field, $raw);

            if ($this->sameAsOriginal($rec, $field, $value)) {
                unset($payload[$field]);
            } else {
                $payload[$field] = $value;
            }
        }

        $this->assertDateOrder($rec, $payload);

        $attributes = ['edited_payload' => $payload === [] ? null : $payload];

        if ($rec->approval_status === AiApprovalStatus::Approved) {
            $attributes += [
                'approval_status' => AiApprovalStatus::Pending,
                'expert_confirmed_at' => null,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ];
        }

        $rec->forceFill($attributes)->save();

        self::logActivity('ai.recommendation.edited', $rec, $rec->event_id, [
            'fields' => array_keys($fields),
        ]);

        return $rec->refresh();
    }

    // ------------------------------------------------------------ تبدیل

    /**
     * @param  array<string, mixed>  $overrides  انتخاب‌های پیش‌نمایش (دسته، احتمال/اثر، کانال، …)
     *
     * @throws AiConversionException
     * @throws InvalidArgumentException  قواعد سرویس دامنه (مثلاً بودجه‌ی قفل‌شده)
     * @throws LimitExceededException
     */
    public function convert(AiRecommendation $rec, User $actor, string $targetKey, array $overrides = []): AiRecommendationConversion
    {
        $converter = $this->registry->get($targetKey);

        try {
            return DB::transaction(function () use ($rec, $actor, $converter, $overrides): AiRecommendationConversion {
                // قفل ردیف: دو تبدیل هم‌زمان یک پیشنهاد به یک هدف را سریالی می‌کند
                $locked = AiRecommendation::query()->whereKey($rec->id)->lockForUpdate()->firstOrFail();

                if ($locked->approval_status !== AiApprovalStatus::Approved) {
                    throw AiConversionException::notApproved();
                }

                if ($locked->needs_expert_review && $locked->expert_confirmed_at === null) {
                    throw AiConversionException::expertConfirmationRequired();
                }

                if (! $converter->supports($locked)) {
                    throw AiConversionException::converterUnsupported();
                }

                if ($locked->conversions()->where('target_type', $converter->key())->exists()) {
                    throw AiConversionException::alreadyConverted();
                }

                $target = $converter->convert($locked, $actor, $overrides);

                $conversion = AiRecommendationConversion::query()->create([
                    'ai_recommendation_id' => $locked->id,
                    'event_id' => $locked->event_id,
                    'target_type' => $converter->key(),
                    'target_id' => $target->getKey(),
                    'converted_by' => $actor->id,
                    'converted_at' => now(),
                ]);

                self::logActivity('ai.recommendation.converted', $locked, $locked->event_id, [
                    'target_type' => $converter->key(),
                    'target_id' => $target->getKey(),
                ]);

                return $conversion;
            });
        } catch (UniqueConstraintViolationException) {
            // مسابقه‌ی هم‌زمان که از قفل ردیف هم رد شد؛ قید یکتای دیتابیس آخرین سد است
            throw AiConversionException::alreadyConverted();
        }
    }

    /**
     * تبدیل دسته‌ای با «گزارش جزئی»: هر پیشنهاد تراکنش جدا دارد؛ شکست یکی بقیه را برنمی‌گرداند و
     * نتیجه‌ی هر کدام در گزارش می‌آید. `$targetKey` خالی = اولین تبدیل‌گر پشتیبان که هنوز اعمال نشده.
     *
     * @param  iterable<AiRecommendation>  $recommendations  به ترتیب نمایش (position)
     * @return array{converted: array<string, string>, failed: array<string, string>}  uuid ← کلید هدف / پیام خطا
     */
    public function convertMany(iterable $recommendations, User $actor, ?string $targetKey = null): array
    {
        $report = ['converted' => [], 'failed' => []];

        foreach ($recommendations as $rec) {
            try {
                $key = $targetKey ?? $this->defaultTargetKey($rec);

                if ($key === null) {
                    throw AiConversionException::converterUnsupported();
                }

                $this->convert($rec, $actor, $key);
                $report['converted'][$rec->uuid] = $key;
            } catch (AiConversionException|InvalidArgumentException|LimitExceededException $e) {
                $report['failed'][$rec->uuid] = $e->getMessage();
            }
        }

        return $report;
    }

    /** اولین تبدیل‌گر پشتیبان که این پیشنهاد هنوز به آن تبدیل نشده */
    public function defaultTargetKey(AiRecommendation $rec): ?string
    {
        $done = $this->registry->convertedKeys($rec);

        foreach (array_keys($this->registry->forRecommendation($rec)) as $key) {
            if (! in_array($key, $done, true)) {
                return $key;
            }
        }

        return null;
    }

    // ------------------------------------------------------------ بازخورد

    public function feedback(AiRecommendation $rec, User $user, AiFeedbackRating $rating, ?string $comment = null): AiRecommendationFeedback
    {
        $comment = $comment === null ? null : trim($comment);

        if ($comment !== null && mb_strlen($comment) > self::MAX_COMMENT) {
            $comment = mb_substr($comment, 0, self::MAX_COMMENT);
        }

        return AiRecommendationFeedback::query()->updateOrCreate(
            ['ai_recommendation_id' => $rec->id, 'user_id' => $user->id],
            ['rating' => $rating, 'comment' => $comment === '' ? null : $comment],
        );
    }

    // ------------------------------------------------------------ داخلی

    private function setStatus(AiRecommendation $rec, User $actor, AiApprovalStatus $status, string $action): AiRecommendation
    {
        $this->assertNotConverted($rec);

        $rec->forceFill([
            'approval_status' => $status,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'expert_confirmed_at' => null,
        ])->save();

        self::logActivity($action, $rec, $rec->event_id, ['title' => $rec->title]);

        return $rec->refresh();
    }

    private function assertNotConverted(AiRecommendation $rec): void
    {
        if ($rec->conversions()->exists()) {
            throw AiConversionException::locked();
        }
    }

    /**
     * @throws AiConversionException
     */
    private function normalize(string $field, mixed $raw): mixed
    {
        switch ($field) {
            case 'title':
                $value = trim((string) $raw);
                if ($value === '' || mb_strlen($value) > self::MAX_TITLE) {
                    throw AiConversionException::invalidEdit($field);
                }

                return $value;

            case 'action_description':
                $value = trim((string) $raw);
                if ($value === '' || mb_strlen($value) > self::MAX_ACTION) {
                    throw AiConversionException::invalidEdit($field);
                }

                return $value;

            case 'phase':
                return TaskPhase::tryFrom((string) $raw)?->value
                    ?? throw AiConversionException::invalidEdit($field);

            case 'risk_level':
                return RiskLevel::tryFrom((string) $raw)?->value
                    ?? throw AiConversionException::invalidEdit($field);

            case 'suggested_start':
            case 'suggested_due':
                if ($raw === null || $raw === '') {
                    return null;
                }

                try {
                    return Carbon::parse((string) $raw)->toDateString();
                } catch (Throwable) {
                    throw AiConversionException::invalidEdit($field);
                }

            case 'estimated_cost':
                if ($raw === null || $raw === '') {
                    return null;
                }

                if (is_string($raw) && preg_match('/^\d{1,16}$/', trim($raw)) === 1) {
                    $raw = (int) trim($raw);
                }

                if (! is_int($raw) || $raw < 0 || $raw > Money::maxAmount()) {
                    throw AiConversionException::invalidEdit($field);
                }

                return $raw;
        }

        throw AiConversionException::invalidEdit($field);
    }

    private function sameAsOriginal(AiRecommendation $rec, string $field, mixed $value): bool
    {
        $original = $rec->getAttribute($field);

        if ($original instanceof CarbonInterface) {
            $original = $original->toDateString();
        } elseif ($original instanceof \BackedEnum) {
            $original = $original->value;
        }

        return $original === $value;
    }

    /**
     * @param  array<string, mixed>  $payload  ویرایش‌های ادغام‌شده
     */
    private function assertDateOrder(AiRecommendation $rec, array $payload): void
    {
        $start = array_key_exists('suggested_start', $payload) ? $payload['suggested_start'] : $rec->suggested_start?->toDateString();
        $due = array_key_exists('suggested_due', $payload) ? $payload['suggested_due'] : $rec->suggested_due?->toDateString();

        if ($start !== null && $due !== null && $due < $start) {
            throw AiConversionException::invalidEdit('suggested_due');
        }
    }
}
