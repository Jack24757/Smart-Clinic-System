<?php

namespace App\Http\Requests\Appointment;

use App\Models\Appointment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppointmentStatusRequest extends FormRequest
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
            'status' => [
                'required',
                Rule::in([
                    Appointment::STATUS_CANCELLED,
                    Appointment::STATUS_CHECKED_IN,
                    Appointment::STATUS_COMPLETED,
                ]),
            ],
        ];
    }
}
