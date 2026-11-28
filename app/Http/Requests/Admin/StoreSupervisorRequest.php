<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ReturnsAjaxValidationErrors;
use App\Models\Supervisor;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupervisorRequest extends FormRequest
{
    use ReturnsAjaxValidationErrors;

    public function authorize(): bool
    {
        return $this->user()?->can('supervisors.create') === true;
    }

    /**
     * Normalize submitted data before validation.
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach ([
            'name',
            'email',
            'phone',
            'staff_no',
            'organization',
        ] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $normalized[$field] = trim($value);
            }
        }

        if (isset($normalized['email'])) {
            $normalized['email'] = mb_strtolower(
                $normalized['email']
            );
        }

        $this->merge($normalized);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:160',
            ],

            'email' => [
                'bail',
                'required',
                'string',
                'email',
                'max:160',

                function (
                    string $attribute,
                    mixed $value,
                    \Closure $fail
                ): void {

                    // Find an existing user account.
                    $user = User::query()
                        ->whereRaw('LOWER(email) = ?', [
                            mb_strtolower(trim((string) $value)),
                        ])
                        ->first();

                    // Allow registration when the email
                    // does not belong to an existing user.
                    if (! $user) {
                        return;
                    }

                    // Prevent duplicate supervisor profiles.
                    if ($user->supervisor()->exists()) {
                        $fail(
                            'This user is already registered as a supervisor.'
                        );

                        return;
                    }

                    // Allow an existing coordinator account
                    // to receive an additional supervisor role.
                    if (! $user->siwesCoordinator()->exists()) {
                        $fail(
                            'This email address is already in use by another portal account.'
                        );

                        return;
                    }

                    // Prevent inactive accounts from receiving
                    // additional portal appointments.
                    if ($user->status !== 'active') {
                        $fail(
                            'This coordinator account is inactive. Reactivate the account before assigning the supervisor role.'
                        );
                    }
                },
            ],

            'phone' => [
                'nullable',
                'string',
                'max:40',
            ],

            'staff_no' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique('supervisors', 'staff_no'),
            ],

            'organization' => [
                'nullable',
                'string',
                'max:160',
            ],

            'faculty_id' => [
                'nullable',
                'integer',
                Rule::exists('faculties', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],

            'department_id' => [
                'required',
                'integer',
                Rule::exists('departments', 'id')
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],

            'rank' => [
                'required',
                'string',
                Rule::in(Supervisor::RANKS),
            ],
        ];
    }
}
