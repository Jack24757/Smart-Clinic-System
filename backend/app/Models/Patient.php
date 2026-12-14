<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    use HasFactory;

    public const INSURANCE_UMUM = 'UMUM';

    public const INSURANCE_BPJS = 'BPJS';

    public const INSURANCE_SWASTA = 'ASURANSI_SWASTA';

    public const INSURANCE_STATUS_PENDING = 'PENDING';

    public const INSURANCE_STATUS_VERIFIED = 'VERIFIED';

    public const INSURANCE_STATUS_REJECTED = 'REJECTED';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'nik',
        'date_of_birth',
        'phone',
        'insurance_type',
        'insurance_number',
        'insurance_status',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
        ];
    }

    /**
     * Akun user pemilik profil pasien.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Seluruh reservasi milik pasien.
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }
}
