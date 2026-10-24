<?php

namespace Tests\Feature;

use App\Models\Faculty;
use App\Models\Student;
use App\Models\StudentPlacement;
use App\Models\Supervisor;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_admin_dashboard_uses_database_synced_student_totals(): void
    {
        $admin = Admin::where('email', 'superadmin@coousiwes.test')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(number_format(Student::query()->count()))
            ->assertDontSee('4,500');
    }

    public function test_admin_can_access_admin_pages_after_impersonating_a_supervisor(): void
    {
        $admin = Admin::where('email', 'superadmin@coousiwes.test')->firstOrFail();
        $supervisor = Supervisor::query()
            ->where('status', Supervisor::STATUS_ACTIVE)
            ->with('user')
            ->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.supervisors.impersonate', $supervisor))
            ->assertRedirect(route('supervisor.dashboard'));

        $dashboard = $this->get(route('admin.dashboard'));
        $supervisors = $this->get(route('admin.supervisors.index'));
        $control = $this->get(route('admin.control.index'));
        $dashboard->assertOk();
        $supervisors->assertOk();
        $control->assertOk();
    }

    public function test_admin_dashboard_counts_only_students_with_recent_active_sessions(): void
    {
        $admin = Admin::where('email', 'superadmin@coousiwes.test')->firstOrFail();
        $student = Student::query()->firstOrFail();

        DB::table('sessions')->insert([
            [
                'id' => 'active-student-session',
                'user_id' => $student->user_id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Active Student Browser',
                'payload' => base64_encode(serialize(['_token' => 'active'])),
                'last_activity' => now()->subMinutes(2)->getTimestamp(),
            ],
            [
                'id' => 'dormant-student-session',
                'user_id' => $student->user_id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Dormant Student Browser',
                'payload' => base64_encode(serialize(['_token' => 'dormant'])),
                'last_activity' => now()->subMinutes(6)->getTimestamp(),
            ],
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => $stats['onlineStudents'] === 1)
            ->assertSee('Students Online')
            ->assertSee('Active in the last 5 minutes');
    }

    public function test_admin_dashboard_quick_reports_use_placement_records(): void
    {
        $admin = Admin::where('email', 'admin@coousiwes.test')->firstOrFail();
        $admin->assignRole('student-manager');
        $student = Student::query()->firstOrFail();

        $student->placement()->create([
            'academic_level_id' => $student->academic_level_id,
            'academic_session_id' => $student->academic_session_id,
            'siwes_year' => 2026,
            'attachment_period' => 'April to October',
            'company_name' => 'Future Works Ltd',
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => $stats['pendingActivation'] === Student::query()->doesntHave('placement')->count()
                && $stats['submittedForms'] === StudentPlacement::query()->count())
            ->assertSee('Students yet to add placement')
            ->assertSee('Placement forms submitted');
    }

    public function test_admin_dashboard_activated_students_count_uses_placement_records(): void
    {
        $admin = Admin::where('email', 'admin@coousiwes.test')->firstOrFail();
        $admin->assignRole('student-manager');
        $students = Student::query()->take(2)->get();

        if ($students->count() < 2) {
            $base = Student::query()->firstOrFail();
            $user = User::factory()->create([
                'name' => 'Second Dashboard Student',
                'email' => 'second-dashboard-student@example.test',
            ]);
            $user->assignRole('student');
            $students->push(Student::query()->create([
                'user_id' => $user->id,
                'matric_no' => '2026/DASH/002',
                'faculty_id' => $base->faculty_id,
                'department_id' => $base->department_id,
                'academic_session_id' => $base->academic_session_id,
                'activation_status' => Student::STATUS_ACTIVE,
            ]));
        }

        [$withPlacement, $withoutPlacement] = $students->values();
        $withPlacement->update(['activation_status' => Student::STATUS_ACTIVE]);
        $withoutPlacement->update(['activation_status' => Student::STATUS_ACTIVE]);
        StudentPlacement::query()->delete();
        $withPlacement->placement()->create([
            'academic_level_id' => $withPlacement->academic_level_id,
            'academic_session_id' => $withPlacement->academic_session_id,
            'siwes_year' => 2026,
            'attachment_period' => 'April to October',
            'company_name' => 'Future Works Ltd',
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats): bool => $stats['activatedStudents'] === 1);
    }

    public function test_student_distribution_groups_students_by_their_current_faculty_records(): void
    {
        $admin = Admin::where('email', 'admin@coousiwes.test')->firstOrFail();
        $admin->assignRole('student-manager');

        $student = Student::query()->firstOrFail();
        $student->faculty->update(['code' => 'UPDATED']);
        Faculty::query()->create([
            'name' => 'Faculty of Applied Zero Count',
            'code' => 'ZERO',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Student Distribution by Faculty')
            ->assertSee('UPDATED')
            ->assertDontSee('ZERO');
    }

    public function test_dashboard_and_navigation_follow_assigned_admin_module_permissions(): void
    {
        $role = Role::query()->create(['name' => 'payment-admin', 'guard_name' => 'web']);
        $role->givePermissionTo(['dashboard.view', 'payments.view']);

        $admin = Admin::query()->create([
            'admin_code' => 'ADM-PAY',
            'name' => 'Payment Admin',
            'email' => 'payment-admin@example.test',
            'password' => 'password',
            'status' => Admin::STATUS_ACTIVE,
            'otp_enabled' => false,
            'email_verified_at' => now(),
        ]);
        $admin->assignRole($role);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Payments')
            ->assertSee('Verified Payments')
            ->assertDontSee('Total Students')
            ->assertDontSee('Students yet to add placement')
            ->assertDontSee(route('admin.students.index'))
            ->assertDontSee(route('admin.tickets.index'))
            ->assertDontSee(route('admin.supervisors.index'));

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.students.index'))
            ->assertForbidden();
    }

    public function test_base_admin_role_only_shows_dashboard_without_module_features(): void
    {
        $admin = Admin::where('email', 'admin@coousiwes.test')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('No Assigned Modules')
            ->assertDontSee('Total Students')
            ->assertDontSee('Open Tickets')
            ->assertDontSee(route('admin.students.index'))
            ->assertDontSee(route('admin.tickets.index'))
            ->assertDontSee(route('admin.supervisors.index'));

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.students.index'))
            ->assertForbidden();
    }

    public function test_generate_list_module_permission_is_independent_from_student_management(): void
    {
        $admin = Admin::where('email', 'admin@coousiwes.test')->firstOrFail();
        $admin->assignRole('generate-list-manager');

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.generate-list.index'))
            ->assertDontSee(route('admin.students.index'));

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.generate-list.index'))
            ->assertOk();

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.students.index'))
            ->assertForbidden();
    }
}


