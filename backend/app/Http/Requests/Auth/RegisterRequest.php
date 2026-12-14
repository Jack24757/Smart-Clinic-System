<?php

namespace App\Http\Requests\Auth;

use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'nik' => ['required', 'string', 'digits:16'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'insurance_type' => [
                'nullable',
                Rule::in([
                    Patient::INSURANCE_UMUM,
                    Patient::INSURANCE_BPJS,
                    Patient::INSURANCE_SWASTA,
                ]),
            ],
            'insurance_number' => [
                'nullable',
                'string',
                'max:50',
                'required_if:insurance_type,'.Patient::INSURANCE_BPJS.','.Patient::INSURANCE_SWASTA,
            ],
        ];
    }
}
