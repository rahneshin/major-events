<?php

use App\Enums\AccountType;
use App\Enums\LoginAccessReason;
use App\Livewire\Admin\Users;
use App\Models\User;
use App\Services\Access\AdminUserService;
use App\Services\Access\LoginAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function au_admin(): User
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_super_admin' => true])->save();

    return $admin->refresh();
}

it('shows the users page only to the system admin', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.users'))->assertForbidden();

    $this->actingAs(au_admin())->get(route('admin.users'))->assertOk()->assertSee(__('access.add_user'));
});

it('lets the admin add a user who can then log in, and records who added them', function () {
    config(['access.registration_open' => false]);
    $admin = au_admin();

    Livewire::actingAs($admin)
        ->test(Users::class)
        ->set('phone', '09121234567')
        ->set('name', 'کاربر مجاز')
        ->set('accountType', 'individual')
        ->set('canHost', false)
        ->call('addUser')
        ->assertSee(__('access.user_added'));

    $user = User::query()->where('phone', '+989121234567')->firstOrFail();

    expect($user->name)->toBe('کاربر مجاز')
        ->and($user->account_type)->toBe(AccountType::Individual)
        ->and($user->canHostEvents())->toBeFalse()
        ->and($user->added_by)->toBe($admin->id)
        ->and($user->isActive())->toBeTrue()
        ->and(app(LoginAccess::class)->reasonFor('+989121234567'))->toBe(LoginAccessReason::User);
});

it('rejects duplicate and invalid phones', function () {
    $admin = au_admin();
    $existing = User::factory()->create(['phone' => '+989121234567']);
    $service = app(AdminUserService::class);

    expect(fn () => $service->create($admin, '09121234567'))->toThrow(ValidationException::class)
        ->and(fn () => $service->create($admin, 'abc'))->toThrow(ValidationException::class);

    $existing->delete(); // حذف نرم هم شماره را آزاد نمی‌کند

    expect(fn () => $service->create($admin, '09121234567'))->toThrow(ValidationException::class);
});

it('refuses user management to non-admins', function () {
    $user = User::factory()->create();
    $target = User::factory()->create();
    $service = app(AdminUserService::class);

    expect(fn () => $service->create($user, '09121234567'))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->setCanHost($user, $target, false))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->setStatus($user, $target, 'suspended'))->toThrow(AuthorizationException::class);

    Livewire::actingAs($user)->test(Users::class)->assertForbidden();
});

it('toggles hosting rights and suspends users, but never admins or itself', function () {
    $admin = au_admin();
    $other = au_admin();
    $user = User::factory()->create();

    Livewire::actingAs($admin)
        ->test(Users::class)
        ->call('toggleHost', $user->id)
        ->call('toggleStatus', $user->id);

    $user->refresh();

    expect($user->canHostEvents())->toBeFalse()
        ->and($user->isActive())->toBeFalse();

    Livewire::actingAs($admin)->test(Users::class)->call('toggleStatus', $user->id);

    expect($user->refresh()->isActive())->toBeTrue();

    $service = app(AdminUserService::class);

    expect(fn () => $service->setStatus($admin, $other, 'suspended'))->toThrow(ValidationException::class)
        ->and(fn () => $service->setStatus($admin, $admin, 'suspended'))->toThrow(ValidationException::class)
        ->and($other->refresh()->isActive())->toBeTrue();
});

it('searches users by name or phone', function () {
    $admin = au_admin();
    User::factory()->create(['name' => 'پیدا‌شدنی', 'phone' => '+989121112233']);
    User::factory()->create(['name' => 'دیگری', 'phone' => '+989129998877']);

    Livewire::actingAs($admin)
        ->test(Users::class)
        ->set('search', 'پیدا‌شدنی')
        ->assertSee('+989121112233')
        ->assertDontSee('+989129998877');
});
