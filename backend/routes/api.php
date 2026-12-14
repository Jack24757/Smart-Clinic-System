<?php

use App\Http\Controllers\Api\AppointmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DoctorController;
use App\Http\Controllers\Api\DoctorQueueController;
use App\Http\Controllers\Api\MedicalRecordController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\ScheduleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Autentikasi (Sanctum)
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
});

Route::middleware('auth:sanctum')->get('/me', [AuthController::class, 'me']);

/*
|--------------------------------------------------------------------------
| Data master publik (dokter & slot jadwal tersedia)
|--------------------------------------------------------------------------
*/
Route::get('/doctors', [DoctorController::class, 'index']);
Route::get('/doctors/{doctor}', [DoctorController::class, 'show']);
Route::get('/schedules', [ScheduleController::class, 'index']);

/*
|--------------------------------------------------------------------------
| Pengelolaan jadwal & verifikasi asuransi (khusus resepsionis)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'role:RECEPTIONIST'])->group(function (): void {
    Route::get('/schedules/manage', [ScheduleController::class, 'manage']);
    Route::post('/schedules', [ScheduleController::class, 'store']);
    Route::match(['put', 'patch'], '/schedules/{schedule}', [ScheduleController::class, 'update']);
    Route::patch('/schedules/{schedule}/quota', [ScheduleController::class, 'updateQuota']);
    Route::delete('/schedules/{schedule}', [ScheduleController::class, 'destroy']);

    Route::patch('/patients/{patient}/insurance', [PatientController::class, 'updateInsurance']);
});

Route::get('/schedules/{schedule}', [ScheduleController::class, 'show']);

/*
|--------------------------------------------------------------------------
| Reservasi — core booking engine (ACID & anti double-booking)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'role:PATIENT,RECEPTIONIST'])->group(function (): void {
    Route::post('/appointments', [AppointmentController::class, 'store']);
    Route::patch('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel']);
    Route::patch('/appointments/{appointment}/status', [AppointmentController::class, 'updateStatus']);
});

Route::middleware('auth:sanctum')
    ->get('/appointments', [AppointmentController::class, 'index']);

Route::middleware(['auth:sanctum', 'role:DOCTOR'])->group(function (): void {
    Route::get('/doctor/queues', [DoctorQueueController::class, 'index']);
});

/*
|--------------------------------------------------------------------------
| Rekam medis
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'role:DOCTOR,RECEPTIONIST'])->group(function (): void {
    Route::post('/medical-records', [MedicalRecordController::class, 'store']);
    Route::match(['put', 'patch'], '/medical-records/{medicalRecord}', [MedicalRecordController::class, 'update']);
});

Route::middleware(['auth:sanctum', 'role:PATIENT,DOCTOR,RECEPTIONIST'])
    ->get('/medical-records/{appointment}', [MedicalRecordController::class, 'show']);
