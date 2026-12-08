<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLateRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'surname' => ['required', 'string', 'max:80'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'reg_no' => ['required', 'string', 'max:80', Rule::unique('students', 'matric_no'), Rule::unique('late_registrations', 'reg_no')],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email'), Rule::unique('late_registrations', 'email')],
            'payment_receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reg_no.unique' => 'This Reg No / Matric No is already registered.',
            'email.unique' => 'This email address is already registered.',
        ];
    }
}
