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
        Schema::create('doctor_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')
                ->constrained('doctors')
                ->cascadeOnDelete();
            $table->date('schedule_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->enum('status', ['AVAILABLE', 'BOOKED', 'CLOSED'])
                ->default('AVAILABLE');
            $table->timestamps();

            // Satu dokter tidak boleh memiliki dua slot dengan tanggal & jam mulai yang sama.
            $table->unique(['doctor_id', 'schedule_date', 'start_time'], 'unique_doctor_slot');

            // Mempercepat query daftar slot tersedia berdasarkan dokter & tanggal.
            $table->index(['doctor_id', 'schedule_date', 'status'], 'idx_doctor_date_status');
            $table->index(['schedule_date', 'status'], 'idx_date_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('doctor_schedules');
    }
};
