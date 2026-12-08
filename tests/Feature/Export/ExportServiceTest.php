<?php

require_once __DIR__ . '/../../Support/ExportTestHelpers.php';

use App\Enums\ExportFormat;
use App\Enums\ExportReportType;
use App\Enums\ExportStatus;
use App\Exceptions\ExportNotAllowedException;
use App\Jobs\GenerateExport;
use App\Models\GeneratedExport;
use App\Models\User;
use App\Services\ExportService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['exports.run_inline' => true]);
});

it('builds a real file for every report and format on an organizational account', function (ExportReportType $report, ExportFormat $format) {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);

    $export = app(ExportService::class)->request($event, $owner, $report, $format);

    expect($export->status)->toBe(ExportStatus::Ready)
        ->and($export->size)->toBeGreaterThan(500)
        ->and($export->filename)->toEndWith('.' . $format->extension())
        ->and($export->expires_at)->not->toBeNull();

    Storage::disk('local')->assertExists($export->path);

    $bytes = Storage::disk('local')->get($export->path);

    if ($format === ExportFormat::Pdf) {
        expect(substr($bytes, 0, 5))->toBe('%PDF-');
    } else {
        // xlsx و docx هر دو zip هستند
        expect(substr($bytes, 0, 2))->toBe('PK');
    }
})->with(function () {
    foreach (ExportReportType::cases() as $report) {
        foreach (ExportFormat::cases() as $format) {
            yield "{$report->value}/{$format->value}" => [$report, $format];
        }
    }
});

it('lets an individual account export PDF only', function () {
    $owner = User::factory()->individual()->create();
    $event = ex_event($owner);
    $service = app(ExportService::class);

    expect($service->availableFormats($owner))->toBe([ExportFormat::Pdf]);

    $pdf = $service->request($event, $owner, ExportReportType::Tasks, ExportFormat::Pdf);
    expect($pdf->status)->toBe(ExportStatus::Ready);

    expect(fn () => $service->request($event, $owner, ExportReportType::Tasks, ExportFormat::Xlsx))
        ->toThrow(ExportNotAllowedException::class);
    expect(fn () => $service->request($event, $owner, ExportReportType::Tasks, ExportFormat::Docx))
        ->toThrow(ExportNotAllowedException::class);

    expect(GeneratedExport::query()->count())->toBe(1);
});

it('queues the job instead of running inline when inline mode is off', function () {
    Queue::fake();
    config(['exports.run_inline' => false]);

    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);

    $export = app(ExportService::class)->request($event, $owner, ExportReportType::Program, ExportFormat::Pdf);

    expect($export->status)->toBe(ExportStatus::Pending)->and($export->path)->toBeNull();
    Queue::assertPushed(GenerateExport::class, fn (GenerateExport $job) => $job->export->is($export));
});

it('marks the export failed (without throwing) when access is lost before the job runs', function () {
    Queue::fake();
    config(['exports.run_inline' => false]);

    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $member = User::factory()->organizational()->create();
    tk_join($event, $member);

    $export = app(ExportService::class)->request($event, $member, ExportReportType::Tasks, ExportFormat::Pdf);

    // عضو بین درخواست و اجرای صف حذف می‌شود
    $event->members()->detach($member->id);

    app(ExportService::class)->generate($export);

    $export->refresh();
    expect($export->status)->toBe(ExportStatus::Failed)
        ->and($export->error)->toBe(__('export.errors.failed'))
        ->and($export->path)->toBeNull();
});

it('only keeps known option values', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);

    $export = app(ExportService::class)->request($event, $owner, ExportReportType::Budget, ExportFormat::Xlsx, [
        'unit' => 'bitcoin',
        'tasks_scope' => '; drop table',
        'evil' => 'x',
    ]);

    expect($export->options)->toBe(['unit' => 'rial', 'tasks_scope' => 'all', 'risks_scope' => 'active']);
});

it('enforces the hourly request limit per user', function () {
    config(['exports.requests_per_hour' => 2]);

    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $service = app(ExportService::class);

    $service->request($event, $owner, ExportReportType::Program, ExportFormat::Pdf);
    $service->request($event, $owner, ExportReportType::Tasks, ExportFormat::Pdf);

    expect(fn () => $service->request($event, $owner, ExportReportType::Risks, ExportFormat::Pdf))
        ->toThrow(ExportNotAllowedException::class);
});

it('prunes expired files, old failed records and stuck requests', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $service = app(ExportService::class);

    $expired = $service->request($event, $owner, ExportReportType::Program, ExportFormat::Pdf);
    $fresh = $service->request($event, $owner, ExportReportType::Tasks, ExportFormat::Pdf);

    $expired->update(['expires_at' => now()->subMinute()]);

    $stuck = GeneratedExport::query()->create([
        'event_id' => $event->id,
        'user_id' => $owner->id,
        'report' => 'tasks',
        'format' => 'pdf',
        'status' => 'processing',
    ]);
    GeneratedExport::query()->whereKey($stuck->id)->update(['created_at' => now()->subHours(2)]);

    $result = $service->prune();

    expect($result['expired'])->toBe(1)->and($result['stuck'])->toBe(1);

    Storage::disk('local')->assertMissing($expired->path);
    Storage::disk('local')->assertExists($fresh->path);
    expect(GeneratedExport::query()->whereKey($expired->id)->exists())->toBeFalse()
        ->and($stuck->refresh()->status)->toBe(ExportStatus::Failed);
});

it('runs the prune command', function () {
    $this->artisan('exports:prune')->assertSuccessful();
});
