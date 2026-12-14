<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\QueueFullException;
use App\Exceptions\SlotConflictException;
use App\Models\Appointment;
use App\Models\DoctorSchedule;
use App\Models\Patient;
use App\Models\User;
use App\Support\DuplicateEntry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Core booking engine.
 *
 * Semua perubahan status slot dan pembuatan reservasi dibungkus
 * DB::transaction() + lockForUpdate() agar operasi check-then-act tidak
 * menjadi race condition (The 30% Hard Problem).
 */
class AppointmentService
{
    /**
     * Batas percobaan ulang bila kode booking harian bertabrakan dengan
     * transaksi lain yang memesan slot berbeda pada tanggal yang sama.
     */
    private const BOOKING_CODE_ATTEMPTS = 3;

    /**
     * Buat reservasi baru secara atomik.
     *
     * Urutan operasi WAJIB:
     * 1. Mulai transaksi database.
     * 2. Kunci baris slot jadwal dengan SELECT ... FOR UPDATE.
     * 3. Baru setelah baris terkunci, validasi status ketersediaannya.
     * 4. Ubah status slot menjadi BOOKED dan simpan reservasi.
     *
     * @param  array<string, mixed>  $data
     */
    public function createAppointment(User $user, array $data): Appointment
    {
        $patient = $this->resolvePatient($user, $data);

        for ($attempt = 1; $attempt <= self::BOOKING_CODE_ATTEMPTS; $attempt++) {
            try {
                return $this->performCreateAppointment($patient, $data);
            } catch (QueryException $exception) {
                if (! $this->isDuplicateEntry($exception)) {
                    throw $exception;
                }

                // Tabrakan kode booking (slot berbeda, tanggal sama) bukan
                // konflik slot. Ulangi dengan urutan kode berikutnya.
                if ($this->isBookingCodeCollision($exception)) {
                    if ($attempt < self::BOOKING_CODE_ATTEMPTS) {
                        continue;
                    }

                    throw new ConflictException(
                        'Gagal membuat kode booking unik. Silakan coba lagi.',
                        'BOOKING_CODE_CONFLICT',
                        $exception
                    );
                }

                // Bila dua request tetap lolos pengecekan, composite unique
                // (schedule_id, appointment_date, queue_number) menjadi
                // benteng terakhir dan diterjemahkan menjadi 409 Conflict.
                if ($this->isQueueCollision($exception)) {
                    throw new QueueFullException(previous: $exception);
                }

                throw new SlotConflictException(
                    'Maaf, slot jadwal ini baru saja dipesan oleh pasien lain. Silakan pilih waktu lain.',
                    'SLOT_ALREADY_BOOKED',
                    $exception
                );
            }
        }

        throw new ConflictException(
            'Gagal membuat kode booking unik. Silakan coba lagi.',
            'BOOKING_CODE_CONFLICT'
        );
    }

    /**
     * Batalkan reservasi dan kembalikan slot menjadi AVAILABLE secara atomik.
     */
    public function cancelAppointment(User $user, Appointment $appointment): Appointment
    {
        return DB::transaction(function () use ($user, $appointment): Appointment {
            [$schedule, $locked] = $this->lockScheduleAndAppointment($appointment);

            $this->assertCanModifyAppointment($user, $locked);
            $this->assertAppointmentCanBeCancelled($locked);

            if ($user->role === User::ROLE_PATIENT) {
                $this->assertPatientCanCancel($locked);
            }

            $locked->update(['status' => Appointment::STATUS_CANCELLED]);

            if ($schedule !== null && $schedule->status !== DoctorSchedule::STATUS_CLOSED) {
                $remaining = $schedule->activeAppointments()
                    ->whereDate('appointment_date', $schedule->schedule_date->toDateString())
                    ->count();

                $schedule->update([
                    'status' => $remaining >= (int) $schedule->max_quota
                        ? DoctorSchedule::STATUS_BOOKED
                        : DoctorSchedule::STATUS_AVAILABLE,
                ]);
            }

            return $this->loadAppointment($locked);
        }, 3);
    }

    /**
     * Perbarui status reservasi sesuai state machine:
     * CONFIRMED -> CHECKED_IN -> COMPLETED, atau CONFIRMED -> CANCELLED.
     */
    public function updateStatus(User $user, Appointment $appointment, string $status): Appointment
    {
        return match ($status) {
            Appointment::STATUS_CANCELLED => $this->cancelAppointment($user, $appointment),
            Appointment::STATUS_CHECKED_IN => $this->checkInAppointment($user, $appointment),
            Appointment::STATUS_COMPLETED => $this->completeAppointment($user, $appointment),
            default => throw ValidationException::withMessages([
                'status' => 'Status reservasi yang diminta tidak dikenal.',
            ]),
        };
    }

    /**
     * Riwayat reservasi dengan pembatasan data sesuai role:
     * - PATIENT hanya melihat reservasinya sendiri.
     * - DOCTOR hanya melihat reservasi pada jadwalnya sendiri.
     * - RECEPTIONIST melihat seluruh reservasi.
     *
     * @param  array<string, mixed>  $filters
     */
    public function listAppointments(User $user, array $filters): LengthAwarePaginator
    {
        $relations = ['patient.user', 'schedule.doctor.user', 'medicalRecord'];

        $query = Appointment::query()->with($relations);

        if ($user->role === User::ROLE_PATIENT) {
            $patient = $user->patient;

            if ($patient === null) {
                throw new AccessDeniedHttpException(
                    'Profil pasien tidak ditemukan. Lengkapi profil Anda terlebih dahulu.'
                );
            }

            $query->where('patient_id', $patient->id);
        } elseif ($user->role === User::ROLE_DOCTOR) {
            $doctor = $user->doctor;

            if ($doctor === null) {
                throw new AccessDeniedHttpException(
                    'Profil dokter tidak ditemukan untuk akun ini.'
                );
            }

            $query->whereHas('schedule', fn ($scheduleQuery) => $scheduleQuery
                ->where('doctor_id', $doctor->id));
        } elseif ($user->role !== User::ROLE_RECEPTIONIST) {
            throw new AccessDeniedHttpException(
                'Role Anda tidak diizinkan melihat daftar reservasi.'
            );
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['date'])) {
            $query->whereHas('schedule', fn ($scheduleQuery) => $scheduleQuery
                ->whereDate('schedule_date', $filters['date']));
        }

        if (! empty($filters['doctor_id'])) {
            $query->whereHas('schedule', fn ($scheduleQuery) => $scheduleQuery
                ->where('doctor_id', $filters['doctor_id']));
        }

        // Filter patient_id hanya berlaku untuk resepsionis/dokter. Pasien tetap
        // terkunci pada patient_id miliknya sendiri di atas.
        if (! empty($filters['patient_id']) && $user->role !== User::ROLE_PATIENT) {
            $query->where('patient_id', $filters['patient_id']);
        }

        $perPage = (int) ($filters['per_page'] ?? 15);

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Inti transaksi booking. Dipisahkan agar bisa diulang hanya ketika
     * terjadi tabrakan kode booking, bukan ketika slot benar-benar konflik.
     *
     * @param  array<string, mixed>  $data
     */
    private function performCreateAppointment(Patient $patient, array $data): Appointment
    {
        // attempts = 3: Laravel otomatis mengulang transaksi bila database
        // melaporkan deadlock sesaat, tanpa mengulang konflik slot (409).
        return DB::transaction(function () use ($patient, $data): Appointment {
            // PESSIMISTIC LOCK: baris slot dikunci eksklusif sampai transaksi
            // selesai. Request lain dengan schedule_id yang sama akan menunggu
            // di titik ini, bukan membaca status yang sudah basi.
            $schedule = DoctorSchedule::query()
                ->whereKey($data['schedule_id'])
                ->lockForUpdate()
                ->firstOrFail();

            // Validasi dilakukan SETELAH baris terkunci, sehingga status yang
            // dibaca adalah status terbaru yang sudah di-commit.
            $this->assertSlotIsBookable($schedule);

            $appointmentDate = $schedule->schedule_date->toDateString();
            $bookedCount = $schedule->activeAppointments()
                ->whereDate('appointment_date', $appointmentDate)
                ->count();

            if ($bookedCount >= (int) $schedule->max_quota) {
                throw new QueueFullException;
            }

            $queueSequence = $this->nextQueueSequence($schedule, $appointmentDate);

            if ($queueSequence > (int) $schedule->max_quota) {
                throw new QueueFullException;
            }

            $appointment = Appointment::create([
                'booking_code' => $this->generateBookingCode(),
                'patient_id' => $patient->id,
                'schedule_id' => $schedule->id,
                'appointment_date' => $appointmentDate,
                'queue_sequence' => $queueSequence,
                'queue_number' => sprintf('%s-%02d', $schedule->queue_prefix, $queueSequence),
                'status' => Appointment::STATUS_CONFIRMED,
                'notes' => $data['notes'] ?? null,
            ]);

            $schedule->update([
                'status' => $bookedCount + 1 >= (int) $schedule->max_quota
                    ? DoctorSchedule::STATUS_BOOKED
                    : DoctorSchedule::STATUS_AVAILABLE,
            ]);

            return $this->loadAppointment($appointment);
        }, 3);
    }

    private function checkInAppointment(User $user, Appointment $appointment): Appointment
    {
        $this->assertReceptionist($user);

        return DB::transaction(function () use ($user, $appointment): Appointment {
            [, $locked] = $this->lockScheduleAndAppointment($appointment);
            $this->assertCanModifyAppointment($user, $locked);

            if ($locked->status !== Appointment::STATUS_CONFIRMED) {
                throw ValidationException::withMessages([
                    'status' => 'Check-in hanya dapat dilakukan pada reservasi berstatus CONFIRMED.',
                ]);
            }

            $locked->update(['status' => Appointment::STATUS_CHECKED_IN]);

            return $this->loadAppointment($locked);
        }, 3);
    }

    private function completeAppointment(User $user, Appointment $appointment): Appointment
    {
        $this->assertReceptionist($user);

        return DB::transaction(function () use ($appointment): Appointment {
            [, $locked] = $this->lockScheduleAndAppointment($appointment);

            if ($locked->status !== Appointment::STATUS_CHECKED_IN) {
                throw ValidationException::withMessages([
                    'status' => 'Reservasi hanya dapat diselesaikan setelah berstatus CHECKED_IN.',
                ]);
            }

            $locked->update(['status' => Appointment::STATUS_COMPLETED]);

            return $this->loadAppointment($locked);
        }, 3);
    }

    /**
     * Kunci slot jadwal lebih dulu, baru baris reservasi. Urutan ini konsisten
     * dengan alur booking sehingga tidak membentuk siklus lock (deadlock).
     *
     * @return array{0: DoctorSchedule|null, 1: Appointment}
     */
    private function lockScheduleAndAppointment(Appointment $appointment): array
    {
        $schedule = DoctorSchedule::query()
            ->whereKey($appointment->schedule_id)
            ->lockForUpdate()
            ->first();

        $locked = Appointment::query()
            ->whereKey($appointment->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($schedule !== null) {
            $locked->setRelation('schedule', $schedule);
        }

        return [$schedule, $locked];
    }

    /**
     * Validasi kelayakan slot setelah baris terkunci.
     *
     * Status BOOKED tetap boleh dibooking selama kuota antrean belum penuh;
     * pemeriksaan jumlah antrean dilakukan terpisah di dalam transaksi yang
     * sama.
     */
    private function assertSlotIsBookable(DoctorSchedule $schedule): void
    {
        if ($schedule->status === DoctorSchedule::STATUS_CLOSED) {
            throw new SlotConflictException(
                'Maaf, slot jadwal ini sedang ditutup oleh resepsionis. Silakan pilih waktu lain.',
                'SLOT_CLOSED'
            );
        }

        if (! in_array($schedule->status, [
            DoctorSchedule::STATUS_AVAILABLE,
            DoctorSchedule::STATUS_BOOKED,
        ], true)) {
            throw new SlotConflictException(
                'Maaf, slot jadwal ini tidak tersedia untuk dipesan. Silakan pilih waktu lain.',
                'SLOT_NOT_AVAILABLE'
            );
        }

        $startsAt = $schedule->schedule_date
            ?->copy()
            ->setTimeFromTimeString((string) $schedule->start_time);

        if ($startsAt !== null && $startsAt->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages([
                'schedule_id' => 'Slot jadwal ini sudah terlewat. Silakan pilih slot lain.',
            ]);
        }
    }

    /**
     * Nomor urut antrean terkecil yang belum dipakai pada slot & tanggal ini.
     * Nomor yang sudah dibatalkan tetap dihitung agar tidak melanggar
     * composite unique (schedule_id, appointment_date, queue_number).
     */
    private function nextQueueSequence(DoctorSchedule $schedule, string $appointmentDate): int
    {
        $usedSequences = $schedule->appointments()
            ->whereDate('appointment_date', $appointmentDate)
            ->whereNotNull('queue_sequence')
            ->pluck('queue_sequence')
            ->map(static fn ($sequence): int => (int) $sequence)
            ->all();

        $sequence = 1;

        while (in_array($sequence, $usedSequences, true)) {
            $sequence++;
        }

        return $sequence;
    }

    private function assertAppointmentCanBeCancelled(Appointment $appointment): void
    {
        if ($appointment->status === Appointment::STATUS_CANCELLED) {
            throw new ConflictException(
                'Reservasi ini sudah dibatalkan sebelumnya.',
                'APPOINTMENT_ALREADY_CANCELLED'
            );
        }

        if ($appointment->status !== Appointment::STATUS_CONFIRMED) {
            throw ValidationException::withMessages([
                'status' => 'Reservasi yang sudah check-in atau selesai tidak dapat dibatalkan.',
            ]);
        }
    }

    /**
     * Pasien hanya boleh membatalkan paling lambat 2 jam sebelum jadwal.
     */
    private function assertPatientCanCancel(Appointment $appointment): void
    {
        $schedule = $appointment->schedule;

        if ($schedule === null) {
            return;
        }

        $startsAt = $schedule->schedule_date
            ?->copy()
            ->setTimeFromTimeString((string) $schedule->start_time);

        if ($startsAt !== null && now()->greaterThan($startsAt->copy()->subHours(2))) {
            throw ValidationException::withMessages([
                'appointment' => 'Pembatalan hanya dapat dilakukan paling lambat 2 jam sebelum jadwal konsultasi.',
            ]);
        }
    }

    private function assertCanModifyAppointment(User $user, Appointment $appointment): void
    {
        if ($user->role === User::ROLE_RECEPTIONIST) {
            return;
        }

        if ($user->role === User::ROLE_PATIENT) {
            $patient = $user->patient;

            if ($patient === null || $appointment->patient_id !== $patient->id) {
                throw new AccessDeniedHttpException(
                    'Anda hanya dapat mengelola reservasi milik Anda sendiri.'
                );
            }

            return;
        }

        throw new AccessDeniedHttpException(
            'Role Anda tidak diizinkan mengubah reservasi ini.'
        );
    }

    private function assertReceptionist(User $user): void
    {
        if ($user->role !== User::ROLE_RECEPTIONIST) {
            throw new AccessDeniedHttpException(
                'Hanya resepsionis yang dapat melakukan aksi ini.'
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolvePatient(User $user, array $data): Patient
    {
        if ($user->role === User::ROLE_PATIENT) {
            $patient = $user->patient;

            if ($patient === null) {
                throw new AccessDeniedHttpException(
                    'Profil pasien tidak ditemukan. Lengkapi profil Anda terlebih dahulu.'
                );
            }

            return $patient;
        }

        if ($user->role === User::ROLE_RECEPTIONIST) {
            if (empty($data['patient_id'])) {
                throw ValidationException::withMessages([
                    'patient_id' => 'Resepsionis wajib memilih pasien untuk reservasi ini.',
                ]);
            }

            return Patient::query()->findOrFail($data['patient_id']);
        }

        throw new AccessDeniedHttpException(
            'Role Anda tidak diizinkan membuat reservasi.'
        );
    }

    private function generateBookingCode(): string
    {
        $date = now()->format('Ymd');

        $sequence = Appointment::query()
            ->whereDate('created_at', now()->toDateString())
            ->count() + 1;

        return sprintf('CLN-%s-%03d', $date, $sequence);
    }

    /**
     * MySQL: SQLSTATE 23000 dengan driver code 1062.
     * PostgreSQL: SQLSTATE 23505.
     */
    private function isDuplicateEntry(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');

        return DuplicateEntry::isDuplicate($exception)
            || $sqlState === '23000'
            || $sqlState === '23505';
    }

    private function isBookingCodeCollision(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'booking_code')
            || str_contains($message, 'bookingcode');
    }

    private function isQueueCollision(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'unique_schedule_date_queue')
            || str_contains($message, 'queue_number');
    }

    private function loadAppointment(Appointment $appointment): Appointment
    {
        return $appointment->refresh()->load([
            'patient.user',
            'schedule.doctor.user',
            'medicalRecord',
        ]);
    }
}
