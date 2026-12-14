<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DoctorSchedule extends Model
{
    use HasFactory;

    public const STATUS_AVAILABLE = 'AVAILABLE';

    public const STATUS_BOOKED = 'BOOKED';

    public const STATUS_CLOSED = 'CLOSED';

    /**
     * Batas kuota antrean yang diizinkan sistem (1–15 pasien per slot).
     */
    public const DEFAULT_MAX_QUOTA = 15;

    public const MAX_QUOTA_LIMIT = 15;

    public const DEFAULT_QUEUE_PREFIX = 'A';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'doctor_id',
        'schedule_date',
        'start_time',
        'end_time',
        'status',
        'max_quota',
        'queue_prefix',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'schedule_date' => 'date',
            'max_quota' => 'integer',
        ];
    }

    /**
     * Dokter pemilik slot jadwal.
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /**
     * Seluruh reservasi yang pernah menggunakan slot ini.
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'schedule_id');
    }

    /**
     * Filter slot yang berstatus tersedia.
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_AVAILABLE);
    }

    /**
     * Filter slot yang jadwalnya belum terlewat.
     */
    public function scopeUpcoming(Builder $query): Builder
    {
        $today = now()->toDateString();
        $currentTime = now()->format('H:i:s');

        return $query->where(function (Builder $query) use ($today, $currentTime): void {
            $query->whereDate('schedule_date', '>', $today)
                ->orWhere(function (Builder $query) use ($today, $currentTime): void {
                    $query->whereDate('schedule_date', $today)
                        ->where('start_time', '>', $currentTime);
                });
        });
    }

    /**
     * Reservasi aktif pada slot ini (jika ada).
     *
     * Dipertahankan untuk kompatibilitas, meskipun sistem antrean berkuota
     * kini mengizinkan lebih dari satu reservasi aktif per slot.
     */
    public function activeAppointment(): HasOne
    {
        return $this->hasOne(Appointment::class, 'schedule_id')
            ->where('status', '!=', Appointment::STATUS_CANCELLED);
    }

    /**
     * Seluruh reservasi yang masih aktif (belum dibatalkan) pada slot ini.
     */
    public function activeAppointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'schedule_id')
            ->where('status', '!=', Appointment::STATUS_CANCELLED);
    }

    /**
     * Jumlah antrean yang sudah terisi. Memakai hasil withCount bila tersedia
     * agar daftar jadwal tidak menghasilkan query N+1.
     */
    public function bookedCount(): int
    {
        $count = $this->attributes['active_appointments_count'] ?? null;

        if ($count !== null) {
            return (int) $count;
        }

        if ($this->relationLoaded('activeAppointments')) {
            return $this->activeAppointments->count();
        }

        return $this->activeAppointments()->count();
    }

    /**
     * Sisa kuota antrean pada slot ini (tidak pernah negatif).
     */
    public function remainingQuota(): int
    {
        return max(0, (int) $this->max_quota - $this->bookedCount());
    }

    /**
     * Apakah kuota antrean pada slot ini sudah habis.
     */
    public function isFull(): bool
    {
        return $this->remainingQuota() <= 0;
    }
}
