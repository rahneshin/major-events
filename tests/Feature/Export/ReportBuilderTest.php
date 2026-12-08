<?php

require_once __DIR__ . '/../../Support/ExportTestHelpers.php';

use App\Enums\EventRole;
use App\Enums\ExportReportType;
use App\Models\User;
use App\Services\Export\ReportBuilder;
use App\Support\Export\ReportSection;

function ex_sections(User $actor, $event, ExportReportType $type, array $options = []): array
{
    return app(ReportBuilder::class)->build($event, $actor, $type, $options)->sections;
}

it('builds the program report with event info and committees section', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);

    $report = app(ReportBuilder::class)->build($event, $owner, ExportReportType::Program);

    expect($report->title)->toBe(ExportReportType::Program->label())
        ->and($report->subtitle)->toBe($event->title)
        ->and(collect($report->meta)->pluck(0))->toContain(__('export.meta.prepared_by'));

    $titles = collect($report->sections)->map->title->all();
    expect($titles)->toContain(__('export.program.info'), __('export.program.goals'), __('export.program.committees'));
});

it('lists tasks and respects the open-only scope', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $done = tk_task($event, $owner, ['title' => 'کار تمام‌شده']);
    $done->forceFill(['status' => 'done'])->save();

    $all = ex_sections($owner, $event, ExportReportType::Tasks)[1];
    $open = ex_sections($owner, $event, ExportReportType::Tasks, ['tasks_scope' => 'open'])[1];

    expect(count($all->rows))->toBe(3)->and(count($open->rows))->toBe(2);
});

it('gives budget amounts as real numbers with a display text', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);

    $sections = ex_sections($owner, $event, ExportReportType::Budget, ['unit' => 'toman']);
    $lines = collect($sections)->first(fn (ReportSection $s) => str_starts_with($s->title, __('export.budget.lines')));

    $planned = $lines->rows[0][4];

    expect($planned)->toBeArray()
        ->and($planned['v'])->toBe(500_000)               // ۵٬۰۰۰٬۰۰۰ ریال = ۵۰۰٬۰۰۰ تومان
        ->and(ReportSection::text($planned))->toBe('۵۰۰٬۰۰۰');
});

it('shows only the summary of the budget to members who cannot manage it', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $member = User::factory()->organizational()->create();
    tk_join($event, $member, EventRole::Member);

    $sections = ex_sections($member, $event, ExportReportType::Budget);
    $lines = collect($sections)->first(fn (ReportSection $s) => $s->title === __('export.budget.lines'));

    expect($lines)->not->toBeNull()
        ->and($lines->rows)->toBe([])
        ->and($lines->note)->toBe(__('export.budget.summary_only'));

    $titles = collect($sections)->map->title->implode('|');
    expect($titles)->not->toContain(__('export.budget.transactions'));
});

it('builds the risk register and adds incidents only on the full plan', function () {
    $org = User::factory()->organizational()->create();
    $orgEvent = ex_event($org);
    $solo = User::factory()->individual()->create();
    $soloEvent = ex_event($solo);

    $orgTitles = collect(ex_sections($org, $orgEvent, ExportReportType::Risks))->map->title->all();
    $soloTitles = collect(ex_sections($solo, $soloEvent, ExportReportType::Risks))->map->title->all();

    expect($orgTitles)->toContain(__('export.risks.incidents'))
        ->and($soloTitles)->not->toContain(__('export.risks.incidents'))
        ->and($soloTitles)->toContain(__('export.risks.register'));

    $register = ex_sections($solo, $soloEvent, ExportReportType::Risks)[1];
    expect($register->rows[0][0])->toBe('ازدحام ورودی');
});

it('omits the logo for plans without branding', function () {
    $solo = User::factory()->individual()->create();
    $event = ex_event($solo);

    expect(app(ReportBuilder::class)->build($event, $solo, ExportReportType::Program)->logoPath)->toBeNull();
});

it('formats task due dates as Jalali digits', function () {
    $owner = User::factory()->organizational()->create();
    $event = ex_event($owner);
    $task = tk_task($event, $owner, ['title' => 'دارای موعد']);
    $task->forceFill(['due_at' => now()->addDays(3)])->save();

    $rows = ex_sections($owner, $event, ExportReportType::Tasks)[1]->rows;
    $row = collect($rows)->first(fn (array $r) => str_contains($r[1], 'دارای موعد'));

    expect($row[8])->not->toBe('—')->and($row[8])->toStartWith('۱۴');
});
