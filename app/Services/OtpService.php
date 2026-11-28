<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Notifications\OtpLoginNotification;
use App\Support\RoleRedirector;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class OtpService
{
    /**
     * Create an OTP challenge for the authenticated account.
     *
     * Supervisors and coordinators share the same User
     * account and web authentication guard.
     */
    public function createLoginChallenge(
        User|Admin $user,
        Request $request
    ): ?OtpChallenge {
        $session = $request->session();

        $guard = $user instanceof Admin
            ? 'admin'
            : 'web';

        $portal = $session->get('auth.portal')
            ?? RoleRedirector::roleSlugFor($user);

        abort_unless(
            $this->userCanUsePortal($user, $portal),
            403
        );

        // Generate a six-digit OTP code.
        $code = app()->environment('testing')
            ? '123456'
            : (string) random_int(100000, 999999);

        $ttlMinutes = max(
            1,
            (int) config(
                'siwes.security.otp_ttl_minutes',
                10
            )
        );

        $expiresAt = now()->addMinutes($ttlMinutes);

        $codeHash = Hash::make($code);

        // Retrieve any previous challenge associated
        // with the current session and account.
        $previousChallengeId = $session->get('otp.challenge_id');

        $previousUserId = $session->get('otp.user_id');

        $challenge = null;

        if ($user instanceof User) {
            $challenge = DB::transaction(
                function () use (
                    $user,
                    $request,
                    $previousChallengeId,
                    $previousUserId,
                    $codeHash,
                    $expiresAt
                ): OtpChallenge {

                    // Invalidate the previous OTP challenge
                    // belonging to this account and session.
                    if (
                        $previousChallengeId &&
                        (string) $previousUserId === (string) $user->id
                    ) {
                        OtpChallenge::query()
                            ->whereKey($previousChallengeId)
                            ->where('user_id', $user->id)
                            ->where('purpose', 'login')
                            ->whereNull('verified_at')
                            ->update([
                                'expires_at' => now(),
                            ]);
                    }

                    // Create the replacement login challenge.
                    return OtpChallenge::query()->create([
                        'user_id' => $user->id,

                        'code_hash' => $codeHash,

                        'purpose' => 'login',

                        'delivery_channel' => 'email',

                        'ip_address' => $request->ip(),

                        'user_agent' => Str::limit(
                            (string) $request->userAgent(),
                            1000,
                            ''
                        ),

                        'expires_at' => $expiresAt,
                    ]);
                }
            );
        }

        // Clear obsolete OTP session information.
        $session->forget([
            'otp.challenge_id',
            'otp.admin_id',
            'otp.user_id',
            'otp.code_hash',
            'otp.debug_code',
            'otp.verified_at',
            'otp.attempts',
            'otp.portal',
        ]);

        // Preserve the original authentication portal.
        $session->put([
            'auth.portal' => $portal,

            'otp.guard' => $guard,

            'otp.portal' => $portal,

            'otp.verified' => false,

            'otp.attempts' => 0,

            'otp.expires_at' => $expiresAt->toISOString(),
        ]);

        // Administrators use session-based OTP verification.
        if ($user instanceof Admin) {
            $session->put([
                'otp.challenge_id' => null,

                'otp.admin_id' => $user->id,

                'otp.user_id' => null,

                'otp.code_hash' => $codeHash,
            ]);

            $this->deliverCode(
                $user,
                $code,
                $ttlMinutes
            );

            return null;
        }

        // Supervisors, coordinators and students use
        // database-backed OTP challenges.
        $session->put([
            'otp.challenge_id' => $challenge->id,

            'otp.user_id' => $user->id,

            'otp.admin_id' => null,
        ]);

        $this->deliverCode(
            $user,
            $code,
            $ttlMinutes
        );

        return $challenge;
    }

    /**
     * Retrieve the expiration time for the current challenge.
     */
    public function expiresAt(
        User|Admin $user,
        Request $request
    ): ?Carbon {
        // Ensure the OTP belongs to the authenticated
        // account, guard and selected portal.
        if (! $this->matchesSession($user, $request)) {
            return null;
        }

        if ($user instanceof Admin) {
            $expiresAt = $request->session()
                ->get('otp.expires_at');

            return $expiresAt
                ? Carbon::parse($expiresAt)
                : null;
        }

        return $this->challenge(
            $user,
            $request
        )?->expires_at;
    }

    /**
     * Verify the current account's OTP challenge.
     */
    public function verifyLoginChallenge(
        User|Admin $user,
        Request $request,
        string $code
    ): bool {
        $session = $request->session();

        // Reject OTP challenges belonging to another
        // account, guard or authentication portal.
        if (! $this->matchesSession($user, $request)) {
            return false;
        }

        // Prevent reuse of an already verified OTP.
        if ($session->get('otp.verified') === true) {
            return false;
        }

        $maxAttempts = $this->maxAttempts();

        // Verify an administrator's session-based OTP.
        if ($user instanceof Admin) {

            $expiresAt = $this->expiresAt(
                $user,
                $request
            );

            $hash = $session->get('otp.code_hash');

            $attempts = (int) $session->get(
                'otp.attempts',
                0
            );

            if (
                ! $expiresAt ||
                $expiresAt->isPast() ||
                ! $hash ||
                $attempts >= $maxAttempts
            ) {
                return false;
            }

            // Count every verification attempt.
            $session->put(
                'otp.attempts',
                $attempts + 1
            );

            if (! Hash::check($code, $hash)) {

                // Invalidate the code after the maximum
                // permitted number of failed attempts.
                if (($attempts + 1) >= $maxAttempts) {
                    $session->forget([
                        'otp.code_hash',
                        'otp.debug_code',
                    ]);
                }

                return false;
            }

            // Mark the administrator's OTP as verified.
            $session->put([
                'otp.verified' => true,

                'otp.verified_at' => now()->toISOString(),
            ]);

            $session->forget([
                'otp.debug_code',
                'otp.code_hash',
            ]);

            return true;
        }

        // Retrieve the database-backed user challenge.
        $challenge = $this->challenge(
            $user,
            $request
        );

        return $challenge !== null
            && $this->verify($challenge, $code);
    }

    /**
     * Retrieve the current user's login challenge.
     */
    public function challenge(
        User $user,
        Request $request
    ): ?OtpChallenge {
        if (! $this->matchesSession($user, $request)) {
            return null;
        }

        $challengeId = $request->session()
            ->get('otp.challenge_id');

        if (! $challengeId) {
            return null;
        }

        return OtpChallenge::query()
            ->whereKey($challengeId)
            ->where('user_id', $user->id)
            ->where('purpose', 'login')
            ->first();
    }

    /**
     * Verify a database-backed OTP challenge.
     *
     * Database row locking prevents simultaneous requests
     * from successfully verifying the same challenge twice.
     */
    public function verify(
        OtpChallenge $challenge,
        string $code
    ): bool {
        $maxAttempts = $this->maxAttempts();

        $verified = DB::transaction(
            function () use (
                $challenge,
                $code,
                $maxAttempts
            ): bool {

                // Lock and retrieve the latest challenge state.
                $lockedChallenge = OtpChallenge::query()
                    ->lockForUpdate()
                    ->find($challenge->id);

                if (! $lockedChallenge) {
                    return false;
                }

                // Reject expired or previously verified challenges.
                if (
                    $lockedChallenge->isExpired() ||
                    $lockedChallenge->isVerified()
                ) {
                    return false;
                }

                // Enforce the configured attempt limit.
                if ($lockedChallenge->attempts >= $maxAttempts) {
                    return false;
                }

                // Count the current verification attempt.
                $lockedChallenge->increment('attempts');

                if (! Hash::check(
                    $code,
                    $lockedChallenge->code_hash
                )) {
                    return false;
                }

                // Mark the challenge as successfully verified.
                $lockedChallenge->forceFill([
                    'verified_at' => now(),
                ])->save();

                return true;
            }
        );

        if (! $verified) {
            return false;
        }

        // Preserve compatibility with the existing
        // OTP verification controller and middleware.
        session([
            'otp.verified' => true,

            'otp.verified_at' => now()->toISOString(),
        ]);

        session()->forget([
            'otp.debug_code',
        ]);

        return true;
    }

    /**
     * Confirm that the OTP belongs to the current
     * authenticated account, guard and selected portal.
     */
    private function matchesSession(
        User|Admin $user,
        Request $request
    ): bool {
        $session = $request->session();

        $expectedGuard = $user instanceof Admin
            ? 'admin'
            : 'web';

        $portal = $session->get('auth.portal');

        $otpPortal = $session->get('otp.portal');

        if ($session->get('otp.guard') !== $expectedGuard) {
            return false;
        }

        if (
            ! is_string($portal) ||
            $portal !== $otpPortal
        ) {
            return false;
        }

        if (! $this->userCanUsePortal($user, $portal)) {
            return false;
        }

        $sessionAccountId = $user instanceof Admin
            ? $session->get('otp.admin_id')
            : $session->get('otp.user_id');

        return $sessionAccountId !== null
            && (string) $sessionAccountId === (string) $user->id;
    }

    /**
     * Determine whether the account is permitted
     * to authenticate through the selected portal.
     */
    private function userCanUsePortal(
        User|Admin $user,
        mixed $portal
    ): bool {
        if ($user->status !== 'active') {
            return false;
        }

        return match ($portal) {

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
     * Retrieve the maximum permitted OTP attempts.
     */
    private function maxAttempts(): int
    {
        return max(
            1,
            (int) config(
                'siwes.security.otp_max_attempts',
                5
            )
        );
    }

    /**
     * Deliver the OTP through the existing
     * email notification system.
     */
    private function deliverCode(
        User|Admin $user,
        string $code,
        int $ttlMinutes
    ): void {
        $user->notify(
            new OtpLoginNotification(
                $code,
                $ttlMinutes
            )
        );

        // Only expose the debug code in development
        // and automated testing environments.
        if (app()->environment(['local', 'testing'])) {
            session([
                'otp.debug_code' => $code,
            ]);
        }
    }
}
