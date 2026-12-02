<?php

declare(strict_types=1);

namespace App\Livewire\Events;

use App\Enums\ExportFormat;
use App\Enums\ExportReportType;
use App\Exceptions\ExportNotAllowedException;
use App\Models\Event;
use App\Models\GeneratedExport;
use App\Services\ExportService;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * تب «خروجی» هاب رویداد (Step 14): انتخاب گزارش و قالب، تولید، و فهرست خروجی‌های خود کاربر.
 */
class EventExports extends Component
{
    public Event $event;

    public string $report = 'program';

    public string $format = 'pdf';

    public string $unit = Money::TOMAN;

    public string $tasksScope = 'all';

    public string $risksScope = 'active';

    public ?string $error = null;

    public function mount(Event $event): void
    {
        $this->authorize('view', $event);
        $this->event = $event;

        $first = $this->reports(app(ExportService::class))[0] ?? null;
        $this->report = $first?->value ?? 'program';
    }

    /** قالبی که طرح حساب ندارد انتخاب نمی‌شود (برگشت به اولین قالب مجاز) */
    public function updatedFormat(string $value): void
    {
        $allowed = array_map(
            fn (ExportFormat $f): string => $f->value,
            app(ExportService::class)->availableFormats(Auth::user()),
        );

        if ($allowed !== [] && ! in_array($value, $allowed, true)) {
            $this->format = $allowed[0];
        }
    }

    public function generate(ExportService $service): void
    {
        $this->error = null;
        $this->authorize('view', $this->event);

        $type = ExportReportType::tryFrom($this->report);
        $format = ExportFormat::tryFrom($this->format);

        if ($type === null || $format === null) {
            $this->error = __('export.errors.invalid');

            return;
        }

        try {
            $export = $service->request($this->event, Auth::user(), $type, $format, [
                'unit' => $this->unit,
                'tasks_scope' => $this->tasksScope,
                'risks_scope' => $this->risksScope,
            ]);

            session()->flash('success', $export->status->isActive() ? __('export.queued') : __('export.created'));
        } catch (ExportNotAllowedException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function remove(string $uuid, ExportService $service): void
    {
        $export = GeneratedExport::query()
            ->forUserEvent(Auth::user(), $this->event)
            ->where('uuid', $uuid)
            ->firstOrFail();

        $this->authorize('delete', $export);
        $service->delete($export);
    }

    /** @return list<ExportReportType> */
    private function reports(ExportService $service): array
    {
        return $service->availableReports(Auth::user(), $this->event);
    }

    public function render(ExportService $service)
    {
        $user = Auth::user();

        $exports = GeneratedExport::query()
            ->forUserEvent($user, $this->event)
            ->latest('id')
            ->limit(10)
            ->get();

        $allowedFormats = array_map(fn (ExportFormat $f): string => $f->value, $service->availableFormats($user));

        // قالبی که طرح حساب ندارد انتخاب‌شده نماند
        if (! in_array($this->format, $allowedFormats, true) && $allowedFormats !== []) {
            $this->format = $allowedFormats[0];
        }

        return view('livewire.events.event-exports', [
            'reports' => $this->reports($service),
            'formats' => ExportFormat::cases(),
            'allowedFormats' => $allowedFormats,
            'exports' => $exports,
            'polling' => $exports->contains(fn (GeneratedExport $e): bool => $e->status->isActive()),
            'service' => $service,
        ]);
    }
}
