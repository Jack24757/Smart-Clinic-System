<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sistem antrean berkuota mengizinkan lebih dari satu reservasi aktif
     * pada satu slot jadwal. Keunikan data dijaga oleh composite unique
     * (schedule_id, appointment_date, queue_number), bukan lagi oleh
     * active_schedule_id yang hanya boleh bernilai satu per slot.
     */
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropUnique('unique_active_appointment');
            $table->dropColumn('active_schedule_id');
        });
    }

    /**
     * Kembalikan pengaman satu reservasi aktif per slot (rollback skema lama).
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->unsignedBigInteger('active_schedule_id')
                ->virtualAs("IF(status <> 'CANCELLED', schedule_id, NULL)")
                ->after('notes');

            $table->unique('active_schedule_id', 'unique_active_appointment');
        });
    }
};
