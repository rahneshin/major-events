<?php

use App\Http\Middleware\EnsureAccountTypeSelected;
use App\Http\Middleware\ReadOnlyWhileImpersonating;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // پشت پروکسی Railway؛ بدون این، لینک‌ها و فرم‌ها http تولید می‌شوند
        $middleware->trustProxies(at: '*');

        // route با نام `login` وجود ندارد؛ بدون این خط، مهمان روی صفحات auth خطای ۵۰۰ می‌گرفت
        $middleware->redirectGuestsTo(fn () => route('auth.login'));

        $middleware->alias([
            'account.type' => EnsureAccountTypeSelected::class,
        ]);

        // فقط روی درخواست‌های عادی وب؛ Livewire داخل middleware خودش رد می‌شود
        $middleware->web(append: [
            EnsureAccountTypeSelected::class,
            // Step 17B: قفل فقط‌خواندنی هنگام «مشاهده به‌جای کاربر»
            ReadOnlyWhileImpersonating::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
