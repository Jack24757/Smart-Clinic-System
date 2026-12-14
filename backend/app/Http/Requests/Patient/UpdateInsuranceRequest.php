<?php

namespace App\Http\Requests\Patient;

use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInsuranceRequest extends FormRequest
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
            'insurance_status' => [
                'required',
                Rule::in([
                    Patient::INSURANCE_STATUS_PENDING,
                    Patient::INSURANCE_STATUS_VERIFIED,
                    Patient::INSURANCE_STATUS_REJECTED,
                ]),
            ],
            'insurance_type' => [
                'sometimes',
                'required',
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
