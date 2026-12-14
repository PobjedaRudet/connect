<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Eksterna firma (treća lica).
 */
class ExternalCompany extends Model
{
    protected $fillable = [
        'name',
        'contact_person',
        'phone',
        'email',
        'jib',
        'note',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function announcements(): HasMany
    {
        return $this->hasMany(ThirdPartyAnnouncement::class);
    }

    public function thirdParties(): HasMany
    {
        return $this->hasMany(ThirdParty::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(ThirdPartyVehicle::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
