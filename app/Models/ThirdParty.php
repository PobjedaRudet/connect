<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Lice (radnik eksterne firme). Jedinstveno po broju lične karte.
 */
class ThirdParty extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'external_company_id',
        'last_name',
        'first_name',
        'job_description',
        'id_card_number',
        'id_card_issued_at',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * Broj LK se čuva bez vodećih/pratećih razmaka i velikim slovima.
     */
    public static function normalizeIdCard(?string $value): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', (string) $value) ?? '');
    }

    public function setIdCardNumberAttribute(?string $value): void
    {
        $this->attributes['id_card_number'] = self::normalizeIdCard($value);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->last_name.' '.$this->first_name);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(ExternalCompany::class, 'external_company_id');
    }

    public function announcements(): BelongsToMany
    {
        return $this->belongsToMany(ThirdPartyAnnouncement::class, 'announcement_person', 'third_party_id', 'announcement_id');
    }

    /**
     * Sve edukacije u kojima je lice (zaključene i one koje čekaju broj protokola).
     */
    public function trainings(): BelongsToMany
    {
        return $this->belongsToMany(ThirdPartyTraining::class, 'third_party_training_person', 'third_party_id', 'training_id')
            ->withPivot('valid_until');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(ThirdPartyVisit::class);
    }

    public function openVisit(): HasOne
    {
        return $this->hasOne(ThirdPartyVisit::class)->whereNull('exited_at')->latest('entered_at');
    }
}
