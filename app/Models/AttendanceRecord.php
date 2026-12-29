<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class AttendanceRecord extends Model
{
    use HasFactory;

    public const AUTO_SHIFT_CLOSE_TERMINAL = 'auto-shift-close';

    private const I_SHIFT_BASE_MINUTES = 480;
    private const SHIFT_END_OVERTIME_GRACE_MINUTES = 30;

    protected $fillable = [
        'employee_id',
        'shift_id',
        'entry_time',
        'effective_start',
        'exit_time',
        'duration_minutes',
        'status', // working | left
        'late_flag', // minor | major | null
        'terminal_in',
        'terminal_out',
    ];

    protected $casts = [
        'entry_time' => 'datetime',
        'effective_start' => 'datetime',
        'exit_time' => 'datetime',
        'duration_minutes' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $record): void {
            // Recalculate when times change.
            if (!$record->isDirty('exit_time') && !$record->isDirty('entry_time') && !$record->isDirty('effective_start')) {
                return;
            }

            self::assignDuration($record);
        });

        static::saved(function (self $record): void {
            self::syncOvertime($record);
        });
    }

    /**
     * Subota ili nedjelja koja nije redovan rad odjela i radnik nema stimulaciju.
     * Cijelo trajanje ide u prekovremene, ne u šihtericu kao radni dan.
     */
    public function isBookedAsWeekendOvertime(): bool
    {
        if ($this->terminal_out === self::AUTO_SHIFT_CLOSE_TERMINAL) {
            return false;
        }

        $start = $this->effective_start ?: $this->entry_time;
        if (!$start || !self::isWeekendStart($start) || self::departmentHasRegularWeekend($this)) {
            return false;
        }

        if (self::employeeHasStimulacija($this)) {
            return false;
        }

        return (int) $this->duration_minutes > 0;
    }

    public function refreshOvertimeBooking(): void
    {
        self::syncOvertime($this);
    }

    /**
     * Uskladi trajanje u memoriji. Ne snima zapis.
     * Kašnjenje unutar smjene ne smanjuje šihtericu: sati idu od početka smjene.
     */
    public function applyCalculatedDuration(): void
    {
        self::assignDuration($this);
    }

    public function recalculateStoredDuration(): void
    {
        $before = $this->duration_minutes;
        self::assignDuration($this);
        $after = $this->duration_minutes;

        if ($before === null && $after === null) {
            return;
        }

        if ($before !== null && $after !== null && (int) $before === (int) $after) {
            return;
        }

        $this->save();
    }

    private static function isIShift(self $record): bool
    {
        if (!$record->shift_id) {
            return false;
        }

        $shift = $record->relationLoaded('shift') ? $record->shift : $record->shift()->first();
        if (!$shift) {
            return false;
        }

        $code = $shift->attendance_credit_code ?? null;
        if (!is_string($code)) {
            return false;
        }
        return strtoupper(trim($code)) === 'I';
    }

    private static function assignDuration(self $record): void
    {
        if ($record->terminal_out === self::AUTO_SHIFT_CLOSE_TERMINAL) {
            self::applyAutoShiftCloseDuration($record);
            return;
        }

        $start = $record->effective_start ?: $record->entry_time;
        $end = $record->exit_time;

        if (!$start || !$end) {
            $record->duration_minutes = null;
            return;
        }

        $tz = config('app.timezone');
        $actual = Carbon::parse($start)->timezone($tz);
        $exit = Carbon::parse($end)->timezone($tz);
        $counted = self::countedStart($record, $actual);
        $workedMinutes = (int) round(max($counted->diffInMinutes($exit, false), 0));

        if (self::isIShift($record) && $workedMinutes > self::I_SHIFT_BASE_MINUTES) {
            $record->duration_minutes = self::I_SHIFT_BASE_MINUTES;
            return;
        }

        $record->duration_minutes = $workedMinutes;
    }

    private static function applyAutoShiftCloseDuration(self $record): void
    {
        $start = $record->effective_start ?: $record->entry_time;
        if (!$start) {
            $record->duration_minutes = null;
            Log::warning('Automatska odjava: nema vremena prijave, trajanje nije izračunato.', [
                'attendance_record_id' => $record->id,
                'employee_id' => $record->employee_id,
            ]);
            return;
        }

        $tz = config('app.timezone');
        $actual = Carbon::parse($start)->timezone($tz);
        $bounds = self::scheduledShiftBounds($record, $actual);
        if (!$bounds) {
            $record->duration_minutes = null;
            Log::warning('Automatska odjava: kraj smjene nije određen, trajanje ostaje prazno.', [
                'attendance_record_id' => $record->id,
                'employee_id' => $record->employee_id,
                'shift_id' => $record->shift_id,
            ]);
            return;
        }

        [$shiftStart, $shiftEnd] = $bounds;
        $counted = self::countedStartFromBounds($record, $actual, $shiftStart, $shiftEnd);
        $workedMinutes = (int) round(max($counted->diffInMinutes($shiftEnd, false), 0));
        if (self::isIShift($record) && $workedMinutes > self::I_SHIFT_BASE_MINUTES) {
            $record->duration_minutes = self::I_SHIFT_BASE_MINUTES;
            return;
        }

        $record->duration_minutes = $workedMinutes;
    }

    /**
     * Ulaz poslije početka, a prije kraja smjene, računa se kao da je rad počeo na vrijeme.
     * Vremenski razmak ostaje na automatskoj izlaznici i ne ide u šihtericu.
     * Vikend koji nije redovan rad odjela ostaje stvarno prisustvo.
     */
    private static function countedStart(self $record, Carbon $actual): Carbon
    {
        $bounds = self::scheduledShiftBounds($record, $actual);
        if (!$bounds) {
            return $actual;
        }

        return self::countedStartFromBounds($record, $actual, $bounds[0], $bounds[1]);
    }

    private static function countedStartFromBounds(self $record, Carbon $actual, Carbon $shiftStart, Carbon $shiftEnd): Carbon
    {
        if (!$actual->greaterThan($shiftStart) || !$actual->lessThan($shiftEnd)) {
            return $actual;
        }

        if (self::isWeekendStart($actual) && !self::departmentHasRegularWeekend($record)) {
            return $actual;
        }

        return $shiftStart;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private static function scheduledShiftBounds(self $record, Carbon $actual): ?array
    {
        if (!$record->shift_id) {
            return null;
        }

        $shift = $record->relationLoaded('shift') ? $record->shift : $record->shift()->first();
        if (!$shift || !$shift->start_time || !$shift->end_time) {
            return null;
        }

        $tz = config('app.timezone');
        $actual = $actual->copy()->timezone($tz);
        $workDate = $actual->toDateString();

        $startTimeStr = $shift->start_time instanceof Carbon
            ? $shift->start_time->format('H:i:s')
            : (string) $shift->start_time;

        $endTimeStr = $shift->end_time instanceof Carbon
            ? $shift->end_time->format('H:i:s')
            : (string) $shift->end_time;

        try {
            $shiftStart = Carbon::parse($workDate . ' ' . $startTimeStr, $tz);
            $shiftEnd = Carbon::parse($workDate . ' ' . $endTimeStr, $tz);
        } catch (\Throwable $e) {
            return null;
        }

        if ($shiftEnd->lessThanOrEqualTo($shiftStart)) {
            if ($actual->lt($shiftEnd)) {
                $shiftStart->subDay();
            } else {
                $shiftEnd->addDay();
            }
        }

        return [$shiftStart, $shiftEnd];
    }

    private static function syncOvertime(self $record): void
    {
        // Automatic close stamps the cutoff as exit_time. That is not time worked.
        if ($record->terminal_out === self::AUTO_SHIFT_CLOSE_TERMINAL) {
            self::deleteOvertime($record);
            self::deleteStimulation($record);
            return;
        }

        $start = $record->effective_start ?: $record->entry_time;
        if ($start && self::isWeekendStart($start) && !self::departmentHasRegularWeekend($record)) {
            self::syncFullWeekendDay($record, $start);
            return;
        }

        self::syncShiftEndOvertime($record);
        self::deleteStimulation($record);
    }

    private static function syncShiftEndOvertime(self $record): void
    {
        // Overtime is based on staying beyond scheduled shift end.
        // If shift/end_time can't be resolved, keep no overtime.

        $start = $record->effective_start ?: $record->entry_time;
        $end = $record->exit_time;

        if (!$start || !$end) {
            self::deleteOvertime($record);
            return;
        }

        $shiftEnd = self::resolveShiftEndMoment($record, Carbon::parse($start));
        if (!$shiftEnd) {
            self::deleteOvertime($record);
            return;
        }

        $tz = config('app.timezone');
        $exit = Carbon::parse($end)->timezone($tz);

        $graceEnd = $shiftEnd->copy()->addMinutes(self::SHIFT_END_OVERTIME_GRACE_MINUTES);
        if ($exit->lessThanOrEqualTo($graceEnd)) {
            self::deleteOvertime($record);
            return;
        }

        // Once overtime is triggered, count all minutes beyond scheduled shift end.
        $overtimeMinutes = max($shiftEnd->diffInMinutes($exit, false), 0);
        $workDate = Carbon::parse($start)->timezone($tz)->toDateString();

        $existing = AttendanceOvertime::query()
            ->where('attendance_record_id', $record->id)
            ->first();

        $attributes = [
            'employee_id' => $record->employee_id,
            'work_date' => $workDate,
            'overtime_minutes' => $overtimeMinutes,
        ];

        if (!$existing) {
            // New overtime waits for pass-approver decision before entering balances.
            $attributes['status'] = AttendanceOvertime::STATUS_PENDING;
            AttendanceOvertime::create(array_merge(
                ['attendance_record_id' => $record->id],
                $attributes
            ));

            return;
        }

        $minutesChanged = (int) $existing->overtime_minutes !== (int) $overtimeMinutes
            || (string) ($existing->work_date?->toDateString() ?? $existing->work_date) !== $workDate;

        // If already decided and minutes/date change, require a fresh approval.
        if ($minutesChanged && in_array($existing->status, [
            AttendanceOvertime::STATUS_APPROVED,
            AttendanceOvertime::STATUS_REJECTED,
        ], true)) {
            $attributes['status'] = AttendanceOvertime::STATUS_PENDING;
            $attributes['approved_by_user_id'] = null;
            $attributes['approved_at'] = null;
            $attributes['rejected_by_user_id'] = null;
            $attributes['rejected_at'] = null;
            $attributes['decision_note'] = null;
        }

        $existing->fill($attributes);
        $existing->save();
    }

    private static function syncFullWeekendDay(self $record, mixed $start): void
    {
        $minutes = $record->duration_minutes;
        if ($minutes === null || (int) $minutes <= 0) {
            self::deleteOvertime($record);
            self::deleteStimulation($record);
            return;
        }

        $tz = config('app.timezone');
        $workDate = Carbon::parse($start)->timezone($tz)->toDateString();
        $minutes = (int) $minutes;

        if (self::employeeHasStimulacija($record)) {
            AttendanceStimulation::updateOrCreate(
                ['attendance_record_id' => $record->id],
                [
                    'employee_id' => $record->employee_id,
                    'work_date' => $workDate,
                    'minutes' => $minutes,
                ]
            );
            self::deleteOvertime($record);
            return;
        }

        AttendanceOvertime::updateOrCreate(
            ['attendance_record_id' => $record->id],
            [
                'employee_id' => $record->employee_id,
                'work_date' => $workDate,
                'overtime_minutes' => $minutes,
            ]
        );
        self::deleteStimulation($record);
    }

    private static function isWeekendStart(mixed $start): bool
    {
        $tz = config('app.timezone');

        return Carbon::parse($start)->timezone($tz)->isWeekend();
    }

    private static function departmentHasRegularWeekend(self $record): bool
    {
        $employee = self::employeeFor($record);
        if (!$employee || $employee->dept === null || $employee->dept === '') {
            return false;
        }

        $department = $employee->relationLoaded('department')
            ? $employee->department
            : $employee->department()->first();

        return (bool) ($department?->vikend_redovan);
    }

    private static function employeeHasStimulacija(self $record): bool
    {
        return (bool) (self::employeeFor($record)?->stimulacija);
    }

    private static function employeeFor(self $record): ?Employee
    {
        if ($record->relationLoaded('employee')) {
            return $record->employee;
        }

        $employee = $record->employee()->first();
        $record->setRelation('employee', $employee);

        return $employee;
    }

    private static function deleteOvertime(self $record): void
    {
        if (!$record->id) {
            return;
        }

        AttendanceOvertime::query()->where('attendance_record_id', $record->id)->delete();
    }

    private static function deleteStimulation(self $record): void
    {
        if (!$record->id) {
            return;
        }

        AttendanceStimulation::query()->where('attendance_record_id', $record->id)->delete();
    }

    private static function resolveShiftEndMoment(self $record, Carbon $workStart): ?Carbon
    {
        if (!$record->shift_id) {
            return null;
        }

        $shift = $record->relationLoaded('shift') ? $record->shift : $record->shift()->first();
        if (!$shift || !$shift->start_time || !$shift->end_time) {
            return null;
        }

        $tz = config('app.timezone');
        $workDate = Carbon::parse($workStart)->timezone($tz)->toDateString();

        $startTimeStr = $shift->start_time instanceof Carbon
            ? $shift->start_time->format('H:i:s')
            : (string) $shift->start_time;

        $endTimeStr = $shift->end_time instanceof Carbon
            ? $shift->end_time->format('H:i:s')
            : (string) $shift->end_time;

        try {
            $shiftStart = Carbon::parse($workDate . ' ' . $startTimeStr, $tz);
            $shiftEnd = Carbon::parse($workDate . ' ' . $endTimeStr, $tz);
        } catch (\Throwable $e) {
            return null;
        }

        if ($shiftEnd->lessThanOrEqualTo($shiftStart)) {
            $shiftEnd->addDay();
        }

        return $shiftEnd;
    }

    /**
     * Serialize dates in local app timezone instead of UTC ISO-8601.
     */
    protected function serializeDate(\DateTimeInterface $date): string
    {
        $tz = config('app.timezone');
        return Carbon::parse($date)->setTimezone($tz)->format('Y-m-d H:i:s');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
