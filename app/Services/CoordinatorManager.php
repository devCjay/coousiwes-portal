<?php

namespace App\Services;

use App\Models\Department;
use App\Models\SiwesCoordinator;
use App\Models\Supervisor;
use App\Models\User;
use App\Notifications\CoordinatorLoginDetailsNotification;
use App\Notifications\SupervisorCoordinatorPromotionNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CoordinatorManager
{
    /**
     * Create a coordinator using either a new user account
     * or an existing supervisor account.
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data): SiwesCoordinator
    {
        return DB::transaction(function () use ($data): SiwesCoordinator {

            // Normalize the email address.
            $email = Str::lower(trim((string) $data['email']));

            // Search for an existing account.
            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->lockForUpdate()
                ->first();

            $temporaryPassword = null;
            $existingSupervisor = false;

            if ($user) {

                // Prevent duplicate coordinator appointments.
                if ($user->siwesCoordinator()->exists()) {
                    throw ValidationException::withMessages([
                        'email' => 'This user is already registered as a SIWES coordinator.',
                    ]);
                }

                $existingSupervisor = $user->supervisor()->exists();

                // Only an existing supervisor account can
                // be reused for coordinator registration.
                if (! $existingSupervisor) {
                    throw ValidationException::withMessages([
                        'email' => 'This email address belongs to another portal account.',
                    ]);
                }

                // Do not automatically reactivate inactive accounts.
                if ($user->status !== 'active') {
                    throw ValidationException::withMessages([
                        'email' => 'This supervisor account is inactive. Reactivate the account before assigning the coordinator role.',
                    ]);
                }

                // Preserve the existing supervisor account.
                // Do not change the password, email, OTP settings,
                // name, phone number or existing roles.

            } else {

                // Generate credentials only for a new user.
                $temporaryPassword = $this->generateTemporaryPassword();

                $user = User::query()->create([
                    'name' => $data['name'],
                    'email' => $email,
                    'phone' => $data['phone'],
                    'password' => Hash::make($temporaryPassword),
                    'status' => SiwesCoordinator::STATUS_ACTIVE,
                    'otp_enabled' => false,
                    'email_verified_at' => now(),
                ]);
            }

            // Add the coordinator role without removing
            // the user's existing supervisor role.
            $user->assignRole('coordinator');

            // Create the coordinator profile using the same user ID.
            $coordinator = SiwesCoordinator::query()->create(
                $this->payload($data, $user)
            );

            // Send notifications only after a successful
            // database transaction.
            DB::afterCommit(function () use (
                $user,
                $existingSupervisor,
                $temporaryPassword
            ): void {

                if ($existingSupervisor) {

                    // Notify the supervisor that an additional
                    // coordinator role has been assigned.
                    $user->notify(
                        new SupervisorCoordinatorPromotionNotification
                    );

                    return;
                }

                // Send temporary credentials only to newly
                // registered coordinator accounts.
                if ($temporaryPassword !== null) {

                    $user->notify(
                        new CoordinatorLoginDetailsNotification(
                            $temporaryPassword
                        )
                    );

                    app(WhatsAppNotificationService::class)->send(
                        $user->phone,
                        'coordinator_login_details',
                        "A SIWES coordinator account has been created for you on the COOU SIWES portal.\nEmail: {email}\nTemporary password: {temporary_password}\nLogin: {login_url}",
                        [
                            'name' => $user->name,
                            'email' => $user->email,
                            'temporary_password' => $temporaryPassword,
                            'login_url' => route('login.coordinator'),
                        ],
                    );
                }
            });

            return $coordinator;
        });
    }

    /**
     * Appoint an existing supervisor as a coordinator
     * without creating another user account.
     */
    public function promoteSupervisor(
        Supervisor $supervisor
    ): SiwesCoordinator {
        return DB::transaction(function () use ($supervisor): SiwesCoordinator {

            $user = $supervisor->user()
                ->lockForUpdate()
                ->firstOrFail();

            if ($user->status !== 'active') {
                throw ValidationException::withMessages([
                    'supervisor' => 'This supervisor account is inactive. Reactivate the account before assigning the coordinator role.',
                ]);
            }

            // Check whether the coordinator profile already exists.
            $existingCoordinator = SiwesCoordinator::query()
                ->where('user_id', $user->id)
                ->first();

            if ($existingCoordinator) {

                // Ensure that the required role is assigned.
                $user->assignRole('coordinator');

                return $existingCoordinator;
            }

            // Add the coordinator role while retaining
            // all existing supervisor permissions.
            $user->assignRole('coordinator');

            $coordinator = SiwesCoordinator::query()->create([
                'user_id' => $user->id,
                'faculty_id' => $supervisor->faculty_id,
                'department_id' => $supervisor->department_id,
                'staff_no' => $this->generateStaffNo(),
                'rank' => $supervisor->rank ?: SiwesCoordinator::RANKS[0],
                'status' => SiwesCoordinator::STATUS_ACTIVE,
            ]);

            // Notify the user after the appointment is committed.
            DB::afterCommit(function () use ($user): void {
                $user->notify(
                    new SupervisorCoordinatorPromotionNotification
                );
            });

            return $coordinator;
        });
    }

    /**
     * Remove the coordinator profile without deleting
     * a shared supervisor account.
     */
    public function delete(SiwesCoordinator $coordinator): void
    {
        DB::transaction(function () use ($coordinator): void {

            // Lock the associated user account.
            $user = $coordinator->user()
                ->lockForUpdate()
                ->first();

            // Remove only the coordinator profile.
            $coordinator->forceDelete();

            if (! $user) {
                return;
            }

            // Remove only the coordinator role.
            $user->removeRole('coordinator');

            // Determine whether the account is still being
            // used by another portal or assigned role.
            $isAlsoSupervisor = $user->supervisor()->exists();

            $isAlsoStudent = $user->student()->exists();

            $hasOtherCoordinatorProfile = $user
                ->siwesCoordinator()
                ->exists();

            $hasOtherRoles = $user->roles()->exists();

            // Preserve the shared account and its credentials
            // whenever another profile or role still exists.
            if (
                $isAlsoSupervisor ||
                $isAlsoStudent ||
                $hasOtherCoordinatorProfile ||
                $hasOtherRoles
            ) {
                return;
            }

            // Delete the user only when no other profile
            // or assigned role depends on the account.
            $user->delete();
        });
    }

    /**
     * Build the coordinator profile data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function payload(array $data, User $user): array
    {
        $department = Department::query()
            ->with('faculty')
            ->findOrFail($data['department_id']);

        return [
            'user_id' => $user->id,
            'faculty_id' => $department->faculty_id,
            'department_id' => $department->id,
            'staff_no' => filled($data['staff_no'] ?? null)
                ? trim((string) $data['staff_no'])
                : $this->generateStaffNo(),
            'rank' => $data['rank'],
            'status' => SiwesCoordinator::STATUS_ACTIVE,
        ];
    }

    /**
     * Generate a unique coordinator staff number.
     */
    private function generateStaffNo(): string
    {
        do {
            $staffNo = 'COR-'
                .now()->format('Y')
                .'-'
                .Str::upper(Str::random(6));

        } while (
            SiwesCoordinator::query()
                ->where('staff_no', $staffNo)
                ->exists()
        );

        return $staffNo;
    }

    /**
     * Generate a temporary password for new accounts only.
     */
    private function generateTemporaryPassword(): string
    {
        return Str::upper(Str::random(4))
            .'-'
            .Str::lower(Str::random(4))
            .'-'
            .random_int(1000, 9999);
    }
}
