<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'patient' => $this->whenLoaded(
                'patient',
                fn () => $this->patient !== null ? new PatientResource($this->patient) : null
            ),
            'doctor' => $this->whenLoaded(
                'doctor',
                fn () => $this->doctor !== null ? new DoctorResource($this->doctor) : null
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
