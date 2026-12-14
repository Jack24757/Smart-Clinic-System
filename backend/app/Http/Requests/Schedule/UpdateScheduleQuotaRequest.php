<?php

namespace App\Http\Requests\Schedule;

use App\Models\DoctorSchedule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateScheduleQuotaRequest extends FormRequest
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
            'max_quota' => [
                'required',
                'integer',
                'min:1',
                'max:'.DoctorSchedule::MAX_QUOTA_LIMIT,
            ],
            'queue_prefix' => [
                'required',
                'string',
                'max:5',
                'regex:/^[A-Za-z0-9]+$/',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'max_quota.required' => 'Batas kuota antrean wajib diisi.',
            'max_quota.integer' => 'Batas kuota antrean harus berupa bilangan bulat.',
            'max_quota.min' => 'Batas kuota antrean minimal 1 pasien.',
            'max_quota.max' => 'Batas kuota antrean maksimal 15 pasien.',
            'queue_prefix.required' => 'Prefix nomor antrean wajib diisi.',
            'queue_prefix.max' => 'Prefix nomor antrean maksimal 5 karakter.',
            'queue_prefix.regex' => 'Prefix nomor antrean hanya boleh berisi huruf atau angka.',
        ];
    }
}
