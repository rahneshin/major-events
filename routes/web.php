<?php

use App\Http\Controllers\ExportDownloadController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\KnowledgeSourceDownloadController;
use App\Http\Controllers\PublicCompetitionController;
use App\Http\Controllers\TaskAttachmentController;
use App\Livewire\Account\AccountPage;
use App\Livewire\Admin\Dashboard as AdminDashboard;
use App\Livewire\Admin\Users as AdminUsers;
use App\Livewire\App\Dashboard as AppDashboard;
use App\Livewire\Auth\CompleteProfile;
use App\Livewire\Auth\PhoneLogin;
use App\Livewire\Auth\SelectAccountType;
use App\Livewire\Auth\VerifyOtp;
use App\Livewire\Competitions\CompetitionShow;
use App\Livewire\Competitions\RankedShow;
use App\Livewire\Events\AcceptInvitation;
use App\Livewire\Events\EventForm;
use App\Livewire\Events\EventIndex;
use App\Livewire\Events\EventShow;
use App\Livewire\Knowledge\LibraryIndex;
use App\Livewire\Knowledge\SourceShow;
use App\Livewire\Notifications\NotificationCenter;
use App\Livewire\Orgs\OrganizationForm;
use App\Livewire\Orgs\OrganizationIndex;
use App\Livewire\Orgs\OrganizationShow;
use App\Livewire\System\SystemDashboard;
use App\Livewire\Tasks\MyTasks;
use App\Models\Event;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public site
|--------------------------------------------------------------------------
*/
Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('app.dashboard')
        : redirect()->route('auth.login');
})->name('home');

if (app()->environment('local')) {
    Route::get('/styleguide', function () {
        return view('styleguide');
    })->name('styleguide');
}

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
// لینک دعوت رویداد (عمومی: مهمان به ورود می‌رود و بعد از OTP برمی‌گردد)
Route::get('/invite/{token}', AcceptInvitation::class)
    ->middleware('throttle:30,1')
    ->name('events.invitation');

// Step 12E: صفحه‌ی عمومی فقط‌خواندنی ورزش (بدون ورود)
Route::get('/c/{token}', PublicCompetitionController::class)
    ->where('token', '[A-Za-z0-9]{32,64}')
    ->middleware('throttle:60,1')
    ->name('competitions.public');

Route::middleware('guest')->group(function () {
    Route::get('/login', PhoneLogin::class)->name('auth.login');
    Route::get('/verify', VerifyOtp::class)->name('auth.verify');
});

Route::middleware('auth')->group(function () {
    Route::get('/complete-profile', CompleteProfile::class)->name('auth.complete-profile');
    Route::get('/select-account-type', SelectAccountType::class)->name('auth.select-account-type');

    // Step 17B: بازگشت از «مشاهده به‌جای کاربر» (کاربر جاری همان کاربر مشاهده‌شده است، نه ادمین)
    Route::post('/impersonation/stop', [ImpersonationController::class, 'stop'])->name('impersonation.stop');

    Route::post('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('auth.login');
    })->name('auth.logout');

    Route::middleware('account.type')->group(function () {
        Route::get('/app', AppDashboard::class)->name('app.dashboard');
        Route::get('/account', AccountPage::class)->name('account.index');

        Route::get('/organizations', OrganizationIndex::class)->name('orgs.index');
        Route::get('/organizations/create', OrganizationForm::class)->name('orgs.create');
        Route::get('/organizations/{organization}', OrganizationShow::class)->name('orgs.show');
        Route::get('/organizations/{organization}/edit', OrganizationForm::class)->name('orgs.edit');

        Route::get('/events', EventIndex::class)->name('events.index');
        Route::get('/events/create', EventForm::class)->name('events.create');
        Route::get('/events/{event}', EventShow::class)->name('events.show');
        Route::get('/events/{event}/edit', EventForm::class)->name('events.edit');
        Route::get('/events/{event}/competitions/{competition}', CompetitionShow::class)->name('competitions.show');
        Route::get('/events/{event}/competitions/{competition}/ranked', RankedShow::class)->name('competitions.ranked');
        Route::get('/events/{event}/committees', function (Event $event) {
            abort_unless(auth()->user()->can('view', $event), 403);

            return redirect()->route('events.show', ['event' => $event, 'tab' => 'committees']);
        })->name('events.committees');

        // اعلان‌ها و ترجیحات (فقط اعلان‌های خود کاربر)
        Route::get('/notifications', NotificationCenter::class)->name('notifications.index');

        // «وظایف من»: فقط وظایف خود کاربر (همه‌ی رویدادهای قابل‌مشاهده)
        Route::get('/tasks', MyTasks::class)->name('tasks.mine');

        // دانلود خصوصی پیوست وظیفه: Policy `TaskPolicy@view` + scoped bindings (رویداد ← وظیفه ← پیوست)
        Route::get('/events/{event}/tasks/{task}/attachments/{attachment}', TaskAttachmentController::class)
            ->scopeBindings()
            ->name('tasks.attachments.download');

        // دانلود خصوصی خروجی (Step 14): لینک امضاشده‌ی موقت + Policy `GeneratedExportPolicy@download`
        Route::get('/exports/{export}/download', ExportDownloadController::class)
            ->middleware('signed')
            ->name('exports.download');

        // پایگاه دانش (Step 15): دسترسی با KnowledgeSourcePolicy + feature `knowledge_base`
        Route::get('/knowledge', LibraryIndex::class)->name('knowledge.index');
        Route::get('/knowledge/{source}', SourceShow::class)->name('knowledge.show');
        Route::get('/knowledge/{source}/download', KnowledgeSourceDownloadController::class)
            ->middleware('throttle:30,1')
            ->name('knowledge.download');

        // ادمین سیستم: Gate `access-admin` (غیرادمین ← ۴۰۳)
        Route::middleware('can:access-admin')->group(function () {
            Route::get('/admin', AdminDashboard::class)->name('admin.dashboard');
            Route::get('/admin/users', AdminUsers::class)->name('admin.users');
            Route::post('/admin/users/{user:uuid}/impersonate', [ImpersonationController::class, 'start'])
                ->middleware('throttle:20,1')
                ->name('admin.impersonate.start');
            Route::get('/system', SystemDashboard::class)->name('system.dashboard');
        });
    });
});
