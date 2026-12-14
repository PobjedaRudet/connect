<?php

namespace App\Http\Middleware;

use App\Models\Department;
use App\Services\RiskAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pravo na odjel iz rute ({department}) u modulu Rizici.
 * Usage: ->middleware('riskDepartment:read') ili 'riskDepartment:write'
 */
class EnsureRiskDepartmentAccess
{
    public function handle(Request $request, Closure $next, string $level = 'read'): Response
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $department = $request->route('department');
        $departmentId = $department instanceof Department ? (int) $department->getKey() : (int) $department;

        $access = app(RiskAccess::class);
        $allowed = $level === 'write'
            ? $access->canWrite($user, $departmentId)
            : $access->canRead($user, $departmentId);

        if (! $allowed) {
            abort(403, 'Nemate pravo pristupa ovom odjelu.');
        }

        return $next($request);
    }
}
