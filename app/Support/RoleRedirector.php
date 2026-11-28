<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;

class RoleRedirector
{
    /**
     * Resolve the dashboard URL for an authenticated user.
     *
     * An explicitly selected portal takes priority, provided
     * the user is authorized to access that portal.
     */
    public static function dashboardFor(
        Authenticatable $user,
        ?string $portal = null
    ): string {
        $resolvedPortal = self::roleSlugFor($user, $portal);

        return match ($resolvedPortal) {
            'admin' => route('admin.dashboard', absolute: false),

            'supervisor' => route('supervisor.dashboard', absolute: false),

            'coordinator' => route('coordinator.dashboard', absolute: false),

            'student' => route('student.dashboard', absolute: false),

            default => route('home', absolute: false),
        };
    }

    /**
     * Resolve the appropriate portal slug.
     *
     * An explicitly requested portal is accepted only when
     * the authenticated account can access that portal.
     */
    public static function roleSlugFor(
        Authenticatable $user,
        ?string $portal = null
    ): string {

        // Administrators use the separate admin guard.
        if ($user instanceof Admin) {
            return $user->status === Admin::STATUS_ACTIVE
                ? 'admin'
                : 'admin';
        }

        // Respect an explicitly selected and authorized portal.
        if (
            $portal !== null &&
            self::canAccessPortal($user, $portal)
        ) {
            return $portal;
        }

        // Resolve the default portal.
        return self::defaultPortalFor($user);
    }

    /**
     * Check whether an account can access a particular portal.
     *
     * This is a redirect eligibility check.
     * Actual route authorization must still be enforced
     * by the appropriate middleware.
     */
    public static function canAccessPortal(
        Authenticatable $user,
        string $portal
    ): bool {

        if ($user instanceof Admin) {
            return $portal === 'admin'
                && $user->status === Admin::STATUS_ACTIVE;
        }

        if ($user instanceof User) {
            return $user->canAccessPortal($portal);
        }

        return false;
    }

    /**
     * Determine the default portal when no portal
     * has explicitly been selected.
     *
     * Preserve the existing priority:
     * Administrator, Coordinator, Supervisor, Student.
     */
    private static function defaultPortalFor(
        Authenticatable $user
    ): string {

        if ($user instanceof Admin) {
            return 'admin';
        }

        if (
            method_exists($user, 'hasAnyRole') &&
            $user->hasAnyRole(['super-admin', 'admin'])
        ) {
            return 'admin';
        }

        if ($user instanceof User) {

            if ($user->canAccessCoordinatorPortal()) {
                return 'coordinator';
            }

            if ($user->canAccessSupervisorPortal()) {
                return 'supervisor';
            }

            if ($user->canAccessStudentPortal()) {
                return 'student';
            }

            return 'student';
        }

        // Fallback for other authenticatable account types.
        if (
            method_exists($user, 'siwesCoordinator') &&
            $user->siwesCoordinator()->exists()
        ) {
            return 'coordinator';
        }

        if (
            method_exists($user, 'supervisor') &&
            $user->supervisor()->exists()
        ) {
            return 'supervisor';
        }

        return 'student';
    }
}
