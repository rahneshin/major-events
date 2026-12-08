<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ExportFormat;
use App\Enums\ExportReportType;
use App\Enums\ExportStatus;
use App\Exceptions\ExportNotAllowedException;
use App\Jobs\GenerateExport;
use App\Models\BudgetLine;
use App\Models\Event;
use App\Models\GeneratedExport;
use App\Models\Risk;
use App\Models\Task;
use App\Models\User;
use App\Services\Export\Renderers\DocxRenderer;
use App\Services\Export\Renderers\PdfRenderer;
use App\Services\Export\Renderers\ReportRenderer;
use App\Services\Export\Renderers\XlsxRenderer;
use App\Services\Export\ReportBuilder;
use App\Support\Money;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Step 14 — خروجی PDF / Excel / Word.
 *
 *  - دسترسی: هر گزارش همان Policy تب خودش را دارد (برنامه ← view، وظایف ← TaskPolicy@viewAny،
 *    بودجه ← viewSummary [ریز فقط manage]، ریسک ← viewRegister).
 *  - طرح: PDF برای همه (`export_pdf`)، Excel/Word فقط وقتی طرح `export_excel`/`export_word` دارد
 *    (سازمانی `*`)، لوگو فقط با `export_branding`.
 *  - تولید در Job (یا inline در local)؛ فایل روی دیسک خصوصی؛ دانلود فقط با لینک امضاشده‌ی موقت.
 */
class ExportService
{
    public function __construct(
        private readonly ReportBuilder $builder,
        private readonly EntitlementService $entitlements,
    ) {}

    // ---------------------------------------------------------------- access

    /** @return list<ExportFormat> */
    public function availableFormats(User $user): array
    {
        return array_values(array_filter(
            ExportFormat::cases(),
            fn (ExportFormat $format): bool => $this->entitlements->can($user, $format->feature()),
        ));
    }

    public function canExport(User $user, Event $event, ExportReportType $type): bool
    {
        return match ($type) {
            ExportReportType::Program => $user->can('view', $event),
            ExportReportType::Tasks => $user->can('viewAny', [Task::class, $event]),
            ExportReportType::Budget => $user->can('viewSummary', [BudgetLine::class, $event]),
            ExportReportType::Risks => $user->can('viewRegister', [Risk::class, $event]),
        };
    }

    /** @return list<ExportReportType> */
    public function availableReports(User $user, Event $event): array
    {
        return array_values(array_filter(
            ExportReportType::cases(),
            fn (ExportReportType $type): bool => $this->canExport($user, $event, $type),
        ));
    }

    /**
     * @throws ExportNotAllowedException
     */
    public function assertAllowed(User $actor, Event $event, ExportReportType $type, ExportFormat $format): void
    {
        if (! $this->canExport($actor, $event, $type)) {
            throw ExportNotAllowedException::forbidden();
        }

        if (! $this->entitlements->can($actor, $format->feature())) {
            throw ExportNotAllowedException::planDoesNotInclude($format->label());
        }
    }

    // --------------------------------------------------------------- request

    /**
     * @param  array<string, mixed>  $options  unit: rial|toman · tasks_scope: all|open · risks_scope: active|all
     *
     * @throws ExportNotAllowedException
     */
    public function request(Event $event, User $actor, ExportReportType $type, ExportFormat $format, array $options = []): GeneratedExport
    {
        $this->assertAllowed($actor, $event, $type, $format);

        $recent = GeneratedExport::query()
            ->where('user_id', $actor->id)
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($recent >= (int) config('exports.requests_per_hour', 20)) {
            throw ExportNotAllowedException::rateLimited();
        }

        $export = GeneratedExport::query()->create([
            'event_id' => $event->id,
            'user_id' => $actor->id,
            'report' => $type->value,
            'format' => $format->value,
            'status' => ExportStatus::Pending->value,
            'options' => $this->cleanOptions($options),
            'disk' => (string) config('exports.disk', 'local'),
        ]);

        if (config('exports.run_inline')) {
            GenerateExport::dispatchSync($export);
        } else {
            GenerateExport::dispatch($export)->afterCommit();
        }

        return $export->refresh();
    }

    /**
     * فقط کلیدها و مقدارهای شناخته‌شده ذخیره می‌شوند (ورودی کاربر مستقیم به builder نمی‌رسد).
     *
     * @param  array<string, mixed>  $options
     * @return array{unit: string, tasks_scope: string, risks_scope: string}
     */
    private function cleanOptions(array $options): array
    {
        return [
            'unit' => Money::normalizeUnit(is_string($options['unit'] ?? null) ? $options['unit'] : null),
            'tasks_scope' => ($options['tasks_scope'] ?? 'all') === 'open' ? 'open' : 'all',
            'risks_scope' => ($options['risks_scope'] ?? 'active') === 'all' ? 'all' : 'active',
        ];
    }

    // -------------------------------------------------------------- generate

    /**
     * ساخت فایل. هرگز استثنا بیرون نمی‌دهد: خطا ثبت و وضعیت `failed` می‌شود
     * (کاربر پیام عمومی می‌بیند؛ جزئیات فقط در لاگ).
     */
    public function generate(GeneratedExport $export): void
    {
        $export->refresh();

        if ($export->status !== ExportStatus::Pending) {
            return;
        }

        $export->update(['status' => ExportStatus::Processing->value]);

        try {
            $event = $export->event;
            $actor = $export->user;

            if ($event === null || $actor === null) {
                throw new \RuntimeException('Event or user no longer exists.');
            }

            // دسترسی/طرح ممکن است بین درخواست و اجرای صف عوض شده باشد
            $this->assertAllowed($actor, $event, $export->report, $export->format);

            $report = $this->builder->build($event, $actor, $export->report, $export->options ?? []);
            $binary = $this->renderer($export->format)->render($report);

            $path = trim((string) config('exports.directory', 'exports'), '/')
                . '/' . $event->uuid . '/' . $export->uuid . '.' . $export->format->extension();

            Storage::disk($export->disk)->put($path, $binary);

            $export->update([
                'status' => ExportStatus::Ready->value,
                'path' => $path,
                'filename' => $this->filename($event, $export->report, $export->format),
                'size' => strlen($binary),
                'error' => null,
                'completed_at' => now(),
                'expires_at' => now()->addHours(max(1, (int) config('exports.ttl_hours', 24))),
            ]);
        } catch (Throwable $e) {
            report($e);

            $export->update([
                'status' => ExportStatus::Failed->value,
                'error' => __('export.errors.failed'),
                'completed_at' => now(),
            ]);
        }
    }

    private function renderer(ExportFormat $format): ReportRenderer
    {
        return match ($format) {
            ExportFormat::Pdf => app(PdfRenderer::class),
            ExportFormat::Xlsx => app(XlsxRenderer::class),
            ExportFormat::Docx => app(DocxRenderer::class),
        };
    }

    private function filename(Event $event, ExportReportType $type, ExportFormat $format): string
    {
        $base = $type->label() . ' - ' . $event->title;
        $base = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', ' ', $base) ?? $base;
        $base = trim(preg_replace('/\s+/u', ' ', $base) ?? $base);

        return mb_substr($base, 0, 80) . '.' . $format->extension();
    }

    // -------------------------------------------------------------- download

    public function downloadUrl(GeneratedExport $export): string
    {
        return URL::temporarySignedRoute(
            'exports.download',
            now()->addMinutes(max(1, (int) config('exports.signed_url_minutes', 10))),
            ['export' => $export->uuid],
        );
    }

    // ------------------------------------------------------------- lifecycle

    public function delete(GeneratedExport $export): void
    {
        if ($export->path !== null) {
            Storage::disk($export->disk)->delete($export->path);
        }

        $export->delete();
    }

    /**
     * پاک‌سازی: فایل‌های منقضی، رکوردهای ناموفق قدیمی، و درخواست‌های گیرکرده.
     *
     * @return array{expired: int, failed: int, stuck: int}
     */
    public function prune(): array
    {
        $expired = 0;
        $failed = 0;

        GeneratedExport::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->each(function (GeneratedExport $export) use (&$expired): void {
                $this->delete($export);
                $expired++;
            });

        GeneratedExport::query()
            ->where('status', ExportStatus::Failed->value)
            ->where('created_at', '<', now()->subDays(max(1, (int) config('exports.failed_retention_days', 7))))
            ->each(function (GeneratedExport $export) use (&$failed): void {
                $this->delete($export);
                $failed++;
            });

        $stuck = GeneratedExport::query()
            ->whereIn('status', [ExportStatus::Pending->value, ExportStatus::Processing->value])
            ->where('created_at', '<', now()->subMinutes(max(1, (int) config('exports.stuck_after_minutes', 30))))
            ->update([
                'status' => ExportStatus::Failed->value,
                'error' => __('export.errors.failed'),
                'completed_at' => now(),
            ]);

        return ['expired' => $expired, 'failed' => $failed, 'stuck' => $stuck];
    }
}
