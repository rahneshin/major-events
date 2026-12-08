<?php

require_once __DIR__ . '/../../Support/KnowledgeTestHelpers.php';

use App\Models\KnowledgeSource;
use App\Services\Knowledge\Extraction\ExtractedPage;
use App\Services\Knowledge\QualityFlagger;
use App\Services\Knowledge\TopicTagger;

function kn_page(string $title, string $text, ?string $error = null): ExtractedPage
{
    return new ExtractedPage(1, 'slide', $title, null, $text, null, $error);
}

it('flags off-topic pages such as ECG slides', function () {
    $flags = app(QualityFlagger::class)->flag(
        kn_page('ECG Basics', 'Electrode placement for chest leads V1 to V6'),
        new KnowledgeSource,
    );

    expect($flags)->toHaveKey('irrelevant')
        ->and($flags['irrelevant']['reason'])->toBe('off_topic');
});

it('flags outdated pages only when the newest year is older than the threshold', function () {
    $flagger = app(QualityFlagger::class);
    $old = $flagger->flag(kn_page('Attendance', 'In 2008 the tournament had many sponsors and spectators.'), new KnowledgeSource);
    $mixed = $flagger->flag(kn_page('Trend', 'From 2008 to ' . now()->year . ' the event sponsors grew a lot.'), new KnowledgeSource);

    expect($old)->toHaveKey('outdated')
        ->and($old['outdated']['years'])->toBe([2008])
        ->and($mixed)->not->toHaveKey('outdated');
});

it('flags foreign legal references unless the source is from that jurisdiction', function () {
    $page = kn_page('Safety', 'Facilities must comply with ADA and OSHA rules. Call 911 for event risk emergencies.');

    $foreign = app(QualityFlagger::class)->flag($page, new KnowledgeSource(['jurisdiction' => 'IR']));
    $own = app(QualityFlagger::class)->flag($page, new KnowledgeSource(['jurisdiction' => 'US']));

    expect($foreign)->toHaveKey('foreign_jurisdiction')
        ->and($foreign['foreign_jurisdiction']['jurisdictions'])->toBe(['US'])
        ->and($own)->not->toHaveKey('foreign_jurisdiction');
});

it('does not flag a normal on-topic page', function () {
    $flags = app(QualityFlagger::class)->flag(
        kn_page('Sponsorship', 'Sponsorship packages and event budget planning for the tournament.'),
        new KnowledgeSource,
    );

    expect($flags)->toBe([]);
});

it('flags low-relevance long pages unless the source belongs to another domain', function () {
    $text = trim(str_repeat('alpha beta gamma delta ', 12));
    $page = kn_page('Misc', $text);

    $default = app(QualityFlagger::class)->flag($page, new KnowledgeSource);
    $other = app(QualityFlagger::class)->flag($page, new KnowledgeSource(['domain_tags' => ['cooking']]));

    expect($default)->toHaveKey('irrelevant')
        ->and($default['irrelevant']['reason'])->toBe('low_relevance')
        ->and($other)->not->toHaveKey('irrelevant');
});

it('keeps extraction errors as a flag', function () {
    $flags = app(QualityFlagger::class)->flag(kn_page('Broken', '', 'page_unreadable'), new KnowledgeSource);

    expect($flags)->toHaveKey('extraction_error');
});

it('suggests topics only with at least two distinct keywords', function () {
    $tagger = app(TopicTagger::class);

    expect($tagger->suggest('Sponsorship packages include naming rights and activation plans'))->toContain('sponsorship')
        ->and($tagger->suggest('Hello world'))->toBe([]);
});
