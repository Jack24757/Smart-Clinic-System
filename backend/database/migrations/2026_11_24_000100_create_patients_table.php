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
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->unique()
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('nik', 16)->unique();
            $table->date('date_of_birth');
            $table->string('phone', 20);
            $table->enum('insurance_type', ['UMUM', 'BPJS', 'ASURANSI_SWASTA'])
                ->default('UMUM');
            $table->string('insurance_number')->nullable();
            $table->enum('insurance_status', ['PENDING', 'VERIFIED', 'REJECTED'])
                ->default('PENDING');
            $table->timestamps();

            $table->index('insurance_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
