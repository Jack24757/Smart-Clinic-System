<?php

namespace App\Services;

use App\Models\Patient;
use Illuminate\Support\Facades\DB;

class PatientService
{
    /**
     * Perbarui data penjamin/asuransi pasien oleh resepsionis.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateInsurance(Patient $patient, array $data): Patient
    {
        return DB::transaction(function () use ($patient, $data): Patient {
            $lockedPatient = Patient::whereKey($patient->id)
                ->lockForUpdate()
                ->firstOrFail();

            $payload = array_intersect_key($data, array_flip([
                'insurance_type',
                'insurance_number',
                'insurance_status',
            ]));

            if (($payload['insurance_type'] ?? $lockedPatient->insurance_type) === Patient::INSURANCE_UMUM) {
                $payload['insurance_number'] = null;
            }

            $lockedPatient->update($payload);

            return $lockedPatient->load('user');
        });
    }
}
