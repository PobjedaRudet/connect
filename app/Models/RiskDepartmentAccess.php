<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskDepartmentAccess extends Model
{
    public const LEVEL_READ = 'read';

    public const LEVEL_WRITE = 'write';

    public const LEVELS = [self::LEVEL_READ, self::LEVEL_WRITE];

    protected $table = 'risk_department_access';

    protected $fillable = [
        'user_id',
        'department_id',
        'level',
        'granted_by',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
