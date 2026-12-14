<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Najava ulaska radnika i vozila eksterne firme (Obrazac 8.4.01.5).
 */
class ThirdPartyAnnouncement extends Model
{
    use SoftDeletes;

    public const SCAN_DISK = 'local';

    public const SCAN_DIRECTORY = 'treca-lica';

    protected $fillable = [
        'external_company_id',
        'form_number',
        'form_date',
        'service',
        'service_type_contract',
        'valid_from',
        'valid_to',
        'scan_path',
        'created_by',
    ];

    protected $casts = [
        'form_date' => 'date',
        'valid_from' => 'date',
        'valid_to' => 'date',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(ExternalCompany::class, 'external_company_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function persons(): BelongsToMany
    {
        return $this->belongsToMany(ThirdParty::class, 'announcement_person', 'announcement_id', 'third_party_id');
    }

    public function vehicles(): BelongsToMany
    {
        return $this->belongsToMany(ThirdPartyVehicle::class, 'announcement_vehicle', 'announcement_id', 'third_party_vehicle_id');
    }

    /**
     * Aktivna najava: valid_from <= dan <= valid_to (zadano danas).
     */
    public function scopeActive(Builder $query, ?CarbonInterface $date = null): Builder
    {
        $day = ($date ?? Carbon::today())->toDateString();

        return $query->whereDate('valid_from', '<=', $day)->whereDate('valid_to', '>=', $day);
    }

    /**
     * Istekla najava: valid_to < dan (zadano danas).
     */
    public function scopeExpired(Builder $query, ?CarbonInterface $date = null): Builder
    {
        return $query->whereDate('valid_to', '<', ($date ?? Carbon::today())->toDateString());
    }

    /**
     * Najava koja tek počinje: valid_from > dan (zadano danas).
     */
    public function scopeUpcoming(Builder $query, ?CarbonInterface $date = null): Builder
    {
        return $query->whereDate('valid_from', '>', ($date ?? Carbon::today())->toDateString());
    }

    public function isActive(?CarbonInterface $date = null): bool
    {
        $day = ($date ?? Carbon::today())->toDateString();

        return $this->valid_from->toDateString() <= $day && $this->valid_to->toDateString() >= $day;
    }

    /**
     * Status za prikaz: aktivna | istekla | najavljena.
     */
    public function statusKey(?CarbonInterface $date = null): string
    {
        $day = ($date ?? Carbon::today())->toDateString();

        if ($this->valid_to->toDateString() < $day) {
            return 'istekla';
        }

        if ($this->valid_from->toDateString() > $day) {
            return 'najavljena';
        }

        return 'aktivna';
    }
}
