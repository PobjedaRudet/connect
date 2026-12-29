<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Postavke modula (ključ/vrijednost).
 */
class ModuleSetting extends Model
{
    public const TRAINING_VALIDITY_MONTHS = 'training_validity_months';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = static::query()->where('key', $key)->value('value');

        return $value ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value === null ? null : (string) $value]);
    }

    public static function trainingValidityMonths(): int
    {
        return max(1, (int) static::get(self::TRAINING_VALIDITY_MONTHS, 12));
    }
}
