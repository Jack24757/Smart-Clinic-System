<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DoctorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->whenLoaded('user', fn () => $this->user->name),
            'email' => $this->whenLoaded('user', fn () => $this->user->email),
            'specialization' => $this->specialization,
            'license_number' => $this->license_number,
            'schedules' => $this->whenLoaded(
                'schedules',
                fn () => DoctorScheduleResource::collection($this->schedules)
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
