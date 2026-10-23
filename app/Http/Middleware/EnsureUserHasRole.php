<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Support\PortalPermission;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        // During admin-to-supervisor impersonation both guards are active. Keep
        // admin authorization tied to the admin guard on admin URLs.
        $user = ($request->is('admin/*') || $request->routeIs('admin.*'))
            ? Auth::guard('admin')->user()
            : $request->user();

        if (($request->is('admin/*') || $request->routeIs('admin.*')) && $user) {
            $request->setUserResolver(static fn () => $user);
        }

        if ($user instanceof Admin && in_array('super-admin', $roles, true) && PortalPermission::isRootAdmin($user)) {
            return $next($request);
        }

        if ($user instanceof Admin && in_array('admin', $roles, true) && $user->status === Admin::STATUS_ACTIVE) {
            return $next($request);
        }

        if (
            $user instanceof \App\Models\User
            && in_array('supervisor', $roles, true)
            && $user->supervisor()->where('status', \App\Models\Supervisor::STATUS_ACTIVE)->exists()
        ) {
            return $next($request);
        }

        if (
            $user instanceof \App\Models\User
            && in_array('coordinator', $roles, true)
            && $user->siwesCoordinator()->where('status', \App\Models\SiwesCoordinator::STATUS_ACTIVE)->exists()
        ) {
            return $next($request);
        }

        if (
            $user instanceof \App\Models\User
            && in_array('student', $roles, true)
            && $user->student()->exists()
        ) {
            return $next($request);
        }

        abort_unless($user && $user->hasAnyRole($roles), 403);

        return $next($request);
    }
}
