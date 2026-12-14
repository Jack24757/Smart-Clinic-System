<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Schedule\ScheduleIndexRequest;
use App\Http\Requests\Schedule\StoreScheduleRequest;
use App\Http\Requests\Schedule\UpdateScheduleQuotaRequest;
use App\Http\Requests\Schedule\UpdateScheduleRequest;
use App\Http\Resources\DoctorScheduleResource;
use App\Http\Responses\ApiResponse;
use App\Models\DoctorSchedule;
use App\Services\ScheduleService;
use Illuminate\Http\JsonResponse;

class ScheduleController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ScheduleService $scheduleService) {}

    /**
     * Daftar slot jadwal yang masih tersedia (publik/pasien).
     */
    public function index(ScheduleIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $date = $filters['date'] ?? today()->toDateString();

        $schedules = DoctorSchedule::query()
            ->with('doctor.user')
            ->withCount('activeAppointments')
            ->whereDate('schedule_date', $date)
            ->whereIn('status', [
                DoctorSchedule::STATUS_AVAILABLE,
                DoctorSchedule::STATUS_BOOKED,
            ])
            ->upcoming()
            ->when(
                isset($filters['doctor_id']),
                fn ($query) => $query->where('doctor_id', $filters['doctor_id'])
            )
            ->orderBy('doctor_id')
            ->orderBy('start_time')
            ->get();

        return $this->success(
            DoctorScheduleResource::collection($schedules),
            'Daftar slot jadwal tersedia berhasil diambil.'
        );
    }

    /**
     * Daftar seluruh slot untuk pengelolaan resepsionis (semua status).
     */
    public function manage(ScheduleIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $date = $filters['date'] ?? today()->toDateString();
        $status = $filters['status'] ?? 'ALL';

        $schedules = DoctorSchedule::query()
            ->with('doctor.user')
            ->withCount('activeAppointments')
            ->whereDate('schedule_date', $date)
            ->when(
                isset($filters['doctor_id']),
                fn ($query) => $query->where('doctor_id', $filters['doctor_id'])
            )
            ->when(
                $status !== 'ALL',
                fn ($query) => $query->where('status', $status)
            )
            ->orderBy('doctor_id')
            ->orderBy('start_time')
            ->get();

        return $this->success(
            DoctorScheduleResource::collection($schedules),
            'Daftar slot jadwal berhasil diambil.'
        );
    }

    /**
     * Detail slot jadwal.
     */
    public function show(DoctorSchedule $schedule): JsonResponse
    {
        $schedule->load('doctor.user')->loadCount('activeAppointments');

        return $this->success(
            new DoctorScheduleResource($schedule),
            'Detail slot jadwal berhasil diambil.'
        );
    }

    /**
     * Buat slot jadwal baru (khusus resepsionis).
     */
    public function store(StoreScheduleRequest $request): JsonResponse
    {
        $schedule = $this->scheduleService->create($request->validated());
        $schedule->load('doctor.user')->loadCount('activeAppointments');

        return $this->success(
            new DoctorScheduleResource($schedule),
            'Slot jadwal berhasil dibuat.',
            201
        );
    }

    /**
     * Ubah slot jadwal (khusus resepsionis).
     */
    public function update(UpdateScheduleRequest $request, DoctorSchedule $schedule): JsonResponse
    {
        $schedule = $this->scheduleService->update($schedule, $request->validated());
        $schedule->load('doctor.user')->loadCount('activeAppointments');

        return $this->success(
            new DoctorScheduleResource($schedule),
            'Slot jadwal berhasil diperbarui.'
        );
    }

    /**
     * Atur batas kuota & prefix antrean pada slot jadwal (khusus resepsionis).
     */
    public function updateQuota(
        UpdateScheduleQuotaRequest $request,
        DoctorSchedule $schedule,
    ): JsonResponse {
        $schedule = $this->scheduleService->updateQuota($schedule, $request->validated());
        $schedule->load('doctor.user')->loadCount('activeAppointments');

        return $this->success(
            new DoctorScheduleResource($schedule),
            'Pengaturan kuota antrean berhasil diperbarui.'
        );
    }

    /**
     * Hapus slot jadwal (khusus resepsionis).
     */
    public function destroy(DoctorSchedule $schedule): JsonResponse
    {
        $this->scheduleService->delete($schedule);

        return $this->success(null, 'Slot jadwal berhasil dihapus.');
    }
}
