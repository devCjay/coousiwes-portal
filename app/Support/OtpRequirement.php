<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;

class OtpRequirement
{
    /**
     * Determine whether OTP verification is required
     * for the authenticated account.
     *
     * OTP is mandatory for administrators, supervisors
     * and SIWES coordinators.
     *
     * Students may enable OTP through their account settings.
     */
    public static function requiredFor(
        ?Authenticatable $user
    ): bool {
        // Unauthenticated users do not require OTP.
        if ($user === null) {
            return false;
        }

        // OTP is mandatory for administrators.
        if ($user instanceof Admin) {
            return true;
        }

        if ($user instanceof User) {

            // OTP is mandatory for supervisors and coordinators,
            // including users who hold both appointments.
            if (
                $user->isSupervisor() ||
                $user->isCoordinator()
            ) {
                return true;
            }

            // Other users, including students, follow
            // their individual OTP security preference.
            return (bool) $user->otp_enabled;
        }

        // Preserve compatibility with other
        // authenticatable account types.
        return (bool) ($user->otp_enabled ?? false);
    }
}
