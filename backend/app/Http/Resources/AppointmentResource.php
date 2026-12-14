<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_code' => $this->booking_code,
            'patient_id' => $this->patient_id,
            'schedule_id' => $this->schedule_id,
            'appointment_date' => $this->appointment_date?->format('Y-m-d'),
            'queue_sequence' => $this->queue_sequence,
            'queue_number' => $this->queue_number,
            'status' => $this->status,
            'notes' => $this->notes,
            'patient' => $this->whenLoaded('patient', fn () => new PatientResource($this->patient)),
            'schedule' => $this->whenLoaded('schedule', fn () => new DoctorScheduleResource($this->schedule)),
            'medical_record' => $this->whenLoaded(
                'medicalRecord',
                fn () => $this->medicalRecord !== null
                    ? new MedicalRecordResource($this->medicalRecord)
                    : null
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
