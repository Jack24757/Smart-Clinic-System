<?php

namespace App\Http\Requests\Doctor;

use Illuminate\Foundation\Http\FormRequest;

class DoctorQueueIndexRequest extends FormRequest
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
            'date' => ['nullable', 'date_format:Y-m-d'],
            'schedule_id' => ['nullable', 'integer', 'exists:doctor_schedules,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'schedule_id.exists' => 'Slot jadwal yang dipilih tidak ditemukan.',
        ];
    }
}
