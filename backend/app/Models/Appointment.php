<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Appointment extends Model
{
    use HasFactory;

    public const STATUS_CONFIRMED = 'CONFIRMED';

    public const STATUS_CHECKED_IN = 'CHECKED_IN';

    public const STATUS_COMPLETED = 'COMPLETED';

    public const STATUS_CANCELLED = 'CANCELLED';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'booking_code',
        'patient_id',
        'schedule_id',
        'appointment_date',
        'queue_sequence',
        'queue_number',
        'status',
        'notes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'appointment_date' => 'date',
            'queue_sequence' => 'integer',
        ];
    }

    /**
     * Jaga agar appointment_date selalu sinkron dengan tanggal slot jadwal.
     */
    protected static function booted(): void
    {
        static::saving(function (Appointment $appointment): void {
            if ($appointment->schedule_id === null) {
                return;
            }

            if ($appointment->appointment_date === null || $appointment->isDirty('schedule_id')) {
                $appointment->appointment_date = DoctorSchedule::query()
                    ->whereKey($appointment->schedule_id)
                    ->value('schedule_date');
            }
        });
    }

    /**
     * Pasien pemilik reservasi.
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * Slot jadwal yang direservasi.
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(DoctorSchedule::class, 'schedule_id');
    }

    /**
     * Rekam medis hasil kunjungan (maksimal satu per reservasi).
     */
    public function medicalRecord(): HasOne
    {
        return $this->hasOne(MedicalRecord::class);
    }

    /**
     * Filter hanya reservasi yang masih aktif (belum dibatalkan).
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_CANCELLED);
    }

    /**
     * Cek apakah reservasi masih aktif.
     */
    public function isActive(): bool
    {
        return $this->status !== self::STATUS_CANCELLED;
    }
}
