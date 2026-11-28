<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ReturnsAjaxValidationErrors;
use App\Models\SiwesCoordinator;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCoordinatorRequest extends FormRequest
{
    use ReturnsAjaxValidationErrors;

    public function authorize(): bool
    {
        return $this->user()?->can('coordinators.create') === true;
    }

    /**
     * Normalize submitted data before validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge([
                'email' => mb_strtolower(trim((string) $this->input('email'))),
            ]);
        }

        if ($this->has('name')) {
            $this->merge([
                'name' => trim((string) $this->input('name')),
            ]);
        }

        if ($this->has('phone')) {
            $this->merge([
                'phone' => trim((string) $this->input('phone')),
            ]);
        }
    }

    /**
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
                'required',
                'email',
                'max:160',

                function (
                    string $attribute,
                    mixed $value,
                    \Closure $fail
                ): void {

                    // Find an existing account using
                    // case-insensitive email matching.
                    $user = User::query()
                        ->whereRaw('LOWER(email) = ?', [
                            mb_strtolower(trim((string) $value)),
                        ])
                        ->first();

                    if (! $user) {
                        // New user registration is permitted.
                        return;
                    }

                    // Existing accounts can only be reused
                    // when they belong to a supervisor.
                    if (! $user->supervisor()->exists()) {
                        $fail(
                            'This email is already in use by another portal account.'
                        );

                        return;
                    }

                    // Prevent duplicate coordinator registration.
                    if ($user->siwesCoordinator()->exists()) {
                        $fail(
                            'This user is already registered as a SIWES coordinator.'
                        );

                        return;
                    }

                    // Do not allow inactive supervisor accounts
                    // to receive additional portal roles.
                    if ($user->status !== 'active') {
                        $fail(
                            'This supervisor account is inactive. Reactivate the account before assigning the coordinator role.'
                        );
                    }
                },
            ],

            'phone' => [
                'required',
                'string',
                'max:40',
            ],

            'faculty_id' => [
                'required',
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
                Rule::in(SiwesCoordinator::RANKS),
            ],
        ];
    }
}
