<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Zahtjev za hitni/privremeni ulaz nenajavljenog lica (faza 3).
 *
 * Odobrava ga služba ZNR i PPZ (Šef PPZ / PPZ). Odobren zahtjev važi samo
 * na dan odobrenja i samo za jedan ulaz. Lice se ne upisuje u registar.
 */
class ThirdPartyEmergencyRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /** Funkcije koje odlučuju o hitnom ulazu i dobijaju mail. */
    public const APPROVER_FUNKCIJE = ['Šef PPZ', 'PPZ'];

    /** Važenje linkova Odobri/Odbij u mailu. */
    public const LINK_VALID_HOURS = 12;

    protected $table = 'third_party_emergency_requests';

    protected $fillable = [
        'first_name',
        'last_name',
        'company_name',
        'external_company_id',
        'id_card_number',
        'vehicle_registration',
        'reason',
        'requested_by',
        'status',
        'decided_by',
        'decided_at',
        'decision_note',
        'visit_id',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(ExternalCompany::class, 'external_company_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyVisit::class, 'visit_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /** Zahtjevi koje Kapija danas treba vidjeti (kreirani ili riješeni danas). */
    public function scopeForGateToday(Builder $query): Builder
    {
        $today = Carbon::today();

        return $query->where(fn ($q) => $q
            ->whereBetween('created_at', [$today, $today->copy()->endOfDay()])
            ->orWhereBetween('decided_at', [$today, $today->copy()->endOfDay()]));
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->last_name.' '.$this->first_name);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    /** Odobreno danas i ulaz još nije upisan. */
    public function canEnter(?Carbon $now = null): bool
    {
        $now ??= Carbon::now();

        return $this->isApproved()
            && $this->visit_id === null
            && $this->decided_at !== null
            && $this->decided_at->isSameDay($now);
    }

    /** Odobreno, ali dan odobrenja je prošao bez ulaza. */
    public function isExpired(?Carbon $now = null): bool
    {
        $now ??= Carbon::now();

        return $this->isApproved()
            && $this->visit_id === null
            && $this->decided_at !== null
            && !$this->decided_at->isSameDay($now);
    }

    public static function statusLabel(string $status): string
    {
        return [
            self::STATUS_PENDING => 'Čeka odobrenje',
            self::STATUS_APPROVED => 'Odobreno',
            self::STATUS_REJECTED => 'Odbijeno',
        ][$status] ?? $status;
    }

    /** Podaci za Kapiju i ekran Hitni ulazi. */
    public function toListPayload(): array
    {
        $visit = $this->relationLoaded('visit') ? $this->visit : null;

        return [
            'id' => (int) $this->id,
            'full_name' => $this->full_name,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'company_name' => $this->company_name,
            'id_card_number' => $this->id_card_number,
            'vehicle_registration' => $this->vehicle_registration,
            'reason' => $this->reason,
            'status' => $this->status,
            'status_label' => self::statusLabel($this->status),
            'requested_by' => $this->requestedBy?->name,
            'created_at' => $this->created_at?->toIso8601String(),
            'decided_by' => $this->decidedBy?->name,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'decision_note' => $this->decision_note,
            'can_enter' => $this->canEnter(),
            'expired' => $this->isExpired(),
            'visit' => $visit ? [
                'id' => (int) $visit->id,
                'entered_at' => $visit->entered_at?->toIso8601String(),
                'exited_at' => $visit->exited_at?->toIso8601String(),
            ] : null,
        ];
    }
}
