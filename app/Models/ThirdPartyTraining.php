<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Edukacija trećih lica o mjerama zaštite (jedan potpisani Spisak radnika).
 * Zaključena je kad je upisan broj protokola; tada se licima računa valid_until.
 */
class ThirdPartyTraining extends Model
{
    public const SCAN_DISK = 'local';

    public const SCAN_DIRECTORY = 'treca-lica/edukacije';

    protected $fillable = [
        'external_company_id',
        'announcement_id',
        'protocol_number',
        'training_date',
        'service_from',
        'service_to',
        'conducted_by',
        'scan_path',
    ];

    protected $casts = [
        'training_date' => 'date',
        'service_from' => 'date',
        'service_to' => 'date',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(ExternalCompany::class, 'external_company_id');
    }

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyAnnouncement::class, 'announcement_id')->withTrashed();
    }

    public function conductedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'conducted_by');
    }

    public function persons(): BelongsToMany
    {
        return $this->belongsToMany(ThirdParty::class, 'third_party_training_person', 'training_id', 'third_party_id')
            ->withPivot('valid_until');
    }

    public function isClosed(): bool
    {
        return filled($this->protocol_number);
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->whereNotNull('protocol_number');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('protocol_number');
    }
}
