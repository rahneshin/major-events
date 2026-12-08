<?php

require_once __DIR__ . '/../../Support/KnowledgeTestHelpers.php';

use App\Enums\KnowledgeReviewStatus;
use App\Enums\OrgRole;
use App\Models\ActivityLog;
use App\Models\KnowledgeSource;
use App\Models\User;
use App\Services\Knowledge\KnowledgeChecklist;
use App\Services\Knowledge\KnowledgeSourceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true]);
});

/** منبع با یک صفحه‌ی نامرتبط (پرچم‌دار) و یک صفحه‌ی سالم */
function kn_flagged_source(User $owner, $org)
{
    return kn_source($owner, $org, [
        ['h1', 'ECG basics'],
        ['p', 'Electrode placement for chest leads V1 to V6.'],
        ['h1', 'Sponsorship'],
        ['p', 'Sponsorship packages and event budget planning for the tournament.'],
    ]);
}

it('flags pages during processing and counts them', function () {
    $owner = User::factory()->organizational()->create();
    $source = kn_flagged_source($owner, kn_org($owner));

    expect($source->page_count)->toBe(2)
        ->and($source->flagged_page_count)->toBe(1)
        ->and($source->pagesQuery()->needsReview()->count())->toBe(1);
});

it('blocks approval until metadata, checklist and every flagged page are reviewed', function () {
    $owner = User::factory()->organizational()->create();
    $source = kn_flagged_source($owner, kn_org($owner));
    $service = app(KnowledgeSourceService::class);

    expect(fn () => $service->approve($source, $owner))->toThrow(ValidationException::class);

    // همه‌چیز کامل جز بررسی صفحه‌ی پرچم‌دار
    $service->updateMetadata($source, $owner, ['title' => $source->title, 'license_status' => 'owned', 'authority_level' => 'B']);
    foreach (app(KnowledgeChecklist::class)->manualKeys() as $key) {
        $service->setChecklistItem($source, $owner, $key, true);
    }
    expect(fn () => $service->approve($source->refresh(), $owner))->toThrow(ValidationException::class);

    $flagged = $source->pagesQuery()->needsReview()->firstOrFail();
    $service->markPageReviewed($source, $owner, $flagged->id);

    $approved = $service->approve($source->refresh(), $owner);

    expect($approved->review_status)->toBe(KnowledgeReviewStatus::Approved)
        ->and($approved->reviewed_by)->toBe($owner->id)
        ->and(ActivityLog::query()->where('action', 'knowledge.source_approved')->exists())->toBeTrue();
});

it('does not approve a source with restricted license or unknown authority', function () {
    $owner = User::factory()->organizational()->create();
    $source = kn_make_approvable(kn_source($owner, kn_org($owner)), $owner);
    $service = app(KnowledgeSourceService::class);

    $service->updateMetadata($source, $owner, ['title' => $source->title, 'license_status' => 'restricted', 'authority_level' => 'B']);
    expect(fn () => $service->approve($source->refresh(), $owner))->toThrow(ValidationException::class);

    $service->updateMetadata($source, $owner, ['title' => $source->title, 'license_status' => 'owned']);
    expect(fn () => $service->approve($source->refresh(), $owner))->toThrow(ValidationException::class);
});

it('treats an excluded page as reviewed and can bring it back', function () {
    $owner = User::factory()->organizational()->create();
    $source = kn_flagged_source($owner, kn_org($owner));
    $service = app(KnowledgeSourceService::class);

    $page = $source->pagesQuery()->needsReview()->firstOrFail();
    $service->excludePage($source, $owner, $page->id);

    expect($source->pagesQuery()->needsReview()->count())->toBe(0)
        ->and($page->refresh()->is_excluded)->toBeTrue();

    $service->includePage($source, $owner, $page->id);
    expect($page->refresh()->is_excluded)->toBeFalse();
});

it('lets a human edit a page and keeps the original extracted text', function () {
    $owner = User::factory()->organizational()->create();
    $source = kn_flagged_source($owner, kn_org($owner));
    $service = app(KnowledgeSourceService::class);

    $page = $source->pagesQuery()->needsReview()->firstOrFail();
    $original = $page->text;

    $service->editPage($source, $owner, $page->id, 'Corrected title', 'Chapter X', 'Corrected body text');
    $page->refresh();

    expect($page->is_edited)->toBeTrue()
        ->and($page->title)->toBe('Corrected title')
        ->and($page->text)->toBe('Corrected body text')
        ->and($page->original_text)->toBe($original);

    // ویرایش دوم، متن اصلیِ استخراج را حفظ می‌کند (نه ویرایش اول را)
    $service->editPage($source, $owner, $page->id, 'T', null, 'Second edit');
    expect($page->refresh()->original_text)->toBe($original);

    expect(fn () => $service->editPage($source, $owner, $page->id, '', null, ''))->toThrow(ValidationException::class);
});

it('applies ai suggestions only after a human decision', function () {
    $owner = User::factory()->organizational()->create();
    $source = kn_flagged_source($owner, kn_org($owner));
    $service = app(KnowledgeSourceService::class);

    $page = $source->pagesQuery()->firstOrFail();
    $page->update(['suggested_topics' => null, 'ai_suggestions' => ['summary' => 'خلاصه', 'topics' => ['budgeting'], 'status' => 'pending']]);

    expect($page->refresh()->suggested_topics)->toBeNull();

    $service->resolveSuggestion($source, $owner, $page->id, 'accept');
    $page->refresh();

    expect($page->suggested_topics)->toBe(['budgeting'])
        ->and($page->ai_suggestions['status'])->toBe('accepted');

    $other = $source->pagesQuery()->where('id', '!=', $page->id)->firstOrFail();
    $other->update(['ai_suggestions' => ['summary' => 'x', 'topics' => ['budgeting'], 'status' => 'pending']]);
    $service->resolveSuggestion($source, $owner, $other->id, 'reject');

    expect($other->refresh()->ai_suggestions['status'])->toBe('rejected')
        ->and($other->suggested_topics ?? [])->not->toContain('budgeting');
});

it('rejects, reopens and soft-deletes a source', function () {
    $owner = User::factory()->organizational()->create();
    $source = kn_source($owner, kn_org($owner));
    $service = app(KnowledgeSourceService::class);

    $service->reject($source, $owner, 'کیفیت پایین');
    expect($source->refresh()->review_status)->toBe(KnowledgeReviewStatus::Rejected)
        ->and($source->review_note)->toBe('کیفیت پایین');

    $service->reopen($source, $owner);
    expect($source->refresh()->review_status)->toBe(KnowledgeReviewStatus::Pending);

    $service->delete($source, $owner);
    expect(KnowledgeSource::query()->count())->toBe(0)
        ->and(KnowledgeSource::withTrashed()->count())->toBe(1);
});

it('does not let regular members review or approve', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);
    $source = kn_make_approvable(kn_flagged_source($owner, $org), $owner);

    $member = User::factory()->organizational()->create();
    kn_join($org, $member, OrgRole::Member);
    $service = app(KnowledgeSourceService::class);
    $page = $source->pagesQuery()->firstOrFail();

    foreach ([
        fn () => $service->approve($source, $member),
        fn () => $service->reject($source, $member),
        fn () => $service->markPageReviewed($source, $member, $page->id),
        fn () => $service->excludePage($source, $member, $page->id),
        fn () => $service->editPage($source, $member, $page->id, 'x', null, 'y'),
        fn () => $service->updateMetadata($source, $member, ['title' => 'hack']),
        fn () => $service->delete($source, $member),
    ] as $attempt) {
        expect($attempt)->toThrow(AuthorizationException::class);
    }
});

it('cannot touch a page that belongs to another source', function () {
    $ownerA = User::factory()->organizational()->create();
    $ownerB = User::factory()->organizational()->create();
    $sourceA = kn_flagged_source($ownerA, kn_org($ownerA, 'A'));
    $sourceB = kn_flagged_source($ownerB, kn_org($ownerB, 'B'));

    $foreignPage = $sourceB->pagesQuery()->firstOrFail();

    app(KnowledgeSourceService::class)->excludePage($sourceA, $ownerA, $foreignPage->id);
})->throws(ModelNotFoundException::class);
