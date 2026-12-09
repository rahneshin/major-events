<?php

require_once __DIR__ . '/KnowledgeTestHelpers.php';

use App\Enums\KnowledgeReviewStatus;
use App\Models\Event;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeSource;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Llm\FakeLlmClient;
use App\Services\Knowledge\Embedding\ChunkEmbedder;
use App\Services\Knowledge\KnowledgeIndexer;

/**
 * Helper های تست Step 17 (پیشوند `ai_`). هر فایل تست آن را `require_once` می‌کند تا تنها هم قابل اجرا باشد.
 */
function ai_fake(bool $configured = true): FakeLlmClient
{
    $fake = new FakeLlmClient($configured);
    app()->instance(LlmClient::class, $fake);

    return $fake;
}

/**
 * رویداد کامل (بدون خلأ) متعلق به یک کاربر سازمانی.
 *
 * @param  array<string, mixed>  $overrides
 * @return array{0: User, 1: Event}
 */
function ai_event(?User $owner = null, array $overrides = []): array
{
    $owner ??= User::factory()->organizational()->create();
    $event = tk_event($owner);
    $event->update($overrides + [
        'sport_type' => 'فوتسال',
        'start_date' => '2027-03-21',
        'end_date' => '2027-03-23',
        'city' => 'کرج',
        'expected_participants' => 200,
        'expected_spectators' => 500,
        'budget_estimate' => 5_000_000_000,
        'main_goal_type' => 'participation',
    ]);

    return [$owner, $event->refresh()];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ai_rec(array $overrides = []): array
{
    return array_merge([
        'local_id' => 'R1',
        'title' => 'ثبت‌نام آنلاین شرکت‌کنندگان',
        'rationale' => 'برای کاهش صف و جمع‌آوری داده‌ی شرکت‌کنندگان.',
        'goal_link' => 'هدف توسعه‌ی مشارکت',
        'action_description' => 'راه‌اندازی فرم ثبت‌نام آنلاین و تأیید ثبت‌نام‌ها.',
        'target_group' => 'نوجوانان',
        'owner_role' => 'کمیته‌ی اجرایی',
        'phase' => 'pre',
        'start_offset_days' => -60,
        'due_offset_days' => -30,
        'depends_on' => [],
        'resource_requirements' => null,
        'estimated_cost_rial' => null,
        'cost_basis' => null,
        'risk_level' => 'low',
        'kpi' => ['name' => 'نرخ ثبت‌نام', 'measure' => 'تعداد', 'target' => '200'],
        'assumptions' => [],
        'evidence_status' => 'design_suggestion',
        'evidence_refs' => [],
        'needs_expert_review' => false,
        'expert_review_reason' => null,
    ], $overrides);
}

/**
 * @param  list<array<string, mixed>>|null  $recs
 * @return array<string, mixed>
 */
function ai_output(?array $recs = null, array $overrides = []): array
{
    return array_merge([
        'summary' => 'خلاصه‌ی ماژول',
        'known_facts' => ['رویداد ۲۰۰ شرکت‌کننده دارد'],
        'assumptions' => [],
        'information_gaps' => [],
        'recommendations' => $recs ?? [ai_rec()],
    ], $overrides);
}

/** متن منبع نمونه؛ واژه‌ها با پرس‌وجوی ماژول strategy و budget همخوان است */
function ai_blocks(): array
{
    return [
        ['h1', 'Chapter 2 Event Concept and Strategic Planning'],
        ['p', trim(str_repeat('strategic planning goals stakeholders feasibility and mission for the sport event concept. ', 10))],
        ['h1', 'Chapter 5 Budget'],
        ['p', trim(str_repeat('budget cost revenue cash flow planning for the sport event. ', 12))],
    ];
}

/** منبع تأییدشده، ایندکس‌شده و embed‌شده (نیازمند Storage::fake('local') و knowledge.run_inline=true) */
function ai_ready_source(User $actor, ?Organization $organization = null, ?array $blocks = null): KnowledgeSource
{
    $source = kn_source($actor, $organization, $blocks ?? ai_blocks());
    $source->update(['review_status' => KnowledgeReviewStatus::Approved]);
    app(KnowledgeIndexer::class)->index($source->refresh());
    app(ChunkEmbedder::class)->embedPending($source->id);

    return $source->refresh();
}

/** @return list<int> */
function ai_chunk_ids(KnowledgeSource $source): array
{
    return KnowledgeChunk::query()
        ->where('knowledge_source_id', $source->id)
        ->orderBy('id')
        ->pluck('id')
        ->map(fn ($id) => (int) $id)
        ->all();
}

/** شناسه‌ی chunk هایی که واقعاً در پرامپت فرستاده شده‌اند */
function ai_prompt_chunk_ids(string $prompt): array
{
    preg_match_all('/<<<EVIDENCE chunk_id=(\d+)/', $prompt, $matches);

    return array_map('intval', $matches[1]);
}
