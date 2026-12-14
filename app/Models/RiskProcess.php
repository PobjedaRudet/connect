<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskProcess extends Model
{
    protected $fillable = [
        'department_id',
        'name',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Nazivi procesa dodijeljenih odjelu, abecedno.
     *
     * @return array<int, string>
     */
    public static function namesForDepartment(int $departmentId): array
    {
        return static::query()
            ->where('department_id', $departmentId)
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }
}
