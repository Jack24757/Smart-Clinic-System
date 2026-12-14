<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\DoctorQueueIndexRequest;
use App\Http\Resources\DoctorQueueResource;
use App\Http\Responses\ApiResponse;
use App\Services\DoctorQueueService;
use Illuminate\Http\JsonResponse;

class DoctorQueueController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly DoctorQueueService $doctorQueueService) {}

    /**
     * Daftar antrean pasien pada jadwal dokter yang sedang login.
     */
    public function index(DoctorQueueIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $queues = $this->doctorQueueService->list($request->user(), $filters);

        return $this->success([
            'date' => $filters['date'] ?? today()->toDateString(),
            'total' => $queues->count(),
            'items' => DoctorQueueResource::collection($queues),
        ], 'Daftar antrean pasien berhasil diambil.');
    }
}
