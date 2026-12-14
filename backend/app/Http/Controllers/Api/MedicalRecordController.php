<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MedicalRecord\StoreMedicalRecordRequest;
use App\Http\Requests\MedicalRecord\UpdateMedicalRecordRequest;
use App\Http\Resources\MedicalRecordResource;
use App\Http\Responses\ApiResponse;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Services\MedicalRecordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MedicalRecordController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly MedicalRecordService $medicalRecordService)
    {
    }

    /**
     * Tambah rekam medis (khusus dokter).
     */
    public function store(StoreMedicalRecordRequest $request): JsonResponse
    {
        $record = $this->medicalRecordService->create(
            $request->user(),
            $request->validated()
        );

        return $this->success(
            new MedicalRecordResource($record),
            'Rekam medis berhasil dibuat.',
            201
        );
    }

    /**
     * Perbarui rekam medis (khusus dokter pemilik jadwal).
     */
    public function update(UpdateMedicalRecordRequest $request, MedicalRecord $medicalRecord): JsonResponse
    {
        $record = $this->medicalRecordService->update(
            $request->user(),
            $medicalRecord,
            $request->validated()
        );

        return $this->success(
            new MedicalRecordResource($record),
            'Rekam medis berhasil diperbarui.'
        );
    }

    /**
     * Lihat rekam medis berdasarkan ID reservasi (pasien pemilik/dokter terkait).
     */
    public function show(Request $request, Appointment $appointment): JsonResponse
    {
        $record = $this->medicalRecordService->getByAppointment(
            $request->user(),
            $appointment
        );

        return $this->success(
            new MedicalRecordResource($record),
            'Detail rekam medis berhasil diambil.'
        );
    }
}
