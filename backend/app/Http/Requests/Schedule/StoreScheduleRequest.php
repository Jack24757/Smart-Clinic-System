<?php

namespace App\Http\Requests\Schedule;

use App\Models\DoctorSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreScheduleRequest extends FormRequest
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
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'schedule_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'max_quota' => [
                'nullable',
                'integer',
                'min:1',
                'max:'.DoctorSchedule::MAX_QUOTA_LIMIT,
            ],
            'queue_prefix' => [
                'nullable',
                'string',
                'max:5',
                'regex:/^[A-Za-z0-9]+$/',
            ],
            'status' => [
                'nullable',
                Rule::in([
                    DoctorSchedule::STATUS_AVAILABLE,
                    DoctorSchedule::STATUS_CLOSED,
                ]),
            ],
        ];
    }
}
