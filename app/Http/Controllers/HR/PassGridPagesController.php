<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Pass;
use App\Services\PassMonthGridService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PassGridPagesController extends Controller
{
    use Concerns\ScopesEmployeesByUser;

    public function index(Request $request): Response
    {
        return Inertia::render('HR/IzlazniceSihterica', $this->viewData($request));
    }

    public function export(Request $request, PassMonthGridService $grid): StreamedResponse
    {
        $data = $this->viewData($request);
        $data['employees'] = $this->employeesForExport($request, $data);

        return $grid->download($data);
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(Request $request): array
    {
        $monthParam = trim((string) $request->query('month', ''));
        if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
            $monthParam = Carbon::now(config('app.timezone'))->format('Y-m');
        }

        $tz = config('app.timezone');
        $monthStart = Carbon::createFromFormat('Y-m', $monthParam, $tz)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $dayNames = [
            1 => 'Pon',
            2 => 'Uto',
            3 => 'Sri',
            4 => 'Čet',
            5 => 'Pet',
            6 => 'Sub',
            7 => 'Ned',
        ];

        $days = [];
        for ($day = 1; $day <= $monthStart->daysInMonth; $day++) {
            $date = $monthStart->copy()->day($day);
            $days[] = [
                'date' => $date->toDateString(),
                'day' => $day,
                'weekday' => $dayNames[$date->dayOfWeekIso] ?? '',
                'isWeekend' => $date->isWeekend(),
            ];
        }

        $user = $request->user();
        $canFilterByDepartment = $this->canFilterEmployeesByDepartment($user);
        $departmentId = $canFilterByDepartment ? $this->resolveAdminDepartmentFilter($request) : null;

        $employeesQuery = $this->visibleEmployeeQuery($user);
        if ($canFilterByDepartment && $departmentId !== null) {
            $employeesQuery->where('dept', $departmentId);
        }

        $employees = $employeesQuery->get(['id', 'empID', 'firstName', 'lastName', 'dept']);
        $employeeIds = $employees->pluck('id')->map(fn ($id) => (int) $id)->all();

        $passes = Pass::query()
            ->whereBetween('start_time', [
                $monthStart->copy()->startOfDay(),
                $monthEnd->copy()->endOfDay(),
            ])
            ->when($employeeIds !== [], fn ($query) => $query->whereIn('employee_id', $employeeIds), fn ($query) => $query->whereRaw('1 = 0'))
            ->orderBy('start_time')
            ->get(['id', 'employee_id', 'type', 'reason', 'start_time', 'end_time', 'duration_minutes', 'status', 'approved']);

        $rows = $passes->map(function (Pass $pass) use ($tz) {
            return [
                'id' => (int) $pass->id,
                'employee_id' => (int) $pass->employee_id,
                'type' => (string) $pass->type,
                'approved' => (bool) $pass->approved,
                'status' => (string) $pass->status,
                'start' => $pass->start_time?->timezone($tz)->format('Y-m-d H:i:s'),
                'end' => $pass->end_time?->timezone($tz)->format('Y-m-d H:i:s'),
                'minutes' => $pass->duration_minutes !== null ? (int) $pass->duration_minutes : null,
                'reason' => trim((string) $pass->reason),
            ];
        })->all();

        $departmentName = '';
        if ($departmentId !== null) {
            $departmentName = (string) Department::query()->whereKey($departmentId)->value('name');
        }

        return [
            'month' => $monthParam,
            'days' => $days,
            'employees' => $employees->map(fn ($employee) => [
                'id' => (int) $employee->id,
                'empID' => (int) $employee->empID,
                'full_name' => trim((string) $employee->lastName . ' ' . (string) $employee->firstName),
                'department_id' => $employee->dept !== null && $employee->dept !== '' ? (int) $employee->dept : null,
            ])->values()->all(),
            'grid' => app(PassMonthGridService::class)->build($rows),
            'canFilterByDepartment' => $canFilterByDepartment,
            'departments' => $canFilterByDepartment ? $this->departmentFilterOptions() : [],
            'filters' => [
                'department_id' => $departmentId !== null ? (string) $departmentId : '',
            ],
            'department_name' => $departmentName,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function employeesForExport(Request $request, array $data): array
    {
        $employees = $data['employees'] ?? [];
        $search = mb_strtolower(trim((string) $request->query('search', '')));
        $onlyWith = (string) $request->query('only_with', '1') !== '0';
        $grid = $data['grid'] ?? [];

        if ($search !== '') {
            $employees = array_values(array_filter($employees, function (array $employee) use ($search) {
                return str_contains(mb_strtolower((string) ($employee['full_name'] ?? '')), $search);
            }));
        }

        if ($onlyWith) {
            $employees = array_values(array_filter($employees, function (array $employee) use ($grid) {
                $id = (int) ($employee['id'] ?? 0);

                return !empty($grid[$id]) || !empty($grid[(string) $id]);
            }));
        }

        return $employees;
    }
}
