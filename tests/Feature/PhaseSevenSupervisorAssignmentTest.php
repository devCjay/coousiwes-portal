<?php

namespace Tests\Feature;

use App\Models\AcademicLevel;
use App\Models\AcademicSession;
use App\Models\AppSetting;
use App\Models\AssessmentRubricItem;
use App\Models\AuditLog;
use App\Models\Admin;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\SupervisorStudentAssignment;
use App\Models\User;
use App\Notifications\SupervisorAssignmentNotification;
use App\Notifications\SupervisorBulkAssignmentNotification;
use App\Notifications\SupervisorLoginDetailsNotification;
use App\Services\StudentManager;
use App\Services\SupervisorManager;
use Database\Seeders\AcademicStructureSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PhaseSevenSupervisorAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(AcademicStructureSeeder::class);
    }

    public function test_admin_can_create_supervisor_profiles(): void
    {
        $admin = $this->admin();
        Notification::fake();
        AppSetting::query()->updateOrCreate(['key' => 'mail.mailer'], ['group' => 'mail', 'value' => 'smtp', 'type' => 'string']);
        AppSetting::query()->updateOrCreate(['key' => 'mail.host'], ['group' => 'mail', 'value' => 'smtp.supervisor.test', 'type' => 'string']);
        AppSetting::query()->updateOrCreate(['key' => 'mail.port'], ['group' => 'mail', 'value' => 587, 'type' => 'integer']);
        AppSetting::query()->updateOrCreate(['key' => 'mail.from_address'], ['group' => 'mail', 'value' => 'noreply@portal.test', 'type' => 'string']);
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.enabled'], ['group' => 'whatsapp', 'value' => true, 'type' => 'boolean']);
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.access_token'], ['group' => 'whatsapp', 'value' => 'test-token', 'type' => 'string']);
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.phone_number_id'], ['group' => 'whatsapp', 'value' => '123456789', 'type' => 'string']);
        config(['mail.default' => 'log', 'mail.mailers.smtp.host' => '127.0.0.1']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.supervisor-login']]], 200)]);
        $department = Department::where('code', 'AGE')->firstOrFail();
        $temporaryPassword = null;

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.supervisors.store'), [
                'name' => 'Dr Ada Supervisor',
                'email' => 'ada.supervisor@example.test',
                'phone' => '08031112222',
                'department_id' => $department->id,
                'rank' => 'Senior Lecturer',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Supervisor created.');

        $supervisor = Supervisor::whereHas('user', fn ($query) => $query->where('email', 'ada.supervisor@example.test'))->firstOrFail();

        $this->assertSame('Dr Ada Supervisor', $supervisor->user->name);
        $this->assertSame('08031112222', $supervisor->user->phone);
        $this->assertSame($department->id, $supervisor->department_id);
        $this->assertSame($department->faculty_id, $supervisor->faculty_id);
        $this->assertSame($department->name, $supervisor->department);
        $this->assertSame('Senior Lecturer', $supervisor->rank);
        $this->assertStringStartsWith('SUP-', $supervisor->staff_no);
        $this->assertTrue($supervisor->user->hasRole('supervisor'));
        Notification::assertSentTo(
            $supervisor->user,
            SupervisorLoginDetailsNotification::class,
            function (SupervisorLoginDetailsNotification $notification, array $channels) use ($supervisor, &$temporaryPassword): bool {
                $mail = $notification->toMail($supervisor->user);
                $content = implode("\n", $mail->introLines);
                preg_match('/Temporary password:\s*(.+)/', $content, $matches);
                $temporaryPassword = trim($matches[1] ?? '');

                return in_array('mail', $channels, true)
                    && $mail->subject === 'COOU SIWES Supervisor Portal Login Details'
                    && str_contains($content, "Email: {$supervisor->user->email}")
                    && str_contains($content, 'Temporary password: ')
                    && config('mail.default') === 'smtp'
                    && config('mail.mailers.smtp.host') === 'smtp.supervisor.test'
                    && config('mail.from.address') === 'noreply@portal.test';
            }
        );
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'graph.facebook.com')
            && $request['to'] === '2348031112222'
            && str_contains($request['text']['body'], 'ada.supervisor@example.test'));
        $this->assertTrue(AuditLog::where('event', 'supervisors.created')->where('auditable_id', $supervisor->id)->exists());

        $this->assertNotEmpty($temporaryPassword);
        auth('admin')->logout();
        $this->flushSession();

        $this->post(route('login.store', 'supervisor'), [
            'email' => 'ada.supervisor@example.test',
            'password' => $temporaryPassword,
        ])->assertRedirect(route('otp.show'));
    }

    public function test_admin_can_open_and_save_supervisor_edit_modal_fields(): void
    {
        $admin = $this->admin();
        $supervisor = $this->supervisor('SUP-2013');
        $department = Department::where('code', 'AGE')->firstOrFail();
        $supervisor->update([
            'faculty_id' => $department->faculty_id,
            'department_id' => $department->id,
            'organization' => 'COOU',
            'rank' => 'Lecturer 1',
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.supervisors.index'))
            ->assertOk()
            ->assertSee('data-supervisor-edit', false)
            ->assertSee(route('admin.supervisors.update', $supervisor), false)
            ->assertSee('data-name="Supervisor SUP-2013"', false)
            ->assertSee('data-email="sup-2013@example.test"', false)
            ->assertSee('data-staff-no="SUP-2013"', false)
            ->assertSee('data-department-id="'.$department->id.'"', false)
            ->assertSee('name="organization"', false)
            ->assertDontSee('Staff Number')
            ->assertSee('type="hidden" name="staff_no"', false)
            ->assertSee('Edit Supervisor');

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->putJson(route('admin.supervisors.update', $supervisor), [
                'name' => 'Updated Supervisor Name',
                'email' => 'updated.supervisor@example.test',
                'phone' => '08039998888',
                'staff_no' => 'SUP-2013',
                'organization' => 'Updated COOU Unit',
                'department_id' => $department->id,
                'faculty_id' => $department->faculty_id,
                'rank' => 'Senior Lecturer',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Supervisor updated.');

        $supervisor->refresh()->load('user');
        $this->assertSame('Updated Supervisor Name', $supervisor->user->name);
        $this->assertSame('updated.supervisor@example.test', $supervisor->user->email);
        $this->assertSame('08039998888', $supervisor->user->phone);
        $this->assertSame('Updated COOU Unit', $supervisor->organization);
        $this->assertSame($department->id, $supervisor->department_id);
        $this->assertSame('Senior Lecturer', $supervisor->rank);
        $this->assertTrue(AuditLog::where('event', 'supervisors.updated')->where('auditable_id', $supervisor->id)->exists());
    }

    public function test_assignment_can_reassign_students_and_preserves_history_on_revocation(): void
    {
        Notification::fake();
        AppSetting::query()->updateOrCreate(['key' => 'mail.mailer'], ['group' => 'mail', 'value' => 'smtp', 'type' => 'string']);
        AppSetting::query()->updateOrCreate(['key' => 'mail.host'], ['group' => 'mail', 'value' => 'smtp.portal.test', 'type' => 'string']);
        AppSetting::query()->updateOrCreate(['key' => 'mail.port'], ['group' => 'mail', 'value' => 465, 'type' => 'integer']);
        AppSetting::query()->updateOrCreate(['key' => 'mail.scheme'], ['group' => 'mail', 'value' => 'ssl', 'type' => 'string']);
        AppSetting::query()->updateOrCreate(['key' => 'mail.from_address'], ['group' => 'mail', 'value' => 'noreply@portal.test', 'type' => 'string']);
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.enabled'], ['group' => 'whatsapp', 'value' => true, 'type' => 'boolean']);
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.access_token'], ['group' => 'whatsapp', 'value' => 'test-token', 'type' => 'string']);
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.phone_number_id'], ['group' => 'whatsapp', 'value' => '123456789', 'type' => 'string']);
        config(['mail.default' => 'log', 'mail.mailers.smtp.host' => '127.0.0.1']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.test']]], 200)]);
        $admin = $this->admin();
        $student = $this->student('assigned@example.test', '2026/SUP/001');
        $supervisor = $this->supervisor('SUP-2001');
        $newSupervisor = $this->supervisor('SUP-2099');

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.supervisor-assignments.store'), [
                'supervisor_id' => $supervisor->id,
                'student_id' => $student->id,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Student assigned to supervisor.');

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.supervisor-assignments.store'), [
                'supervisor_id' => $newSupervisor->id,
                'student_id' => $student->id,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Student assigned to supervisor.');

        $assignment = SupervisorStudentAssignment::where('student_id', $student->id)->where('supervisor_id', $supervisor->id)->firstOrFail();
        $activeAssignment = SupervisorStudentAssignment::where('student_id', $student->id)->whereNull('revoked_at')->firstOrFail();
        $this->assertNotNull($assignment->fresh()->revoked_at);
        $this->assertSame($newSupervisor->id, $activeAssignment->supervisor_id);
        Notification::assertSentTo(
            $newSupervisor->user,
            SupervisorAssignmentNotification::class,
            function (SupervisorAssignmentNotification $notification) use ($newSupervisor): bool {
                $notification->toMail($newSupervisor->user);

                return config('mail.default') === 'smtp'
                    && config('mail.mailers.smtp.host') === 'smtp.portal.test'
                    && config('mail.mailers.smtp.port') === 465
                    && config('mail.mailers.smtp.scheme') === 'smtps'
                    && config('mail.from.address') === 'noreply@portal.test';
            }
        );
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'graph.facebook.com')
            && $request['to'] === '2348030000000'
            && str_contains($request['text']['body'], 'Student:')
            && str_contains($request['text']['body'], $student->matric_no));

        $student->placement()->create([
            'academic_level_id' => $student->academic_level_id,
            'academic_session_id' => $student->academic_session_id,
            'siwes_year' => 2026,
            'attachment_period' => 'April to October',
            'company_name' => 'Future Works Ltd',
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.supervisors.index'))
            ->assertOk()
            ->assertSee('Current Assignments')
            ->assertSee('Student Name')
            ->assertSee('Reg No')
            ->assertSee('Year')
            ->assertSee('Supervisor')
            ->assertSee('2026')
            ->assertSee('Revoke Selected')
            ->assertSee('Revoke');

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.supervisor-assignments.revoke', $activeAssignment), ['reason' => 'Rebalanced'])
            ->assertOk()
            ->assertJsonPath('message', 'Supervisor assignment revoked.');

        $this->assertNotNull($activeAssignment->fresh()->revoked_at);
        $this->assertSame(2, SupervisorStudentAssignment::where('student_id', $student->id)->count());
    }

    public function test_supervisor_can_receive_multiple_assignments(): void
    {
        $admin = $this->admin();
        $supervisor = $this->supervisor('SUP-2002');
        $first = $this->student('assignment-one@example.test', '2026/SUP/002');
        $second = $this->student('assignment-two@example.test', '2026/SUP/003');

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.supervisor-assignments.store'), [
                'supervisor_id' => $supervisor->id,
                'student_id' => $first->id,
            ])
            ->assertOk();

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.supervisor-assignments.store'), [
                'supervisor_id' => $supervisor->id,
                'student_id' => $second->id,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Student assigned to supervisor.');

        $this->assertSame(2, $supervisor->activeAssignments()->count());
    }

    public function test_single_assignment_picker_only_lists_students_with_placement_details(): void
    {
        $admin = $this->admin();
        $placed = $this->student('placed-assignment@example.test', '2026/SUP/060');
        $unplaced = $this->student('unplaced-assignment@example.test', '2026/SUP/061');

        $placed->placement()->create([
            'academic_level_id' => $placed->academic_level_id,
            'academic_session_id' => $placed->academic_session_id,
            'siwes_year' => 2026,
            'attachment_period' => 'April to October',
            'company_name' => 'Placed Works Ltd',
            'company_state' => 'Lagos',
            'company_lga' => 'Ikeja',
        ]);
        $assigned = $this->student('already-assigned@example.test', '2026/SUP/059');
        $assigned->placement()->create([
            'academic_level_id' => $assigned->academic_level_id,
            'academic_session_id' => $assigned->academic_session_id,
            'siwes_year' => 2026,
            'attachment_period' => 'April to October',
            'company_name' => 'Assigned Works Ltd',
            'company_state' => 'Lagos',
            'company_lga' => 'Ikeja',
        ]);
        $existingSupervisor = $this->supervisor('SUP-2059');
        $existingSupervisor->assignments()->create([
            'student_id' => $assigned->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.supervisors.index'))
            ->assertOk()
            ->assertSee('Search by student name, reg no, or email')
            ->assertSee($placed->user->name)
            ->assertSee($placed->matric_no)
            ->assertSee('placed-assignment@example.test')
            ->assertSee('Placed Works Ltd')
            ->assertSee($assigned->matric_no)
            ->assertSee('Assigned Works Ltd')
            ->assertSee('Assigned to '.$existingSupervisor->user->name)
            ->assertDontSee($unplaced->matric_no)
            ->assertDontSee('unplaced-assignment@example.test');
    }

    public function test_bulk_assignment_assigns_all_matching_students(): void
    {
        Notification::fake();
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.enabled'], ['group' => 'whatsapp', 'value' => true, 'type' => 'boolean']);
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.access_token'], ['group' => 'whatsapp', 'value' => 'test-token', 'type' => 'string']);
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.phone_number_id'], ['group' => 'whatsapp', 'value' => '123456789', 'type' => 'string']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.bulk']]], 200)]);
        $admin = $this->admin();
        $supervisor = $this->supervisor('SUP-2003');
        $first = $this->student('bulk-one@example.test', '2026/SUP/004');
        $second = $this->student('bulk-two@example.test', '2026/SUP/005');
        $third = $this->student('bulk-three@example.test', '2026/SUP/006');

        collect([$first, $second, $third])->each(function (Student $student): void {
            $student->placement()->create([
                'academic_level_id' => $student->academic_level_id,
                'academic_session_id' => $student->academic_session_id,
                'siwes_year' => 2026,
                'attachment_period' => 'April to October',
                'company_name' => "Company {$student->matric_no}",
                'company_state' => 'Anambra',
                'company_lga' => 'Awka South',
            ]);
        });

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.supervisor-assignments.bulk'), [
                'supervisor_id' => $supervisor->id,
                'faculty_id' => $first->faculty_id,
            ])
            ->assertOk()
            ->assertJsonPath('message', '3 assigned, 0 reassigned, 0 skipped.');

        $this->assertSame(3, $supervisor->activeAssignments()->count());
        Notification::assertSentTo($supervisor->user, SupervisorBulkAssignmentNotification::class);
        Notification::assertNotSentTo($supervisor->user, SupervisorAssignmentNotification::class);
    }

    public function test_bulk_assignment_filters_students_by_department_session_and_placement_location(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $supervisor = $this->supervisor('SUP-2004');
        $matching = $this->student('department-match@example.test', '2026/SUP/070');
        $wrongDepartment = $this->student('department-miss@example.test', '2026/SUP/071');
        $wrongLocation = $this->student('location-miss@example.test', '2026/SUP/072');
        $otherDepartment = Department::where('code', 'ANS')->firstOrFail();
        $session = AcademicSession::where('name', '2026/2027')->firstOrFail();

        $wrongDepartment->update([
            'faculty_id' => $otherDepartment->faculty_id,
            'department_id' => $otherDepartment->id,
        ]);

        collect([$matching, $wrongDepartment, $wrongLocation])->each(function (Student $student) use ($session): void {
            $student->placement()->create([
                'academic_level_id' => $student->academic_level_id,
                'academic_session_id' => $session->id,
                'siwes_year' => 2026,
                'attachment_period' => 'April to October',
                'company_name' => "Company {$student->matric_no}",
                'company_state' => $student->matric_no === '2026/SUP/072' ? 'Lagos' : 'Anambra',
                'company_lga' => $student->matric_no === '2026/SUP/072' ? 'Ikeja' : 'Awka South',
            ]);
        });

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.supervisor-assignments.bulk'), [
                'supervisor_id' => $supervisor->id,
                'faculty_id' => $matching->faculty_id,
                'department_id' => $matching->department_id,
                'academic_session_id' => $session->id,
                'company_state' => 'Anambra',
                'company_lga' => 'Awka South',
            ])
            ->assertOk()
            ->assertJsonPath('message', '1 assigned, 0 reassigned, 0 skipped.');

        $this->assertSame($supervisor->id, $matching->activeSupervisorAssignment()->firstOrFail()->supervisor_id);
        $this->assertNull($wrongDepartment->activeSupervisorAssignment()->first());
        $this->assertNull($wrongLocation->activeSupervisorAssignment()->first());
    }

    public function test_bulk_assignment_lga_filter_does_not_duplicate_configured_lgas(): void
    {
        $admin = $this->admin();
        $student = $this->student('anambra-duplicate-lga@example.test', '2026/SUP/073');

        $student->placement()->create([
            'academic_level_id' => $student->academic_level_id,
            'academic_session_id' => $student->academic_session_id,
            'siwes_year' => 2026,
            'attachment_period' => 'April to October',
            'company_name' => 'Awka Works',
            'company_state' => 'Anambra',
            'company_lga' => 'Awka South',
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.supervisors.index'))
            ->assertOk();

        $this->assertSame(1, substr_count($response->getContent(), 'value="Awka South" data-parent-value="Anambra"'));
    }

    public function test_bulk_assignment_can_filter_by_placement_state_and_lga_and_reassign_existing_students(): void
    {
        Notification::fake();
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.enabled'], ['group' => 'whatsapp', 'value' => true, 'type' => 'boolean']);
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.access_token'], ['group' => 'whatsapp', 'value' => 'test-token', 'type' => 'string']);
        AppSetting::query()->updateOrCreate(['key' => 'whatsapp.phone_number_id'], ['group' => 'whatsapp', 'value' => '123456789', 'type' => 'string']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.bulk']]], 200)]);
        $admin = $this->admin();
        $targetSupervisor = $this->supervisor('SUP-2010');
        $previousSupervisor = $this->supervisor('SUP-2011');
        $lagosMainland = $this->student('lagos-mainland@example.test', '2026/SUP/040');
        $lagosIkeja = $this->student('lagos-ikeja@example.test', '2026/SUP/041');
        $this->student('anambra@example.test', '2026/SUP/042');

        $lagosMainland->placement()->create([
            'academic_level_id' => $lagosMainland->academic_level_id,
            'academic_session_id' => $lagosMainland->academic_session_id,
            'siwes_year' => 2026,
            'attachment_period' => 'April to October',
            'company_name' => 'Mainland Works',
            'company_state' => 'Lagos',
            'company_lga' => 'Lagos Mainland',
        ]);
        $lagosIkeja->placement()->create([
            'academic_level_id' => $lagosIkeja->academic_level_id,
            'academic_session_id' => $lagosIkeja->academic_session_id,
            'siwes_year' => 2026,
            'attachment_period' => 'April to October',
            'company_name' => 'Ikeja Works',
            'company_state' => 'Lagos',
            'company_lga' => 'Ikeja',
        ]);
        $previousSupervisor->assignments()->create([
            'student_id' => $lagosMainland->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.supervisor-assignments.bulk'), [
                'supervisor_id' => $targetSupervisor->id,
                'company_state' => 'Lagos',
                'company_lga' => 'Lagos Mainland',
            ])
            ->assertOk()
            ->assertJsonPath('message', '0 assigned, 1 reassigned, 0 skipped.');

        $this->assertSame($targetSupervisor->id, $lagosMainland->activeSupervisorAssignment()->firstOrFail()->supervisor_id);
        $this->assertNull($lagosIkeja->activeSupervisorAssignment()->first());
        Notification::assertSentTo(
            $targetSupervisor->user,
            SupervisorBulkAssignmentNotification::class,
            function (SupervisorBulkAssignmentNotification $notification) use ($targetSupervisor, $lagosMainland): bool {
                $mail = $notification->toMail($targetSupervisor->user);
                $content = implode("\n", $mail->introLines);

                return $mail->subject === 'COOU SIWES Bulk Student Assignment Summary'
                    && str_contains($content, 'Total Students Assigned: 1')
                    && str_contains($content, 'Placement State: Lagos')
                    && str_contains($content, 'Placement LGA: Lagos Mainland')
                    && ! str_contains($content, $lagosMainland->user->name)
                    && ! str_contains($content, $lagosMainland->matric_no);
            }
        );
        Notification::assertNotSentTo($targetSupervisor->user, SupervisorAssignmentNotification::class);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'graph.facebook.com')
            && $request['to'] === '2348030000000'
            && str_contains($request['text']['body'], 'Total Students Assigned: 1')
            && str_contains($request['text']['body'], 'Placement State: Lagos')
            && ! str_contains($request['text']['body'], $lagosMainland->matric_no));
    }

    public function test_supervisor_can_only_see_their_assigned_students(): void
    {
        $assignedSupervisor = $this->supervisor('SUP-2004');
        $otherSupervisor = $this->supervisor('SUP-2005');
        $assignedStudent = $this->student('visible@example.test', '2026/SUP/007');
        $hiddenStudent = $this->student('hidden@example.test', '2026/SUP/008');

        $assignedSupervisor->assignments()->create([
            'student_id' => $assignedStudent->id,
            'assigned_at' => now(),
        ]);
        $otherSupervisor->assignments()->create([
            'student_id' => $hiddenStudent->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($assignedSupervisor->user)
            ->withSession(['otp.verified' => true])
            ->get(route('supervisor.students.index'))
            ->assertOk()
            ->assertSee('2026/SUP/007')
            ->assertDontSee('2026/SUP/008');
    }

    public function test_supervisor_can_download_assigned_student_list_excel(): void
    {
        $supervisor = $this->supervisor('SUP-2007');
        $student = $this->student('assigned-export@example.test', '2026/SUP/009');
        $student->placement()->create([
            'academic_level_id' => $student->academic_level_id,
            'academic_session_id' => $student->academic_session_id,
            'siwes_year' => 2026,
            'attachment_period' => 'April to October',
            'company_name' => 'Export Works Ltd',
            'company_address' => '12 Industrial Avenue',
            'company_state' => 'Anambra',
            'company_lga' => 'Awka South',
            'company_supervisor_phone' => '08035550000',
        ]);
        $assignment = $supervisor->assignments()->create([
            'student_id' => $student->id,
            'assigned_at' => now(),
        ]);
        $assignment->assessment()->create([
            'supervisor_id' => $supervisor->id,
            'student_id' => $student->id,
            'total_score' => 82,
            'max_score' => 100,
            'status' => 'submitted',
            'feedback' => 'Good logbook progress.',
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->get(route('supervisor.students.export'))
            ->assertOk()
            ->assertDownload('assigned-students-list.xls')
            ->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');

        $exportContent = $response->getContent();
        $this->assertStringContainsString('<table', $exportContent);
        $exportPath = tempnam(sys_get_temp_dir(), 'assigned-students-test-');
        $this->assertNotFalse($exportPath);
        file_put_contents($exportPath, $exportContent);

        try {
            $sheet = IOFactory::load($exportPath)->getActiveSheet();
            $rubricItems = AssessmentRubricItem::query()->where('is_active', true)->orderBy('sort_order')->get();
            $expectedHeaders = collect([
                "Student's Name",
                'Reg No',
                "Student's Phone Number",
                "Company's Name",
                "Company Supervisor's Phone Number",
                "Company's Address, LGA, State",
                'Department',
            ])
                ->merge($rubricItems->map(fn (AssessmentRubricItem $item): string => "{$item->name} ({$item->max_score} Marks)"))
                ->push('Total (40 Marks)')
                ->all();

            $this->assertSame($expectedHeaders, $sheet->rangeToArray('A1:'.$sheet->getHighestColumn().'1')[0]);
            $this->assertSame([
                $student->user->name,
                '2026/SUP/009',
                '08030000000',
                'Export Works Ltd',
                '08035550000',
                '12 Industrial Avenue, Awka South, Anambra',
                $student->department->name,
                ...array_fill(0, $rubricItems->count(), null),
                null,
            ], $sheet->rangeToArray('A2:'.$sheet->getHighestColumn().'2')[0]);
        } finally {
            unlink($exportPath);
        }

        $uploadPath = tempnam(sys_get_temp_dir(), 'assigned-students-upload-');
        $this->assertNotFalse($uploadPath);
        file_put_contents($uploadPath, $exportContent);

        try {
            $this->actingAs($supervisor->user)
                ->withSession(['otp.verified' => true])
                ->post(route('supervisor.students.logbook-import.preview'), [
                    'score_sheet' => new UploadedFile($uploadPath, 'assigned-students-list.xls', 'application/vnd.ms-excel', null, true),
                ])
                ->assertOk()
                ->assertSee('Review Imported Logbook Scores')
                ->assertSee('2026/SUP/009');
        } finally {
            unlink($uploadPath);
        }
    }

    public function test_supervisor_can_preview_and_confirm_excel_logbook_score_import(): void
    {
        $supervisor = $this->supervisor('SUP-2008');
        $student = $this->student('ocr-assigned@example.test', '2026/SUP/010');
        $assignment = $supervisor->assignments()->create([
            'student_id' => $student->id,
            'assigned_at' => now(),
        ]);
        $rubricItems = AssessmentRubricItem::query()->where('is_active', true)->orderBy('sort_order')->get();
        $rubricScores = $rubricItems->mapWithKeys(fn (AssessmentRubricItem $item): array => [$item->id => max(0, $item->max_score - 1)])->all();
        $headers = collect([
            "Student's Name",
            'Reg No',
            "Student's Phone Number",
            "Company's Name",
            "Company Supervisor's Phone Number",
            "Company's Address, LGA, State",
            'Department',
        ])
            ->merge($rubricItems->map(fn (AssessmentRubricItem $item): string => "{$item->name} ({$item->max_score} Marks)"))
            ->push('Total (40 Marks)')
            ->all();
        $path = tempnam(sys_get_temp_dir(), 'logbook-import-').'.xlsx';
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray(array_merge([
            $student->user->name,
            $student->matric_no,
            '08030000000',
            'Export Works Ltd',
            '08035550000',
            '12 Industry Road, Awka South, Anambra',
            $student->department->name,
        ], array_values($rubricScores), [array_sum($rubricScores)]), null, 'A2');
        (new Xlsx($spreadsheet))->save($path);

        $response = $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->post(route('supervisor.students.logbook-import.preview'), [
                'score_sheet' => new UploadedFile($path, 'score-sheet.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ])
            ->assertOk()
            ->assertSee('Review Imported Logbook Scores')
            ->assertSee('2026/SUP/010')
            ->assertSee('value="'.reset($rubricScores).'"', false);

        $response->assertSessionHas('logbook_excel_preview');

        $this->actingAs($supervisor->user)
            ->withSession([
                'otp.verified' => true,
                'logbook_excel_preview' => session('logbook_excel_preview'),
            ])
            ->post(route('supervisor.students.logbook-import.confirm'), [
                'scores' => [
                    $assignment->id => $rubricScores,
                ],
            ])
            ->assertRedirect(route('supervisor.students.index'))
            ->assertSessionHas('toast_title', 'Logbook scores imported');

        $this->assertDatabaseHas('assessments', [
            'supervisor_id' => $supervisor->id,
            'student_id' => $student->id,
            'supervisor_student_assignment_id' => $assignment->id,
            'total_score' => array_sum($rubricScores),
            'max_score' => 40,
            'status' => 'submitted',
        ]);
        $this->assertSame($rubricItems->count(), $assignment->assessment()->firstOrFail()->scores()->count());

        @unlink($path);
    }

    public function test_supervisor_exports_are_available_to_admins(): void
    {
        $admin = $this->admin();
        $this->supervisor('SUP-2006');

        $response = $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.supervisors.export'))
            ->assertOk()
            ->assertDownload('supervisors-list.xlsx');

        $spreadsheet = IOFactory::load($response->baseResponse->getFile()->getPathname());
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertSame(['Name', 'Email', 'Phone', 'Department', 'Rank'], $sheet->rangeToArray('A1:E1')[0]);
        $rows = collect($sheet->rangeToArray('A2:E'.$sheet->getHighestDataRow()))
            ->keyBy(fn (array $row): string => (string) $row[1]);

        $this->assertSame([
            'Supervisor SUP-2006',
            'sup-2006@example.test',
            '08030000000',
            'SIWES',
            'N/A',
        ], $rows->get('sup-2006@example.test'));
    }

    public function test_admin_can_delete_supervisor_and_assignments_are_removed(): void
    {
        $admin = $this->admin();
        $supervisor = $this->supervisor('SUP-2012');
        $student = $this->student('delete-supervisor-assignment@example.test', '2026/SUP/050');
        $assignment = $supervisor->assignments()->create([
            'student_id' => $student->id,
            'assigned_at' => now(),
        ]);
        $userId = $supervisor->user_id;

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->deleteJson(route('admin.supervisors.destroy', $supervisor))
            ->assertOk()
            ->assertJsonPath('message', 'Supervisor deleted.')
            ->assertJsonPath('redirect', route('admin.supervisors.index'));

        $this->assertDatabaseMissing('supervisor_student_assignments', ['id' => $assignment->id]);
        $this->assertDatabaseMissing('supervisors', ['id' => $supervisor->id]);
        $this->assertDatabaseMissing('users', ['id' => $userId]);
        $this->assertTrue(AuditLog::where('event', 'supervisors.deleted')->exists());
    }

    private function admin(): Admin
    {
        $admin = Admin::where('email', 'admin@coousiwes.test')->firstOrFail();
        $admin->assignRole('supervisor-manager');
        $admin->givePermissionTo([
            'supervisors.create',
            'supervisors.update',
            'supervisors.suspend',
            'supervisors.assign',
        ]);

        return $admin;
    }

    private function supervisor(string $staffNo): Supervisor
    {
        $supervisor = app(SupervisorManager::class)->create([
            'name' => "Supervisor {$staffNo}",
            'email' => strtolower($staffNo).'@example.test',
            'phone' => '08030000000',
            'staff_no' => $staffNo,
            'organization' => 'COOU',
            'department' => 'SIWES',
            'status' => Supervisor::STATUS_ACTIVE,
        ]);

        $supervisor->update([
            'metadata' => [
                'bank_name' => 'Access Bank',
                'account_number' => '0123456789',
                'account_name' => "Supervisor {$staffNo}",
                'sort_code' => '044',
            ],
        ]);

        return $supervisor;
    }

    private function student(string $email, string $matricNo): Student
    {
        return app(StudentManager::class)->create([
            'name' => "Student {$matricNo}",
            'email' => $email,
            'phone' => '08030000000',

            'matric_no' => $matricNo,
            'faculty_id' => Faculty::where('code', 'AGRIC')->firstOrFail()->id,
            'department_id' => Department::where('code', 'AGE')->firstOrFail()->id,
            'course_id' => Course::where('code', 'BSC-AGE')->firstOrFail()->id,
            'academic_level_id' => AcademicLevel::where('level', 300)->firstOrFail()->id,
            'academic_session_id' => AcademicSession::where('name', '2026/2027')->firstOrFail()->id,
            'activation_status' => Student::STATUS_ACTIVE,
        ]);
    }
}
