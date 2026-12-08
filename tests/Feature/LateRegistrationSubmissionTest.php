<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\LateRegistration;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class LateRegistrationSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::query()->create([
            'group' => 'late_registration',
            'key' => 'late_registration.enabled',
            'value' => true,
            'type' => 'boolean',
            'is_public' => false,
        ]);
    }

    public function test_late_registration_rejects_an_email_already_used_by_an_account(): void
    {
        User::factory()->create(['email' => 'existing@example.test']);

        $this->from(route('late-registration.create'))
            ->post(route('late-registration.store'), $this->registrationData([
                'email' => 'existing@example.test',
            ]))
            ->assertRedirect(route('late-registration.create'))
            ->assertSessionHasErrors([
                'email' => 'This email address is already registered.',
            ]);

        $this->assertDatabaseMissing('late_registrations', ['reg_no' => '2026/TEST/001']);
    }

    public function test_late_registration_rejects_a_reg_no_already_used_as_a_matric_no(): void
    {
        $user = User::factory()->create(['email' => 'existing-student@example.test']);
        Student::query()->create([
            'user_id' => $user->id,
            'matric_no' => '2026/TEST/001',
            'activation_status' => Student::STATUS_INACTIVE,
        ]);

        $this->from(route('late-registration.create'))
            ->post(route('late-registration.store'), $this->registrationData())
            ->assertRedirect(route('late-registration.create'))
            ->assertSessionHasErrors([
                'reg_no' => 'This Reg No / Matric No is already registered.',
            ]);

        $this->assertSame(0, LateRegistration::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function registrationData(array $overrides = []): array
    {
        return array_merge([
            'surname' => 'Example',
            'first_name' => 'Student',
            'last_name' => 'Test',
            'reg_no' => '2026/TEST/001',
            'email' => 'new-student@example.test',
            'payment_receipt' => UploadedFile::fake()->create('receipt.jpg', 20, 'image/jpeg'),
        ], $overrides);
    }
}
