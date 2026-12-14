<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\MedicalRecord;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed data awal untuk keperluan pengembangan dan pengujian.
     */
    public function run(): void
    {
        $defaultPassword = Hash::make('password');

        $this->seedReceptionist($defaultPassword);
        $this->seedPatients($defaultPassword);
        $this->seedDoctors($defaultPassword);
        $this->seedDemoAppointments();
    }

    /**
     * 1 akun resepsionis.
     */
    private function seedReceptionist(string $password): void
    {
        User::updateOrCreate(
            ['email' => 'resepsionis@smartclinic.test'],
            [
                'name' => 'Rina Resepsionis',
                'password' => $password,
                'role' => User::ROLE_RECEPTIONIST,
            ]
        );
    }

    /**
     * 2 akun pasien beserta profil medis/asuransinya.
     */
    private function seedPatients(string $password): void
    {
        $patients = [
            [
                'name' => 'Budi Santoso',
                'email' => 'budi.santoso@smartclinic.test',
                'nik' => '3201010101900001',
                'date_of_birth' => '1990-01-15',
                'phone' => '081234567801',
                'insurance_type' => Patient::INSURANCE_BPJS,
                'insurance_number' => '0001234567891',
                'insurance_status' => Patient::INSURANCE_STATUS_VERIFIED,
            ],
            [
                'name' => 'Siti Aminah',
                'email' => 'siti.aminah@smartclinic.test',
                'nik' => '3201015507950002',
                'date_of_birth' => '1995-07-15',
                'phone' => '081234567802',
                'insurance_type' => Patient::INSURANCE_SWASTA,
                'insurance_number' => 'POL-889922',
                'insurance_status' => Patient::INSURANCE_STATUS_PENDING,
            ],
        ];

        foreach ($patients as $data) {
            $user = User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => $password,
                    'role' => User::ROLE_PATIENT,
                ]
            );

            Patient::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'nik' => $data['nik'],
                    'date_of_birth' => $data['date_of_birth'],
                    'phone' => $data['phone'],
                    'insurance_type' => $data['insurance_type'],
                    'insurance_number' => $data['insurance_number'],
                    'insurance_status' => $data['insurance_status'],
                ]
            );
        }
    }

    /**
     * 4 akun dokter beserta jadwal praktik dan prefix antreannya.
     */
    private function seedDoctors(string $password): void
    {
        $doctors = [
            [
                'name' => 'dr. Andi Pratama, Sp.PD',
                'email' => 'andi.pratama@smartclinic.test',
                'specialization' => 'Penyakit Dalam',
                'license_number' => 'STR-3201-0001',
                'queue_prefix' => 'A',
            ],
            [
                'name' => 'dr. Maya Kusuma, Sp.A',
                'email' => 'maya.kusuma@smartclinic.test',
                'specialization' => 'Anak',
                'license_number' => 'STR-3201-0002',
                'queue_prefix' => 'B',
            ],
            [
                'name' => 'dr. Rizky Hidayat',
                'email' => 'rizky.hidayat@smartclinic.test',
                'specialization' => 'Dokter Umum',
                'license_number' => 'STR-3201-0003',
                'queue_prefix' => 'C',
            ],
            [
                'name' => 'dr. Dummy Test',
                'email' => 'dokter.dummy@smartclinic.test',
                'specialization' => 'Dokter Umum',
                'license_number' => 'STR-DUMMY-0001',
                'queue_prefix' => 'D',
            ],
        ];

        foreach ($doctors as $data) {
            $user = User::updateOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => $password,
                    'role' => User::ROLE_DOCTOR,
                ]
            );

            $doctor = Doctor::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'specialization' => $data['specialization'],
                    'license_number' => $data['license_number'],
                ]
            );

            $this->seedSchedules($doctor, $data['queue_prefix']);
        }
    }

    /**
     * Buat slot praktik 30 menit untuk hari ini hingga dua hari ke depan.
     * Slot hari ini yang sudah terlewat tidak dibuat agar semua slot aktif
     * (AVAILABLE) dan siap dipakai untuk pengujian booking.
     */
    private function seedSchedules(Doctor $doctor, string $queuePrefix): void
    {
        $timeSlots = [
            ['09:00:00', '09:30:00'],
            ['09:30:00', '10:00:00'],
            ['10:00:00', '10:30:00'],
            ['10:30:00', '11:00:00'],
        ];

        $now = CarbonImmutable::now();
        $today = CarbonImmutable::today();

        foreach ([0, 1, 2] as $dayOffset) {
            $date = $today->addDays($dayOffset);

            foreach ($timeSlots as [$startTime, $endTime]) {
                $slotStart = CarbonImmutable::parse($date->toDateString().' '.$startTime);

                if ($slotStart->lessThanOrEqualTo($now)) {
                    continue;
                }

                $schedule = DoctorSchedule::firstOrCreate(
                    [
                        'doctor_id' => $doctor->id,
                        'schedule_date' => $date->toDateString(),
                        'start_time' => $startTime,
                    ],
                    [
                        'end_time' => $endTime,
                        'status' => DoctorSchedule::STATUS_AVAILABLE,
                        'max_quota' => 15,
                        'queue_prefix' => $queuePrefix,
                    ]
                );

                if ($schedule->max_quota !== 15 || $schedule->queue_prefix !== $queuePrefix) {
                    $schedule->update([
                        'max_quota' => 15,
                        'queue_prefix' => $queuePrefix,
                    ]);
                }
            }
        }
    }

    /**
     * Contoh reservasi/antrean hari ini agar dashboard pasien, dokter, dan
     * resepsionis langsung menampilkan data saat presentasi.
     */
    private function seedDemoAppointments(): void
    {
        $doctor = Doctor::query()
            ->whereHas('user', fn ($query) => $query->where('email', 'andi.pratama@smartclinic.test'))
            ->first();

        $budi = Patient::query()
            ->whereHas('user', fn ($query) => $query->where('email', 'budi.santoso@smartclinic.test'))
            ->first();

        $siti = Patient::query()
            ->whereHas('user', fn ($query) => $query->where('email', 'siti.aminah@smartclinic.test'))
            ->first();

        if ($doctor === null || $budi === null || $siti === null) {
            return;
        }

        $today = CarbonImmutable::today()->toDateString();

        $demos = [
            [
                'booking_code' => 'CLN-DEMO-001',
                'patient' => $budi,
                'queue_sequence' => 1,
                'queue_number' => 'A-01',
                'start_time' => '07:00:00',
                'end_time' => '07:30:00',
                'status' => Appointment::STATUS_COMPLETED,
                'notes' => 'Kontrol demam dan batuk sejak tiga hari terakhir.',
                'medical_record' => [
                    'symptoms' => 'Demam, batuk berdahak, dan tenggorokan terasa nyeri.',
                    'vital_signs' => 'TD 120/80 mmHg, suhu 38.1 C, nadi 92 bpm',
                    'diagnosis' => 'Infeksi saluran pernapasan akut (ISPA).',
                    'prescription' => 'Paracetamol 500 mg 3x sehari, istirahat 3 hari.',
                ],
            ],
            [
                'booking_code' => 'CLN-DEMO-002',
                'patient' => $siti,
                'queue_sequence' => 2,
                'queue_number' => 'A-02',
                'start_time' => '07:30:00',
                'end_time' => '08:00:00',
                'status' => Appointment::STATUS_CHECKED_IN,
                'notes' => 'Keluhan pusing dan mual sejak pagi.',
            ],
            [
                'booking_code' => 'CLN-DEMO-003',
                'patient' => $budi,
                'queue_sequence' => 3,
                'queue_number' => 'A-03',
                'start_time' => '08:00:00',
                'end_time' => '08:30:00',
                'status' => Appointment::STATUS_CONFIRMED,
                'notes' => 'Kontrol lanjutan setelah pengobatan.',
            ],
            [
                'booking_code' => 'CLN-DEMO-004',
                'patient' => $siti,
                'queue_sequence' => 4,
                'queue_number' => 'A-04',
                'start_time' => '08:30:00',
                'end_time' => '09:00:00',
                'status' => Appointment::STATUS_CANCELLED,
                'notes' => 'Dibatalkan pasien karena ada keperluan mendadak.',
            ],
        ];

        foreach ($demos as $demo) {
            $schedule = DoctorSchedule::firstOrCreate(
                [
                    'doctor_id' => $doctor->id,
                    'schedule_date' => $today,
                    'start_time' => $demo['start_time'],
                ],
                [
                    'end_time' => $demo['end_time'],
                    // Slot demo belum memenuhi kuota (4 dari 15), jadi tetap
                    // AVAILABLE meskipun sudah memiliki antrean.
                    'status' => DoctorSchedule::STATUS_AVAILABLE,
                    'max_quota' => 15,
                    'queue_prefix' => 'A',
                ]
            );

            $appointment = Appointment::updateOrCreate(
                ['booking_code' => $demo['booking_code']],
                [
                    'patient_id' => $demo['patient']->id,
                    'schedule_id' => $schedule->id,
                    'appointment_date' => $today,
                    'queue_sequence' => $demo['queue_sequence'],
                    'queue_number' => $demo['queue_number'],
                    'status' => $demo['status'],
                    'notes' => $demo['notes'],
                ]
            );

            if (isset($demo['medical_record'])) {
                MedicalRecord::updateOrCreate(
                    ['appointment_id' => $appointment->id],
                    $demo['medical_record']
                );
            }
        }
    }
}
