<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DoctorScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $startAt = $this->schedule_date?->copy()->setTimeFromTimeString($this->start_time);

        return [
            'id' => $this->id,
            'doctor_id' => $this->doctor_id,
            'doctor' => $this->whenLoaded('doctor', fn () => new DoctorResource($this->doctor)),
            'schedule_date' => $this->schedule_date?->format('Y-m-d'),
            'start_time' => substr((string) $this->start_time, 0, 5),
            'end_time' => substr((string) $this->end_time, 0, 5),
            'status' => $this->status,
            'queue_prefix' => $this->queue_prefix,
            'max_quota' => (int) $this->max_quota,
            'booked_count' => $this->whenCounted('activeAppointments'),
            'remaining_quota' => $this->whenCounted(
                'activeAppointments',
                fn (): int => $this->remainingQuota()
            ),
            'is_full' => $this->whenCounted(
                'activeAppointments',
                fn (): bool => $this->isFull()
            ),
            'is_past' => $startAt?->isPast() ?? false,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
