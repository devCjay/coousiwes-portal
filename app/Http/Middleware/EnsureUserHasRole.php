<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\User;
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
     * Supports multiple appointments on a single User account
     * while preserving Administrator impersonation.
     *
     * @param Closure(Request): (Response) $next
     */
    public function handle(
        Request $request,
        Closure $next,
        string ...$roles
    ): Response {

        /*
        |--------------------------------------------------------------------------
        | Identify Administrator routes
        |--------------------------------------------------------------------------
        */

        $isAdminRequest = $request->is('admin/*')
            || $request->routeIs('admin.*');

        /*
        |--------------------------------------------------------------------------
        | Restore Administrator impersonation
        |--------------------------------------------------------------------------
        */

        if (
            $isAdminRequest &&
            $request->session()->has('admin.impersonating_admin_id')
        ) {
            $admin = Admin::query()->find(
                (int) $request->session()->get(
                    'admin.impersonating_admin_id'
                )
            );

            if ($admin?->status === Admin::STATUS_ACTIVE) {
                Auth::guard('admin')->login($admin);
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Resolve the correct authenticated account
        |--------------------------------------------------------------------------
        |
        | Administrator authorization must remain tied to
        | the admin guard on Administrator routes.
        |
        */

        $user = $isAdminRequest
            ? Auth::guard('admin')->user()
            : $request->user();

        if ($isAdminRequest && $user) {
            Auth::shouldUse('admin');

            $request->setUserResolver(
                static fn () => $user
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Unauthenticated access
        |--------------------------------------------------------------------------
        */

        if (! $user) {
            abort(403);
        }

        /*
        |--------------------------------------------------------------------------
        | Administrator authorization
        |--------------------------------------------------------------------------
        */

        if ($user instanceof Admin) {

            if (
                in_array('super-admin', $roles, true) &&
                PortalPermission::isRootAdmin($user)
            ) {
                return $next($request);
            }

            if (
                in_array('admin', $roles, true) &&
                $user->status === Admin::STATUS_ACTIVE
            ) {
                return $next($request);
            }

            abort(403);
        }

        /*
        |--------------------------------------------------------------------------
        | Regular User authorization
        |--------------------------------------------------------------------------
        */

        if ($user instanceof User) {

            foreach ($roles as $role) {

                $allowed = match ($role) {

                    'supervisor' =>
                        $user->canAccessSupervisorPortal(),

                    'coordinator' =>
                        $user->canAccessCoordinatorPortal(),

                    'student' =>
                        $user->canAccessStudentPortal(),

                    default =>
                        $user->hasRole($role),
                };

                if ($allowed) {
                    return $next($request);
                }
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Reject unauthorized access
        |--------------------------------------------------------------------------
        */

        abort(403);
    }
}
