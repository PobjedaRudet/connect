<?php

namespace Tests\Feature;

use App\Models\AttendanceOvertime;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Services\OvertimeService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OvertimeApprovalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('overtime_usage_allocations');
        Schema::dropIfExists('overtime_usages');
        Schema::dropIfExists('attendance_stimulations');
        Schema::dropIfExists('attendance_overtimes');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_pending_overtime_is_excluded_from_overview_and_balance(): void
    {
        $employee = $this->makeEmployee(2001, []);
        $this->makeOvertime($employee->id, '2026-11-05', 90, AttendanceOvertime::STATUS_PENDING);

        $service = app(OvertimeService::class);
        $overview = $service->getMonthlyOverview(
            collect([$employee->id]),
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-30')
        );

        $this->assertArrayNotHasKey($employee->id, $overview['overtime']);
        $this->assertSame(0, $service->getAvailableBalance($employee->id, '2026-11-10')['available_minutes']);
    }

    public function test_approved_overtime_appears_in_overview_and_balance(): void
    {
        $employee = $this->makeEmployee(2002, []);
        $this->makeOvertime($employee->id, '2026-11-05', 90, AttendanceOvertime::STATUS_APPROVED);

        $service = app(OvertimeService::class);
        $overview = $service->getMonthlyOverview(
            collect([$employee->id]),
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-30')
        );

        $this->assertSame(90, $overview['totals'][$employee->id]['earned_minutes']);
        $this->assertSame(90, $service->getAvailableBalance($employee->id, '2026-11-10')['available_minutes']);
    }

    public function test_rejected_overtime_does_not_enter_balance(): void
    {
        $employee = $this->makeEmployee(2003, []);
        $this->makeOvertime($employee->id, '2026-11-05', 120, AttendanceOvertime::STATUS_REJECTED);

        $service = app(OvertimeService::class);

        $this->assertSame(0, $service->getAvailableBalance($employee->id, '2026-11-10')['available_minutes']);
    }

    public function test_non_approver_cannot_approve_overtime(): void
    {
        $approver = User::factory()->create(['funkcija' => 'HR', 'isadmin' => false]);
        $other = User::factory()->create(['funkcija' => 'HR', 'isadmin' => false]);
        $employee = $this->makeEmployee(2004, [$approver->id]);
        $overtime = $this->makeOvertime($employee->id, '2026-11-06', 60, AttendanceOvertime::STATUS_PENDING);

        $this->actingAs($other)
            ->post(route('hr.prekovremeni.odobri', $overtime))
            ->assertForbidden();

        $this->assertSame(AttendanceOvertime::STATUS_PENDING, $overtime->fresh()->status);
    }

    public function test_pass_approver_can_approve_and_reject_overtime(): void
    {
        $approver = User::factory()->create(['funkcija' => 'HR', 'isadmin' => false]);
        $employee = $this->makeEmployee(2005, [$approver->id]);
        $toApprove = $this->makeOvertime($employee->id, '2026-11-10', 45, AttendanceOvertime::STATUS_PENDING);
        $toReject = $this->makeOvertime($employee->id, '2026-11-11', 30, AttendanceOvertime::STATUS_PENDING);

        $this->actingAs($approver)
            ->post(route('hr.prekovremeni.odobri', $toApprove))
            ->assertRedirect();

        $this->actingAs($approver)
            ->post(route('hr.prekovremeni.odbij', $toReject))
            ->assertRedirect();

        $this->assertSame(AttendanceOvertime::STATUS_APPROVED, $toApprove->fresh()->status);
        $this->assertSame($approver->id, $toApprove->fresh()->approved_by_user_id);
        $this->assertSame(AttendanceOvertime::STATUS_REJECTED, $toReject->fresh()->status);
        $this->assertSame($approver->id, $toReject->fresh()->rejected_by_user_id);

        $service = app(OvertimeService::class);
        $this->assertSame(45, $service->getAvailableBalance($employee->id, '2026-11-20')['available_minutes']);
    }

    public function test_approval_page_lists_pending_for_pass_approver(): void
    {
        $approver = User::factory()->create(['funkcija' => 'HR', 'isadmin' => false]);
        $employee = $this->makeEmployee(2006, [$approver->id]);
        $otherEmployee = $this->makeEmployee(2007, []);
        $pending = $this->makeOvertime($employee->id, '2026-11-09', 70, AttendanceOvertime::STATUS_PENDING);
        $this->makeOvertime($otherEmployee->id, '2026-11-09', 80, AttendanceOvertime::STATUS_PENDING);

        $this->withoutVite();

        $this->actingAs($approver)
            ->get(route('hr.prekovremeni.odobravanje', ['month' => '2026-11']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HR/PrekovremeniOdobravanje')
                ->has('pending', 1)
                ->where('pending.0.id', $pending->id)
                ->where('stats.pending_count', 1)
                ->where('stats.pending_minutes', 70)
            );
    }

    private function makeEmployee(int $empId, array $passApprovers): Employee
    {
        return Employee::create([
            'empID' => $empId,
            'firstName' => 'Test',
            'lastName' => 'Radnik' . $empId,
            'Active' => true,
            'pass_approvers' => $passApprovers,
            'nadlezne_osobe' => [],
        ]);
    }

    private function makeOvertime(int $employeeId, string $workDate, int $minutes, string $status): AttendanceOvertime
    {
        $record = AttendanceRecord::create([
            'employee_id' => $employeeId,
            'entry_time' => $workDate . ' 08:00:00',
            'exit_time' => $workDate . ' 18:00:00',
            'status' => 'left',
        ]);

        return AttendanceOvertime::create([
            'attendance_record_id' => $record->id,
            'employee_id' => $employeeId,
            'work_date' => $workDate,
            'overtime_minutes' => $minutes,
            'status' => $status,
        ]);
    }

    private function createMinimalSchema(): void
    {
        Schema::dropIfExists('overtime_usage_allocations');
        Schema::dropIfExists('overtime_usages');
        Schema::dropIfExists('attendance_stimulations');
        Schema::dropIfExists('attendance_overtimes');
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('funkcija', 50)->nullable();
            $table->boolean('isadmin')->default(false);
            $table->boolean('is_admin')->default(false);
            $table->string('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->unsignedBigInteger('current_team_id')->nullable();
            $table->string('profile_photo_path', 2048)->nullable();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('empID')->unique();
            $table->json('nadlezne_osobe')->nullable();
            $table->json('pass_approvers')->nullable();
            $table->string('lastName', 100);
            $table->string('firstName', 100);
            $table->boolean('Active')->default(true);
            $table->timestamps();
        });

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->dateTime('entry_time')->nullable();
            $table->dateTime('effective_start')->nullable();
            $table->dateTime('exit_time')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_overtimes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->constrained('attendance_records')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('work_date');
            $table->integer('overtime_minutes');
            $table->string('status', 20)->default('pending');
            $table->foreignId('approved_by_user_id')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by_user_id')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();
            $table->unique('attendance_record_id');
        });

        Schema::create('attendance_stimulations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_record_id')->unique()->constrained('attendance_records')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('work_date');
            $table->integer('minutes');
            $table->timestamps();
        });

        Schema::create('overtime_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('usage_date');
            $table->integer('minutes_used');
            $table->string('usage_type', 50);
            $table->text('note')->nullable();
            $table->foreignId('created_by_user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('overtime_usage_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('overtime_usage_id')->constrained('overtime_usages')->cascadeOnDelete();
            $table->foreignId('attendance_overtime_id')->constrained('attendance_overtimes')->cascadeOnDelete();
            $table->integer('minutes_allocated');
            $table->timestamps();
        });
    }
}
