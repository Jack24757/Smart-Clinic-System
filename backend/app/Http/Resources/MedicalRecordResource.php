<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MedicalRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'appointment_id' => $this->appointment_id,
            'symptoms' => $this->symptoms,
            'vital_signs' => $this->vital_signs,
            'diagnosis' => $this->diagnosis,
            'prescription' => $this->prescription,
            'appointment' => $this->whenLoaded(
                'appointment',
                fn () => new AppointmentResource($this->appointment)
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
