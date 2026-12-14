<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan pengaturan antrean pada setiap slot jadwal dokter.
     */
    public function up(): void
    {
        Schema::table('doctor_schedules', function (Blueprint $table) {
            $table->unsignedTinyInteger('max_quota')
                ->default(15)
                ->after('status');

            $table->string('queue_prefix', 5)
                ->default('A')
                ->after('max_quota');
        });

        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            DB::statement(
                'ALTER TABLE doctor_schedules '
                .'ADD CONSTRAINT chk_doctor_schedules_max_quota '
                .'CHECK (max_quota BETWEEN 1 AND 15)'
            );
        }
    }

    /**
     * Hapus pengaturan antrean dari slot jadwal dokter.
     */
    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            $version = strtolower((string) (DB::selectOne('SELECT VERSION() AS version')->version ?? ''));
            $dropStatement = $driver === 'mysql' && ! str_contains($version, 'mariadb')
                ? 'DROP CHECK chk_doctor_schedules_max_quota'
                : 'DROP CONSTRAINT chk_doctor_schedules_max_quota';

            DB::statement('ALTER TABLE doctor_schedules '.$dropStatement);
        }

        Schema::table('doctor_schedules', function (Blueprint $table) {
            $table->dropColumn(['max_quota', 'queue_prefix']);
        });
    }
};
