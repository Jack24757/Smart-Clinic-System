<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\DoctorIndexRequest;
use App\Http\Resources\DoctorResource;
use App\Http\Responses\ApiResponse;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use Illuminate\Http\JsonResponse;

class DoctorController extends Controller
{
    use ApiResponse;

    /**
     * Daftar dokter beserta slot jadwal yang masih tersedia.
     */
    public function index(DoctorIndexRequest $request): JsonResponse
    {
        $date = $request->validated()['date'] ?? today()->toDateString();

        $doctors = Doctor::query()
            ->with(['user', 'schedules' => $this->availableSchedules($date)])
            ->orderBy('id')
            ->get();

        return $this->success(
            DoctorResource::collection($doctors),
            'Daftar dokter beserta slot tersedia berhasil diambil.'
        );
    }

    /**
     * Detail dokter beserta slot jadwal yang masih tersedia.
     */
    public function show(DoctorIndexRequest $request, Doctor $doctor): JsonResponse
    {
        $date = $request->validated()['date'] ?? today()->toDateString();

        $doctor->load(['user', 'schedules' => $this->availableSchedules($date)]);

        return $this->success(
            new DoctorResource($doctor),
            'Detail dokter berhasil diambil.'
        );
    }

    private function availableSchedules(string $date): \Closure
    {
        return function ($query) use ($date): void {
            $query->whereDate('schedule_date', $date)
                ->whereIn('status', [
                    DoctorSchedule::STATUS_AVAILABLE,
                    DoctorSchedule::STATUS_BOOKED,
                ])
                ->withCount('activeAppointments')
                ->upcoming()
                ->orderBy('start_time');
        };
    }
}
