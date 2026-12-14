<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DoctorQueueResource extends JsonResource
{
    /**
     * Satu baris antrean pasien pada jadwal dokter yang sedang login.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $patient = $this->patient;
        $schedule = $this->schedule;

        return [
            'id' => $this->id,
            'booking_code' => $this->booking_code,
            'queue_number' => $this->queue_number,
            'queue_sequence' => $this->queue_sequence,
            'appointment_date' => $this->appointment_date?->format('Y-m-d'),
            'status' => $this->status,
            'notes' => $this->notes,
            'patient' => [
                'id' => $this->patient_id,
                'name' => $patient?->user?->name,
                'nik' => $patient?->nik,
                'phone' => $patient?->phone,
            ],
            'schedule' => $schedule === null ? null : [
                'id' => $schedule->id,
                'schedule_date' => $schedule->schedule_date?->format('Y-m-d'),
                'start_time' => substr((string) $schedule->start_time, 0, 5),
                'end_time' => substr((string) $schedule->end_time, 0, 5),
                'queue_prefix' => $schedule->queue_prefix,
                'max_quota' => (int) $schedule->max_quota,
            ],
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
