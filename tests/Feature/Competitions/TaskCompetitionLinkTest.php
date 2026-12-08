<?php

require_once __DIR__ . '/../../Support/CompetitionTestHelpers.php';

use App\Services\TaskService;

it('links a task to a competition of the same event', function () {
    $owner = cp_owner();
    $event = tk_event($owner);
    $competition = cp_competition($event, $owner);

    $task = tk_task($event, $owner, ['competition_id' => $competition->id]);

    expect($task->competition_id)->toBe($competition->id);
    expect($competition->tasks()->count())->toBe(1);
});

it('rejects a competition from another event', function () {
    $owner = cp_owner();
    $event = tk_event($owner);
    $foreign = cp_competition(tk_event($owner), $owner);

    expect(fn () => tk_task($event, $owner, ['competition_id' => $foreign->id]))->toThrow(InvalidArgumentException::class);
});

it('can change and clear the link on update, and subtasks inherit it', function () {
    $owner = cp_owner();
    $event = tk_event($owner);
    $competition = cp_competition($event, $owner);
    $service = app(TaskService::class);

    $parent = tk_task($event, $owner, ['competition_id' => $competition->id]);
    $child = tk_task($event, $owner, ['parent_id' => $parent->id]);
    expect($child->competition_id)->toBe($competition->id);

    $service->update($parent, ['competition_id' => null]);
    expect($parent->refresh()->competition_id)->toBeNull();
});
