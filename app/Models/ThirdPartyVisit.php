<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Posjeta trećeg lica: ulaz i izlaz na kapiji. Otvorena dok je exited_at null.
 * Hitna posjeta (type emergency) nema third_party_id nego emergency_request_id.
 */
class ThirdPartyVisit extends Model
{
    public const TYPE_REGULAR = 'regular';

    public const TYPE_EMERGENCY = 'emergency';

    protected $fillable = [
        'third_party_id',
        'emergency_request_id',
        'announcement_id',
        'third_party_vehicle_id',
        'entered_at',
        'exited_at',
        'type',
        'entered_by',
        'exited_by',
        'note',
    ];

    protected $casts = [
        'entered_at' => 'datetime',
        'exited_at' => 'datetime',
    ];

    public function person(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class, 'third_party_id')->withTrashed();
    }

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyAnnouncement::class, 'announcement_id')->withTrashed();
    }

    /** Hitni ulaz (faza 3): posjeta bez lica u registru, podaci su na zahtjevu. */
    public function emergencyRequest(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyEmergencyRequest::class, 'emergency_request_id');
    }

    public function isEmergency(): bool
    {
        return $this->type === self::TYPE_EMERGENCY;
    }

    /** Ime za prikaz: iz registra ili sa zahtjeva za hitni ulaz. */
    public function displayName(): ?string
    {
        return $this->person?->full_name ?? $this->emergencyRequest?->full_name;
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyVehicle::class, 'third_party_vehicle_id');
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function exitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'exited_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('exited_at');
    }

    public function isOpen(): bool
    {
        return $this->exited_at === null;
    }
}
