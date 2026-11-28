<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ReturnsAjaxValidationErrors;
use App\Models\Supervisor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupervisorRequest extends FormRequest
{
    use ReturnsAjaxValidationErrors;

    public function authorize(): bool
    {
        return $this->user()?->can('supervisors.update') === true;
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

        // Maintain consistent email formatting
        // across supervisor and coordinator accounts.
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
        /** @var Supervisor $supervisor */
        $supervisor = $this->route('supervisor');

        return [
            'name' => [
                'required',
                'string',
                'max:160',
            ],

            // Allow the supervisor to retain their existing
            // email address, including shared coordinator accounts.
            // Prevent the use of another person's email address.
            'email' => [
                'bail',
                'required',
                'string',
                'email',
                'max:160',

                Rule::unique('users', 'email')
                    ->ignore($supervisor->user_id),

                function (
                    string $attribute,
                    mixed $value,
                    \Closure $fail
                ) use ($supervisor): void {

                    $emailExists = \App\Models\User::query()
                        ->whereRaw('LOWER(email) = ?', [
                            mb_strtolower(trim((string) $value)),
                        ])
                        ->where('id', '!=', $supervisor->user_id)
                        ->exists();

                    if ($emailExists) {
                        $fail(
                            'This email address is already associated with another user account.'
                        );
                    }
                },
            ],

            'phone' => [
                'nullable',
                'string',
                'max:40',
            ],

            // Allow the current staff number but prevent
            // duplication with another supervisor.
            'staff_no' => [
                'required',
                'string',
                'max:40',

                Rule::unique('supervisors', 'staff_no')
                    ->ignore($supervisor->id),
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

    /**
     * Custom validation error messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' =>
                'The supervisor name is required.',

            'email.required' =>
                'The email address is required.',

            'email.email' =>
                'Please enter a valid email address.',

            'email.unique' =>
                'This email address is already associated with another user account.',

            'staff_no.required' =>
                'The supervisor staff number is required.',

            'staff_no.unique' =>
                'This staff number is already assigned to another supervisor.',

            'faculty_id.exists' =>
                'The selected faculty is invalid or inactive.',

            'department_id.required' =>
                'Please select a department.',

            'department_id.exists' =>
                'The selected department is invalid or inactive.',

            'rank.required' =>
                'Please select an academic rank.',

            'rank.in' =>
                'The selected academic rank is invalid.',
        ];
    }
}
