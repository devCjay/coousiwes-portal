<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\OtpService;
use App\Support\AjaxResponse;
use App\Support\RoleRedirector;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class OtpChallengeController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $this->authenticatedUser($request);

        $portal = $this->selectedPortal($request, $user);

        $otpService = app(OtpService::class);

        $expiresAt = $user
            ? $otpService->expiresAt($user, $request)
            : null;

        // Redirect to the original login portal if the
        // OTP challenge is invalid or has expired.
        if (! $user || ! $expiresAt || $expiresAt->isPast()) {
            Auth::guard('web')->logout();
            Auth::guard('admin')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login.'.$portal)
                ->withErrors([
                    'otp' => 'Your OTP challenge has expired. Please log in again.',
                ]);
        }

        abort_unless(
            $this->userCanUsePortal($user, $portal),
            403
        );

        return view('pages.auth.otp', [
            'debugCode' => session('otp.debug_code'),
            'expiresAt' => $expiresAt,
        ]);
    }

    public function verify(
        Request $request,
        OtpService $otpService,
        AuditLogger $auditLogger
    ): JsonResponse|RedirectResponse {
        $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        $user = $this->authenticatedUser($request);

        $portal = $this->selectedPortal($request, $user);

        // Ensure the authenticated account is authorised
        // to access the selected portal.
        if ($user && ! $this->userCanUsePortal($user, $portal)) {
            $auditLogger->record(
                'auth.portal_denied',
                $user,
                $request,
                metadata: [
                    'portal' => $portal,
                ]
            );

            abort(403);
        }

        if (
            ! $user ||
            ! $otpService->verifyLoginChallenge(
                $user,
                $request,
                $request->string('code')->toString()
            )
        ) {
            if ($user) {
                $auditLogger->record(
                    'otp.verify_failed',
                    $user,
                    $request,
                    metadata: [
                        'portal' => $portal,
                    ]
                );
            }

            return AjaxResponse::error(
                $request,
                'The OTP code is invalid or has expired.',
                key: 'code'
            );
        }

        // Regenerate the session after successful verification.
        $request->session()->regenerate();

        // Mark the OTP challenge as successfully verified.
        $request->session()->put('otp.verified', true);

        // Preserve the selected portal.
        $request->session()->put('auth.portal', $portal);

        $auditLogger->record(
            'otp.verify_success',
            $user,
            $request,
            metadata: [
                'portal' => $portal,
            ]
        );

        // Redirect to the dashboard selected during login.
        return AjaxResponse::success(
            $request,
            'OTP verified successfully.',
            RoleRedirector::dashboardFor($user, $portal)
        );
    }

    public function resend(
        Request $request,
        OtpService $otpService,
        AuditLogger $auditLogger
    ): JsonResponse|RedirectResponse {
        $user = $this->authenticatedUser($request);

        abort_unless($user !== null, 403);

        $portal = $this->selectedPortal($request, $user);

        abort_unless(
            $this->userCanUsePortal($user, $portal),
            403
        );

        // Preserve the selected portal when requesting
        // a replacement OTP.
        $request->session()->put('auth.portal', $portal);

        $challenge = $otpService->createLoginChallenge(
            $user,
            $request
        );

        $auditLogger->record(
            'otp.challenge_resent',
            $user,
            $request,
            $challenge,
            [
                'portal' => $portal,
            ]
        );

        return AjaxResponse::success(
            $request,
            'A new OTP code has been generated.'
        );
    }

    /**
     * Retrieve the authenticated user using the guard
     * associated with the selected login portal.
     */
    private function authenticatedUser(
        Request $request
    ): ?Authenticatable {
        $portal = $request->session()->get('auth.portal');

        if ($portal === 'admin') {
            Auth::shouldUse('admin');

            return Auth::guard('admin')->user();
        }

        if (in_array(
            $portal,
            ['supervisor', 'coordinator', 'student'],
            true
        )) {
            Auth::shouldUse('web');

            return Auth::guard('web')->user();
        }

        // Maintain compatibility with existing sessions
        // that do not yet have a selected portal.
        $admin = Auth::guard('admin')->user();

        if ($admin !== null) {
            Auth::shouldUse('admin');

            return $admin;
        }

        $user = Auth::guard('web')->user();

        if ($user !== null) {
            Auth::shouldUse('web');

            return $user;
        }

        return $request->user();
    }

    /**
     * Retrieve the original portal selected during login.
     */
    private function selectedPortal(
        Request $request,
        ?Authenticatable $user
    ): string {
        $portal = $request->session()->get('auth.portal');

        if (
            is_string($portal) &&
            in_array(
                $portal,
                ['admin', 'supervisor', 'coordinator', 'student'],
                true
            )
        ) {
            return $portal;
        }

        return $user
            ? RoleRedirector::roleSlugFor($user)
            : 'student';
    }

    /**
     * Confirm that the user is authorised to access
     * the selected portal.
     */
    private function userCanUsePortal(
        Authenticatable $user,
        string $portal
    ): bool {
        return match ($portal) {
            'admin' => $user instanceof Admin
                && $user->status === 'active',

            'supervisor' => $user instanceof User
                && $user->status === 'active'
                && $user->supervisor()->exists(),

            'coordinator' => $user instanceof User
                && $user->status === 'active'
                && $user->siwesCoordinator()->exists(),

            'student' => $user instanceof User
                && $user->status === 'active'
                && $user->student()->exists(),

            default => false,
        };
    }
}
