<?php

namespace App\Http\Controllers\HR\Concerns;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait ScopesEmployeesByUser
{
    /**
     * Admins and users with funkcija=Šef HR can access all employees.
     */
    protected function hasGlobalEmployeeAccess(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if ($user->isadmin) {
            return true;
        }

        return trim((string) ($user->funkcija ?? '')) === 'Šef HR';
    }

    /**
     * HR koji nije šef vodi samo odjel sa svog kartona uposlenika (isti email).
     */
    protected function managedDepartmentId(?User $user): ?int
    {
        if (!$user || $this->hasGlobalEmployeeAccess($user)) {
            return null;
        }

        if (trim((string) ($user->funkcija ?? '')) !== 'HR') {
            return null;
        }

        $email = trim((string) ($user->email ?? ''));
        if ($email === '') {
            return null;
        }

        $dept = Employee::query()->where('email', $email)->value('dept');

        return is_numeric($dept) ? (int) $dept : null;
    }

    /**
     * Only admins get the department dropdown filter.
     */
    protected function canFilterEmployeesByDepartment(?User $user): bool
    {
        return (bool) ($user?->isadmin);
    }

    /**
     * Resolve department filter for admin pages.
     * - Missing query param → default "Služba informatike"
     * - "all" / empty → all departments
     * - numeric id → that department
     */
    protected function resolveAdminDepartmentFilter(Request $request): ?int
    {
        if (!$request->query->has('department_id')) {
            return $this->resolveDefaultAdminDepartmentId();
        }

        $rawDept = trim((string) $request->query('department_id', ''));
        if ($rawDept === '' || strtolower($rawDept) === 'all') {
            return null;
        }

        if (!ctype_digit($rawDept)) {
            return null;
        }

        $candidate = (int) $rawDept;
        if (!Department::whereKey($candidate)->exists()) {
            return null;
        }

        return $candidate;
    }

    protected function resolveDefaultAdminDepartmentId(): ?int
    {
        $exact = Department::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower('Služba informatike')])
            ->value('id');

        if ($exact) {
            return (int) $exact;
        }

        $fuzzy = Department::query()
            ->where('name', 'like', '%informatike%')
            ->orderBy('name')
            ->value('id');

        return $fuzzy ? (int) $fuzzy : null;
    }

    /**
     * Departments list for admin filter dropdown.
     *
     * @return array<int, array{id: int, name: string}>
     */
    protected function departmentFilterOptions(): array
    {
        return Department::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($d) => [
                'id' => (int) $d->id,
                'name' => (string) $d->name,
            ])
            ->values()
            ->all();
    }

    /**
     * Pregled uposlenika. HR svog odjela vidi sve aktivne kartone.
     * Šihterica, bolovanja i izlaznice i dalje idu kroz visibleEmployeeQuery.
     */
    protected function employeeDirectoryQuery(?User $user): Builder
    {
        if ($this->hasGlobalEmployeeAccess($user) || $this->managedDepartmentId($user) !== null) {
            return Employee::query()
                ->where(function ($q) {
                    $q->whereNull('Active')->orWhere('Active', 1);
                })
                ->orderBy('lastName')
                ->orderBy('firstName');
        }

        return $this->visibleEmployeeQuery($user);
    }

    /**
     * Izmjena kartona sa stranice uposlenika. HR svog odjela može otvoriti svakog.
     */
    protected function canEditEmployeeDirectory(?User $user, int $employeeId): bool
    {
        if ($this->managedDepartmentId($user) !== null) {
            return Employee::query()->whereKey($employeeId)->exists();
        }

        return $this->canAccessEmployee($user, $employeeId);
    }

    /**
     * Employees the user may edit.
     * - Admins / Šef HR: all active employees
     * - HR svog odjela: taj odjel i radnici gdje je upisana kao nadležna osoba
     * - Others: only employees whose nadlezne_osobe contains the user's ID
     */
    protected function scopedEmployeeQuery(?User $user): Builder
    {
        return $this->employeeQueryForUser($user, false);
    }

    /**
     * Employees the user may view.
     * Same as edit scope, plus employees whose pass_approvers contains the user's ID.
     */
    protected function visibleEmployeeQuery(?User $user): Builder
    {
        return $this->employeeQueryForUser($user, true);
    }

    /**
     * Ograniči zapise vezane za radnika (bolovanja, rješenja) na one koje korisnik smije vidjeti:
     * aktivni radnici iz visibleEmployeeQuery, plus neaktivni kojima je korisnik nadležna osoba.
     */
    protected function constrainToAccessibleEmployees(Builder $relatedQuery, ?User $user): void
    {
        if ($this->hasGlobalEmployeeAccess($user)) {
            return;
        }

        if (!$user) {
            $relatedQuery->whereRaw('0 = 1');

            return;
        }

        $visibleIds = $this->visibleEmployeeQuery($user)->pluck('id');

        $relatedQuery->where(function (Builder $q) use ($visibleIds, $user) {
            $q->whereIn('employee_id', $visibleIds)
                ->orWhereHas('employee', fn (Builder $employee) => $this->whereUserAssigned($employee, $user, false));
        });
    }

    /**
     * Check whether the given user may edit the specified employee.
     */
    protected function canAccessEmployee(?User $user, int $employeeId): bool
    {
        return $this->userMatchesEmployee($user, $employeeId, false);
    }

    /**
     * Check whether the given user may view the specified employee.
     */
    protected function canViewEmployee(?User $user, int $employeeId): bool
    {
        return $this->userMatchesEmployee($user, $employeeId, true);
    }

    protected function employeeQueryForUser(?User $user, bool $includePassApprovers): Builder
    {
        $query = Employee::query()
            ->where(function ($q) {
                $q->whereNull('Active')->orWhere('Active', 1);
            })
            ->orderBy('lastName')
            ->orderBy('firstName');

        if ($this->hasGlobalEmployeeAccess($user)) {
            return $query;
        }

        if ($user && ($deptId = $this->managedDepartmentId($user))) {
            $this->whereDepartmentOrAssigned($query, $deptId, $user, $includePassApprovers);

            return $query;
        }

        if ($user) {
            $this->whereUserAssigned($query, $user, $includePassApprovers);
        }

        return $query;
    }

    protected function userMatchesEmployee(?User $user, int $employeeId, bool $includePassApprovers): bool
    {
        if (!$user) {
            return false;
        }

        if ($this->hasGlobalEmployeeAccess($user)) {
            return true;
        }

        $query = Employee::query()->whereKey($employeeId);

        $deptId = $this->managedDepartmentId($user);
        if ($deptId !== null) {
            $this->whereDepartmentOrAssigned($query, $deptId, $user, $includePassApprovers);
        } else {
            $this->whereUserAssigned($query, $user, $includePassApprovers);
        }

        return $query->exists();
    }

    /**
     * HR svog odjela: cijeli svoj odjel plus radnici iz drugih odjela gdje je upisana kao nadležna osoba.
     */
    protected function whereDepartmentOrAssigned(Builder $query, int $deptId, User $user, bool $includePassApprovers): void
    {
        $query->where(function ($q) use ($deptId, $user, $includePassApprovers) {
            $q->where('dept', (string) $deptId)
                ->orWhere('dept', $deptId)
                ->orWhere(fn ($assigned) => $this->whereUserAssigned($assigned, $user, $includePassApprovers));
        });
    }

    /**
     * Employee ids the user may edit. Null means every employee.
     *
     * @return list<int>|null
     */
    protected function editableEmployeeIds(?User $user): ?array
    {
        if ($this->hasGlobalEmployeeAccess($user)) {
            return null;
        }

        return $this->scopedEmployeeQuery($user)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    protected function whereUserAssigned(Builder $query, User $user, bool $includePassApprovers): void
    {
        $uid = $user->id;
        $query->where(function ($q) use ($uid, $includePassApprovers) {
            $q->whereJsonContains('nadlezne_osobe', (int) $uid)
                ->orWhereJsonContains('nadlezne_osobe', (string) $uid);

            if ($includePassApprovers) {
                $q->orWhereJsonContains('pass_approvers', (int) $uid)
                    ->orWhereJsonContains('pass_approvers', (string) $uid);
            }
        });
    }
}
