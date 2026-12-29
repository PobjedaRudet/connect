<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Vozilo eksterne firme. Jedinstveno po normalizovanoj registarskoj oznaci.
 */
class ThirdPartyVehicle extends Model
{
    protected $fillable = [
        'external_company_id',
        'description',
        'registration',
    ];

    /**
     * Velika slova, bez razmaka i crtica: "a12-k 345" -> "A12K345".
     */
    public static function normalizeRegistration(?string $value): string
    {
        return mb_strtoupper(preg_replace('/[\s\-–]+/u', '', (string) $value) ?? '');
    }

    public function setRegistrationAttribute(?string $value): void
    {
        $clean = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $value) ?? ''));

        $this->attributes['registration'] = $clean;
        $this->attributes['registration_normalized'] = self::normalizeRegistration($clean);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(ExternalCompany::class, 'external_company_id');
    }

    public function announcements(): BelongsToMany
    {
        return $this->belongsToMany(ThirdPartyAnnouncement::class, 'announcement_vehicle', 'third_party_vehicle_id', 'announcement_id');
    }
}
