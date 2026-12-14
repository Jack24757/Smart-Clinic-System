<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Daftar antrean pasien untuk dokter yang sedang login.
 */
class DoctorQueueService
{
    /**
     * Ambil antrean pada seluruh slot jadwal milik dokter, diurutkan dari
     * nomor terkecil (A-01) ke terbesar (A-15).
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Appointment>
     */
    public function list(User $user, array $filters): Collection
    {
        $doctor = $user->doctor;

        if ($doctor === null) {
            throw new AccessDeniedHttpException(
                'Profil dokter tidak ditemukan untuk akun ini.'
            );
        }

        $date = $filters['date'] ?? today()->toDateString();

        return Appointment::query()
            ->with(['patient.user', 'schedule', 'medicalRecord'])
            ->whereDate('appointment_date', $date)
            ->where('status', '!=', Appointment::STATUS_CANCELLED)
            ->whereHas('schedule', function (Builder $query) use ($doctor, $filters): void {
                $query->where('doctor_id', $doctor->id);

                if (! empty($filters['schedule_id'])) {
                    $query->whereKey($filters['schedule_id']);
                }
            })
            ->orderBy('queue_sequence')
            ->orderBy('id')
            ->get();
    }
}
