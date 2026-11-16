<?php

namespace App\Http\Controllers\HR;

use App\Http\Controllers\Controller;
use App\Models\AttendanceOvertime;
use App\Models\Employee;
use App\Models\User;
use App\Services\OvertimeService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OvertimeApprovalPagesController extends Controller
{
    use Concerns\ScopesEmployeesByUser;

    public function index(Request $request, OvertimeService $service): Response
    {
        $monthParam = trim((string) $request->query('month', ''));
        if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
            $monthParam = Carbon::now(config('app.timezone'))->format('Y-m');
        }

        $monthStart = Carbon::createFromFormat('Y-m', $monthParam, config('app.timezone'))->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $user = $request->user();

        $baseQuery = AttendanceOvertime::query()
            ->with([
                'employee:id,empID,firstName,lastName,pass_approvers',
                'record:id,entry_time,exit_time,shift_id',
                'record.shift:id,name',
                'approvedBy:id,name',
                'rejectedBy:id,name',
            ])
            ->whereBetween('work_date', [$monthStart->toDateString(), $monthEnd->toDateString()]);

        $this->scopeOvertimeByPassApprover($baseQuery, $user);

        $pending = (clone $baseQuery)
            ->where('status', AttendanceOvertime::STATUS_PENDING)
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (AttendanceOvertime $row) => $this->mapRow($row, $service))
            ->values();

        $decided = (clone $baseQuery)
            ->whereIn('status', [
                AttendanceOvertime::STATUS_APPROVED,
                AttendanceOvertime::STATUS_REJECTED,
            ])
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->limit(150)
            ->get()
            ->map(fn (AttendanceOvertime $row) => $this->mapRow($row, $service))
            ->values();

        $statsRows = (clone $baseQuery)
            ->get(['status', 'overtime_minutes']);

        $stats = [
            'pending_count' => $statsRows->where('status', AttendanceOvertime::STATUS_PENDING)->count(),
            'approved_count' => $statsRows->where('status', AttendanceOvertime::STATUS_APPROVED)->count(),
            'rejected_count' => $statsRows->where('status', AttendanceOvertime::STATUS_REJECTED)->count(),
            'pending_minutes' => (int) $statsRows->where('status', AttendanceOvertime::STATUS_PENDING)->sum('overtime_minutes'),
            'approved_minutes' => (int) $statsRows->where('status', AttendanceOvertime::STATUS_APPROVED)->sum('overtime_minutes'),
            'rejected_minutes' => (int) $statsRows->where('status', AttendanceOvertime::STATUS_REJECTED)->sum('overtime_minutes'),
        ];

        $stats['pending_display'] = $service->formatMinutes($stats['pending_minutes']);
        $stats['approved_display'] = $service->formatMinutes($stats['approved_minutes']);
        $stats['rejected_display'] = $service->formatMinutes($stats['rejected_minutes']);

        return Inertia::render('HR/PrekovremeniOdobravanje', [
            'month' => $monthParam,
            'pending' => $pending,
            'decided' => $decided,
            'stats' => $stats,
        ]);
    }

    public function approve(Request $request, AttendanceOvertime $overtime): RedirectResponse
    {
        $validated = $request->validate([
            'decision_note' => ['nullable', 'string', 'max:500'],
        ]);

        if (!$this->canDecideOvertime($request->user(), $overtime)) {
            abort(403, 'Nemate pravo odobravanja ovog prekovremenog.');
        }

        if (!$overtime->isPending()) {
            return back()->withErrors(['overtime' => 'Ovaj prekovremeni više ne čeka odobrenje.']);
        }

        $overtime->update([
            'status' => AttendanceOvertime::STATUS_APPROVED,
            'approved_by_user_id' => $request->user()?->id,
            'approved_at' => now(),
            'rejected_by_user_id' => null,
            'rejected_at' => null,
            'decision_note' => $validated['decision_note'] ?? null,
        ]);

        return back()->banner('Prekovremeni sati su odobreni.');
    }

    public function reject(Request $request, AttendanceOvertime $overtime): RedirectResponse
    {
        $validated = $request->validate([
            'decision_note' => ['nullable', 'string', 'max:500'],
        ]);

        if (!$this->canDecideOvertime($request->user(), $overtime)) {
            abort(403, 'Nemate pravo odbijanja ovog prekovremenog.');
        }

        if (!$overtime->isPending()) {
            return back()->withErrors(['overtime' => 'Ovaj prekovremeni više ne čeka odobrenje.']);
        }

        $overtime->update([
            'status' => AttendanceOvertime::STATUS_REJECTED,
            'rejected_by_user_id' => $request->user()?->id,
            'rejected_at' => now(),
            'approved_by_user_id' => null,
            'approved_at' => null,
            'decision_note' => $validated['decision_note'] ?? null,
        ]);

        return back()->banner('Prekovremeni sati su odbijeni.');
    }

    private function scopeOvertimeByPassApprover(Builder $query, ?User $user): void
    {
        if ($this->hasGlobalEmployeeAccess($user)) {
            return;
        }

        if (!$user) {
            $query->whereRaw('0 = 1');

            return;
        }

        $uid = (int) $user->id;

        $query->whereHas('employee', function (Builder $q) use ($uid) {
            $q->whereJsonContains('pass_approvers', $uid)
                ->orWhereJsonContains('pass_approvers', (string) $uid);
        });
    }

    private function canDecideOvertime(?User $user, AttendanceOvertime $overtime): bool
    {
        if (!$user) {
            return false;
        }

        if ($this->hasGlobalEmployeeAccess($user)) {
            return true;
        }

        return Employee::where('id', (int) $overtime->employee_id)
            ->where(function ($q) use ($user) {
                $q->whereJsonContains('pass_approvers', (int) $user->id)
                    ->orWhereJsonContains('pass_approvers', (string) $user->id);
            })
            ->exists();
    }

    private function mapRow(AttendanceOvertime $row, OvertimeService $service): array
    {
        $employee = $row->employee;
        $record = $row->record;
        $tz = config('app.timezone');

        $decidedBy = null;
        $decidedAt = null;
        if ($row->status === AttendanceOvertime::STATUS_APPROVED) {
            $decidedBy = $row->approvedBy?->name;
            $decidedAt = $row->approved_at?->timezone($tz)->format('Y-m-d H:i:s');
        } elseif ($row->status === AttendanceOvertime::STATUS_REJECTED) {
            $decidedBy = $row->rejectedBy?->name;
            $decidedAt = $row->rejected_at?->timezone($tz)->format('Y-m-d H:i:s');
        }

        return [
            'id' => (int) $row->id,
            'employee_id' => (int) $row->employee_id,
            'empID' => $employee?->empID,
            'full_name' => $employee
                ? trim((string) $employee->lastName . ' ' . (string) $employee->firstName)
                : 'Nepoznat',
            'work_date' => $row->work_date?->toDateString(),
            'overtime_minutes' => (int) $row->overtime_minutes,
            'overtime_display' => $service->formatMinutes((int) $row->overtime_minutes),
            'status' => (string) $row->status,
            'shift_name' => $record?->shift?->name,
            'entry_time' => $record?->entry_time?->timezone($tz)->format('Y-m-d H:i:s'),
            'exit_time' => $record?->exit_time?->timezone($tz)->format('Y-m-d H:i:s'),
            'decision_note' => $row->decision_note,
            'decided_by' => $decidedBy,
            'decided_at' => $decidedAt,
        ];
    }
}
