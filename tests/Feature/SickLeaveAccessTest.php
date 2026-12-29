<?php

namespace Tests\Feature;

use App\Models\AnnualLeaveDecision;
use App\Models\Employee;
use App\Models\SickLeave;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SickLeaveAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('sick_leaves');
        Schema::dropIfExists('annual_leave_usages');
        Schema::dropIfExists('annual_leave_decisions');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_hr_user_does_not_see_other_employees_sick_leave(): void
    {
        $hr = $this->makeHrUser();
        $other = Employee::create([
            'empID' => 1001,
            'firstName' => 'Tuđi',
            'lastName' => 'Radnik',
            'Active' => true,
            'nadlezne_osobe' => [],
        ]);

        $leave = SickLeave::create([
            'employee_id' => $other->id,
            'from' => '2026-03-01',
            'to' => '2026-03-05',
            'days' => 5,
            'status' => 'otvoreno',
            'document_number' => 'TUDI-1',
        ]);

        $this->actingAs($hr)
            ->get(route('hr.bolovanja'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HR/Bolovanja')
                ->where('rows', fn ($rows) => collect($rows)->every(
                    fn ($row) => (int) $row['id'] !== (int) $leave->id
                ))
            );
    }

    public function test_hr_user_sees_inactive_supervised_employee_sick_leave(): void
    {
        $hr = $this->makeHrUser();
        $supervised = Employee::create([
            'empID' => 1002,
            'firstName' => 'Neaktivan',
            'lastName' => 'Nadležni',
            'Active' => false,
            'nadlezne_osobe' => [$hr->id],
        ]);

        $leave = SickLeave::create([
            'employee_id' => $supervised->id,
            'from' => '2026-04-01',
            'to' => '2026-04-03',
            'days' => 3,
            'status' => 'otvoreno',
            'document_number' => 'NAD-1',
        ]);

        $this->actingAs($hr)
            ->get(route('hr.bolovanja'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HR/Bolovanja')
                ->has('rows', 1)
                ->where('rows.0.id', $leave->id)
                ->where('rows.0.employee_id', $supervised->id)
            );
    }

    public function test_hr_user_sees_decisions_of_inactive_supervised_employee_only(): void
    {
        $hr = $this->makeHrUser();
        $ids = [];
        foreach (['nadlezni' => [$hr->id], 'tudji' => []] as $key => $nadlezne) {
            $employee = Employee::create([
                'empID' => 1100 + count($ids),
                'firstName' => 'Neaktivan',
                'lastName' => $key,
                'Active' => false,
                'nadlezne_osobe' => $nadlezne,
            ]);
            $ids[$key] = AnnualLeaveDecision::create([
                'employee_id' => $employee->id,
                'year' => 2026,
                'part' => 'ljetni',
                'granted_days' => 10,
            ])->id;
        }

        $this->withoutVite();

        $this->actingAs($hr)
            ->get(route('hr.godisnji.rjesenja.lista'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HR/GodisnjiRjesenjaLista')
                ->has('decisions.data', 1)
                ->where('decisions.data.0.id', $ids['nadlezni'])
                ->where('decisions.data.0.can_edit', false)
            );
    }

    public function test_admin_sees_sick_leave_without_supervision(): void
    {
        $admin = User::factory()->create([
            'isadmin' => true,
            'funkcija' => null,
        ]);

        $employee = Employee::create([
            'empID' => 1003,
            'firstName' => 'Bilo',
            'lastName' => 'Ko',
            'Active' => true,
            'nadlezne_osobe' => [],
        ]);

        $leave = SickLeave::create([
            'employee_id' => $employee->id,
            'from' => '2026-05-01',
            'to' => '2026-05-02',
            'days' => 2,
            'status' => 'otvoreno',
            'document_number' => 'ADM-1',
        ]);

        $this->actingAs($admin)
            ->get(route('hr.bolovanja'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HR/Bolovanja')
                ->has('rows', 1)
                ->where('rows.0.id', $leave->id)
            );
    }

    public function test_sef_hr_sees_sick_leave_without_supervision(): void
    {
        $sefHr = User::factory()->create([
            'isadmin' => false,
            'funkcija' => 'Šef HR',
        ]);

        $employee = Employee::create([
            'empID' => 1004,
            'firstName' => 'Global',
            'lastName' => 'Pristup',
            'Active' => true,
            'nadlezne_osobe' => [],
        ]);

        $leave = SickLeave::create([
            'employee_id' => $employee->id,
            'from' => '2026-06-01',
            'to' => '2026-06-02',
            'days' => 2,
            'status' => 'otvoreno',
            'document_number' => 'SEF-1',
        ]);

        $this->actingAs($sefHr)
            ->get(route('hr.bolovanja'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HR/Bolovanja')
                ->has('rows', 1)
                ->where('rows.0.id', $leave->id)
            );
    }

    private function makeHrUser(): User
    {
        return User::factory()->create([
            'isadmin' => false,
            'funkcija' => 'HR',
        ]);
    }

    private function createMinimalSchema(): void
    {
        Schema::dropIfExists('sick_leaves');
        Schema::dropIfExists('annual_leave_usages');
        Schema::dropIfExists('annual_leave_decisions');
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
            $table->string('rfid_code', 50)->nullable();
            $table->json('nadlezne_osobe')->nullable();
            $table->json('pass_approvers')->nullable();
            $table->string('dept')->nullable();
            $table->string('email')->nullable();
            $table->string('lastName', 100);
            $table->string('firstName', 100);
            $table->string('middleName', 100)->nullable();
            $table->boolean('Active')->default(true);
            $table->timestamps();
        });

        Schema::create('annual_leave_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('part', 20)->default('ljetni');
            $table->string('decision_number', 50)->nullable();
            $table->date('decision_date')->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->decimal('granted_days', 5, 2)->default(0);
            $table->decimal('carried_over_days', 5, 2)->default(0);
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('annual_leave_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annual_leave_decision_id')->constrained()->cascadeOnDelete();
            $table->decimal('days', 5, 2);
        });

        Schema::create('sick_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('leave_id')->nullable();
            $table->date('from');
            $table->date('to');
            $table->unsignedSmallInteger('days')->nullable();
            $table->string('document_number', 50)->nullable();
            $table->date('document_date')->nullable();
            $table->string('doctor', 150)->nullable();
            $table->string('diagnosis_code', 50)->nullable();
            $table->text('note')->nullable();
            $table->string('attachment_path', 2048)->nullable();
            $table->string('status')->default('otvoreno');
            $table->foreignId('created_by_user_id')->nullable();
            $table->foreignId('approved_by_user_id')->nullable();
            $table->timestamps();
        });
    }
}
