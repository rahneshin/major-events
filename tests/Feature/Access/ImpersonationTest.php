<?php

use App\Exceptions\ReadOnlyImpersonationException;
use App\Models\ImpersonationLog;
use App\Models\Task;
use App\Models\User;
use App\Services\Access\ImpersonationService;
use App\Support\ReadOnlyGuard;
use Illuminate\Support\Facades\DB;

function im_admin(): User
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_super_admin' => true])->save();

    return $admin->refresh();
}

/** @return array<string, mixed> نشست در حال مشاهده به‌جای کاربر */
function im_session(User $admin, ?ImpersonationLog $log = null, ?string $startedAt = null): array
{
    $log ??= ImpersonationLog::query()->create([
        'admin_id' => $admin->id,
        'target_id' => User::factory()->create()->id,
        'started_at' => now(),
    ]);

    return [
        ImpersonationService::SESSION_ADMIN => $admin->id,
        ImpersonationService::SESSION_LOG => $log->id,
        ImpersonationService::SESSION_STARTED => $startedAt ?? now()->toIso8601String(),
    ];
}

afterEach(function () {
    ReadOnlyGuard::deactivate();
});

it('starts a read-only view as another user and records it', function () {
    $admin = im_admin();
    $target = User::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.impersonate.start', ['user' => $target->uuid]))
        ->assertRedirect(route('app.dashboard'));

    $log = ImpersonationLog::query()->firstOrFail();

    expect(auth()->id())->toBe($target->id)
        ->and($log->admin_id)->toBe($admin->id)
        ->and($log->target_id)->toBe($target->id)
        ->and($log->ended_at)->toBeNull()
        ->and(session(ImpersonationService::SESSION_ADMIN))->toBe($admin->id);
});

it('refuses to impersonate admins, suspended users or oneself, and refuses non-admins', function () {
    $admin = im_admin();
    $otherAdmin = im_admin();
    $suspended = User::factory()->create(['status' => 'suspended']);

    foreach ([$otherAdmin, $suspended, $admin] as $target) {
        $this->actingAs($admin)
            ->post(route('admin.impersonate.start', ['user' => $target->uuid]))
            ->assertRedirect(route('admin.users'))
            ->assertSessionHas('error');
    }

    $this->actingAs(User::factory()->create())
        ->post(route('admin.impersonate.start', ['user' => User::factory()->create()->uuid]))
        ->assertForbidden();

    expect(ImpersonationLog::query()->count())->toBe(0);
});

it('shows the banner and lets the page render while impersonating', function () {
    $admin = im_admin();
    $target = User::factory()->create();

    $this->withSession(im_session($admin))
        ->actingAs($target)
        ->get(route('app.dashboard'))
        ->assertOk()
        ->assertSee(__('access.imp_stop'));
});

it('blocks every non-GET request except stopping the view and livewire calls', function () {
    $admin = im_admin();
    $target = User::factory()->create();

    $this->withSession(im_session($admin))
        ->actingAs($target)
        ->post(route('auth.logout'))
        ->assertForbidden();

    expect(ReadOnlyGuard::isActive())->toBeFalse(); // پس از درخواست خاموش شد
});

it('stops the view, restores the admin and closes the log', function () {
    $admin = im_admin();
    $target = User::factory()->create();
    $log = ImpersonationLog::query()->create(['admin_id' => $admin->id, 'target_id' => $target->id, 'started_at' => now()]);

    $this->withSession(im_session($admin, $log))
        ->actingAs($target)
        ->post(route('impersonation.stop'))
        ->assertRedirect(route('admin.users'));

    expect(auth()->id())->toBe($admin->id)
        ->and($log->refresh()->ended_at)->not->toBeNull()
        ->and($log->ended_reason)->toBe('manual')
        ->and(session(ImpersonationService::SESSION_ADMIN))->toBeNull();
});

it('refuses to stop when nobody is being impersonated', function () {
    $this->actingAs(User::factory()->create())->post(route('impersonation.stop'))->assertForbidden();
});

it('ends the view automatically after the allowed time', function () {
    config(['access.impersonation.max_minutes' => 30]);

    $admin = im_admin();
    $target = User::factory()->create();
    $log = ImpersonationLog::query()->create(['admin_id' => $admin->id, 'target_id' => $target->id, 'started_at' => now()->subHours(2)]);

    $this->withSession(im_session($admin, $log, now()->subHours(2)->toIso8601String()))
        ->actingAs($target)
        ->get(route('app.dashboard'))
        ->assertRedirect(route('admin.users'));

    expect($log->refresh()->ended_reason)->toBe('expired')
        ->and(auth()->id())->toBe($admin->id);
});

it('rejects Eloquent writes and raw SQL writes while the read-only guard is active', function () {
    $user = User::factory()->create();

    ReadOnlyGuard::activate();

    expect(fn () => $user->forceFill(['name' => 'تغییر'])->save())->toThrow(ReadOnlyImpersonationException::class)
        ->and(fn () => User::factory()->create())->toThrow(ReadOnlyImpersonationException::class)
        ->and(fn () => $user->delete())->toThrow(ReadOnlyImpersonationException::class)
        ->and(fn () => DB::table('users')->where('id', $user->id)->update(['name' => 'x']))->toThrow(ReadOnlyImpersonationException::class)
        ->and(fn () => DB::table('tasks')->insert(['title' => 'x']))->toThrow(ReadOnlyImpersonationException::class)
        ->and(fn () => Task::query()->update(['title' => 'x']))->toThrow(ReadOnlyImpersonationException::class);

    // خواندن آزاد است
    expect(User::query()->count())->toBeGreaterThan(0);

    ReadOnlyGuard::deactivate();

    expect(fn () => $user->forceFill(['name' => 'مجاز'])->save())->not->toThrow(ReadOnlyImpersonationException::class);
});

it('allows only framework tables (session, cache) through the sql guard', function () {
    ReadOnlyGuard::activate();

    ReadOnlyGuard::inspectSql('insert into "sessions" ("id", "payload") values (?, ?)');
    ReadOnlyGuard::inspectSql('update "sessions" set "payload" = ? where "id" = ?');
    ReadOnlyGuard::inspectSql('delete from "cache" where "key" = ?');
    ReadOnlyGuard::inspectSql('select * from "tasks"');

    expect(fn () => ReadOnlyGuard::inspectSql('insert into "tasks" ("title") values (?)'))->toThrow(ReadOnlyImpersonationException::class)
        ->and(fn () => ReadOnlyGuard::inspectSql('  UPDATE "users" set "name" = ?'))->toThrow(ReadOnlyImpersonationException::class)
        ->and(fn () => ReadOnlyGuard::inspectSql('delete from "sessions_backup"'))->toThrow(ReadOnlyImpersonationException::class)
        ->and(fn () => ReadOnlyGuard::inspectSql('truncate table "tasks"'))->toThrow(ReadOnlyImpersonationException::class);
});
