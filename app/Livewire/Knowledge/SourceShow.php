<?php

declare(strict_types=1);

namespace App\Livewire\Knowledge;

use App\Enums\KnowledgeAuthorityLevel;
use App\Enums\KnowledgeLicenseStatus;
use App\Enums\KnowledgeSourceType;
use App\Models\KnowledgeSource;
use App\Models\KnowledgeTopic;
use App\Services\Knowledge\KnowledgeChecklist;
use App\Services\Knowledge\KnowledgeSourceService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('منبع دانش')]
class SourceShow extends Component
{
    use AuthorizesRequests, WithFileUploads, WithPagination;

    public KnowledgeSource $source;

    #[Url]
    public string $tab = 'overview';

    #[Url]
    public string $pageFilter = 'review';

    /** @var array<string, string> */
    public array $form = [];

    public bool $editingMeta = false;

    public string $rejectNote = '';

    public $newVersionFile = null;

    /** @var list<int|string> */
    public array $topicIds = [];

    public ?int $editingPageId = null;

    public string $pageTitle = '';

    public string $pageChapter = '';

    public string $pageText = '';

    public function mount(KnowledgeSource $source): void
    {
        $this->authorize('view', $source);

        $this->source = $source;
        KnowledgeTopic::ensureSeeded();
        $this->fillForm();
        $this->topicIds = $source->topics()->pluck('knowledge_topics.id')->map(fn ($id) => (int) $id)->all();
    }

    public function updatedPageFilter(): void
    {
        $this->resetPage();
    }

    private function fillForm(): void
    {
        $s = $this->source;

        $this->form = [
            'title' => (string) $s->title,
            'author' => (string) $s->author,
            'publisher' => (string) $s->publisher,
            'year' => $s->year !== null ? (string) $s->year : '',
            'edition' => (string) $s->edition,
            'source_type' => $s->source_type->value,
            'language' => (string) $s->language,
            'jurisdiction' => (string) $s->jurisdiction,
            'authority_level' => $s->authority_level?->value ?? '',
            'license_status' => $s->license_status?->value ?? '',
            'valid_from' => $s->valid_from?->format('Y-m-d') ?? '',
            'valid_until' => $s->valid_until?->format('Y-m-d') ?? '',
            'domain_tags' => implode(', ', (array) $s->domain_tags),
        ];
    }

    private function done(string $flashKey): void
    {
        $this->source->refresh();
        session()->flash('success', __('knowledge.flash.' . $flashKey));
    }

    /* ----------------------------------------------------------- اکشن‌ها */

    public function saveMetadata(KnowledgeSourceService $service): void
    {
        $this->authorize('manage', $this->source);

        $service->updateMetadata($this->source, Auth::user(), $this->form);
        $this->editingMeta = false;
        $this->fillForm();
        $this->done('metadata_saved');
    }

    public function toggleChecklist(string $key, bool $value, KnowledgeSourceService $service): void
    {
        $this->authorize('manage', $this->source);

        $service->setChecklistItem($this->source, Auth::user(), $key, $value);
        $this->source->refresh();
    }

    public function saveTopics(KnowledgeSourceService $service): void
    {
        $this->authorize('manage', $this->source);

        $service->setTopics($this->source, Auth::user(), array_map('intval', $this->topicIds));
        $this->done('topics_saved');
    }

    public function markReviewed(int $pageId, KnowledgeSourceService $service): void
    {
        $service->markPageReviewed($this->source, Auth::user(), $pageId);
        $this->source->refresh();
    }

    public function excludePage(int $pageId, KnowledgeSourceService $service): void
    {
        $service->excludePage($this->source, Auth::user(), $pageId);
        $this->source->refresh();
    }

    public function includePage(int $pageId, KnowledgeSourceService $service): void
    {
        $service->includePage($this->source, Auth::user(), $pageId);
        $this->source->refresh();
    }

    public function startEditPage(int $pageId): void
    {
        $this->authorize('manage', $this->source);

        $page = $this->source->pagesQuery()->whereKey($pageId)->firstOrFail();
        $this->editingPageId = $page->id;
        $this->pageTitle = (string) $page->title;
        $this->pageChapter = (string) $page->chapter;
        $this->pageText = (string) $page->text;
    }

    public function cancelEditPage(): void
    {
        $this->editingPageId = null;
        $this->resetErrorBag();
    }

    public function savePage(KnowledgeSourceService $service): void
    {
        $this->authorize('manage', $this->source);

        $this->validate([
            'pageTitle' => ['nullable', 'string', 'max:500'],
            'pageChapter' => ['nullable', 'string', 'max:500'],
            'pageText' => ['nullable', 'string', 'max:200000'],
        ]);

        $service->editPage($this->source, Auth::user(), (int) $this->editingPageId, $this->pageTitle, $this->pageChapter, $this->pageText);
        $this->editingPageId = null;
        $this->source->refresh();
        session()->flash('success', __('knowledge.flash.page_saved'));
    }

    public function resolveSuggestion(int $pageId, string $decision, KnowledgeSourceService $service): void
    {
        $service->resolveSuggestion($this->source, Auth::user(), $pageId, $decision);
        $this->source->refresh();
    }

    public function approve(KnowledgeSourceService $service): void
    {
        $this->authorize('manage', $this->source);

        $service->approve($this->source, Auth::user());
        $this->done('approved');
    }

    public function reject(KnowledgeSourceService $service): void
    {
        $this->authorize('manage', $this->source);

        $this->validate(['rejectNote' => ['nullable', 'string', 'max:2000']]);

        $service->reject($this->source, Auth::user(), $this->rejectNote);
        $this->rejectNote = '';
        $this->done('rejected');
    }

    public function reopen(KnowledgeSourceService $service): void
    {
        $this->authorize('manage', $this->source);

        $service->reopen($this->source, Auth::user());
        $this->done('reopened');
    }

    public function reprocess(KnowledgeSourceService $service): void
    {
        $this->authorize('manage', $this->source);

        $service->reprocess($this->source, Auth::user());
        $this->done('reprocessing');
    }

    public function uploadVersion(KnowledgeSourceService $service): void
    {
        $this->authorize('manage', $this->source);

        $this->validate([
            'newVersionFile' => ['required', 'file', 'max:' . (int) config('knowledge.max_upload_kb'), 'extensions:' . implode(',', array_keys((array) config('knowledge.formats')))],
        ]);

        $service->uploadVersion($this->source, Auth::user(), $this->newVersionFile);
        $this->newVersionFile = null;
        $this->done('version_uploaded');
    }

    public function deleteSource(KnowledgeSourceService $service): void
    {
        $this->authorize('manage', $this->source);

        $service->delete($this->source, Auth::user());
        session()->flash('success', __('knowledge.flash.deleted'));

        $this->redirect(route('knowledge.index'), navigate: true);
    }

    public function render()
    {
        $user = Auth::user();
        $source = $this->source->load(['organization', 'uploader', 'reviewer']);
        $checklist = app(KnowledgeChecklist::class);

        $query = $source->pagesQuery();

        match ($this->pageFilter) {
            'review' => $query->needsReview(),
            'flagged' => $query->where('has_flags', true),
            'excluded' => $query->where('is_excluded', true),
            default => null,
        };

        return view('livewire.knowledge.source-show', [
            'canManage' => $user->can('manage', $source),
            'canDownload' => $user->can('download', $source),
            'pages' => $query->paginate(15),
            'checklistState' => $checklist->state($source),
            'checklistModes' => (array) config('knowledge.checklist'),
            'blockers' => $checklist->blockers($source),
            'version' => $source->currentVersionRecord(),
            'versions' => $source->versions()->get(),
            'topics' => KnowledgeTopic::query()->orderBy('sort_order')->get(),
            'sourceTypes' => KnowledgeSourceType::cases(),
            'authorityLevels' => KnowledgeAuthorityLevel::cases(),
            'licenseStatuses' => KnowledgeLicenseStatus::cases(),
        ]);
    }
}
