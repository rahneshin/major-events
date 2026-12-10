<?php

namespace App\Http\Middleware;

use App\Services\Access\ImpersonationService;
use App\Support\ReadOnlyGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Step 17B — هنگام «مشاهده به‌جای کاربر»:
 *  - قفل نوشتن دیتابیس فعال می‌شود (ReadOnlyGuard)
 *  - درخواست‌های غیر GET رد می‌شوند، به‌جز بازگشت به حساب ادمین و درخواست‌های Livewire
 *    (آن‌ها اجازه‌ی نوشتن ندارند چون قفل DB جلوی هر ذخیره را می‌گیرد)
 *  - بعد از مدت مجاز خودکار به حساب ادمین برمی‌گردد
 */
class ReadOnlyWhileImpersonating
{
    public function __construct(private readonly ImpersonationService $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        ReadOnlyGuard::deactivate();

        if (! $request->hasSession() || ! $request->session()->has(ImpersonationService::SESSION_ADMIN)) {
            return $next($request);
        }

        if ($this->impersonation->expired()) {
            $this->impersonation->stop('expired');

            if ($this->isLivewire($request)) {
                abort(403, __('access.imp_expired'));
            }

            return redirect()->route('admin.users')->with('error', __('access.imp_expired'));
        }

        ReadOnlyGuard::activate();

        try {
            if (! $request->isMethodSafe() && ! $this->isAllowedWrite($request)) {
                abort(403, __('access.read_only'));
            }

            return $next($request);
        } finally {
            // قفل فقط تا پایان پردازش همین درخواست؛ مستقل از اینکه terminate اجرا شود یا نه
            ReadOnlyGuard::deactivate();
        }
    }

    public function terminate(Request $request, Response $response): void
    {
        ReadOnlyGuard::deactivate();
    }

    private function isAllowedWrite(Request $request): bool
    {
        if ($request->routeIs('impersonation.stop')) {
            return true;
        }

        // آپلود فایل Livewire اجازه ندارد
        if ($request->routeIs('livewire.upload-file') || str_contains($request->path(), 'upload-file')) {
            return false;
        }

        return $this->isLivewire($request);
    }

    private function isLivewire(Request $request): bool
    {
        return $request->hasHeader('X-Livewire')
            || $request->is('livewire/*')
            || $request->routeIs('livewire.*');
    }
}
