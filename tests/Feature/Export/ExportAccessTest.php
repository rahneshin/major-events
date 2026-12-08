<?php

require_once __DIR__ . '/../../Support/ExportTestHelpers.php';

use App\Enums\EventRole;
use App\Enums\ExportFormat;
use App\Enums\ExportReportType;
use App\Exceptions\ExportNotAllowedException;
use App\Models\GeneratedExport;
use App\Models\User;
use App\Services\ExportService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Storage::fake('local');
    config(['exports.run_inline' => true]);
});

it('applies the per-report access matrix', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $service = app(ExportService::class);

    $viewer = User::factory()->organizational()->create();
    tk_join($event, $viewer, EventRole::Viewer);
    $member = User::factory()->organizational()->create();
    tk_join($event, $member, EventRole::Member);
    $stranger = User::factory()->organizational()->create();

    $names = fn (User $u) => array_map(fn (ExportReportType $t) => $t->value, $service->availableReports($u, $event));

    expect($names($owner))->toBe(['program', 'tasks', 'budget', 'risks'])
        ->and($names($member))->toBe(['program', 'tasks', 'budget', 'risks'])
        ->and($names($viewer))->toBe(['program', 'tasks', 'risks'])   // بیننده: بدون بودجه
        ->and($names($stranger))->toBe([]);

    expect(fn () => $service->request($event, $viewer, ExportReportType::Budget, ExportFormat::Pdf))
        ->toThrow(ExportNotAllowedException::class);
    expect(fn () => $service->request($event, $stranger, ExportReportType::Program, ExportFormat::Pdf))
        ->toThrow(ExportNotAllowedException::class);
});

it('serves the file through a signed link to its owner only', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $service = app(ExportService::class);

    $export = $service->request($event, $owner, ExportReportType::Tasks, ExportFormat::Xlsx);
    $url = $service->downloadUrl($export);

    $this->actingAs($owner)->get($url)
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // کاربر دیگر (حتی با لینک معتبر)
    $other = User::factory()->organizational()->create();
    $this->actingAs($other)->get($url)->assertForbidden();

    // بدون امضا
    $this->actingAs($owner)->get(route('exports.download', ['export' => $export->uuid]))->assertForbidden();

    // امضای دستکاری‌شده
    $this->actingAs($owner)->get($url . 'x')->assertForbidden();

});

it('requires a logged-in user even with a valid signed link', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $service = app(ExportService::class);
    $export = $service->request($event, $owner, ExportReportType::Program, ExportFormat::Pdf);

    $this->get($service->downloadUrl($export))->assertRedirect();
});

it('blocks the download after the owner loses access to the event or the file expires', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $member = User::factory()->organizational()->create();
    tk_join($event, $member);
    $service = app(ExportService::class);

    $export = $service->request($event, $member, ExportReportType::Tasks, ExportFormat::Pdf);
    $url = $service->downloadUrl($export);

    $this->actingAs($member)->get($url)->assertOk();

    // منقضی‌شدن
    $export->update(['expires_at' => now()->subMinute()]);
    $this->actingAs($member)->get($url)->assertNotFound();

    $export->update(['expires_at' => now()->addHour()]);
    $this->actingAs($member)->get($url)->assertOk();

    // حذف از رویداد
    $event->members()->detach($member->id);
    $this->actingAs($member)->get($url)->assertForbidden();
});

it('rejects an expired signed link', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $export = app(ExportService::class)->request($event, $owner, ExportReportType::Program, ExportFormat::Pdf);

    $url = URL::temporarySignedRoute('exports.download', now()->subMinute(), ['export' => $export->uuid]);

    $this->actingAs($owner)->get($url)->assertForbidden();
});

it('does not expose a ready file that is missing on disk', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $service = app(ExportService::class);
    $export = $service->request($event, $owner, ExportReportType::Program, ExportFormat::Pdf);

    Storage::disk('local')->delete($export->path);

    $this->actingAs($owner)->get($service->downloadUrl($export))->assertNotFound();
    expect(GeneratedExport::query()->count())->toBe(1);
});
