<?php

namespace App\Models;

use App\Services\RiskRating;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class RiskItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'risk_assessment_id',
        'department_id',
        'standard',
        'process',
        'risk_description',
        'probability',
        'impact',
        'has_opportunity',
        'opportunity_action',
        'planned_measures',
        'responsible_function',
        'created_by',
    ];

    protected $casts = [
        'probability' => 'integer',
        'impact' => 'integer',
        'has_opportunity' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (RiskItem $item): void {
            if ($item->has_opportunity && trim((string) $item->opportunity_action) === '') {
                throw new InvalidArgumentException('Aktivnost prilike je obavezna kada zapis sadrži priliku.');
            }

            $item->rating = app(RiskRating::class)->rate(
                (int) $item->probability,
                (int) $item->impact,
            );
        });
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(RiskAssessment::class, 'risk_assessment_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
