<?php

declare(strict_types=1);

namespace App\Livewire\Knowledge;

use App\Enums\KnowledgeAuthorityLevel;
use App\Enums\KnowledgeLicenseStatus;
use App\Enums\KnowledgeReviewStatus;
use App\Enums\KnowledgeScope;
use App\Enums\KnowledgeSourceType;
use App\Models\KnowledgeSource;
use App\Models\Organization;
use App\Services\Knowledge\KnowledgeSourceService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('پایگاه دانش')]
class LibraryIndex extends Component
{
    use AuthorizesRequests, WithFileUploads, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $filterStatus = '';

    #[Url]
    public string $filterScope = '';

    public bool $showUpload = false;

    public $file = null;

    public string $target = '';

    public string $title = '';

    public string $author = '';

    public string $publisher = '';

    public string $year = '';

    public string $edition = '';

    public string $sourceType = 'book';

    public string $language = '';

    public string $jurisdiction = '';

    public string $authorityLevel = '';

    public string $licenseStatus = '';

    public string $domainTags = '';

    public function mount(): void
    {
        $this->authorize('viewAny', KnowledgeSource::class);

        $targets = $this->targets();
        $this->target = (string) (array_key_first($targets) ?? '');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingFilterStatus(): void
    {
        $this->resetPage();
    }

    public function updatingFilterScope(): void
    {
        $this->resetPage();
    }

    /** @return array<string, string> گزینه‌های مقصد آپلود: global (ادمین سیستم) و سازمان‌هایی که کاربر owner/admin آن‌هاست */
    public function targets(): array
    {
        $user = Auth::user();
        $targets = [];

        if ($user->can('create', KnowledgeSource::class)) {
            $targets['global'] = __('knowledge.target.global');
        }

        foreach ($user->organizations()->get() as $organization) {
            if ($user->can('create', [KnowledgeSource::class, $organization])) {
                $targets['org:' . $organization->id] = __('knowledge.target.organization', ['name' => $organization->name]);
            }
        }

        return $targets;
    }

    public function save(KnowledgeSourceService $service): void
    {
        $this->validate($this->rules());

        $organization = $this->resolveTarget();

        $source = $service->upload(Auth::user(), $this->file, [
            'title' => $this->title,
            'author' => $this->author,
            'publisher' => $this->publisher,
            'year' => $this->year,
            'edition' => $this->edition,
            'source_type' => $this->sourceType,
            'language' => $this->language,
            'jurisdiction' => $this->jurisdiction,
            'authority_level' => $this->authorityLevel,
            'license_status' => $this->licenseStatus,
            'domain_tags' => $this->domainTags,
        ], $organization);

        session()->flash('success', __('knowledge.flash.uploaded'));

        $this->redirect(route('knowledge.show', $source), navigate: true);
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:' . (int) config('knowledge.max_upload_kb'), 'extensions:' . implode(',', array_keys((array) config('knowledge.formats')))],
            'target' => ['required', Rule::in(array_keys($this->targets()))],
            'title' => ['required', 'string', 'max:255'],
            'author' => ['nullable', 'string', 'max:255'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'year' => ['nullable', 'integer', 'between:1800,2100'],
            'edition' => ['nullable', 'string', 'max:60'],
            'sourceType' => ['required', Rule::enum(KnowledgeSourceType::class)],
            'language' => ['nullable', Rule::in(['fa', 'en', 'ar', 'other'])],
            'jurisdiction' => ['nullable', 'string', 'max:16'],
            'authorityLevel' => ['nullable', Rule::enum(KnowledgeAuthorityLevel::class)],
            'licenseStatus' => ['nullable', Rule::enum(KnowledgeLicenseStatus::class)],
            'domainTags' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function resolveTarget(): ?Organization
    {
        if ($this->target === 'global') {
            return null;
        }

        if (preg_match('/^org:(\d+)$/', $this->target, $m) === 1) {
            return Organization::query()->findOrFail((int) $m[1]);
        }

        abort(422);
    }

    public function render()
    {
        $user = Auth::user();

        $like = '%' . str_replace(['%', '_'], ' ', trim($this->search)) . '%';

        $sources = KnowledgeSource::query()
            ->visibleTo($user)
            ->with('organization')
            ->when(trim($this->search) !== '', fn ($q) => $q->where(function ($w) use ($like) {
                $w->whereLike('title', $like)->orWhereLike('author', $like)->orWhereLike('publisher', $like);
            }))
            ->when(KnowledgeReviewStatus::tryFrom($this->filterStatus), fn ($q, $status) => $q->where('review_status', $status->value))
            ->when(KnowledgeScope::tryFrom($this->filterScope), fn ($q, $scope) => $q->where('scope', $scope->value))
            ->latest('id')
            ->paginate(12);

        return view('livewire.knowledge.library-index', [
            'sources' => $sources,
            'targets' => $this->targets(),
            'maxMb' => round((int) config('knowledge.max_upload_kb') / 1024, 1),
        ]);
    }
}
