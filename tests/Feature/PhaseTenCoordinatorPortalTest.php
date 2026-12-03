<?php

namespace Tests\Feature;

use App\Models\AcademicLevel;
use App\Models\AcademicSession;
use App\Models\Admin;
use App\Models\Assessment;
use App\Models\Course;
use App\Models\Department;
use App\Models\SiwesCoordinator;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\User;
use App\Notifications\CoordinatorLoginDetailsNotification;
use Database\Seeders\AcademicStructureSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PhaseTenCoordinatorPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(AcademicStructureSeeder::class);
    }

    public function test_admin_can_create_siwes_coordinator_and_login_details_are_sent(): void
    {
        Notification::fake();
        $admin = $this->admin(['coordinators.view', 'coordinators.create']);
        $department = Department::query()->where('is_active', true)->firstOrFail();
        $temporaryPassword = null;

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.coordinators.store'), [
                'name' => 'Dr Coordinator One',
                'email' => 'coordinator.one@example.test',
                'phone' => '08031110000',
                'faculty_id' => $department->faculty_id,
                'department_id' => $department->id,
                'rank' => 'Lecturer 1',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'SIWES coordinator created.');

        $coordinator = SiwesCoordinator::query()
            ->whereHas('user', fn ($query) => $query->where('email', 'coordinator.one@example.test'))
            ->firstOrFail();

        $this->assertSame($department->id, $coordinator->department_id);
        $this->assertSame($department->faculty_id, $coordinator->faculty_id);
        $this->assertTrue($coordinator->user->hasRole('coordinator'));

        Notification::assertSentTo(
            $coordinator->user,
            CoordinatorLoginDetailsNotification::class,
            function (CoordinatorLoginDetailsNotification $notification) use ($coordinator, &$temporaryPassword): bool {
                $mail = $notification->toMail($coordinator->user);
                $content = implode("\n", $mail->introLines);
                preg_match('/Temporary password:\s*(.+)/', $content, $matches);
                $temporaryPassword = trim($matches[1] ?? '');

                return $mail->subject === 'COOU SIWES Coordinator Portal Login Details'
                    && str_contains($content, "Email: {$coordinator->user->email}")
                    && filled($temporaryPassword);
            }
        );

        auth('admin')->logout();
        $this->flushSession();

        $this->post(route('login.store', 'coordinator'), [
            'email' => 'coordinator.one@example.test',
            'password' => $temporaryPassword,
        ])->assertRedirect(route('otp.show'));
    }

    public function test_role_and_permission_seeder_can_run_repeatedly_without_duplicate_demo_codes(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);

        $this->assertSame(1, Admin::query()->where('admin_code', 'ADM-00001')->count());
        $this->assertSame(1, Admin::query()->where('admin_code', 'ADM-00002')->count());
        $this->assertSame(1, Supervisor::query()->where('staff_no', 'SUP-0001')->count());
        $this->assertSame(1, SiwesCoordinator::query()->where('staff_no', 'COR-0001')->count());
    }

    public function test_existing_supervisor_can_be_promoted_to_coordinator_without_creating_another_user(): void
    {
        $admin = $this->admin(['coordinators.view', 'coordinators.create']);
        $department = Department::query()->where('is_active', true)->firstOrFail();
        $user = User::query()->create([
            'name' => 'Supervisor Coordinator',
            'email' => 'shared.supervisor@example.test',
            'phone' => '08030000009',
            'password' => Hash::make('password'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->assignRole('supervisor');
        $supervisor = Supervisor::query()->create([
            'user_id' => $user->id,
            'staff_no' => 'SUP-SHARED-001',
            'organization' => 'COOU',
            'faculty_id' => $department->faculty_id,
            'department_id' => $department->id,
            'department' => $department->name,
            'rank' => 'Lecturer 1',
            'status' => Supervisor::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.supervisors.make-coordinator', $supervisor))
            ->assertOk()
            ->assertJsonPath('message', 'Supervisor is now a SIWES coordinator.');

        $this->assertSame(1, User::query()->where('email', $user->email)->count());
        $this->assertDatabaseHas('siwes_coordinators', [
            'user_id' => $user->id,
            'department_id' => $department->id,
        ]);
        $this->assertTrue($user->fresh()->hasRole('coordinator'));
    }

    public function test_coordinator_creation_accepts_an_existing_supervisor_email(): void
    {
        $admin = $this->admin(['coordinators.view', 'coordinators.create']);
        $department = Department::query()->where('is_active', true)->firstOrFail();
        $user = User::query()->create([
            'name' => 'Existing Supervisor',
            'email' => 'existing.supervisor@example.test',
            'phone' => '08030000008',
            'password' => Hash::make('password'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->assignRole('supervisor');
        Supervisor::query()->create([
            'user_id' => $user->id,
            'staff_no' => 'SUP-SHARED-002',
            'organization' => 'COOU',
            'department_id' => $department->id,
            'status' => Supervisor::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.coordinators.store'), [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'faculty_id' => $department->faculty_id,
                'department_id' => $department->id,
                'rank' => 'Lecturer 1',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'SIWES coordinator created.');

        $this->assertSame(1, User::query()->where('email', $user->email)->count());
        $this->assertTrue($user->fresh()->hasRole('coordinator'));
    }

    public function test_shared_supervisor_coordinator_can_switch_to_coordinator_portal(): void
    {
        $department = Department::query()->where('is_active', true)->firstOrFail();
        $user = User::query()->create([
            'name' => 'Portal Switch User',
            'email' => 'portal.switch@example.test',
            'phone' => '08030000007',
            'password' => Hash::make('password'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->assignRole(['supervisor', 'coordinator']);

        Supervisor::query()->create([
            'user_id' => $user->id,
            'staff_no' => 'SUP-SWITCH-001',
            'organization' => 'COOU',
            'faculty_id' => $department->faculty_id,
            'department_id' => $department->id,
            'department' => $department->name,
            'rank' => 'Lecturer 1',
            'status' => Supervisor::STATUS_ACTIVE,
            'metadata' => [
                'bank_name' => 'Access Bank',
                'account_number' => '0123456789',
                'account_name' => 'Portal Switch User',
                'sort_code' => '044',
            ],
        ]);
        SiwesCoordinator::query()->create([
            'user_id' => $user->id,
            'faculty_id' => $department->faculty_id,
            'department_id' => $department->id,
            'staff_no' => 'COR-SWITCH-001',
            'rank' => 'Lecturer 1',
            'status' => SiwesCoordinator::STATUS_ACTIVE,
        ]);

        $this->actingAs($user, 'web')
            ->withSession([
                'otp.verified' => true,
                'auth.portal' => 'supervisor',
            ])
            ->get(route('supervisor.dashboard'))
            ->assertOk()
            ->assertSee('Switch to Coordinator Portal');

        $this->actingAs($user, 'web')
            ->withSession([
                'otp.verified' => true,
                'auth.portal' => 'supervisor',
            ])
            ->post(route('portal.switch'), ['portal' => 'coordinator'])
            ->assertRedirect(route('coordinator.dashboard'));

        $this->assertSame('coordinator', session('auth.portal'));

        $this->actingAs($user, 'web')
            ->withSession([
                'otp.verified' => true,
                'auth.portal' => 'coordinator',
            ])
            ->get(route('coordinator.dashboard'))
            ->assertOk()
            ->assertSee('Switch to Supervisor Portal');
    }

    public function test_coordinator_students_page_and_export_are_limited_to_assigned_department(): void
    {
        $department = Department::query()->where('code', 'AGE')->firstOrFail();
        $otherDepartment = Department::query()->where('id', '!=', $department->id)->firstOrFail();
        $coordinator = $this->coordinator($department);
        $visibleStudent = $this->student('visible-coordinator@example.test', '2026/COR/001', $department);
        $hiddenStudent = $this->student('hidden-coordinator@example.test', '2026/COR/002', $otherDepartment);

        $this->actingAs($coordinator->user)
            ->withSession(['otp.verified' => true])
            ->get(route('coordinator.students.index'))
            ->assertOk()
            ->assertSee('No student list is loaded by default')
            ->assertDontSee($visibleStudent->matric_no);

        $this->actingAs($coordinator->user)
            ->withSession(['otp.verified' => true])
            ->get(route('coordinator.students.index', ['fetch' => 1]))
            ->assertOk()
            ->assertSee($visibleStudent->matric_no)
            ->assertDontSee($hiddenStudent->matric_no);

        $response = $this->actingAs($coordinator->user)
            ->withSession(['otp.verified' => true])
            ->get(route('coordinator.students.export'))
            ->assertOk()
            ->assertDownload('coordinator-department-students.xls')
            ->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');

        $exportPath = tempnam(sys_get_temp_dir(), 'coordinator-students-test-');
        $this->assertNotFalse($exportPath);
        file_put_contents($exportPath, $response->getContent());

        try {
            $sheet = IOFactory::load($exportPath)->getActiveSheet();
            $rows = collect($sheet->rangeToArray('A1:K'.$sheet->getHighestDataRow()));

            $this->assertTrue($rows->flatten()->contains($visibleStudent->matric_no));
            $this->assertFalse($rows->flatten()->contains($hiddenStudent->matric_no));
        } finally {
            unlink($exportPath);
        }
    }

    public function test_coordinator_logbook_grade_sheet_is_limited_to_assigned_department(): void
    {
        $department = Department::query()->where('code', 'AGE')->firstOrFail();
        $otherDepartment = Department::query()->where('id', '!=', $department->id)->firstOrFail();
        $coordinator = $this->coordinator($department);
        $visibleStudent = $this->student('visible-score@example.test', '2026/COR/010', $department);
        $hiddenStudent = $this->student('hidden-score@example.test', '2026/COR/011', $otherDepartment);
        $supervisor = $this->supervisor();

        $this->assessment($supervisor, $visibleStudent, 33);
        $this->assessment($supervisor, $hiddenStudent, 12);

        $response = $this->actingAs($coordinator->user)
            ->withSession(['otp.verified' => true])
            ->get(route('coordinator.logbook-grade-sheet.export'))
            ->assertOk()
            ->assertDownload('COORDINATOR LOG BOOK SCORE SHEET.xls')
            ->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');

        $exportPath = tempnam(sys_get_temp_dir(), 'coordinator-gradesheet-test-');
        $this->assertNotFalse($exportPath);
        file_put_contents($exportPath, $response->getContent());

        try {
            $sheet = IOFactory::load($exportPath)->getActiveSheet();
            $rows = collect($sheet->rangeToArray('A1:F'.$sheet->getHighestDataRow()))->flatten();

            $this->assertSame("SUPERVISOR'S NAME", $sheet->getCell('F1')->getValue());
            $this->assertTrue($rows->contains($visibleStudent->matric_no));
            $this->assertTrue($rows->contains('33 / 40'));
            $this->assertFalse($rows->contains($hiddenStudent->matric_no));
        } finally {
            unlink($exportPath);
        }
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function admin(array $permissions): Admin
    {
        $admin = Admin::query()->where('email', 'admin@coousiwes.test')->firstOrFail();
        $admin->givePermissionTo($permissions);

        return $admin;
    }

    private function coordinator(Department $department): SiwesCoordinator
    {
        $user = User::query()->create([
            'name' => 'Coordinator '.$department->code,
            'email' => strtolower($department->code).'@coordinator.test',
            'phone' => '08030000001',
            'password' => Hash::make('password'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->assignRole('coordinator');

        return SiwesCoordinator::query()->create([
            'user_id' => $user->id,
            'faculty_id' => $department->faculty_id,
            'department_id' => $department->id,
            'staff_no' => 'COR-'.$department->code,
            'rank' => 'Lecturer 1',
            'status' => SiwesCoordinator::STATUS_ACTIVE,
        ]);
    }

    private function student(string $email, string $matricNo, Department $department): Student
    {
        $level = AcademicLevel::query()->where('level', 300)->firstOrFail();
        $session = AcademicSession::query()->where('name', '2026/2027')->firstOrFail();
        $course = Course::query()->where('department_id', $department->id)->first()
            ?? Course::query()->create([
                'department_id' => $department->id,
                'code' => 'TEST-'.$department->code,
                'name' => $department->name,
                'duration_years' => 4,
                'is_active' => true,
            ]);
        $user = User::query()->create([
            'name' => 'Student '.$matricNo,
            'email' => $email,
            'phone' => '08030000000',
            'password' => Hash::make($matricNo),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->assignRole('student');

        $student = Student::query()->create([
            'user_id' => $user->id,
            'matric_no' => $matricNo,
            'faculty_id' => $department->faculty_id,
            'department_id' => $department->id,
            'course_id' => $course->id,
            'academic_level_id' => $level->id,
            'academic_session_id' => $session->id,
            'activation_status' => Student::STATUS_ACTIVE,
        ]);
        $student->placement()->create([
            'academic_level_id' => $level->id,
            'academic_session_id' => $session->id,
            'siwes_year' => 2026,
            'attachment_period' => 'April to October',
            'company_name' => 'Coordinator Works Ltd',
            'company_address' => '12 Test Road',
            'company_state' => 'Anambra',
            'company_lga' => 'Awka South',
        ]);

        return $student;
    }

    private function supervisor(): Supervisor
    {
        $user = User::query()->create([
            'name' => 'Score Supervisor',
            'email' => 'score.supervisor@example.test',
            'phone' => '08030000003',
            'password' => Hash::make('password'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->assignRole('supervisor');

        return Supervisor::query()->create([
            'user_id' => $user->id,
            'staff_no' => 'SUP-COR-001',
            'organization' => 'COOU',
            'department' => 'SIWES',
            'status' => Supervisor::STATUS_ACTIVE,
        ]);
    }

    private function assessment(Supervisor $supervisor, Student $student, int $score): Assessment
    {
        $assignment = $supervisor->assignments()->create([
            'student_id' => $student->id,
            'assigned_at' => now(),
        ]);

        return Assessment::query()->create([
            'supervisor_id' => $supervisor->id,
            'student_id' => $student->id,
            'supervisor_student_assignment_id' => $assignment->id,
            'total_score' => $score,
            'max_score' => 40,
            'status' => Assessment::STATUS_SUBMITTED,
            'feedback' => 'Reviewed.',
            'submitted_at' => now(),
        ]);
    }
}
