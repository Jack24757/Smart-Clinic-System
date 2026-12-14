<?php

namespace App\Http\Requests\Schedule;

use App\Models\DoctorSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateScheduleRequest extends FormRequest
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
            'doctor_id' => ['sometimes', 'required', 'integer', 'exists:doctors,id'],
            'schedule_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['sometimes', 'required', 'date_format:H:i'],
            'end_time' => ['sometimes', 'required', 'date_format:H:i'],
            'max_quota' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
                'max:'.DoctorSchedule::MAX_QUOTA_LIMIT,
            ],
            'queue_prefix' => [
                'sometimes',
                'required',
                'string',
                'max:5',
                'regex:/^[A-Za-z0-9]+$/',
            ],
            'status' => [
                'sometimes',
                'required',
                Rule::in([
                    DoctorSchedule::STATUS_AVAILABLE,
                    DoctorSchedule::STATUS_CLOSED,
                ]),
            ],
        ];
    }
}
