<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nomor antrean per reservasi.
     *
     * FK jadwal pada tabel ini bernama schedule_id, sehingga composite unique
     * memakai schedule_id (bukan doctor_schedule_id) + appointment_date +
     * queue_number. appointment_date disimpan eksplisit agar constraint tetap
     * ringkas dan mudah diaudit tanpa melakukan join ke doctor_schedules.
     */
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->date('appointment_date')
                ->nullable()
                ->after('schedule_id');

            $table->unsignedTinyInteger('queue_sequence')
                ->nullable()
                ->after('appointment_date');

            $table->string('queue_number', 10)
                ->nullable()
                ->after('queue_sequence');
        });

        $this->backfillQueueData();

        Schema::table('appointments', function (Blueprint $table) {
            $table->unique(
                ['schedule_id', 'appointment_date', 'queue_number'],
                'unique_schedule_date_queue'
            );
        });
    }

    /**
     * Kembalikan tabel appointments ke struktur sebelumnya.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropUnique('unique_schedule_date_queue');
            $table->dropColumn(['appointment_date', 'queue_sequence', 'queue_number']);
        });
    }

    /**
     * Isi appointment_date dan nomor antrean untuk data reservasi lama.
     */
    private function backfillQueueData(): void
    {
        $schedules = DB::table('doctor_schedules')
            ->select('id', 'schedule_date', 'queue_prefix')
            ->get()
            ->keyBy('id');

        $counters = [];

        DB::table('appointments')
            ->select('id', 'schedule_id')
            ->orderBy('schedule_id')
            ->orderBy('id')
            ->get()
            ->each(function (object $appointment) use ($schedules, &$counters): void {
                $schedule = $schedules->get($appointment->schedule_id);

                if ($schedule === null) {
                    return;
                }

                $date = (string) $schedule->schedule_date;
                $counterKey = $schedule->id.'|'.$date;
                $sequence = ($counters[$counterKey] ?? 0) + 1;
                $counters[$counterKey] = $sequence;

                $payload = ['appointment_date' => $date];

                if ($sequence <= 15) {
                    $prefix = $schedule->queue_prefix ?: 'A';

                    $payload['queue_sequence'] = $sequence;
                    $payload['queue_number'] = sprintf('%s-%02d', $prefix, $sequence);
                }

                DB::table('appointments')
                    ->where('id', $appointment->id)
                    ->update($payload);
            });
    }
};
