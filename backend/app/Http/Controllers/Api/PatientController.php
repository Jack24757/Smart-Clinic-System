<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\UpdateInsuranceRequest;
use App\Http\Resources\PatientResource;
use App\Http\Responses\ApiResponse;
use App\Models\Patient;
use App\Services\PatientService;
use Illuminate\Http\JsonResponse;

class PatientController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly PatientService $patientService)
    {
    }

    /**
     * Verifikasi/perbarui status asuransi pasien (khusus resepsionis).
     */
    public function updateInsurance(UpdateInsuranceRequest $request, Patient $patient): JsonResponse
    {
        $patient = $this->patientService->updateInsurance($patient, $request->validated());

        return $this->success(
            new PatientResource($patient),
            'Data asuransi pasien berhasil diperbarui.'
        );
    }
}
