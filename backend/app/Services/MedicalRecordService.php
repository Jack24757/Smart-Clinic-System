<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Support\DuplicateEntry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class MedicalRecordService
{
    /**
     * Dokter atau resepsionis mengisi rekam medis untuk reservasi yang sudah
     * check-in/selesai. Resepsionis dibatasi pada keluhan & tanda vital.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): MedicalRecord
    {
        return DB::transaction(function () use ($user, $data): MedicalRecord {
            $appointment = Appointment::query()
                ->with('schedule')
                ->lockForUpdate()
                ->findOrFail($data['appointment_id']);

            $this->assertCanManageMedicalRecord($user, $appointment);
            $this->assertAppointmentCanHaveMedicalRecord($appointment);

            if ($appointment->medicalRecord()->exists()) {
                throw ValidationException::withMessages([
                    'appointment_id' => 'Reservasi ini sudah memiliki rekam medis.',
                ]);
            }

            try {
                $record = MedicalRecord::create([
                    'appointment_id' => $appointment->id,
                    ...$this->payloadForRole($user, $data),
                ]);
            } catch (QueryException $exception) {
                if (DuplicateEntry::isDuplicate($exception)) {
                    throw ValidationException::withMessages([
                        'appointment_id' => 'Reservasi ini sudah memiliki rekam medis.',
                    ]);
                }

                throw $exception;
            }

            return $record->load([
                'appointment.patient.user',
                'appointment.schedule.doctor.user',
            ]);
        });
    }

    /**
     * Perbarui rekam medis yang sudah ada.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, MedicalRecord $medicalRecord, array $data): MedicalRecord
    {
        return DB::transaction(function () use ($user, $medicalRecord, $data): MedicalRecord {
            $lockedRecord = MedicalRecord::query()
                ->with('appointment.schedule')
                ->lockForUpdate()
                ->findOrFail($medicalRecord->id);

            $this->assertCanManageMedicalRecord($user, $lockedRecord->appointment);
            $this->assertAppointmentCanHaveMedicalRecord($lockedRecord->appointment);

            $payload = $this->payloadForRole($user, $data);

            $lockedRecord->update($payload);

            return $lockedRecord->refresh()->load([
                'appointment.patient.user',
                'appointment.schedule.doctor.user',
            ]);
        });
    }

    /**
     * Ambil rekam medis berdasarkan reservasi dengan otorisasi pemilik data.
     */
    public function getByAppointment(User $user, Appointment $appointment): MedicalRecord
    {
        $appointment->load(['patient', 'schedule']);

        $this->assertCanViewMedicalRecord($user, $appointment);

        $record = $appointment->medicalRecord;

        if ($record === null) {
            throw new ApiException(
                404,
                'MEDICAL_RECORD_NOT_FOUND',
                'Rekam medis untuk reservasi ini belum tersedia.'
            );
        }

        return $record->load([
            'appointment.patient.user',
            'appointment.schedule.doctor.user',
        ]);
    }

    private function assertCanManageMedicalRecord(User $user, Appointment $appointment): void
    {
        if ($user->role === User::ROLE_RECEPTIONIST) {
            return;
        }

        if ($user->role === User::ROLE_DOCTOR) {
            $doctor = $user->doctor;

            if ($doctor === null || $appointment->schedule->doctor_id !== $doctor->id) {
                throw new AccessDeniedHttpException(
                    'Anda hanya dapat mengelola rekam medis untuk pasien pada jadwal Anda sendiri.'
                );
            }

            return;
        }

        throw new AccessDeniedHttpException(
            'Role Anda tidak diizinkan mengelola rekam medis.'
        );
    }

    /**
     * Resepsionis hanya boleh mengisi keluhan dan tanda vital dasar.
     * Diagnosis, resep, dan tindakan tetap menjadi kewenangan dokter.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payloadForRole(User $user, array $data): array
    {
        $allowed = $user->role === User::ROLE_RECEPTIONIST
            ? ['symptoms', 'vital_signs']
            : ['symptoms', 'vital_signs', 'diagnosis', 'prescription'];

        return array_intersect_key($data, array_flip($allowed));
    }

    private function assertAppointmentCanHaveMedicalRecord(Appointment $appointment): void
    {
        if (! in_array($appointment->status, [
            Appointment::STATUS_CHECKED_IN,
            Appointment::STATUS_COMPLETED,
        ], true)) {
            throw ValidationException::withMessages([
                'appointment_id' => 'Rekam medis hanya dapat diisi saat reservasi berstatus CHECKED_IN atau COMPLETED.',
            ]);
        }
    }

    private function assertCanViewMedicalRecord(User $user, Appointment $appointment): void
    {
        if ($user->role === User::ROLE_RECEPTIONIST) {
            return;
        }

        if ($user->role === User::ROLE_PATIENT) {
            $patient = $user->patient;

            if ($patient === null || $appointment->patient_id !== $patient->id) {
                throw new AccessDeniedHttpException(
                    'Anda hanya dapat melihat rekam medis milik Anda sendiri.'
                );
            }

            return;
        }

        if ($user->role === User::ROLE_DOCTOR) {
            $doctor = $user->doctor;

            if ($doctor === null || $appointment->schedule->doctor_id !== $doctor->id) {
                throw new AccessDeniedHttpException(
                    'Anda hanya dapat melihat rekam medis pada jadwal Anda sendiri.'
                );
            }

            return;
        }

        throw new AccessDeniedHttpException('Role Anda tidak diizinkan mengakses rekam medis.');
    }
}
