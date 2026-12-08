<?php

require_once __DIR__ . '/../../Support/KnowledgeTestHelpers.php';

use App\Enums\KnowledgeProcessingStatus;
use App\Enums\KnowledgeReviewStatus;
use App\Enums\KnowledgeScope;
use App\Enums\OrgRole;
use App\Models\ActivityLog;
use App\Models\KnowledgeSource;
use App\Models\User;
use App\Services\Knowledge\KnowledgeSourceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true]);
});

it('stores the upload privately, processes it and records the activity', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);

    $source = kn_source($owner, $org, null, ['title' => 'کتاب نمونه', 'author' => 'نویسنده']);

    $version = $source->currentVersionRecord();

    expect($source->scope)->toBe(KnowledgeScope::Organization)
        ->and($source->organization_id)->toBe($org->id)
        ->and($source->review_status)->toBe(KnowledgeReviewStatus::Pending)
        ->and($source->processing_status)->toBe(KnowledgeProcessingStatus::Processed)
        ->and($source->page_count)->toBeGreaterThan(0)
        ->and($source->file_hash)->toHaveLength(64)
        ->and($source->license_status)->toBeNull()
        ->and($source->authority_level)->toBeNull()
        ->and($version->version)->toBe(1)
        ->and($version->extension)->toBe('docx')
        ->and(Storage::disk('local')->exists($version->path))->toBeTrue()
        ->and($version->path)->not->toContain('book')
        ->and(ActivityLog::query()->where('action', 'knowledge.source_uploaded')->where('subject_id', $source->id)->exists())->toBeTrue();
});

it('lets only the system admin upload to the global library', function () {
    $admin = User::factory()->superAdmin()->create();
    $source = kn_source($admin);

    expect($source->scope)->toBe(KnowledgeScope::Global)
        ->and($source->organization_id)->toBeNull();

    $user = User::factory()->organizational()->create();
    kn_source($user);
})->throws(AuthorizationException::class);

it('lets only org owner and admin upload to the organization library', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);

    $admin = User::factory()->organizational()->create();
    kn_join($org, $admin, OrgRole::Admin);
    expect(kn_source($admin, $org))->toBeInstanceOf(KnowledgeSource::class);

    foreach ([OrgRole::Manager, OrgRole::Member, OrgRole::Viewer] as $role) {
        $user = User::factory()->organizational()->create();
        kn_join($org, $user, $role);

        expect(fn () => kn_source($user, $org))->toThrow(AuthorizationException::class);
    }

    $stranger = User::factory()->organizational()->create();
    expect(fn () => kn_source($stranger, $org))->toThrow(AuthorizationException::class);

    $individual = User::factory()->individual()->create();
    kn_join($org, $individual, OrgRole::Admin);
    expect(fn () => kn_source($individual, $org))->toThrow(AuthorizationException::class);
});

it('rejects unsupported extensions and content that does not match the extension', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);
    $service = app(KnowledgeSourceService::class);

    $attempt = fn (string $path, string $name) => $service->upload($owner, kn_file($path, $name), ['title' => 'x'], $org);

    expect(fn () => $attempt(kn_text_path('MZ binary', 'exe'), 'evil.exe'))->toThrow(ValidationException::class)
        ->and(fn () => $attempt(kn_text_path('not a pdf at all'), 'fake.pdf'))->toThrow(ValidationException::class)
        ->and(fn () => $attempt(kn_text_path('not a zip'), 'fake.docx'))->toThrow(ValidationException::class)
        ->and(fn () => $attempt(kn_zip(['other.xml' => '<a/>']), 'wrong.docx'))->toThrow(ValidationException::class)
        ->and(fn () => $attempt(kn_text_path(''), 'empty.txt'))->toThrow(ValidationException::class)
        ->and(fn () => $attempt(kn_text_path("bad\xFF\xFEbytes"), 'latin.txt'))->toThrow(ValidationException::class);

    expect(KnowledgeSource::query()->count())->toBe(0);
});

it('rejects oversized files', function () {
    config(['knowledge.max_upload_kb' => 1]);

    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);

    kn_source($owner, $org, [['h1', 'Big'], ['p', Str::random(6000)]]);
})->throws(ValidationException::class);

it('requires a title', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);

    app(KnowledgeSourceService::class)->upload($owner, kn_file(kn_docx_path(), 'a.docx'), ['title' => '  '], $org);
})->throws(ValidationException::class);

it('rejects the same file twice in one library but allows it in another', function () {
    $ownerA = User::factory()->organizational()->create();
    $ownerB = User::factory()->organizational()->create();
    $orgA = kn_org($ownerA, 'A');
    $orgB = kn_org($ownerB, 'B');
    $admin = User::factory()->superAdmin()->create();
    $service = app(KnowledgeSourceService::class);

    $path = kn_docx_path();
    $upload = fn (User $user, $org) => $service->upload($user, kn_file($path, 'same.docx'), ['title' => 't'], $org);

    $upload($ownerA, $orgA);
    $upload($ownerB, $orgB);
    $upload($admin, null);

    expect(KnowledgeSource::query()->count())->toBe(3)
        ->and(fn () => $upload($ownerA, $orgA))->toThrow(ValidationException::class);
});

it('creates a new version, invalidates the approval and rebuilds the pages', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);
    $service = app(KnowledgeSourceService::class);

    $source = kn_make_approvable(kn_source($owner, $org), $owner);
    $service->approve($source, $owner);
    expect($source->refresh()->review_status)->toBe(KnowledgeReviewStatus::Approved);

    $version = $service->uploadVersion($source, $owner, kn_file(kn_docx_path([['h1', 'Second edition'], ['p', 'Event sponsorship budget updated text.']]), 'v2.docx'));

    $source->refresh();

    expect($version->version)->toBe(2)
        ->and($source->current_version)->toBe(2)
        ->and($source->review_status)->toBe(KnowledgeReviewStatus::Pending)
        ->and($source->acceptance_checklist)->toBeNull()
        ->and($source->processing_status)->toBe(KnowledgeProcessingStatus::Processed)
        ->and($source->pagesQuery()->count())->toBe(1)
        ->and($source->pagesQuery()->first()->title)->toBe('Second edition')
        ->and($source->versions()->count())->toBe(2);
});

it('does not accept an identical file as a new version', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);
    $path = kn_docx_path();

    $source = app(KnowledgeSourceService::class)->upload($owner, kn_file($path, 'a.docx'), ['title' => 't'], $org);

    app(KnowledgeSourceService::class)->uploadVersion($source, $owner, kn_file($path, 'a-again.docx'));
})->throws(ValidationException::class);

it('marks the source as failed when the file cannot be extracted', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);

    $source = kn_source($owner, $org, [['p', '   ']]);

    expect($source->processing_status)->toBe(KnowledgeProcessingStatus::Failed)
        ->and($source->processing_error)->not->toBeNull()
        ->and($source->pagesQuery()->count())->toBe(0);
});
