<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Access\ImpersonationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

class ImpersonationController extends Controller
{
    public function start(Request $request, User $user, ImpersonationService $service): RedirectResponse
    {
        Gate::authorize('access-admin');

        try {
            $service->start($request->user(), $user, $request->ip(), $request->userAgent());
        } catch (InvalidArgumentException $e) {
            return redirect()->route('admin.users')->with('error', $e->getMessage());
        }

        return redirect()->route('app.dashboard');
    }

    public function stop(ImpersonationService $service): RedirectResponse
    {
        $admin = $service->stop('manual');

        abort_if($admin === null, 403);

        return redirect()->route('admin.users')->with('success', __('access.imp_stopped'));
    }
}
