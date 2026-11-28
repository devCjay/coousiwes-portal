<?php

namespace Database\Seeders;

use App\Models\AcademicLevel;
use App\Models\AcademicSession;
use App\Models\Admin;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\SiwesCoordinator;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    private const string GUARD = 'web';

    /**
     * Seed the baseline SIWES roles and permissions.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'dashboard.view',
            'students.view',
            'students.create',
            'students.update',
            'students.suspend',
            'students.import',
            'students.export',
            'generate-list.view',
            'generate-list.export',
            'tickets.view',
            'tickets.generate',
            'tickets.revoke',
            'supervisors.view',
            'supervisors.create',
            'supervisors.update',
            'supervisors.suspend',
            'supervisors.assign',
            'supervisors.impersonate',
            'coordinators.view',
            'coordinators.create',
            'coordinators.update',
            'assessments.view',
            'assessments.export',
            'feedback.view',
            'feedback.manage',
            'payments.view',
            'payments.export',
            'academics.manage',
            'settings.view',
            'settings.update',
            'admins.manage',
            'roles.manage',
            'audit.view',
            'notifications.manage',
            'late-registrations.view',
            'late-registrations.approve',
            'late-registrations.reject',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, self::GUARD);
        }

        $permissionModels = fn (array $names) => Permission::query()
            ->where('guard_name', self::GUARD)
            ->whereIn('name', $names)
            ->get();

        $superAdmin = Role::findOrCreate('super-admin', self::GUARD);
        $admin = Role::findOrCreate('admin', self::GUARD);
        $supervisor = Role::findOrCreate('supervisor', self::GUARD);
        $coordinator = Role::findOrCreate('coordinator', self::GUARD);
        $student = Role::findOrCreate('student', self::GUARD);
        $studentManager = Role::findOrCreate('student-manager', self::GUARD);
        $generateListManager = Role::findOrCreate('generate-list-manager', self::GUARD);
        $ticketManager = Role::findOrCreate('ticket-manager', self::GUARD);
        $supervisorManager = Role::findOrCreate('supervisor-manager', self::GUARD);
        $coordinatorManager = Role::findOrCreate('coordinator-manager', self::GUARD);
        $paymentManager = Role::findOrCreate('payment-manager', self::GUARD);
        $academicManager = Role::findOrCreate('academic-manager', self::GUARD);
        $reportManager = Role::findOrCreate('report-manager', self::GUARD);
        $settingsManager = Role::findOrCreate('settings-manager', self::GUARD);

        $superAdmin->syncPermissions($permissionModels($permissions));

        $admin->syncPermissions($permissionModels([
            'dashboard.view',
        ]));

        $studentManager->syncPermissions($permissionModels([
            'dashboard.view',
            'students.view',
        ]));

        $generateListManager->syncPermissions($permissionModels([
            'dashboard.view',
            'generate-list.view',
        ]));

        $ticketManager->syncPermissions($permissionModels([
            'dashboard.view',
            'tickets.view',
        ]));

        $supervisorManager->syncPermissions($permissionModels([
            'dashboard.view',
            'supervisors.view',
            'supervisors.impersonate',
        ]));

        $coordinatorManager->syncPermissions($permissionModels([
            'dashboard.view',
            'coordinators.view',
        ]));

        $paymentManager->syncPermissions($permissionModels([
            'dashboard.view',
            'payments.view',
        ]));

        $academicManager->syncPermissions($permissionModels([
            'dashboard.view',
            'academics.manage',
        ]));

        $reportManager->syncPermissions($permissionModels([
            'dashboard.view',
            'assessments.view',
            'assessments.export',
            'feedback.view',
        ]));

        $settingsManager->syncPermissions($permissionModels([
            'dashboard.view',
            'settings.view',
        ]));

        $supervisor->syncPermissions($permissionModels([
            'dashboard.view',
            'students.view',
            'feedback.view',
            'feedback.manage',
        ]));

        $coordinator->syncPermissions($permissionModels([
            'dashboard.view',
            'students.view',
            'assessments.view',
            'assessments.export',
        ]));

        $student->syncPermissions($permissionModels([
            'dashboard.view',
            'payments.view',
        ]));

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seedDemoUsers();
    }

    private function seedDemoUsers(): void
    {
        $users = [
            ['name' => 'Super Admin', 'email' => 'superadmin@coousiwes.test', 'role' => 'super-admin'],
            ['name' => 'SIWES Admin', 'email' => 'admin@coousiwes.test', 'role' => 'admin'],
            ['name' => 'Demo Supervisor', 'email' => 'supervisor@coousiwes.test', 'role' => 'supervisor'],
            ['name' => 'Demo SIWES Coordinator', 'email' => 'coordinator@coousiwes.test', 'role' => 'coordinator'],
            ['name' => 'Demo Student', 'email' => 'student@coousiwes.test', 'role' => 'student', 'password' => '2026/DEMO/001'],
        ];

        foreach ($users as $userData) {
            if (in_array($userData['role'], ['super-admin', 'admin'], true)) {
                $adminCode = $userData['role'] === 'super-admin' ? 'ADM-00001' : 'ADM-00002';
                $admin = Admin::query()
                    ->where('admin_code', $adminCode)
                    ->orWhere('email', $userData['email'])
                    ->first();

                $adminPayload = [
                    'admin_code' => $adminCode,
                    'name' => $userData['name'],
                    'email' => $userData['email'],
                    'password' => Hash::make($userData['password'] ?? 'password'),
                    'status' => 'active',
                    'otp_enabled' => false,
                    'email_verified_at' => now(),
                ];

                $admin ??= Admin::query()->create($adminPayload);

                $admin->assignRole($userData['role']);

                continue;
            }

            $user = match ($userData['role']) {
                'supervisor' => Supervisor::query()
                    ->where('staff_no', 'SUP-0001')
                    ->first()?->user,
                'coordinator' => SiwesCoordinator::query()
                    ->where('staff_no', 'COR-0001')
                    ->first()?->user,
                'student' => Student::query()
                    ->where('matric_no', '2026/DEMO/001')
                    ->first()?->user,
                default => null,
            } ?? User::query()->where('email', $userData['email'])->first();

            $user ??= User::query()->create([
                'name' => $userData['name'],
                'email' => $userData['email'],
                'password' => Hash::make($userData['password'] ?? 'password'),
                'status' => 'active',
                'otp_enabled' => false,
                'email_verified_at' => now(),
            ]);

            $user->assignRole($userData['role']);

            if ($userData['role'] === 'supervisor') {
                $supervisor = Supervisor::query()
                    ->where('staff_no', 'SUP-0001')
                    ->orWhere('user_id', $user->id)
                    ->first();
                $supervisorPayload = [
                    'user_id' => $user->id,
                    'staff_no' => 'SUP-0001',
                    'organization' => 'COOU SIWES Unit',
                    'department' => 'Industrial Training',
                    'status' => 'active',
                ];

                if (! $supervisor) {
                    Supervisor::query()->create($supervisorPayload);
                }
            }

            if ($userData['role'] === 'coordinator') {
                $faculty = Faculty::query()->firstOrCreate(
                    ['code' => 'AGRIC'],
                    ['name' => 'Faculty of Agricultural Science', 'is_active' => true],
                );
                $department = Department::query()->firstOrCreate(
                    ['faculty_id' => $faculty->id, 'code' => 'AGE'],
                    ['name' => 'Agric Economics & Extension', 'is_active' => true],
                );

                $coordinator = SiwesCoordinator::query()
                    ->where('staff_no', 'COR-0001')
                    ->orWhere('user_id', $user->id)
                    ->first();
                $coordinatorPayload = [
                    'user_id' => $user->id,
                    'staff_no' => 'COR-0001',
                    'faculty_id' => $faculty->id,
                    'department_id' => $department->id,
                    'rank' => 'Lecturer 1',
                    'status' => 'active',
                ];

                if (! $coordinator) {
                    SiwesCoordinator::query()->create($coordinatorPayload);
                }
            }

            if ($userData['role'] === 'student') {
                $faculty = Faculty::query()->firstOrCreate(
                    ['code' => 'AGRIC'],
                    ['name' => 'Faculty of Agricultural Science', 'is_active' => true],
                );
                $department = Department::query()->firstOrCreate(
                    ['faculty_id' => $faculty->id, 'code' => 'AGE'],
                    ['name' => 'Agric Economics & Extension', 'is_active' => true],
                );
                $course = Course::query()->firstOrCreate(
                    ['department_id' => $department->id, 'code' => 'BSC-AGE'],
                    ['name' => 'Agric Economics & Extension', 'duration_years' => 4, 'is_active' => true],
                );
                $level = AcademicLevel::query()->firstOrCreate(
                    ['level' => 300],
                    ['name' => '300L', 'is_active' => true],
                );
                $session = AcademicSession::query()->firstOrCreate(
                    ['name' => '2026/2027'],
                    ['starts_on' => '2026-09-01', 'ends_on' => '2027-08-31', 'is_active' => true],
                );

                $student = Student::query()
                    ->where('matric_no', '2026/DEMO/001')
                    ->orWhere('user_id', $user->id)
                    ->first();

                $studentPayload = [
                    'user_id' => $user->id,
                    'matric_no' => '2026/DEMO/001',
                    'faculty_id' => $faculty->id,
                    'department_id' => $department->id,
                    'course_id' => $course->id,
                    'academic_level_id' => $level->id,
                    'academic_session_id' => $session->id,
                    'activation_status' => 'active',
                ];

                if (! $student) {
                    Student::query()->create($studentPayload);
                }
            }
        }
    }
}
