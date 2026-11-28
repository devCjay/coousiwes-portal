<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OtpService;
use App\Support\AjaxResponse;
use App\Support\OtpRequirement;
use App\Support\RoleRedirector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(string $role): View
    {
        abort_unless(
            in_array($role, ['admin', 'supervisor', 'coordinator', 'student'], true),
            404
        );

        return view('pages.auth.login', [
            'role' => $role === 'coordinator'
                ? 'Coordinator'
                : ucfirst($role),
        ]);
    }

    public function store(
        Request $request,
        string $role,
        AuditLogger $auditLogger,
        OtpService $otpService
    ): JsonResponse|RedirectResponse {
        abort_unless(
            in_array($role, ['admin', 'supervisor', 'coordinator', 'student'], true),
            404
        );

        $credentials = $this->credentials($request, $role);

        // Supervisors, coordinators and students use the same web guard.
        // Administrators retain their separate admin guard.
        $guard = $role === 'admin' ? 'admin' : 'web';

        if (! Auth::guard($guard)->attempt(
            $credentials,
            $request->boolean('remember')
        )) {
            $auditLogger->record(
                'auth.login_failed',
                null,
                $request,
                metadata: [
                    'identifier' => $role === 'student'
                        ? $request->string('matric_no')->toString()
                        : $request->string('email')->lower()->toString(),
                    'portal' => $role,
                ]
            );

            throw ValidationException::withMessages([
                $this->loginField($role) =>
                    'The provided credentials do not match our records.',
            ]);
        }

        // Regenerate session to prevent session fixation.
        $request->session()->regenerate();

        Auth::shouldUse($guard);

        /** @var User|Admin $user */
        $user = Auth::guard($guard)->user();

        // Ensure the account is active.
        if ($user->status !== 'active') {
            Auth::guard($guard)->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                $this->loginField($role) =>
                    'This account is not active. Contact the SIWES office for support.',
            ]);
        }

        // Verify that the user is authorised to access
        // the selected login portal.
        if (! $this->userCanUsePortal($user, $role)) {
            $auditLogger->record(
                'auth.portal_denied',
                $user,
                $request,
                metadata: [
                    'portal' => $role,
                ]
            );

            Auth::guard($guard)->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(403);
        }

        // Remove any OTP verification status from a previous login.
        $request->session()->forget('otp.verified');

        // Preserve the authorised portal throughout the session.
        // A user with both roles can log in through either portal
        // using the same email address and password.
        $request->session()->put('auth.portal', $role);

        // Update the user's last login timestamp.
        $user->forceFill([
            'last_login_at' => now(),
        ])->save();

        $auditLogger->record(
            'auth.login_success',
            $user,
            $request,
            metadata: [
                'portal' => $role,
            ]
        );

        // Determine whether OTP verification is required.
        if (OtpRequirement::requiredFor($user)) {
            $challenge = $otpService->createLoginChallenge(
                $user,
                $request
            );

            $auditLogger->record(
                'otp.challenge_created',
                $user,
                $request,
                $challenge,
                [
                    'portal' => $role,
                ]
            );

            return AjaxResponse::success(
                $request,
                'A login OTP has been sent to your email address.',
                route('otp.show', absolute: false)
            );
        }

        // Mark the session as verified when OTP is not required.
        $request->session()->put('otp.verified', true);

        // Redirect according to the selected and authorised portal,
        // rather than the user's default role.
        return AjaxResponse::success(
            $request,
            'Signed in successfully.',
            RoleRedirector::dashboardFor($user, $role)
        );
    }

    public function destroy(
        Request $request,
        AuditLogger $auditLogger
    ): JsonResponse|RedirectResponse {
        // Handle administrator impersonation of a supervisor.
        if ($request->session()->has('admin.impersonating_supervisor_id')) {
            $auditLogger->record(
                'supervisors.impersonation_ended',
                $request->user(),
                $request,
                metadata: [
                    'supervisor_id' => $request->session()->get(
                        'admin.impersonating_supervisor_id'
                    ),
                ]
            );

            Auth::guard('web')->logout();

            $request->session()->forget([
                'admin.impersonating_admin_id',
                'admin.impersonating_supervisor_id',
                'auth.portal',
            ]);

            if ($request->expectsJson()) {
                return AjaxResponse::success(
                    $request,
                    'Supervisor session ended.',
                    route('admin.dashboard')
                );
            }

            return redirect()->route('admin.dashboard');
        }

        /** @var User|Admin|null $user */
        $user = $request->user();

        if ($user) {
            $auditLogger->record(
                'auth.logout',
                $user,
                $request
            );
        }

        // Log out both authentication guards.
        Auth::guard('web')->logout();
        Auth::guard('admin')->logout();

        // Clear all session data, including the selected portal.
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return AjaxResponse::success(
                $request,
                'Signed out successfully.',
                route('home')
            );
        }

        return redirect()
            ->route('home')
            ->with('status', 'Signed out successfully.')
            ->with('toast_title', 'Logout successful')
            ->with('toast_tone', 'success');
    }

    /**
     * Determine whether the authenticated user is authorised
     * to access the requested portal.
     */
    private function userCanUsePortal(
        User|Admin $user,
        string $role
    ): bool {
        return match ($role) {
            'admin' => $user instanceof Admin,

            'supervisor' => $user instanceof User
                && $user->supervisor()->exists(),

            'coordinator' => $user instanceof User
                && $user->siwesCoordinator()->exists(),

            'student' => $user instanceof User
                && $user->student()->exists(),

            default => false,
        };
    }

    /**
     * Retrieve the appropriate authentication credentials
     * for the selected portal.
     *
     * @return array<string, mixed>
     */
    private function credentials(
        Request $request,
        string $role
    ): array {
        // Administrators, supervisors and coordinators
        // authenticate using email and password.
        if ($role !== 'student') {
            return $request->validate([
                'email' => ['required', 'email'],
                'password' => ['required', 'string'],
            ]);
        }

        // Students authenticate using matriculation number
        // and password.
        $validated = $request->validate([
            'matric_no' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $student = Student::query()
            ->with('user')
            ->where(
                'matric_no',
                trim((string) $validated['matric_no'])
            )
            ->first();

        return [
            'id' => $student?->user?->id ?? 0,
            'password' => $validated['password'],
        ];
    }

    /**
     * Determine the appropriate login field for error messages.
     */
    private function loginField(string $role): string
    {
        return $role === 'student'
            ? 'matric_no'
            : 'email';
    }
}
