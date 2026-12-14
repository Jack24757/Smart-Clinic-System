<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Support\DuplicateEntry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleService
{
    /**
     * Buat slot jadwal baru. Row dokter dikunci agar dua request yang membuat
     * jadwal bersamaan tidak menghasilkan slot yang tumpang tindih.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): DoctorSchedule
    {
        try {
            return DB::transaction(function () use ($data): DoctorSchedule {
                $doctor = Doctor::whereKey($data['doctor_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $startTime = $this->normalizeTime($data['start_time']);
                $endTime = $this->normalizeTime($data['end_time']);

                $this->assertValidTimeRange($startTime, $endTime);
                $this->assertNoOverlap(
                    $doctor->id,
                    $data['schedule_date'],
                    $startTime,
                    $endTime
                );

                return DoctorSchedule::create([
                    'doctor_id' => $doctor->id,
                    'schedule_date' => $data['schedule_date'],
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'status' => $data['status'] ?? DoctorSchedule::STATUS_AVAILABLE,
                    'max_quota' => (int) ($data['max_quota'] ?? DoctorSchedule::DEFAULT_MAX_QUOTA),
                    'queue_prefix' => $this->normalizeQueuePrefix(
                        $data['queue_prefix'] ?? DoctorSchedule::DEFAULT_QUEUE_PREFIX
                    ),
                ]);
            });
        } catch (QueryException $exception) {
            if (DuplicateEntry::isDuplicate($exception)) {
                throw new ConflictException(
                    'Slot jadwal pada tanggal dan jam tersebut sudah ada.',
                    'SCHEDULE_ALREADY_EXISTS',
                    $exception
                );
            }

            throw $exception;
        }
    }

    /**
     * Perbarui data slot jadwal. Slot yang sudah dipesan tidak boleh diubah.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(DoctorSchedule $schedule, array $data): DoctorSchedule
    {
        try {
            return DB::transaction(function () use ($schedule, $data): DoctorSchedule {
                $lockedSchedule = DoctorSchedule::whereKey($schedule->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertNotReserved($lockedSchedule);

                $doctorId = (int) ($data['doctor_id'] ?? $lockedSchedule->doctor_id);

                Doctor::whereKey($doctorId)->lockForUpdate()->firstOrFail();

                $scheduleDate = $data['schedule_date']
                    ?? $lockedSchedule->schedule_date->toDateString();
                $startTime = $this->normalizeTime(
                    $data['start_time'] ?? $lockedSchedule->start_time
                );
                $endTime = $this->normalizeTime(
                    $data['end_time'] ?? $lockedSchedule->end_time
                );

                $this->assertValidTimeRange($startTime, $endTime);
                $this->assertNoOverlap(
                    $doctorId,
                    $scheduleDate,
                    $startTime,
                    $endTime,
                    $lockedSchedule->id
                );

                $lockedSchedule->update([
                    'doctor_id' => $doctorId,
                    'schedule_date' => $scheduleDate,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'status' => $data['status'] ?? $lockedSchedule->status,
                    'max_quota' => (int) ($data['max_quota'] ?? $lockedSchedule->max_quota),
                    'queue_prefix' => $this->normalizeQueuePrefix(
                        $data['queue_prefix'] ?? $lockedSchedule->queue_prefix
                    ),
                ]);

                return $lockedSchedule->refresh();
            });
        } catch (QueryException $exception) {
            if (DuplicateEntry::isDuplicate($exception)) {
                throw new ConflictException(
                    'Slot jadwal pada tanggal dan jam tersebut sudah ada.',
                    'SCHEDULE_ALREADY_EXISTS',
                    $exception
                );
            }

            throw $exception;
        }
    }

    /**
     * Hapus slot jadwal yang belum memiliki riwayat reservasi.
     */
    public function delete(DoctorSchedule $schedule): void
    {
        try {
            DB::transaction(function () use ($schedule): void {
                $lockedSchedule = DoctorSchedule::whereKey($schedule->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedSchedule->appointments()->exists()) {
                    throw ValidationException::withMessages([
                        'schedule' => 'Jadwal yang sudah memiliki riwayat reservasi tidak dapat dihapus.',
                    ]);
                }

                $lockedSchedule->delete();
            });
        } catch (QueryException $exception) {
            if ((string) ($exception->errorInfo[0] ?? '') === '23000') {
                throw new ConflictException(
                    'Jadwal tidak dapat dihapus karena masih terhubung dengan data reservasi.',
                    'SCHEDULE_IN_USE',
                    $exception
                );
            }

            throw $exception;
        }
    }

    private function normalizeTime(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }

    private function normalizeQueuePrefix(string $prefix): string
    {
        return strtoupper(trim($prefix));
    }

    /**
     * Atur batas kuota & prefix antrean pada satu slot jadwal.
     *
     * Row jadwal dikunci lebih dulu agar penghitungan antrean dan
     * pembaruan kuota terjadi secara atomik terhadap proses booking.
     * Kuota tidak boleh diturunkan di bawah jumlah pasien yang sudah
     * terdaftar pada slot tersebut.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateQuota(DoctorSchedule $schedule, array $data): DoctorSchedule
    {
        return DB::transaction(function () use ($schedule, $data): DoctorSchedule {
            $lockedSchedule = DoctorSchedule::whereKey($schedule->id)
                ->lockForUpdate()
                ->firstOrFail();

            $bookedCount = $lockedSchedule->activeAppointments()
                ->whereDate('appointment_date', $lockedSchedule->schedule_date->toDateString())
                ->count();
            $maxQuota = (int) $data['max_quota'];

            if ($maxQuota < $bookedCount) {
                throw ValidationException::withMessages([
                    'max_quota' => sprintf(
                        'Kuota antrean tidak boleh lebih kecil dari jumlah pasien yang sudah mendaftar pada jadwal ini (%d pasien).',
                        $bookedCount
                    ),
                ]);
            }

            $queuePrefix = $this->normalizeQueuePrefix($data['queue_prefix']);

            $lockedSchedule->update([
                'max_quota' => $maxQuota,
                'queue_prefix' => $queuePrefix,
                'status' => $lockedSchedule->status === DoctorSchedule::STATUS_CLOSED
                    ? DoctorSchedule::STATUS_CLOSED
                    : ($bookedCount >= $maxQuota
                        ? DoctorSchedule::STATUS_BOOKED
                        : DoctorSchedule::STATUS_AVAILABLE),
            ]);

            $this->syncQueueNumbers($lockedSchedule, $queuePrefix);

            return $lockedSchedule->refresh();
        });
    }

    /**
     * Samakan prefix pada nomor antrean reservasi yang sudah ada agar tetap
     * konsisten ketika resepsionis mengganti queue_prefix.
     */
    private function syncQueueNumbers(DoctorSchedule $schedule, string $queuePrefix): void
    {
        Appointment::query()
            ->where('schedule_id', $schedule->id)
            ->whereNotNull('queue_sequence')
            ->orderBy('queue_sequence')
            ->get()
            ->each(function (Appointment $appointment) use ($queuePrefix): void {
                $queueNumber = sprintf('%s-%02d', $queuePrefix, $appointment->queue_sequence);

                if ($appointment->queue_number !== $queueNumber) {
                    $appointment->update(['queue_number' => $queueNumber]);
                }
            });
    }

    private function assertValidTimeRange(string $startTime, string $endTime): void
    {
        if (strtotime($endTime) <= strtotime($startTime)) {
            throw ValidationException::withMessages([
                'end_time' => 'Jam selesai harus lebih besar dari jam mulai.',
            ]);
        }
    }

    private function assertNotReserved(DoctorSchedule $schedule): void
    {
        if (
            $schedule->status === DoctorSchedule::STATUS_BOOKED
            || $schedule->activeAppointments()->exists()
        ) {
            throw ValidationException::withMessages([
                'schedule' => 'Slot jadwal yang sudah dipesan tidak dapat diubah.',
            ]);
        }
    }

    private function assertNoOverlap(
        int $doctorId,
        string $scheduleDate,
        string $startTime,
        string $endTime,
        ?int $ignoreScheduleId = null,
    ): void {
        $overlaps = DoctorSchedule::query()
            ->where('doctor_id', $doctorId)
            ->whereDate('schedule_date', $scheduleDate)
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->when(
                $ignoreScheduleId !== null,
                fn ($query) => $query->whereKeyNot($ignoreScheduleId)
            )
            ->exists();

        if ($overlaps) {
            throw new ConflictException(
                'Jadwal bertabrakan dengan slot praktik dokter lain pada waktu yang sama.',
                'SCHEDULE_OVERLAP'
            );
        }
    }
}
