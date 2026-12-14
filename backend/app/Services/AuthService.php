<?php

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Models\Patient;
use App\Models\User;
use App\Support\DuplicateEntry;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    /**
     * Registrasi akun pasien baru (users + patients) secara atomik.
     *
     * @param  array<string, mixed>  $data
     * @return array{user: User, token: string}
     */
    public function register(array $data): array
    {
        $email = Str::lower(trim($data['email']));
        $nik = trim($data['nik']);

        try {
            return DB::transaction(function () use ($data, $email, $nik): array {
                if (User::where('email', $email)->exists()) {
                    throw new ConflictException(
                        'Email sudah terdaftar. Silakan gunakan email lain.',
                        'EMAIL_ALREADY_REGISTERED'
                    );
                }

                if (Patient::where('nik', $nik)->exists()) {
                    throw new ConflictException(
                        'NIK sudah terdaftar. Silakan periksa kembali data Anda.',
                        'NIK_ALREADY_REGISTERED'
                    );
                }

                $user = User::create([
                    'name' => trim($data['name']),
                    'email' => $email,
                    'password' => $data['password'],
                    'role' => User::ROLE_PATIENT,
                ]);

                $insuranceType = $data['insurance_type'] ?? Patient::INSURANCE_UMUM;

                $user->patient()->create([
                    'nik' => $nik,
                    'date_of_birth' => $data['date_of_birth'],
                    'phone' => trim($data['phone']),
                    'insurance_type' => $insuranceType,
                    'insurance_number' => $data['insurance_number'] ?? null,
                    'insurance_status' => $insuranceType === Patient::INSURANCE_UMUM
                        ? Patient::INSURANCE_STATUS_VERIFIED
                        : Patient::INSURANCE_STATUS_PENDING,
                ]);

                $token = $user->createToken('auth-token')->plainTextToken;

                return ['user' => $user->load('patient'), 'token' => $token];
            });
        } catch (QueryException $exception) {
            if (DuplicateEntry::isDuplicate($exception)) {
                throw new ConflictException(
                    'Email atau NIK sudah terdaftar. Silakan gunakan data lain.',
                    'DUPLICATE_ENTRY',
                    $exception
                );
            }

            throw $exception;
        }
    }

    /**
     * Validasi kredensial dan buat token Sanctum baru.
     *
     * @param  array{email: string, password: string}  $credentials
     * @return array{user: User, token: string}
     */
    public function login(array $credentials): array
    {
        $email = Str::lower(trim($credentials['email']));
        $user = User::where('email', $email)->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            throw new AuthenticationException('Email atau password salah.');
        }

        $token = $user->createToken('auth-token')->plainTextToken;

        return ['user' => $user->loadMissing('patient', 'doctor'), 'token' => $token];
    }

    /**
     * Hapus token yang sedang dipakai pada request ini.
     */
    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }
}
