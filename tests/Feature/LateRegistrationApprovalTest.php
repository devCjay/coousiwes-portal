<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AppSetting;
use App\Models\LateRegistration;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LateRegistrationApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        AppSetting::query()->create([
            'group' => 'late_registration',
            'key' => 'late_registration.enabled',
            'value' => true,
            'type' => 'boolean',
            'is_public' => false,
        ]);
    }

    public function test_admin_gets_a_readable_error_when_approving_registration_with_existing_email(): void
    {
        $admin = Admin::query()->where('email', 'admin@coousiwes.test')->firstOrFail();
        $admin->givePermissionTo('late-registrations.approve');
        User::factory()->create(['email' => 'chijiokedgeek@gmail.com']);
        $registration = LateRegistration::query()->create([
            'surname' => 'Edeh',
            'first_name' => 'Chijioke',
            'last_name' => 'Test',
            'reg_no' => '2026/LATE/001',
            'email' => 'chijiokedgeek@gmail.com',
            'payment_receipt_path' => 'late-registration/receipt.jpg',
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['otp.verified' => true])
            ->postJson(route('admin.late-registrations.approve', $registration))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Email already exists. Use a different email address.')
            ->assertJsonMissing(['SQLSTATE']);

        $this->assertSame(LateRegistration::STATUS_PENDING, $registration->fresh()->status);
        $this->assertDatabaseMissing('students', ['matric_no' => '2026/LATE/001']);
    }
}
