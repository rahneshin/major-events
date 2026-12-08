<?php

require_once __DIR__ . '/../../Support/KnowledgeTestHelpers.php';

use App\Enums\KnowledgeReviewStatus;
use App\Enums\OrgRole;
use App\Livewire\Knowledge\LibraryIndex;
use App\Livewire\Knowledge\SourceShow;
use App\Models\KnowledgeSource;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true]);
});

it('uploads a source from the library page into the organization library', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);

    Livewire::actingAs($owner)
        ->test(LibraryIndex::class)
        ->set('title', 'کتاب نمونه')
        ->set('file', UploadedFile::fake()->createWithContent('notes.txt', "Event sponsorship budget plan for the tournament.\n\nMore text about risk."))
        ->call('save')
        ->assertHasNoErrors();

    $source = KnowledgeSource::query()->firstOrFail();

    expect($source->title)->toBe('کتاب نمونه')
        ->and($source->organization_id)->toBe($org->id)
        ->and($source->page_count)->toBeGreaterThan(0);
});

it('offers the global library only to the system admin', function () {
    $admin = User::factory()->superAdmin()->create();
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);

    expect(Livewire::actingAs($admin)->test(LibraryIndex::class)->instance()->targets())->toHaveKey('global');

    $targets = Livewire::actingAs($owner)->test(LibraryIndex::class)->instance()->targets();

    expect($targets)->not->toHaveKey('global')
        ->and($targets)->toHaveKey('org:' . $org->id);
});

it('shows validation errors for a bad upload', function () {
    $owner = User::factory()->organizational()->create();
    kn_org($owner);

    Livewire::actingAs($owner)
        ->test(LibraryIndex::class)
        ->set('title', '')
        ->call('save')
        ->assertHasErrors(['file', 'title']);
});

it('reviews pages and approves a source from the detail page', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);
    $source = kn_make_approvable(kn_source($owner, $org), $owner);

    Livewire::actingAs($owner)
        ->test(SourceShow::class, ['source' => $source])
        ->assertOk()
        ->call('approve')
        ->assertHasNoErrors();

    expect($source->refresh()->review_status)->toBe(KnowledgeReviewStatus::Approved);
});

it('shows an error instead of approving when the checklist is incomplete', function () {
    $owner = User::factory()->organizational()->create();
    $source = kn_source($owner, kn_org($owner));

    Livewire::actingAs($owner)
        ->test(SourceShow::class, ['source' => $source])
        ->call('approve')
        ->assertHasErrors('approve');

    expect($source->refresh()->review_status)->toBe(KnowledgeReviewStatus::Pending);
});

it('forbids opening the detail page without access', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);
    $source = kn_source($owner, $org);

    $member = User::factory()->organizational()->create();
    kn_join($org, $member, OrgRole::Member);

    Livewire::actingAs($member)->test(SourceShow::class, ['source' => $source])->assertForbidden();
});

it('lets a human edit a page from the detail page', function () {
    $owner = User::factory()->organizational()->create();
    $source = kn_source($owner, kn_org($owner));
    $page = $source->pagesQuery()->firstOrFail();

    Livewire::actingAs($owner)
        ->test(SourceShow::class, ['source' => $source])
        ->call('startEditPage', $page->id)
        ->set('pageText', 'Edited by a human')
        ->call('savePage')
        ->assertHasNoErrors();

    expect($page->refresh()->text)->toBe('Edited by a human')
        ->and($page->is_edited)->toBeTrue();
});
