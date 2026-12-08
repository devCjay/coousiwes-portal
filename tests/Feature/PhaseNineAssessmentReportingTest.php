<?php

namespace Tests\Feature;

use App\Models\AcademicLevel;
use App\Models\AcademicSession;
use App\Models\Admin;
use App\Models\Assessment;
use App\Models\AssessmentRubricItem;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\SupervisorStudentAssignment;
use App\Models\User;
use App\Notifications\AssessmentAppealNotification;
use App\Services\StudentManager;
use App\Services\SupervisorManager;
use Database\Seeders\AcademicStructureSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PhaseNineAssessmentReportingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(AcademicStructureSeeder::class);
    }

    public function test_admin_can_create_assessment_rubric_items(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.assessments.rubric.store'), [
                'name' => 'Industry Innovation',
                'description' => 'Applied creativity and workplace problem solving.',
                'max_score' => 10,
                'weight' => 2,
                'sort_order' => 20,
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Rubric item created.');

        $rubric = AssessmentRubricItem::where('name', 'Industry Innovation')->firstOrFail();

        $this->assertSame(2, $rubric->weight);
        $this->assertTrue(AuditLog::where('event', 'assessments.rubric_created')->where('auditable_id', $rubric->id)->exists());
    }

    public function test_supervisor_can_submit_assessment_for_assigned_student(): void
    {
        $supervisor = $this->supervisor('SUP-9001');
        $student = $this->student('phase-nine@example.test', '2026/ASM/001');
        $supervisor->assignments()->create(['student_id' => $student->id, 'assigned_at' => now()]);
        $scores = AssessmentRubricItem::query()->where('is_active', true)->pluck('max_score', 'id')->map(fn (int $score): int => $score - 1)->all();

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('supervisor.assessments.store'), [
                'student_id' => $student->id,
                'scores' => $scores,
                'feedback' => 'Strong industrial performance with clear improvement in technical delivery.',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Assessment submitted.');

        $assessment = Assessment::where('student_id', $student->id)->firstOrFail();

        $this->assertSame(count($scores), $assessment->scores()->count());
        $this->assertDatabaseMissing('notifications', [
            'notifiable_id' => $student->user_id,
            'notifiable_type' => User::class,
        ]);
        $this->assertTrue(AuditLog::where('event', 'assessments.submitted')->where('auditable_id', $assessment->id)->exists());
    }

    public function test_supervisor_cannot_assess_unassigned_student(): void
    {
        $supervisor = $this->supervisor('SUP-9002');
        $student = $this->student('unassigned@example.test', '2026/ASM/002');
        $scores = AssessmentRubricItem::query()->where('is_active', true)->pluck('max_score', 'id')->all();

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('supervisor.assessments.store'), [
                'student_id' => $student->id,
                'scores' => $scores,
                'feedback' => 'This should not be accepted.',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Student is not actively assigned to this supervisor.');
    }

    public function test_supervisor_cannot_update_final_submitted_assessment(): void
    {
        $supervisor = $this->supervisor('SUP-9012');
        $student = $this->student('edit-grade@example.test', '2026/ASM/012');
        $supervisor->assignments()->create(['student_id' => $student->id, 'assigned_at' => now()]);
        $initialScores = AssessmentRubricItem::query()->where('is_active', true)->pluck('max_score', 'id')->map(fn (int $score): int => max(0, $score - 2))->all();
        $updatedScores = AssessmentRubricItem::query()->where('is_active', true)->pluck('max_score', 'id')->all();

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('supervisor.assessments.store'), [
                'student_id' => $student->id,
                'scores' => $initialScores,
                'feedback' => 'Initial supervisor grade.',
            ])
            ->assertOk();

        $assessment = Assessment::where('student_id', $student->id)->firstOrFail();

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('supervisor.assessments.store'), [
                'student_id' => $student->id,
                'scores' => $updatedScores,
                'feedback' => 'Updated supervisor grade.',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Assessment has already been submitted for this assignment.');

        $this->assertSame(1, Assessment::where('student_id', $student->id)->count());
        $this->assertSame('Initial supervisor grade.', $assessment->fresh()->feedback);
        $this->assertSame(count($initialScores), $assessment->fresh()->scores()->count());

        $assessment->update(['status' => Assessment::STATUS_REVIEW_REQUESTED]);

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->get(route('supervisor.students.index'))
            ->assertOk()
            ->assertSee('Review Grade')
            ->assertDontSee('>Graded</button>', false)
            ->assertSee('value="'.($initialScores[array_key_first($initialScores)]).'"', false);

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('supervisor.assessments.store'), [
                'student_id' => $student->id,
                'scores' => $updatedScores,
                'feedback' => 'Updated after admin appeal.',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Appeal review completed and the grade was updated.');

        $this->assertSame(1, Assessment::where('student_id', $student->id)->count());
        $this->assertSame('Updated after admin appeal.', $assessment->fresh()->feedback);
        $this->assertSame(Assessment::STATUS_SUBMITTED, $assessment->fresh()->status);
        $expectedTotal = AssessmentRubricItem::query()
            ->where('is_active', true)
            ->get()
            ->sum(fn (AssessmentRubricItem $item): int => $item->max_score * $item->weight);
        $this->assertSame($expectedTotal, $assessment->fresh()->total_score);
    }

    public function test_admin_can_appeal_a_grade_and_notify_its_supervisor_by_email(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $supervisor = $this->supervisor('SUP-9013');
        $student = $this->student('appealed-grade@example.test', '2026/ASM/013');
        $assessment = $this->createAssessment($supervisor, $student, 'Original assessment feedback.');

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.students.assessment-appeal', $student))
            ->assertOk()
            ->assertJsonPath('message', 'Grade review requested. The supervisor has been notified by email.');

        $this->assertSame(Assessment::STATUS_REVIEW_REQUESTED, $assessment->fresh()->status);
        $this->assertSame(
            $admin->id,
            $assessment->fresh()->metadata['review_requested_by'],
        );
        $this->assertTrue(AuditLog::where('event', 'assessments.review_requested')->where('auditable_id', $assessment->id)->exists());
        Notification::assertSentTo($supervisor->user, AssessmentAppealNotification::class, function (AssessmentAppealNotification $notification) use ($supervisor, $student): bool {
            $mail = $notification->toMail($supervisor->user);
            $content = implode("\n", $mail->introLines);

            return in_array('mail', $notification->via($supervisor->user), true)
                && $mail->subject === 'Grade review requested for '.$student->user->name
                && str_contains($content, $student->matric_no)
                && str_contains($content, $student->user->name);
        });

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.students.assessment-appeal', $student))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'A review has already been requested for this grade.');
    }

    public function test_student_feedback_page_is_not_available_to_students(): void
    {
        $student = $this->student('visible-feedback@example.test', '2026/ASM/003');

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get('/student/feedback')
            ->assertNotFound();
    }

    public function test_admin_reports_and_export_include_assessment_data(): void
    {
        $admin = $this->admin();
        $supervisor = $this->supervisor('SUP-9004');
        $student = $this->student('report-feedback@example.test', '2026/ASM/005');
        $this->createAssessment($supervisor, $student, 'Reportable feedback sample.');

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Reports')
            ->assertSee('Reportable feedback sample.', false);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.reports.export'))
            ->assertOk()
            ->assertSee('2026/ASM/005')
            ->assertSee('Supervisor SUP-9004');
    }

    public function test_admin_assessment_page_and_logbook_score_sheet_export_are_permission_protected(): void
    {
        $admin = $this->admin();
        $supervisor = $this->supervisor('SUP-9005');
        $student = $this->student('logbook-feedback@example.test', '2026/ASM/006');
        $this->createAssessment($supervisor, $student, 'Log book feedback sample.');

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.assessments.index'))
            ->assertOk()
            ->assertSee('Active Assessment Rubric')
            ->assertSee('Submitted Assessments')
            ->assertSee('Download Log Book Score Sheet');

        $response = $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get(route('admin.assessments.logbook-score-sheet', [
                'department_id' => $student->department_id,
                'academic_session_id' => $student->academic_session_id,
                'academic_level_id' => $student->academic_level_id,
            ]))
            ->assertOk()
            ->assertDownload('LOG BOOK SCORE SHEET.xls')
            ->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');

        $exportPath = tempnam(sys_get_temp_dir(), 'admin-logbook-score-sheet-test-');
        $this->assertNotFalse($exportPath);
        file_put_contents($exportPath, $response->getContent());

        try {
            $sheet = IOFactory::load($exportPath)->getActiveSheet();
            $rows = collect($sheet->rangeToArray('A1:F2'))->flatten();

            $this->assertSame('S/NO.', $sheet->getCell('A1')->getValue());
            $this->assertTrue($rows->contains('Student 2026/ASM/006'));
            $this->assertTrue($rows->contains('2026/ASM/006'));
            $this->assertTrue($rows->contains('Log book feedback sample.'));
            $this->assertTrue($rows->contains('Supervisor SUP-9005'));
        } finally {
            unlink($exportPath);
        }
    }

    private function createAssessment(Supervisor $supervisor, Student $student, string $feedback): Assessment
    {
        $assignment = SupervisorStudentAssignment::query()->create([
            'supervisor_id' => $supervisor->id,
            'student_id' => $student->id,
            'assigned_at' => now(),
        ]);
        $assessment = Assessment::query()->create([
            'supervisor_id' => $supervisor->id,
            'student_id' => $student->id,
            'supervisor_student_assignment_id' => $assignment->id,
            'total_score' => 54,
            'max_score' => 60,
            'status' => Assessment::STATUS_SUBMITTED,
            'feedback' => $feedback,
            'submitted_at' => now(),
        ]);

        AssessmentRubricItem::query()->where('is_active', true)->each(function (AssessmentRubricItem $item) use ($assessment): void {
            $assessment->scores()->create([
                'assessment_rubric_item_id' => $item->id,
                'score' => $item->max_score - 1,
                'max_score' => $item->max_score,
            ]);
        });

        return $assessment;
    }

    private function admin(): Admin
    {
        $admin = Admin::where('email', 'admin@coousiwes.test')->firstOrFail();
        $admin->assignRole('report-manager');

        return $admin;
    }

    private function superAdmin(): Admin
    {
        return Admin::where('email', 'superadmin@coousiwes.test')->firstOrFail();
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
        $student = app(StudentManager::class)->create([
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

        $student->update([
            'gender' => 'Male',
            'date_of_birth' => '2001-01-01',
            'address' => 'Awka campus',
            'metadata' => [
                'nationality' => 'Nigerian',
                'state' => 'Anambra',
                'lga' => 'Awka South',
                'bank_name' => 'Access Bank',
                'account_number' => '0123456789',
                'account_name' => 'Assessment Student',
                'sort_code' => '044',
            ],
        ]);

        $student->user->forceFill([
            'metadata' => [
                'profile_photo_path' => 'profile-photos/assessment-student.png',
            ],
        ])->save();

        return $student;
    }
}
