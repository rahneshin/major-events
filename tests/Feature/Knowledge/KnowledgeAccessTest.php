<?php

require_once __DIR__ . '/../../Support/KnowledgeTestHelpers.php';

use App\Enums\KnowledgeReviewStatus;
use App\Enums\OrgRole;
use App\Models\KnowledgeSource;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true]);
    $this->withoutVite();
});

function kn_approve(KnowledgeSource $source): KnowledgeSource
{
    $source->update(['review_status' => KnowledgeReviewStatus::Approved]);

    return $source->refresh();
}

it('redirects guests and blocks individual accounts', function () {
    $this->get(route('knowledge.index'))->assertRedirect();

    $individual = User::factory()->individual()->create();
    $this->actingAs($individual)->get(route('knowledge.index'))->assertForbidden();
});

it('shows the library to organizational users and the system admin', function () {
    $user = User::factory()->organizational()->create();
    $this->actingAs($user)->get(route('knowledge.index'))->assertOk();

    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->get(route('knowledge.index'))->assertOk();
});

it('isolates organization libraries between tenants', function () {
    $ownerA = User::factory()->organizational()->create();
    $ownerB = User::factory()->organizational()->create();
    $orgA = kn_org($ownerA, 'A');
    kn_org($ownerB, 'B');

    $source = kn_approve(kn_source($ownerA, $orgA, null, ['title' => 'Secret A']));

    $this->actingAs($ownerA)->get(route('knowledge.show', $source))->assertOk();
    $this->actingAs($ownerB)->get(route('knowledge.show', $source))->assertForbidden();
    $this->actingAs($ownerB)->get(route('knowledge.download', $source))->assertForbidden();

    // فهرست هم نشت نمی‌کند
    expect(KnowledgeSource::query()->visibleTo($ownerB)->count())->toBe(0)
        ->and(KnowledgeSource::query()->visibleTo($ownerA)->count())->toBe(1);

    // ادمین سیستم به کتابخانه‌ی خصوصی سازمان‌ها دسترسی ندارد
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->get(route('knowledge.show', $source))->assertForbidden();
    expect(KnowledgeSource::query()->visibleTo($admin)->count())->toBe(0);
});

it('hides unapproved organization sources from regular members but not from admins', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);
    $source = kn_source($owner, $org);

    $member = User::factory()->organizational()->create();
    kn_join($org, $member, OrgRole::Member);
    $admin = User::factory()->organizational()->create();
    kn_join($org, $admin, OrgRole::Admin);

    $this->actingAs($member)->get(route('knowledge.show', $source))->assertForbidden();
    $this->actingAs($admin)->get(route('knowledge.show', $source))->assertOk();

    kn_approve($source);

    $this->actingAs($member)->get(route('knowledge.show', $source))->assertOk();
});

it('lets members see approved global sources but not pending ones', function () {
    $admin = User::factory()->superAdmin()->create();
    $user = User::factory()->organizational()->create();

    $pending = kn_source($admin, null, null, ['title' => 'Pending global']);
    $approved = kn_approve(kn_source($admin, null, null, ['title' => 'Approved global']));

    $this->actingAs($user)->get(route('knowledge.show', $pending))->assertForbidden();
    $this->actingAs($user)->get(route('knowledge.show', $approved))->assertOk();
    $this->actingAs($admin)->get(route('knowledge.show', $pending))->assertOk();

    expect(KnowledgeSource::query()->visibleTo($user)->pluck('id')->all())->toBe([$approved->id]);
});

it('serves the original file only to the library managers', function () {
    $owner = User::factory()->organizational()->create();
    $org = kn_org($owner);
    $source = kn_approve(kn_source($owner, $org));

    $member = User::factory()->organizational()->create();
    kn_join($org, $member, OrgRole::Member);

    $this->actingAs($owner)->get(route('knowledge.download', $source))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs($member)->get(route('knowledge.download', $source))->assertForbidden();

    $admin = User::factory()->superAdmin()->create();
    $global = kn_approve(kn_source($admin));
    $this->actingAs($admin)->get(route('knowledge.download', $global))->assertOk();
    $this->actingAs($owner)->get(route('knowledge.download', $global))->assertForbidden();
});

it('returns 404 for a deleted source', function () {
    $owner = User::factory()->organizational()->create();
    $source = kn_source($owner, kn_org($owner));
    $url = route('knowledge.show', $source);

    $source->delete();

    $this->actingAs($owner)->get($url)->assertNotFound();
});
