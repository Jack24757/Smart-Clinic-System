<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('booking_code', 32)->unique();
            $table->foreignId('patient_id')
                ->constrained('patients')
                ->restrictOnDelete();
            $table->foreignId('schedule_id')
                ->constrained('doctor_schedules')
                ->restrictOnDelete();
            $table->enum('status', ['CONFIRMED', 'CHECKED_IN', 'COMPLETED', 'CANCELLED'])
                ->default('CONFIRMED');
            $table->text('notes')->nullable();
            $table->timestamps();

            /**
             * Benteng terakhir anti double-booking di level database.
             *
             * Kolom virtual ini bernilai schedule_id selama reservasi masih aktif
             * (status selain CANCELLED) dan NULL ketika reservasi dibatalkan.
             * Unique index pada kolom ini menjamin satu slot hanya dapat memiliki
             * satu reservasi aktif, sekaligus tetap mengizinkan booking ulang
             * setelah reservasi sebelumnya dibatalkan.
             */
            $table->unsignedBigInteger('active_schedule_id')
                ->virtualAs("IF(status <> 'CANCELLED', schedule_id, NULL)");
            $table->unique('active_schedule_id', 'unique_active_appointment');

            $table->index(['patient_id', 'status'], 'idx_patient_status');
            $table->index('status', 'idx_appointment_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
