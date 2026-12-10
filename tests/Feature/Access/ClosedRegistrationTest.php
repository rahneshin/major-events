<?php

use App\Enums\EventRole;
use App\Enums\LoginAccessReason;
use App\Livewire\Auth\PhoneLogin;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\Organization;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\Access\LoginAccess;
use App\Services\OtpService;
use App\Services\Sms\NullSmsGateway;
use App\Services\Sms\SmsGateway;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    config(['access.registration_open' => false, 'access.allow_invited' => true, 'access.invited_can_host' => false]);
    app()->bind(SmsGateway::class, NullSmsGateway::class);
    RateLimiter::clear('otp-phone:+989121110000');
    RateLimiter::clear('otp-phone-hourly:+989121110000');
    RateLimiter::clear('otp-ip:127.0.0.1');
});

function ca_otp(string $phone, string $code = '123456'): void
{
    OtpCode::query()->create([
        'phone' => $phone,
        'code_hash' => Hash::make($code),
        'purpose' => 'login',
        'expires_at' => now()->addMinutes(2),
        'attempts' => 0,
    ]);
}

function ca_invite(string $phone, array $overrides = []): EventInvitation
{
    $owner = User::factory()->create();
    $event = tk_event($owner);

    return EventInvitation::query()->create($overrides + [
        'event_id' => $event->id,
        'phone' => $phone,
        'role' => EventRole::Member,
        'token_hash' => EventInvitation::hashToken(bin2hex(random_bytes(8))),
        'invited_by' => $owner->id,
        'expires_at' => now()->addDay(),
        'status' => 'pending',
    ]);
}

it('does not create a code or send an sms for an unknown phone while registration is closed', function () {
    $result = app(OtpService::class)->send('09121110000', '127.0.0.1', 'test-agent');

    expect($result)->toBeNull()
        ->and(OtpCode::query()->count())->toBe(0)
        ->and(User::query()->where('phone', '+989121110000')->exists())->toBeFalse();
});

it('still rate-limits attempts for unknown phones so the endpoint cannot be hammered', function () {
    $otp = app(OtpService::class);
    $otp->send('09121110000', '127.0.0.1');

    expect(fn () => $otp->send('09121110000', '127.0.0.1'))->toThrow(ValidationException::class);
});

it('rejects verification for an unknown phone with the same message as a missing code and creates no user', function () {
    ca_otp('+989121110000'); // حتی اگر کدی وجود داشته باشد

    $expected = __('auth.code_expired');

    try {
        app(OtpService::class)->verify('09121110000', '123456', '127.0.0.1');
        $this->fail('expected ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors()['code'][0])->toBe($expected);
    }

    expect(User::query()->where('phone', '+989121110000')->exists())->toBeFalse()
        ->and(auth()->check())->toBeFalse();
});

it('lets an existing user log in', function () {
    $user = User::factory()->create(['phone' => '+989121110000']);
    $otp = app(OtpService::class);

    $otp->send('09121110000', '127.0.0.1');
    expect(OtpCode::query()->where('phone', '+989121110000')->exists())->toBeTrue();

    OtpCode::query()->delete();
    ca_otp('+989121110000');

    expect($otp->verify('09121110000', '123456', '127.0.0.1')->is($user))->toBeTrue();
});

it('lets a phone with a pending invitation log in and creates it without hosting rights', function () {
    ca_invite('+989121110000');
    $otp = app(OtpService::class);

    $otp->send('09121110000', '127.0.0.1');
    expect(OtpCode::query()->where('phone', '+989121110000')->exists())->toBeTrue();

    OtpCode::query()->delete();
    ca_otp('+989121110000');

    $user = $otp->verify('09121110000', '123456', '127.0.0.1');

    expect($user->refresh()->canHostEvents())->toBeFalse()
        ->and($user->phone_verified_at)->not->toBeNull();
});

it('can allow invited users to host when the config says so', function () {
    config(['access.invited_can_host' => true]);
    ca_invite('+989121110000');
    ca_otp('+989121110000');

    $user = app(OtpService::class)->verify('09121110000', '123456', '127.0.0.1');

    expect($user->refresh()->canHostEvents())->toBeTrue();
});

it('does not honour expired, accepted or disabled invitations', function () {
    $access = app(LoginAccess::class);

    ca_invite('+989121110000', ['expires_at' => now()->subMinute()]);
    ca_invite('+989121110001', ['status' => 'accepted']);
    ca_invite('+989121110002');

    expect($access->reasonFor('+989121110000'))->toBeNull()
        ->and($access->reasonFor('+989121110001'))->toBeNull()
        ->and($access->reasonFor('+989121110002'))->toBe(LoginAccessReason::Invited);

    config(['access.allow_invited' => false]);

    expect($access->reasonFor('+989121110002'))->toBeNull();
});

it('keeps the old open behaviour when registration is open', function () {
    config(['access.registration_open' => true]);
    ca_otp('+989121110000');

    $user = app(OtpService::class)->verify('09121110000', '123456', '127.0.0.1');

    expect($user->refresh()->canHostEvents())->toBeTrue()
        ->and(app(LoginAccess::class)->reasonFor('+989121119999'))->toBe(LoginAccessReason::Open);
});

it('reports the reason for an existing user before anything else', function () {
    config(['access.registration_open' => true]);
    User::factory()->create(['phone' => '+989121110000']);

    expect(app(LoginAccess::class)->reasonFor('+989121110000'))->toBe(LoginAccessReason::User);
});

it('shows the closed-system hint on the login page only while registration is closed', function () {
    Livewire::test(PhoneLogin::class)->assertSee(__('access.login_hint'));

    config(['access.registration_open' => true]);

    Livewire::test(PhoneLogin::class)->assertDontSee(__('access.login_hint'));
});

it('forbids creating events and organizations for users without hosting rights', function () {
    $host = User::factory()->create();
    $guest = User::factory()->create();
    $guest->forceFill(['can_host_events' => false])->save();

    $orgGuest = User::factory()->organizational()->create();
    $orgGuest->forceFill(['can_host_events' => false])->save();
    $orgHost = User::factory()->organizational()->create();

    expect($host->refresh()->can('create', Event::class))->toBeTrue()
        ->and($guest->refresh()->can('create', Event::class))->toBeFalse()
        ->and($orgHost->refresh()->can('create', Organization::class))->toBeTrue()
        ->and($orgGuest->refresh()->can('create', Organization::class))->toBeFalse();
});

it('does not let can_host_events be mass assigned', function () {
    $user = User::query()->create(['phone' => '+989121110055', 'can_host_events' => false, 'status' => 'active']);

    expect($user->refresh()->canHostEvents())->toBeTrue();
});

it('does not let a user without hosting rights open the create form', function () {
    $guest = User::factory()->create();
    $guest->forceFill(['can_host_events' => false])->save();

    $this->actingAs($guest)->get(route('events.create'))->assertForbidden();
});
