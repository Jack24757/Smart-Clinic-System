<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PatientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'nik' => $this->nik,
            'date_of_birth' => $this->date_of_birth?->format('Y-m-d'),
            'phone' => $this->phone,
            'insurance_type' => $this->insurance_type,
            'insurance_number' => $this->insurance_number,
            'insurance_status' => $this->insurance_status,
            'user' => $this->whenLoaded(
                'user',
                fn () => $this->user !== null ? new UserResource($this->user) : null
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
