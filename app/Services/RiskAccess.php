<?php

namespace App\Services;

use App\Models\Department;
use App\Models\RiskDepartmentAccess;
use App\Models\User;

/**
 * Jedno mjesto za pravila pristupa modulu Rizici.
 * Registrovan kao scoped servis, pa se rezultat čuva samo tokom jednog requesta.
 */
class RiskAccess
{
    public const MANAGER_FUNKCIJA = 'Šef službe za SZOI';

    /**
     * @var array<int, array<int, string>>
     */
    private array $levels = [];

    public function isManager(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        // Accessor isadmin radi ispravno na serveru (na frontendu ne).
        return (bool) $user->isadmin
            || trim((string) ($user->funkcija ?? '')) === self::MANAGER_FUNKCIJA;
    }

    /**
     * @return array<int, string> departmentId => 'read'|'write'
     */
    public function departmentLevels(User $user): array
    {
        $key = (int) $user->getKey();

        if (! array_key_exists($key, $this->levels)) {
            $this->levels[$key] = $this->isManager($user)
                ? Department::query()->pluck('id')->mapWithKeys(fn ($id) => [(int) $id => RiskDepartmentAccess::LEVEL_WRITE])->all()
                : RiskDepartmentAccess::query()
                    ->where('user_id', $key)
                    ->pluck('level', 'department_id')
                    ->mapWithKeys(fn ($level, $departmentId) => [(int) $departmentId => (string) $level])
                    ->all();
        }

        return $this->levels[$key];
    }

    public function canRead(User $user, int $departmentId): bool
    {
        return isset($this->departmentLevels($user)[$departmentId]);
    }

    public function canWrite(User $user, int $departmentId): bool
    {
        return ($this->departmentLevels($user)[$departmentId] ?? null) === RiskDepartmentAccess::LEVEL_WRITE;
    }

    public function hasAnyDepartmentAccess(User $user): bool
    {
        if ($this->isManager($user)) {
            return true;
        }

        return $this->departmentLevels($user) !== [];
    }

    public function forget(?User $user = null): void
    {
        if ($user) {
            unset($this->levels[(int) $user->getKey()]);

            return;
        }

        $this->levels = [];
    }
}
