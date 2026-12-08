<?php

require_once __DIR__ . '/../../Support/ExportTestHelpers.php';

use App\Enums\EventRole;
use App\Enums\ExportStatus;
use App\Livewire\Events\EventExports;
use App\Models\GeneratedExport;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    config(['exports.run_inline' => true]);
});

it('creates an export from the tab and lists it with a download link', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);

    Livewire::actingAs($owner)
        ->test(EventExports::class, ['event' => $event])
        ->set('report', 'tasks')
        ->set('format', 'xlsx')
        ->call('generate')
        ->assertSet('error', null)
        ->assertSee(__('export.status.ready'))
        ->assertSee('/exports/');

    $export = GeneratedExport::query()->first();
    expect($export->status)->toBe(ExportStatus::Ready)->and($export->user_id)->toBe($owner->id);
});

it('shows the forbidden message for a report the user cannot access', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $viewer = User::factory()->organizational()->create();
    tk_join($event, $viewer, EventRole::Viewer);

    Livewire::actingAs($viewer)
        ->test(EventExports::class, ['event' => $event])
        ->set('report', 'budget')
        ->call('generate')
        ->assertSee(__('export.errors.forbidden'));

    expect(GeneratedExport::query()->count())->toBe(0);
});

it('falls back to PDF on an individual account', function () {
    $owner = User::factory()->individual()->create();
    $event = ex_event($owner);

    Livewire::actingAs($owner)
        ->test(EventExports::class, ['event' => $event])
        ->set('format', 'docx')
        ->assertSet('format', 'pdf');
});

it('lets a user delete only their own export', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $member = User::factory()->organizational()->create();
    tk_join($event, $member);

    Livewire::actingAs($owner)->test(EventExports::class, ['event' => $event])->call('generate');
    $export = GeneratedExport::query()->first();

    // عضو دیگر نمی‌تواند خروجی مالک را حذف کند
    tk_blocked(fn () => Livewire::actingAs($member)->test(EventExports::class, ['event' => $event])->call('remove', $export->uuid));
    expect(GeneratedExport::query()->count())->toBe(1);

    // مالک (با کامپوننت تازه) می‌تواند
    Livewire::actingAs($owner)->test(EventExports::class, ['event' => $event])->call('remove', $export->uuid);
    expect(GeneratedExport::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($export->path);
});

it('is reachable from the event hub tab', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);

    $this->actingAs($owner)->get(route('events.show', ['event' => $event, 'tab' => 'exports']))
        ->assertOk()
        ->assertSee(__('export.title'));
});

it('hides the tab content from non-members', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $stranger = User::factory()->organizational()->create();

    $this->actingAs($stranger)->get(route('events.show', ['event' => $event, 'tab' => 'exports']))->assertForbidden();
});
