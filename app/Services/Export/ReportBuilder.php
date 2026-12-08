<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Enums\ExportReportType;
use App\Enums\RiskLevel;
use App\Enums\TaskStatus;
use App\Models\BudgetLine;
use App\Models\Committee;
use App\Models\Competition;
use App\Models\Event;
use App\Models\Milestone;
use App\Models\SportMatch;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetService;
use App\Services\EntitlementService;
use App\Services\RiskService;
use App\Support\Export\Report;
use App\Support\Export\ReportSection;
use App\Support\Jalali;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Step 14 — ساخت «مدل گزارش» از داده‌های واقعی رویداد.
 *
 * فقط می‌خواند؛ هیچ داده‌ای را تغییر نمی‌دهد. مجوز را ExportService پیش از فراخوانی
 * بررسی می‌کند، ولی اینجا هم بخش‌های حساس (ریز بودجه) دوباره با Policy فیلتر می‌شوند.
 */
class ReportBuilder
{
    public function __construct(
        private readonly BudgetService $budget,
        private readonly RiskService $risks,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * @param  array<string, mixed>  $options  unit: rial|toman · tasks_scope: all|open · risks_scope: active|all
     */
    public function build(Event $event, User $actor, ExportReportType $type, array $options = []): Report
    {
        $event->loadMissing('organization');

        $sections = match ($type) {
            ExportReportType::Program => $this->program($event),
            ExportReportType::Tasks => $this->tasks($event, ($options['tasks_scope'] ?? 'all') === 'open'),
            ExportReportType::Budget => $this->budgetSections($event, $actor, Money::normalizeUnit($options['unit'] ?? null)),
            ExportReportType::Risks => $this->riskSections($event, $actor, ($options['risks_scope'] ?? 'active') === 'all'),
        };

        return new Report(
            title: $type->label(),
            subtitle: $event->title,
            meta: $this->meta($event, $actor),
            sections: $sections,
            generatedAt: jalali_long(now()),
            orientation: $type->orientation(),
            organizationName: $event->organization?->name,
            logoPath: $this->logoFor($event, $actor),
        );
    }

    // ---------------------------------------------------------------- header

    /** @return list<array{0: string, 1: string}> */
    private function meta(Event $event, User $actor): array
    {
        $meta = [
            [__('export.meta.event'), $event->title],
        ];

        if ($event->organization !== null) {
            $meta[] = [__('export.meta.organization'), $event->organization->name];
        }

        if ($event->start_date !== null) {
            $meta[] = [__('export.meta.period'), jalali_range($event->start_date, $event->end_date)];
        }

        $place = trim(implode('، ', array_filter([$event->venue_name, $event->city])));
        if ($place !== '') {
            $meta[] = [__('export.meta.place'), $place];
        }

        $meta[] = [__('export.meta.prepared_by'), person_name($actor)];
        $meta[] = [__('export.meta.prepared_at'), jalali_long(now())];

        return $meta;
    }

    /**
     * لوگوی سازمان فقط برای طرحی که `export_branding` دارد (سازمانی) و فقط فایل png/jpg
     * سالم و کم‌حجم؛ هر خطایی = بدون لوگو (خروجی هرگز به‌خاطر لوگو شکست نمی‌خورد).
     */
    private function logoFor(Event $event, User $actor): ?string
    {
        $path = $event->organization?->logo_path;

        if (! is_string($path) || $path === '' || ! $this->entitlements->can($actor, 'export_branding')) {
            return null;
        }

        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true)) {
            return null;
        }

        foreach (['public', 'local'] as $diskName) {
            try {
                $disk = Storage::disk($diskName);

                if (! $disk->exists($path)) {
                    continue;
                }

                $absolute = $disk->path($path);

                if (is_file($absolute) && filesize($absolute) <= (int) config('exports.logo_max_bytes')) {
                    return $absolute;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    // --------------------------------------------------------------- helpers

    private function date(?CarbonInterface $date): string
    {
        return $date === null ? '—' : fa_num(Jalali::format($date));
    }

    private function dash(?string $value): string
    {
        $value = trim((string) $value);

        return $value === '' ? '—' : $value;
    }

    private function maxRows(): int
    {
        return max(1, (int) config('exports.max_rows', 5000));
    }

    private function truncatedNote(int $total): ?string
    {
        return $total > $this->maxRows()
            ? __('export.truncated', ['shown' => fa_num($this->maxRows()), 'total' => fa_num($total)])
            : null;
    }

    private function amount(int $rial, string $unit): array
    {
        $value = $unit === Money::TOMAN
            ? ($rial % 10 === 0 ? intdiv($rial, 10) : round($rial / 10, 1))
            : $rial;

        return ReportSection::num($value, Money::format($rial, $unit, false));
    }

    private function percent(int|float|null $value): string
    {
        return $value === null ? '—' : fa_num(rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.')) . '٪';
    }

    // --------------------------------------------------------------- program

    /** @return list<ReportSection> */
    private function program(Event $event): array
    {
        $event->loadMissing('goals');

        $sections = [];

        $info = [
            [__('export.program.title'), $event->title],
            [__('export.program.type'), $this->dash($event->event_type?->label())],
            [__('export.program.scale'), $this->dash($event->scale?->label())],
            [__('export.program.status'), $this->dash($event->status?->label())],
            [__('export.program.period'), $event->start_date !== null ? jalali_range($event->start_date, $event->end_date) : '—'],
            [__('export.program.venue'), $this->dash(implode('، ', array_filter([$event->venue_name, $event->city, $event->province])))],
            [__('export.program.participants'), $event->expected_participants !== null ? fa_num($event->expected_participants) : '—'],
            [__('export.program.spectators'), $event->expected_spectators !== null ? fa_num($event->expected_spectators) : '—'],
            [__('export.program.description'), $this->dash($event->description)],
        ];
        $sections[] = new ReportSection(__('export.program.info'), [__('export.col.item'), __('export.col.value')], $info);

        $goals = $event->goals->map(fn ($goal): array => [
            $this->dash($goal->kind?->label()),
            $this->dash($goal->title),
            $this->dash($goal->smart_measure),
            $goal->target_value !== null && $goal->target_value !== ''
                ? fa_num(trim($goal->target_value . ' ' . ($goal->unit ?? '')))
                : '—',
        ])->values()->all();
        $sections[] = new ReportSection(
            __('export.program.goals'),
            [__('export.col.kind'), __('export.col.title'), __('export.col.measure'), __('export.col.target')],
            $goals,
            $goals === [] ? __('export.empty') : null,
        );

        $committees = Committee::query()
            ->where('event_id', $event->id)
            ->with('head')
            ->withCount('members')
            ->ordered()
            ->get()
            ->map(fn (Committee $committee): array => [
                $committee->name,
                $this->dash($committee->type?->label()),
                $committee->head !== null ? person_name($committee->head) : '—',
                fa_num((int) $committee->members_count),
            ])->values()->all();
        $sections[] = new ReportSection(
            __('export.program.committees'),
            [__('export.col.name'), __('export.col.kind'), __('export.col.head'), __('export.col.members')],
            $committees,
            $committees === [] ? __('export.empty') : null,
        );

        $milestones = Milestone::query()
            ->where('event_id', $event->id)
            ->orderBy('due_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Milestone $milestone): array => [
                $milestone->title,
                $this->date($milestone->due_at),
                $this->dash($milestone->status?->label()),
                $this->date($milestone->reached_at),
            ])->values()->all();
        $sections[] = new ReportSection(
            __('export.program.milestones'),
            [__('export.col.title'), __('export.col.due'), __('export.col.status'), __('export.col.reached')],
            $milestones,
            $milestones === [] ? __('export.empty') : null,
        );

        $competitions = Competition::query()
            ->where('event_id', $event->id)
            ->withCount('competitors')
            ->orderBy('id')
            ->get();

        if ($competitions->isNotEmpty()) {
            $sections[] = new ReportSection(
                __('export.program.competitions'),
                [__('export.col.name'), __('export.col.gender'), __('export.col.participant_type'), __('export.col.status'), __('export.col.competitors')],
                $competitions->map(fn (Competition $competition): array => [
                    $competition->name,
                    $this->dash($competition->gender?->label()),
                    $this->dash($competition->participant_type?->label()),
                    $this->dash($competition->status?->label()),
                    fa_num((int) $competition->competitors_count),
                ])->values()->all(),
            );

            $sections[] = $this->matchSchedule($event);
        }

        return $sections;
    }

    private function matchSchedule(Event $event): ReportSection
    {
        $query = SportMatch::query()
            ->whereNotNull('scheduled_at')
            ->whereHas('stage.competition', fn ($q) => $q->where('event_id', $event->id));

        $total = (clone $query)->count();

        $rows = $query
            ->with(['stage.competition', 'a', 'b'])
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->limit($this->maxRows())
            ->get()
            ->map(fn (SportMatch $match): array => [
                $this->dash($match->stage?->competition?->name),
                $this->dash($match->stage?->name),
                fa_num((int) $match->round),
                $this->date($match->scheduled_at) . ' ' . fa_num($match->scheduled_at?->format('H:i') ?? ''),
                $this->dash($match->court),
                $match->a?->name ?? __('export.tbd'),
                $match->b?->name ?? __('export.tbd'),
                $this->dash($match->status?->label()),
            ])->values()->all();

        return new ReportSection(
            __('export.program.schedule'),
            [
                __('export.col.sport'), __('export.col.stage'), __('export.col.round'), __('export.col.time'),
                __('export.col.court'), __('export.col.side_a'), __('export.col.side_b'), __('export.col.status'),
            ],
            $rows,
            $rows === [] ? __('export.program.no_schedule') : $this->truncatedNote($total),
        );
    }

    // ----------------------------------------------------------------- tasks

    /** @return list<ReportSection> */
    private function tasks(Event $event, bool $onlyOpen): array
    {
        $base = Task::query()->where('event_id', $event->id);

        if ($onlyOpen) {
            $base->whereIn('status', ['todo', 'doing', 'blocked']);
        }

        $total = (clone $base)->count();

        $tasks = $base
            ->with(['assignee', 'committee', 'parent'])
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->orderBy('id')
            ->limit($this->maxRows())
            ->get();

        $counts = Task::query()->where('event_id', $event->id)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        $summary = [];
        foreach (TaskStatus::cases() as $status) {
            $summary[] = [$status->label(), fa_num((int) ($counts[$status->value] ?? 0))];
        }
        $summary[] = [__('export.tasks.total'), fa_num((int) $counts->sum())];

        $rows = $tasks->values()->map(fn (Task $task, int $index): array => [
            fa_num($index + 1),
            ($task->parent_id !== null ? '↳ ' : '') . $task->title,
            $this->dash($task->committee?->name),
            $task->assignee !== null ? person_name($task->assignee) : '—',
            $this->dash($task->phase?->label()),
            $this->dash($task->priority?->label()),
            $this->dash($task->status?->label()),
            $this->date($task->start_at),
            $this->date($task->due_at),
        ])->all();

        return [
            new ReportSection(__('export.tasks.summary'), [__('export.col.status'), __('export.col.count')], $summary),
            new ReportSection(
                __('export.tasks.list'),
                [
                    __('export.col.row'), __('export.col.title'), __('export.col.committee'), __('export.col.assignee'),
                    __('export.col.phase'), __('export.col.priority'), __('export.col.status'), __('export.col.start'), __('export.col.due'),
                ],
                $rows,
                $rows === [] ? __('export.empty') : $this->truncatedNote($total),
            ),
        ];
    }

    // ---------------------------------------------------------------- budget

    /** @return list<ReportSection> */
    private function budgetSections(Event $event, User $actor, string $unit): array
    {
        $lines = $this->budget->lines($event);
        $totals = $this->budget->totals($event, $lines);
        $unitLabel = Money::unitLabel($unit);
        $detailed = $actor->can('manage', [BudgetLine::class, $event]);

        $col = [__('export.col.item'), __('export.col.value')];

        $summary = [
            [__('export.budget.planned_expense'), $this->amount($totals['planned_expense'], $unit)],
            [__('export.budget.actual_expense'), $this->amount($totals['actual_expense'], $unit)],
            [__('export.budget.planned_revenue'), $this->amount($totals['planned_revenue'], $unit)],
            [__('export.budget.actual_revenue'), $this->amount($totals['actual_revenue'], $unit)],
            [__('export.budget.planned_balance'), $this->amount($totals['planned_balance'], $unit)],
            [__('export.budget.actual_balance'), $this->amount($totals['actual_balance'], $unit)],
            [__('export.budget.expense_usage'), $this->percent($totals['expense_usage_percent'])],
            [__('export.budget.overrun'), $totals['expense_overrun'] ? __('export.yes') : __('export.no')],
        ];

        $sections = [
            new ReportSection(
                __('export.budget.summary') . ' (' . $unitLabel . ')',
                $col,
                $summary,
                numericColumns: [1],
            ),
        ];

        $approved = $this->budget->lastApproved($event);
        if ($approved !== null) {
            $sections[0] = new ReportSection(
                $sections[0]->title,
                $sections[0]->columns,
                $sections[0]->rows,
                __('export.budget.approved_version', ['n' => fa_num((int) $approved->number)]),
                [1],
            );
        }

        $byCategory = collect($this->budget->byCategory($lines))->map(fn (array $row): array => [
            $row['category']->label(),
            $row['type']->label(),
            $this->amount($row['planned'], $unit),
            $this->amount($row['actual'], $unit),
            $this->amount($row['actual'] - $row['planned'], $unit),
        ])->values()->all();

        if ($byCategory !== []) {
            $sections[] = new ReportSection(
                __('export.budget.by_category') . ' (' . $unitLabel . ')',
                [__('export.col.category'), __('export.col.type'), __('export.col.planned'), __('export.col.actual'), __('export.col.diff')],
                $byCategory,
                numericColumns: [2, 3, 4],
            );
        }

        if (! $detailed) {
            $sections[] = new ReportSection(
                __('export.budget.lines'),
                [],
                [],
                __('export.budget.summary_only'),
            );

            return $sections;
        }

        $lineRows = $lines->map(fn ($line): array => [
            $this->dash($line->type?->label()),
            $this->dash($line->category?->label()),
            $line->name,
            $this->dash($line->committee?->name),
            $this->amount((int) $line->planned_amount, $unit),
            $this->amount((int) $line->actual_amount, $unit),
            $this->amount((int) $line->actual_amount - (int) $line->planned_amount, $unit),
            $this->dash($line->assumption),
        ])->values()->all();

        $sections[] = new ReportSection(
            __('export.budget.lines') . ' (' . $unitLabel . ')',
            [
                __('export.col.type'), __('export.col.category'), __('export.col.title'), __('export.col.committee'),
                __('export.col.planned'), __('export.col.actual'), __('export.col.diff'), __('export.col.assumption'),
            ],
            $lineRows,
            $lineRows === [] ? __('export.empty') : null,
            [4, 5, 6],
        );

        $txLimit = $this->maxRows();
        $txTotal = Transaction::query()
            ->whereHas('line', fn ($q) => $q->where('event_id', $event->id))
            ->count();

        $txRows = $this->budget->transactions($event, null, $txLimit)->map(fn ($tx): array => [
            $this->date($tx->date),
            $this->dash($tx->line?->name),
            $this->dash($tx->line?->type?->label()),
            $this->amount((int) $tx->amount, $unit),
            $this->dash($tx->description),
            $tx->creator !== null ? person_name($tx->creator) : '—',
        ])->values()->all();

        $sections[] = new ReportSection(
            __('export.budget.transactions') . ' (' . $unitLabel . ')',
            [
                __('export.col.date'), __('export.col.line'), __('export.col.type'),
                __('export.col.amount'), __('export.col.description'), __('export.col.recorded_by'),
            ],
            $txRows,
            $txRows === [] ? __('export.empty') : $this->truncatedNote($txTotal),
            [3],
        );

        return $sections;
    }

    // ----------------------------------------------------------------- risks

    /** @return list<ReportSection> */
    private function riskSections(Event $event, User $actor, bool $all): array
    {
        $register = $this->risks->register($event, ['status' => $all ? 'all' : 'active']);
        $summary = $this->risks->summary($event);

        $levels = [];
        foreach (RiskLevel::cases() as $level) {
            $levels[] = [$level->label(), fa_num((int) ($summary['by_level'][$level->value] ?? 0))];
        }
        $levels[] = [__('export.risks.review_overdue'), fa_num((int) $summary['review_overdue'])];
        $levels[] = [__('export.risks.review_soon'), fa_num((int) $summary['review_soon'])];
        $levels[] = [__('export.risks.occurred'), fa_num((int) $summary['occurred'])];

        $rows = $register->map(fn ($risk): array => [
            $risk->title,
            $this->dash($risk->category?->label()),
            fa_num((int) $risk->likelihood),
            fa_num((int) $risk->impact),
            fa_num((int) $risk->score),
            $risk->level()->label(),
            $this->dash($risk->response?->label()),
            $risk->owner !== null ? person_name($risk->owner) : '—',
            $this->dash($risk->status?->label()),
            $this->date($risk->review_date),
            $this->dash($risk->control_actions),
        ])->values()->all();

        $sections = [
            new ReportSection(__('export.risks.summary'), [__('export.col.item'), __('export.col.count')], $levels),
            new ReportSection(
                __('export.risks.register'),
                [
                    __('export.col.title'), __('export.col.category'), __('export.col.likelihood'), __('export.col.impact'),
                    __('export.col.score'), __('export.col.level'), __('export.col.response'), __('export.col.owner'),
                    __('export.col.status'), __('export.col.review'), __('export.col.controls'),
                ],
                $rows,
                $rows === [] ? __('export.empty') : null,
            ),
        ];

        // حادثه‌ها فقط وقتی ماژول کامل (طرح سازمانی) فعال است؛ مثل خود تب «ریسک»
        if ($this->risks->hasFull($actor)) {
            $incidents = $this->risks->incidents($event)->map(fn ($incident): array => [
                $incident->title,
                $this->dash($incident->severity?->label()),
                $this->date($incident->occurred_at),
                $this->dash($incident->description),
                $this->dash($incident->resolution),
                $this->date($incident->resolved_at),
            ])->values()->all();

            $sections[] = new ReportSection(
                __('export.risks.incidents'),
                [
                    __('export.col.title'), __('export.col.severity'), __('export.col.occurred'),
                    __('export.col.description'), __('export.col.resolution'), __('export.col.resolved'),
                ],
                $incidents,
                $incidents === [] ? __('export.empty') : null,
            );
        }

        return $sections;
    }
}
