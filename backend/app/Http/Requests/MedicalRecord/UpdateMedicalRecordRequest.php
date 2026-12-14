<?php

namespace App\Http\Requests\MedicalRecord;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMedicalRecordRequest extends FormRequest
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
            'appointment_id' => ['prohibited'],
            'symptoms' => ['sometimes', 'required', 'string', 'max:5000'],
            'vital_signs' => ['nullable', 'string', 'max:255'],
            'diagnosis' => ['nullable', 'string', 'max:5000'],
            'prescription' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
