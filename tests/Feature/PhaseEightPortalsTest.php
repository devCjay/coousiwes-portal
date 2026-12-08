<?php

namespace Tests\Feature;

use App\Models\AcademicLevel;
use App\Models\AcademicSession;
use App\Models\Admin;
use App\Models\AppSetting;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Supervisor;
use App\Models\SupervisorStudentAssignment;
use App\Models\Ticket;
use App\Models\User;
use App\Services\StudentManager;
use App\Services\SupervisorManager;
use App\Services\TicketService;
use Database\Seeders\AcademicStructureSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhaseEightPortalsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(AcademicStructureSeeder::class);
    }

    public function test_student_dashboard_reflects_real_student_data(): void
    {
        $student = $this->student('portal-student@example.test', '2026/PORTAL/001');

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('2026/2027')
            ->assertSee('Student Placement')
            ->assertSee('Not started')
            ->assertSee('Activation status');
    }

    public function test_student_my_supervisor_page_respects_visibility_setting(): void
    {
        $student = $this->student('my-supervisor@example.test', '2026/PORTAL/020');
        $supervisor = $this->supervisor('SUP-PORTAL-020');
        SupervisorStudentAssignment::query()->create([
            'supervisor_id' => $supervisor->id,
            'student_id' => $student->id,
            'assigned_at' => now(),
        ]);

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.supervisor.index'))
            ->assertOk()
            ->assertSee('Supervisor details are currently unavailable')
            ->assertDontSee('href="'.route('student.supervisor.index').'"', false)
            ->assertDontSee($supervisor->user->name);

        AppSetting::query()->updateOrCreate(
            ['key' => 'student.show_supervisors'],
            ['group' => 'system', 'value' => true, 'type' => 'boolean'],
        );

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.supervisor.index'))
            ->assertOk()
            ->assertSee('My Supervisor')
            ->assertSee('href="'.route('student.supervisor.index').'"', false)
            ->assertSee($supervisor->user->name)
            ->assertSee($supervisor->user->phone);
    }

    public function test_workshop_fee_card_and_gate_apply_when_module_is_active(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'payment.workshop_fee_enabled'],
            ['group' => 'payment', 'value' => true, 'type' => 'boolean']
        );
        AppSetting::query()->updateOrCreate(
            ['key' => 'payment.workshop_fee_amount'],
            ['group' => 'payment', 'value' => 2500, 'type' => 'integer']
        );

        $student = $this->student('workshop-gate@example.test', '2026/PORTAL/015');

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Update Profile')
            ->assertSee('Workshop Fee')
            ->assertSee('Add Placement');

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.placements.ticket'))
            ->assertRedirect(route('student.workshop.checkout'));

        $student->payments()->create([
            'purpose' => Payment::PURPOSE_WORKSHOP_FEE,
            'provider' => 'korapay',
            'reference' => 'WORKSHOP-PAID-001',
            'amount' => 2500,
            'currency' => 'NGN',
            'status' => Payment::STATUS_SUCCESSFUL,
            'verified_at' => now(),
            'paid_at' => now(),
        ]);

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.placements.ticket'))
            ->assertOk()
            ->assertSee('Confirm Placement Ticket');
    }

    public function test_incomplete_student_profile_redirects_to_setup_page(): void
    {
        $student = $this->student('setup-student@example.test', '2026/PORTAL/007', completeProfile: false);

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.dashboard'))
            ->assertRedirect(route('student.profile.edit'));

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.profile.edit'))
            ->assertOk()
            ->assertSee('Complete your student profile')
            ->assertSee('Bank Information');
    }

    public function test_completed_student_profile_uses_original_profile_page_not_onboarding(): void
    {
        $student = $this->student('complete-profile@example.test', '2026/PORTAL/009');

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.profile.edit'))
            ->assertRedirect(route('student.profile.show'));

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.profile.show'))
            ->assertOk()
            ->assertSee('Student Profile')
            ->assertSee('2026/PORTAL/009')
            ->assertSee('Admin-managed information')
            ->assertSee('Save Contact')
            ->assertSee('Save Academic');
    }

    public function test_students_missing_new_required_profile_fields_return_to_setup_with_notice(): void
    {
        $student = $this->student('missing-new-fields@example.test', '2026/PORTAL/016');
        $metadata = $student->metadata;
        unset($metadata['account_name']);

        $student->update(['metadata' => $metadata]);
        $student->user->forceFill(['metadata' => []])->save();

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.dashboard'))
            ->assertRedirect(route('student.profile.edit'))
            ->assertSessionHas('toast_title', 'Profile update required')
            ->assertSessionHas('status', 'Please upload your profile photo and complete every required field, including account name.');
    }

    public function test_student_can_save_profile_setup_steps_over_ajax(): void
    {
        Storage::fake('public');

        $student = $this->student('wizard-student@example.test', '2026/PORTAL/008', completeProfile: false);
        $session = AcademicSession::where('name', '2026/2027')->firstOrFail();

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->post(route('student.profile.step'), [
                'step' => 'basic',
                'profile_photo' => UploadedFile::fake()->createWithContent(
                    'wizard-photo.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=')
                ),
                'email' => 'wizard-student@example.test',
                'phone' => '08039990000',
                'gender' => 'Female',
                'date_of_birth' => '2002-01-01',
                'nationality' => 'Nigerian',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Step saved successfully.');

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('student.profile.step'), [
                'step' => 'contact',
                'address' => 'Awka campus',
                'state' => 'Anambra',
                'lga' => 'Awka South',
            ])
            ->assertOk();

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('student.profile.step'), [
                'step' => 'academic',
                'faculty_id' => Faculty::where('code', 'AGRIC')->firstOrFail()->id,
                'department_id' => Department::where('code', 'AGE')->firstOrFail()->id,
                'academic_session_id' => $session->id,
            ])
            ->assertOk();

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('student.profile.step'), [
                'step' => 'bank',
                'bank_name' => 'Access Bank',
                'account_number' => '0123456789',
                'account_name' => 'Wizard Student',
                'sort_code' => '044',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Profile completed. Welcome to your dashboard.')
            ->assertJsonPath('completion', 100)
            ->assertJsonPath('redirect', route('student.profile.complete', absolute: false));

        $this->assertTrue($student->fresh()->hasCompleteProfile());
        $this->assertSame($session->id, $student->fresh()->academic_session_id);
    }

    public function test_student_profile_setup_embeds_departments_for_faculty_selection(): void
    {
        $student = $this->student('department-picker@example.test', '2026/PORTAL/018', completeProfile: false);
        $department = Department::where('code', 'AGE')->firstOrFail();

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.profile.edit'))
            ->assertOk()
            ->assertSee('data-profile-departments', false)
            ->assertSee('"faculty_id":"'.$department->faculty_id.'"', false)
            ->assertSee('"code":"'.$department->code.'"', false);
    }

    public function test_student_can_upload_profile_picture_on_basic_profile_step(): void
    {
        Storage::fake('public');

        $student = $this->student('photo-student@example.test', '2026/PORTAL/013', completeProfile: false);

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->post(route('student.profile.step'), [
                'step' => 'basic',
                'profile_photo' => UploadedFile::fake()->createWithContent(
                    'student-photo.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=')
                ),
                'email' => 'photo-student@example.test',
                'phone' => '08039990013',
                'gender' => 'Female',
                'date_of_birth' => '2002-01-01',
                'nationality' => 'Nigerian',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Step saved successfully.');

        $photoPath = $student->user->fresh()->metadata['profile_photo_path'] ?? null;

        $this->assertNotNull($photoPath);
        Storage::disk('public')->assertExists($photoPath);

        $user = $student->user->fresh();
        $photoUrl = $user->profilePhotoUrl();

        $this->assertSame(route('profile.photo', $user, absolute: false), $photoUrl);

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get($photoUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $admin = Admin::query()->where('email', 'admin@coousiwes.test')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->get($photoUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_student_can_update_only_their_own_profile(): void
    {
        $student = $this->student('profile-student@example.test', '2026/PORTAL/002');

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->putJson(route('student.profile.update'), [
                'name' => 'Updated Portal Student',
                'email' => 'profile-student@example.test',
                'phone' => '08039999999',
                'gender' => 'Female',
                'date_of_birth' => '2002-01-01',
                'address' => 'Awka campus',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Profile updated.');

        $this->assertSame('Student 2026/PORTAL/002', $student->user->fresh()->name);
        $this->assertSame('Awka campus', $student->fresh()->address);
    }

    public function test_supervisor_dashboard_only_shows_assigned_students(): void
    {
        Storage::fake('public');
        $supervisor = $this->supervisor('SUP-PORTAL-001');
        $otherSupervisor = $this->supervisor('SUP-PORTAL-002');
        $visible = $this->student('visible-portal@example.test', '2026/PORTAL/003');
        $hidden = $this->student('hidden-portal@example.test', '2026/PORTAL/004');
        $ticket = app(TicketService::class)->generateFor($visible);

        $visiblePhotoPath = 'profile-photos/visible-supervisor-student.png';
        $photoBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=');
        Storage::disk('public')->put($visiblePhotoPath, $photoBytes);
        $visible->user->forceFill([
            'phone' => '08035550000',
            'metadata' => array_merge($visible->user->metadata ?? [], ['profile_photo_path' => $visiblePhotoPath]),
        ])->save();
        $visible->update(['address' => 'Visible student lodge']);
        $visible->placement()->create([
            'ticket_id' => $ticket->id,
            'academic_level_id' => $visible->academic_level_id,
            'academic_session_id' => $visible->academic_session_id,
            'siwes_year' => 2026,
            'attachment_period' => 'April to October',
            'company_name' => 'Visible Works Ltd',
            'company_address' => '22 Visible Road',
            'company_state' => 'Lagos',
            'company_lga' => 'Ikeja',
            'company_supervisor_phone' => '08039990000',
        ]);

        $supervisor->assignments()->create(['student_id' => $visible->id, 'assigned_at' => now()]);
        $otherSupervisor->assignments()->create(['student_id' => $hidden->id, 'assigned_at' => now()]);

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->get(route('supervisor.dashboard'))
            ->assertOk()
            ->assertSee('2026/PORTAL/003')
            ->assertSee('visible-portal@example.test')
            ->assertSee('08035550000')
            ->assertSee('Visible Works Ltd')
            ->assertSee('22 Visible Road')
            ->assertSee('Lagos / Ikeja')
            ->assertSee('April to October')
            ->assertSee('2026')
            ->assertSee('08039990000')
            ->assertSee('/profile/photo/signed/'.$visible->user->id.'?expires=', false)
            ->assertDontSee('data:image/png;base64,', false)
            ->assertDontSee($ticket->serial_number)
            ->assertDontSee('2026/PORTAL/004');

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->get(route('supervisor.students.index'))
            ->assertOk()
            ->assertSee('Visible student lodge')
            ->assertSee('08039990000')
            ->assertSee('Visible Works Ltd')
            ->assertSee('22 Visible Road')
            ->assertSee('April to October')
            ->assertSee('2026')
            ->assertSee('/profile/photo/signed/'.$visible->user->id.'?expires=', false)
            ->assertDontSee('data:image/png;base64,', false)
            ->assertDontSee($ticket->serial_number)
            ->assertDontSee('2026/PORTAL/004');

        $photoResponse = $this->get(route('profile.photo', $visible->user, absolute: false))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->assertSame($photoBytes, $photoResponse->streamedContent());
    }

    public function test_signed_profile_photo_url_streams_image_without_login(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $path = 'profile-photos/signed-photo.png';
        $photoBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=');
        Storage::disk('public')->put($path, $photoBytes);
        $user->forceFill(['metadata' => ['profile_photo_path' => $path]])->save();
        $photoUrl = $user->profilePhotoSignedUrl();

        $this->assertNotNull($photoUrl);
        $this->get(parse_url($photoUrl, PHP_URL_PATH))
            ->assertForbidden();

        $response = $this->get($photoUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->assertSame($photoBytes, $response->streamedContent());
    }

    public function test_signed_profile_photo_stream_repairs_leading_whitespace_and_missing_jpeg_end_marker(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $path = 'profile-photos/malformed-photo.jpg';
        $jpegData = "\xFF\xD8photo-data";
        Storage::disk('public')->put($path, "\n".$jpegData);
        $user->forceFill(['metadata' => ['profile_photo_path' => $path]])->save();
        $photoUrl = $user->profilePhotoSignedUrl();

        $this->assertNotNull($photoUrl);
        $response = $this->get($photoUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        $this->assertSame($jpegData."\xFF\xD9", $response->streamedContent());
    }

    public function test_apache_allows_public_profile_photos_before_blocking_private_storage(): void
    {
        $rootHtaccess = file_get_contents(base_path('.htaccess'));

        $this->assertIsString($rootHtaccess);
        $profilePhotoRewrite = strpos($rootHtaccess, 'RewriteRule ^(storage/profile-photos/.*\.(?:jpe?g|png|webp))$ public/$1 [NC,L]');
        $privateStorageBlock = strpos($rootHtaccess, 'RewriteRule ^(?:app|bootstrap|config|database|node_modules|resources|routes|scripts|storage|tests|ui|vendor)(?:/|$) - [F,L]');

        $this->assertNotFalse($profilePhotoRewrite);
        $this->assertNotFalse($privateStorageBlock);
        $this->assertLessThan($privateStorageBlock, $profilePhotoRewrite);
    }

    public function test_incomplete_supervisor_profile_redirects_to_bank_setup_page(): void
    {
        $supervisor = $this->supervisor('SUP-PORTAL-010');
        $supervisor->update(['metadata' => []]);

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->get(route('supervisor.dashboard'))
            ->assertRedirect(route('supervisor.profile.edit'));

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->get(route('supervisor.profile.edit'))
            ->assertOk()
            ->assertSee('Complete your supervisor bank details')
            ->assertSee('Bank Name');

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('supervisor.profile.update'), [
                'bank_name' => 'Access Bank',
                'account_number' => '0123456789',
                'account_name' => 'Supervisor Portal',
                'sort_code' => '044',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Supervisor bank details saved.')
            ->assertJsonPath('redirect', route('supervisor.dashboard', absolute: false));

        $this->assertSame('Access Bank', $supervisor->fresh()->metadata['bank_name']);
        $this->assertSame('Supervisor Portal', $supervisor->fresh()->metadata['account_name']);
    }

    public function test_portal_notifications_are_role_specific(): void
    {
        $student = $this->student('notify-student@example.test', '2026/PORTAL/005');
        $supervisor = $this->supervisor('SUP-PORTAL-003');

        DatabaseNotification::query()->create([
            'id' => (string) str()->uuid(),
            'type' => 'portal',
            'notifiable_type' => User::class,
            'notifiable_id' => $student->user->id,
            'data' => ['title' => 'Student activation', 'message' => 'Your payment was verified.'],
        ]);
        DatabaseNotification::query()->create([
            'id' => (string) str()->uuid(),
            'type' => 'portal',
            'notifiable_type' => User::class,
            'notifiable_id' => $supervisor->user->id,
            'data' => ['title' => 'Supervisor assignment', 'message' => 'New student assigned.'],
        ]);

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Student activation')
            ->assertDontSee('Supervisor assignment');

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->get(route('supervisor.dashboard'))
            ->assertOk()
            ->assertSee('Supervisor assignment')
            ->assertDontSee('Student activation');
    }

    public function test_role_routes_remain_isolated(): void
    {
        $student = $this->student('route-student@example.test', '2026/PORTAL/006');
        $supervisor = $this->supervisor('SUP-PORTAL-004');

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('supervisor.dashboard'))
            ->assertForbidden();

        $this->actingAs($supervisor->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.dashboard'))
            ->assertForbidden();
    }

    public function test_student_confirms_ticket_before_saving_placement_steps(): void
    {
        $student = $this->student('placement-student@example.test', '2026/PORTAL/010');
        $student->update(['activation_status' => Student::STATUS_INACTIVE]);
        $ticket = app(TicketService::class)->generate();

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.placements.create'))
            ->assertRedirect(route('student.placements.ticket'));

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('student.placements.ticket.confirm'), [
                'serial_number' => $ticket->serial_number,
                'pin' => $ticket->pin,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Ticket confirmed. Continue your placement setup.')
            ->assertSessionHas('placement.ticket_id', $ticket->id);

        $level = AcademicLevel::where('level', 400)->firstOrFail();
        $session = AcademicSession::where('name', '2026/2027')->firstOrFail();

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true, 'placement.ticket_id' => $ticket->id])
            ->postJson(route('student.placements.store-step'), [
                'step' => 'siwes',
                'academic_level_id' => $level->id,
                'siwes_year' => now()->year,
                'academic_session_id' => $session->id,
                'attachment_period' => 'April to October',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Placement step saved successfully.');

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true, 'placement.ticket_id' => $ticket->id])
            ->postJson(route('student.placements.store-step'), [
                'step' => 'company',
                'company_name' => 'Future Works Ltd',
                'company_address' => '12 Industry Avenue',
                'company_state' => 'Anambra',
                'company_lga' => 'Awka South',
                'company_supervisor_phone' => '08039990000',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Placement completed. Your SIWES details have been saved.')
            ->assertJsonPath('redirect', route('student.placements.complete', absolute: false));

        $this->assertDatabaseHas('student_placements', [
            'student_id' => $student->id,
            'ticket_id' => $ticket->id,
            'company_name' => 'Future Works Ltd',
        ]);
        $this->assertSame($level->id, $student->fresh()->academic_level_id);
        $ticket->refresh();
        $this->assertSame(\App\Models\Ticket::STATUS_USED, $ticket->status);
        $this->assertSame($student->id, $ticket->student_id);

        $otherStudent = $this->student('placement-reuse@example.test', '2026/PORTAL/011');
        $this->actingAs($otherStudent->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('student.placements.ticket.confirm'), [
                'serial_number' => $ticket->serial_number,
                'pin' => $ticket->pin,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This ticket has already been used for a placement.');
    }

    public function test_active_student_still_confirms_ticket_before_placement(): void
    {
        $student = $this->student('manual-cash-placement@example.test', '2026/PORTAL/013');
        $student->update(['activation_status' => Student::STATUS_ACTIVE]);

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.placements.create'))
            ->assertRedirect(route('student.placements.ticket'));

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('student.placements.store-step'), [
                'step' => 'siwes',
                'academic_level_id' => AcademicLevel::where('level', 400)->firstOrFail()->id,
                'siwes_year' => now()->year,
                'academic_session_id' => AcademicSession::where('name', '2026/2027')->firstOrFail()->id,
                'attachment_period' => 'April to October',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Confirm your ticket before adding placement details.');
    }

    public function test_student_can_reuse_used_ticket_when_no_placement_is_linked_to_it(): void
    {
        $student = $this->student('reuse-ticket-owner@example.test', '2026/PORTAL/015');
        $ticket = app(TicketService::class)->generateFor($student);

        $ticket->update([
            'status' => Ticket::STATUS_USED,
            'used_at' => now(),
        ]);

        $this->assertFalse($ticket->placement()->exists());

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('student.placements.ticket.confirm'), [
                'serial_number' => $ticket->serial_number,
                'pin' => $ticket->pin,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Ticket confirmed. Continue your placement setup.')
            ->assertSessionHas('placement.ticket_id', $ticket->id);
    }

    public function test_student_can_view_assigned_tickets_on_my_ticket_page(): void
    {
        $student = $this->student('my-ticket@example.test', '2026/PORTAL/014');
        $ticket = app(TicketService::class)->generateFor($student);

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->get(route('student.tickets.index'))
            ->assertOk()
            ->assertSee('My Ticket')
            ->assertSee($ticket->serial_number)
            ->assertSee($ticket->pin)
            ->assertSee('Copy serial number', false)
            ->assertSee('Copy PIN', false);
    }

    public function test_student_can_confirm_ticket_with_displayed_pin_when_hash_is_stale(): void
    {
        $student = $this->student('legacy-ticket@example.test', '2026/PORTAL/012');
        $ticket = app(TicketService::class)->generate();
        $ticket->forceFill(['code_hash' => \Illuminate\Support\Facades\Hash::make('000000')])->save();

        $this->actingAs($student->user)
            ->withSession(['otp.verified' => true])
            ->postJson(route('student.placements.ticket.confirm'), [
                'serial_number' => strtolower($ticket->serial_number),
                'pin' => $ticket->pin,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Ticket confirmed. Continue your placement setup.');
    }

    private function student(string $email, string $matricNo, bool $completeProfile = true): Student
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

        if ($completeProfile) {
            $student->user->forceFill([
                'metadata' => [
                    'profile_photo_path' => 'profile-photos/test-profile.png',
                ],
            ])->save();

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
                    'account_name' => "Student {$matricNo}",
                    'sort_code' => '044',
                ],
            ]);
        }

        return $student;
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
}
