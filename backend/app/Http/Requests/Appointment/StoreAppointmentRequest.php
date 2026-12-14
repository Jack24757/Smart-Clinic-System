<?php

namespace App\Http\Requests\Appointment;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAppointmentRequest extends FormRequest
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
        $isReceptionist = $this->user()?->role === User::ROLE_RECEPTIONIST;

        return [
            'schedule_id' => ['required', 'integer', 'exists:doctor_schedules,id'],
            // Pasien selalu memakai profil miliknya sendiri; resepsionis wajib
            // memilih pasien yang didaftarkan.
            'patient_id' => [
                Rule::requiredIf($isReceptionist),
                'nullable',
                'integer',
                'exists:patients,id',
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'schedule_id.required' => 'Slot jadwal wajib dipilih.',
            'schedule_id.exists' => 'Slot jadwal yang dipilih tidak ditemukan.',
            'patient_id.required' => 'Resepsionis wajib memilih pasien untuk reservasi ini.',
            'patient_id.exists' => 'Pasien yang dipilih tidak ditemukan.',
        ];
    }
}
