<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\User;
use App\Support\OtpRequirement;
use App\Support\RoleRedirector;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfOtpVerified
{
    /**
     * Handle an incoming request.
     *
     * Prevent authenticated users who have already
     * completed OTP verification from accessing
     * the OTP verification pages again.
     *
     * Preserve the selected portal for dual-role users.
     *
     * @param Closure(Request): (Response) $next
     */
    public function handle(
        Request $request,
        Closure $next
    ): Response {

        $user = Auth::guard('admin')->user()
            ?? Auth::guard('web')->user()
            ?? $request->user();

        if (! $user) {
            return $next($request);
        }

        // Redirect users who do not require OTP
        // or have already completed verification.
        if (
            ! OtpRequirement::requiredFor($user) ||
            $request->session()->get('otp.verified') === true
        ) {

            $portal = $request->session()->get('auth.portal');

            // Administrators use their own guard.
            if ($user instanceof Admin) {
                return redirect()->route('admin.dashboard');
            }

            if ($user instanceof User) {

                // Preserve the currently selected portal
                // when it is still authorized.
                if (
                    is_string($portal) &&
                    $user->canAccessPortal($portal)
                ) {
                    return redirect()->to(
                        match ($portal) {

                            'supervisor' =>
                                route('supervisor.dashboard'),

                            'coordinator' =>
                                route('coordinator.dashboard'),

                            'student' =>
                                route('student.dashboard'),

                            default =>
                                RoleRedirector::dashboardFor($user),
                        }
                    );
                }
            }

            // Fall back to the application's default
            // dashboard resolution when no valid portal
            // has previously been selected.
            return redirect()->to(
                RoleRedirector::dashboardFor($user)
            );
        }

        return $next($request);
    }
}
