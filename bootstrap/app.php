
<?php

use App\Http\Middleware\EnsureOtpIsVerified;
use App\Http\Middleware\EnsureMaintenanceMode;
use App\Http\Middleware\EnsureSupervisorProfileIsComplete;
use App\Http\Middleware\EnsureWorkshopFeeIsPaid;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureStudentProfileIsComplete;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\RedirectIfOtpVerified;
use App\Http\Middleware\SecurityHeaders;
use App\Models\Admin;
use App\Models\User;
use App\Support\OtpRequirement;
use App\Support\RoleRedirector;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {

        /*
        |--------------------------------------------------------------------------
        | Global Middleware
        |--------------------------------------------------------------------------
        */

        $middleware->append(EnsureMaintenanceMode::class);
        $middleware->append(SecurityHeaders::class);

        /*
        |--------------------------------------------------------------------------
        | CSRF Protection
        |--------------------------------------------------------------------------
        */

        $middleware->validateCsrfTokens(except: [
            'webhooks/korapay',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Redirect Authenticated Users
        |--------------------------------------------------------------------------
        |
        | Preserve the user's selected portal.
        |
        | Dual-role users must not automatically be redirected
        | to the Coordinator dashboard simply because they
        | possess both Supervisor and Coordinator roles.
        |
        */

        $middleware->redirectUsersTo(
            function (Request $request): string {

                $user = Auth::guard('admin')->user()
                    ?? Auth::guard('web')->user();

                if (! $user) {
                    return route('home');
                }

                /*
                |--------------------------------------------------------------------------
                | Determine the portal requested by the user
                |--------------------------------------------------------------------------
                */

                $requestedPortal = match (
                    $request->route()?->getName()
                ) {
                    'login.admin' => 'admin',
                    'login.supervisor' => 'supervisor',
                    'login.coordinator' => 'coordinator',
                    'login.student' => 'student',
                    default => null,
                };

                /*
                |--------------------------------------------------------------------------
                | Preserve pending OTP authentication
                |--------------------------------------------------------------------------
                |
                | Never change the selected portal while an OTP
                | challenge is awaiting verification.
                |
                */

                $otpVerified = $request->session()
                    ->get('otp.verified') === true;

                $portal = $request->session()
                    ->get('auth.portal');

                if (
                    OtpRequirement::requiredFor($user) &&
                    ! $otpVerified
                ) {

                    // Establish the portal if it has not
                    // already been selected.
                    if (! is_string($portal)) {

                        $portal = $requestedPortal
                            ?? RoleRedirector::roleSlugFor($user);

                        $request->session()->put(
                            'auth.portal',
                            $portal
                        );
                    }

                    return route('otp.show');
                }

                /*
                |--------------------------------------------------------------------------
                | Determine the active portal
                |--------------------------------------------------------------------------
                */

                if ($requestedPortal !== null) {

                    // Change the active portal only after
                    // authentication and OTP verification.
                    $canAccessRequestedPortal = match (true) {

                        $user instanceof Admin =>
                            $requestedPortal === 'admin'
                            && $user->status === 'active',

                        $user instanceof User =>
                            $user->canAccessPortal($requestedPortal),

                        default => false,
                    };

                    if ($canAccessRequestedPortal) {
                        $portal = $requestedPortal;

                        $request->session()->put(
                            'auth.portal',
                            $portal
                        );
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | Resolve the correct dashboard
                |--------------------------------------------------------------------------
                */

                if ($user instanceof Admin) {
                    return route('admin.dashboard');
                }

                if ($user instanceof User) {

                    // Validate the existing active portal.
                    if (
                        ! is_string($portal) ||
                        ! $user->canAccessPortal($portal)
                    ) {
                        $portal = RoleRedirector::roleSlugFor($user);

                        $request->session()->put(
                            'auth.portal',
                            $portal
                        );
                    }

                    return match ($portal) {

                        'supervisor' =>
                            route('supervisor.dashboard'),

                        'coordinator' =>
                            route('coordinator.dashboard'),

                        'student' =>
                            route('student.dashboard'),

                        default =>
                            RoleRedirector::dashboardFor($user),
                    };
                }

                return RoleRedirector::dashboardFor($user);
            }
        );

        /*
        |--------------------------------------------------------------------------
        | Middleware Aliases
        |--------------------------------------------------------------------------
        */

        $middleware->alias([

            // Role and permission protection
            'role.portal' => EnsureUserHasRole::class,
            'permission' => EnsureUserHasPermission::class,

            // OTP security
            'otp.verified' => EnsureOtpIsVerified::class,
            'otp.unverified' => RedirectIfOtpVerified::class,

            // Profile completion
            'student.profile.complete' => EnsureStudentProfileIsComplete::class,
            'supervisor.profile.complete' => EnsureSupervisorProfileIsComplete::class,

            // Student workshop payment
            'student.workshop.paid' => EnsureWorkshopFeeIsPaid::class,

        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) =>
                $request->is('api/*')
                || $request->expectsJson()
                || $request->ajax(),
        );

    })
    ->create();