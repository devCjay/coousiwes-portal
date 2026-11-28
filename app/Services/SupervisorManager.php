<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Supervisor;
use App\Models\User;
use App\Notifications\SupervisorLoginDetailsNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupervisorManager
{
    /**
     * Create a supervisor using either a new account
     * or an existing coordinator account.
     *
     * @param array<string, mixed> $data
     */
    public function create(array $data): Supervisor
    {
        return DB::transaction(function () use ($data): Supervisor {

            $email = Str::lower(trim((string) $data['email']));

            // Find an existing user account.
            $user = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->lockForUpdate()
                ->first();

            $temporaryPassword = null;
            $existingCoordinator = false;

            if ($user) {

                // Prevent duplicate supervisor appointments.
                if ($user->supervisor()->exists()) {
                    throw ValidationException::withMessages([
                        'email' => 'This user is already registered as a supervisor.',
                    ]);
                }

                // Only an existing coordinator account
                // can be reused for this appointment.
                $existingCoordinator = $user
                    ->siwesCoordinator()
                    ->exists();

                if (! $existingCoordinator) {
                    throw ValidationException::withMessages([
                        'email' => 'This email address belongs to another portal account.',
                    ]);
                }

                // Do not assign another role to an inactive account.
                if ($user->status !== 'active') {
                    throw ValidationException::withMessages([
                        'email' => 'This coordinator account is inactive. Reactivate the account before assigning the supervisor role.',
                    ]);
                }

                // Preserve the existing account.
                // Do not change its password, email, name,
                // phone number or OTP configuration.

            } else {

                // Generate credentials only for a new account.
                $temporaryPassword = $this->generateTemporaryPassword();

                $user = User::query()->create([
                    'name' => $data['name'],
                    'email' => $email,
                    'phone' => $data['phone'] ?? null,
                    'password' => Hash::make($temporaryPassword),
                    'status' => $data['status'] ?? Supervisor::STATUS_ACTIVE,
                    'otp_enabled' => false,
                    'email_verified_at' => now(),
                ]);
            }

            // Add the supervisor role without removing
            // the existing coordinator role.
            $user->assignRole('supervisor');

            // Create the supervisor profile using the same user ID.
            $supervisor = Supervisor::query()->create(
                $this->payload($data, $user)
            );

            // Send login credentials only for newly created accounts.
            DB::afterCommit(function () use (
                $user,
                $existingCoordinator,
                $temporaryPassword
            ): void {

                if ($existingCoordinator) {
                    // This user already has working login credentials.
                    // Do not generate or send a replacement password.
                    // Both portals use the existing account.
                    return;
                }

                if ($temporaryPassword === null) {
                    return;
                }

                $user->notify(
                    new SupervisorLoginDetailsNotification(
                        $temporaryPassword
                    )
                );

                if (filled($user->phone)) {
                    app(WhatsAppNotificationService::class)->send(
                        $user->phone,
                        'supervisor_login_details',
                        "A supervisor account has been created for you on the COOU SIWES portal.\nEmail: {email}\nTemporary password: {temporary_password}\nLogin: {login_url}",
                        [
                            'name' => $user->name,
                            'email' => $user->email,
                            'temporary_password' => $temporaryPassword,
                            'login_url' => route('login.supervisor'),
                        ],
                    );
                }
            });

            return $supervisor;
        });
    }

    /**
     * Update an existing supervisor and associated user account.
     *
     * Note: Name, email, phone and account status belong
     * to the shared user account. Changes affect both portals.
     *
     * @param array<string, mixed> $data
     */
    public function update(
        Supervisor $supervisor,
        array $data
    ): Supervisor {
        return DB::transaction(function () use ($supervisor, $data): Supervisor {

            $supervisor = Supervisor::query()
                ->lockForUpdate()
                ->findOrFail($supervisor->id);

            $user = $supervisor->user()
                ->lockForUpdate()
                ->firstOrFail();

            $user->update([
                'name' => $data['name'],
                'email' => Str::lower(trim((string) $data['email'])),
                'phone' => $data['phone'] ?? null,
                'status' => $data['status'] ?? $user->status,
            ]);

            $supervisor->update(
                $this->payload(
                    $data + ['status' => $supervisor->status],
                    $user
                )
            );

            return $supervisor->refresh();
        });
    }

    /**
     * Change supervisor status.
     *
     * The user account status is shared, so this operation
     * also affects access to the coordinator portal if
     * the person holds both roles.
     */
    public function changeStatus(
        Supervisor $supervisor,
        string $status
    ): Supervisor {
        return DB::transaction(function () use ($supervisor, $status): Supervisor {

            $supervisor = Supervisor::query()
                ->lockForUpdate()
                ->findOrFail($supervisor->id);

            $user = $supervisor->user()
                ->lockForUpdate()
                ->firstOrFail();

            $supervisor->update([
                'status' => $status,
            ]);

            // User status controls authentication across portals.
            $user->update([
                'status' => $status,
            ]);

            return $supervisor->refresh();
        });
    }

    /**
     * Build supervisor profile data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function payload(array $data, User $user): array
    {
        $department = isset($data['department_id'])
            ? Department::query()->findOrFail($data['department_id'])
            : null;

        return [
            'user_id' => $user->id,
            'staff_no' => filled($data['staff_no'] ?? null)
                ? trim((string) $data['staff_no'])
                : $this->generateStaffNo(),

            'organization' => $data['organization'] ?? 'COOU SIWES Unit',

            'faculty_id' => $department?->faculty_id,

            'department_id' => $department?->id,

            'department' => $department?->name
                ?? ($data['department'] ?? null),

            'rank' => $data['rank'] ?? null,

            'status' => $data['status'] ?? Supervisor::STATUS_ACTIVE,
        ];
    }

    /**
     * Generate a unique supervisor staff number.
     */
    private function generateStaffNo(): string
    {
        do {
            $staffNo = 'SUP-'
                .now()->format('Y')
                .'-'
                .Str::upper(Str::random(6));

        } while (
            Supervisor::query()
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
