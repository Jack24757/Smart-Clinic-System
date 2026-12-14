<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\AppointmentIndexRequest;
use App\Http\Requests\Appointment\StoreAppointmentRequest;
use App\Http\Requests\Appointment\UpdateAppointmentStatusRequest;
use App\Http\Resources\AppointmentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Appointment;
use App\Services\AppointmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppointmentController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly AppointmentService $appointmentService) {}

    /**
     * Riwayat reservasi sesuai role pengguna.
     *
     * Pasien hanya menerima reservasi miliknya sendiri, resepsionis menerima
     * seluruh reservasi, dan dokter dibatasi pada jadwal miliknya.
     */
    public function index(AppointmentIndexRequest $request): JsonResponse
    {
        $appointments = $this->appointmentService->listAppointments(
            $request->user(),
            $request->validated()
        );

        return $this->success([
            'items' => AppointmentResource::collection($appointments->items()),
            'meta' => [
                'current_page' => $appointments->currentPage(),
                'last_page' => $appointments->lastPage(),
                'per_page' => $appointments->perPage(),
                'total' => $appointments->total(),
            ],
        ], 'Riwayat reservasi berhasil diambil.');
    }

    /**
     * Buat reservasi baru (Pasien atau Resepsionis).
     *
     * Konflik slot akan dilempar sebagai SlotConflictException dan dirender
     * menjadi HTTP 409 Conflict oleh exception handler global.
     */
    public function store(StoreAppointmentRequest $request): JsonResponse
    {
        $appointment = $this->appointmentService->createAppointment(
            $request->user(),
            $request->validated()
        );

        return $this->success(
            new AppointmentResource($appointment),
            'Reservasi jadwal berhasil dibuat.',
            201
        );
    }

    /**
     * Batalkan reservasi (Pasien pemilik atau Resepsionis).
     */
    public function cancel(Request $request, Appointment $appointment): JsonResponse
    {
        $appointment = $this->appointmentService->cancelAppointment(
            $request->user(),
            $appointment
        );

        return $this->success(
            new AppointmentResource($appointment),
            'Reservasi berhasil dibatalkan.'
        );
    }

    /**
     * Ubah status reservasi: CANCELLED, CHECKED_IN, atau COMPLETED.
     */
    public function updateStatus(
        UpdateAppointmentStatusRequest $request,
        Appointment $appointment,
    ): JsonResponse {
        $status = $request->validated()['status'];

        $appointment = $this->appointmentService->updateStatus(
            $request->user(),
            $appointment,
            $status
        );

        $message = $status === Appointment::STATUS_CANCELLED
            ? 'Reservasi berhasil dibatalkan.'
            : 'Status reservasi berhasil diperbarui.';

        return $this->success(
            new AppointmentResource($appointment),
            $message
        );
    }
}
