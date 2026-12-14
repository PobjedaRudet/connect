<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\RiskDepartmentAccess;
use App\Models\User;
use App\Services\RiskAccess;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RiskAccessSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
    }

    protected function tearDown(): void
    {
        foreach (['risk_department_access', 'risk_items', 'risk_processes', 'risk_assessments', 'departments', 'sessions', 'password_reset_tokens', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_only_admin_and_szoi_chief_manage_access(): void
    {
        $department = Department::query()->create(['name' => 'Alfa']);
        $target = User::factory()->create(['funkcija' => 'Radnik']);
        $access = RiskDepartmentAccess::query()->create(['user_id' => $target->id, 'department_id' => $department->id, 'level' => 'read']);
        $payload = ['user_id' => $target->id, 'department_ids' => [$department->id], 'level' => 'write'];

        $this->post(route('rizici.postavke.pristup.store'), $payload)->assertRedirect(route('login'));

        $ppz = User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Šef PPZ']);
        $this->actingAs($ppz)->post(route('rizici.postavke.pristup.store'), $payload)->assertForbidden();
        $this->actingAs($ppz)->put(route('rizici.postavke.pristup.update', $access), ['level' => 'write'])->assertForbidden();
        $this->actingAs($ppz)->delete(route('rizici.postavke.pristup.destroy', $access))->assertForbidden();
        $this->assertSame('read', $access->fresh()->level);

        foreach ([$this->szoi(), User::factory()->create(['isadmin' => true, 'funkcija' => 'IT'])] as $manager) {
            $this->actingAs($manager)
                ->get(route('rizici.postavke.index', ['tab' => 'pristup']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Rizici/Postavke')
                    ->has('accesses', 1)
                    ->where('accesses.0.user_name', $target->name)
                    ->where('accesses.0.department_name', 'Alfa')
                    ->where('accesses.0.level', 'read')
                    ->has('users.0', fn (Assert $user) => $user->hasAll(['id', 'name', 'funkcija'])->missing('email')));
        }
    }

    public function test_add_for_many_departments_and_repeat_updates_level(): void
    {
        $szoi = $this->szoi();
        $alfa = Department::query()->create(['name' => 'Alfa']);
        $beta = Department::query()->create(['name' => 'Beta']);
        $target = User::factory()->create(['funkcija' => 'Radnik']);

        $this->actingAs($szoi)
            ->post(route('rizici.postavke.pristup.store'), ['user_id' => $target->id, 'department_ids' => [$alfa->id, $beta->id], 'level' => 'read'])
            ->assertRedirect(route('rizici.postavke.index', ['tab' => 'pristup']));

        $this->assertSame(2, RiskDepartmentAccess::query()->count());
        $this->assertSame($szoi->id, (int) RiskDepartmentAccess::query()->first()->granted_by);

        $this->actingAs($szoi)
            ->post(route('rizici.postavke.pristup.store'), ['user_id' => $target->id, 'department_ids' => [$alfa->id], 'level' => 'write'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, RiskDepartmentAccess::query()->count());
        $this->assertSame('write', RiskDepartmentAccess::query()->where('department_id', $alfa->id)->value('level'));
        $this->assertSame('read', RiskDepartmentAccess::query()->where('department_id', $beta->id)->value('level'));
    }

    public function test_validation(): void
    {
        $szoi = $this->szoi();
        $alfa = Department::query()->create(['name' => 'Alfa']);
        $target = User::factory()->create();

        $this->actingAs($szoi)->post(route('rizici.postavke.pristup.store'), ['user_id' => 999, 'department_ids' => [$alfa->id], 'level' => 'read'])
            ->assertSessionHasErrors('user_id');
        $this->actingAs($szoi)->post(route('rizici.postavke.pristup.store'), ['user_id' => $target->id, 'department_ids' => [], 'level' => 'read'])
            ->assertSessionHasErrors('department_ids');
        $this->actingAs($szoi)->post(route('rizici.postavke.pristup.store'), ['user_id' => $target->id, 'department_ids' => [999], 'level' => 'read'])
            ->assertSessionHasErrors('department_ids.0');
        $this->actingAs($szoi)->post(route('rizici.postavke.pristup.store'), ['user_id' => $target->id, 'department_ids' => [$alfa->id], 'level' => 'admin'])
            ->assertSessionHasErrors('level');

        $this->assertSame(0, RiskDepartmentAccess::query()->count());
    }

    public function test_change_level_and_delete(): void
    {
        $szoi = $this->szoi();
        $alfa = Department::query()->create(['name' => 'Alfa']);
        $target = User::factory()->create();
        $access = RiskDepartmentAccess::query()->create(['user_id' => $target->id, 'department_id' => $alfa->id, 'level' => 'read']);

        $this->actingAs($szoi)->put(route('rizici.postavke.pristup.update', $access), ['level' => 'write'])
            ->assertRedirect(route('rizici.postavke.index', ['tab' => 'pristup']));
        $this->assertSame('write', $access->fresh()->level);

        $this->actingAs($szoi)->put(route('rizici.postavke.pristup.update', $access), ['level' => 'x'])
            ->assertSessionHasErrors('level');

        $this->actingAs($szoi)->delete(route('rizici.postavke.pristup.destroy', $access))
            ->assertRedirect(route('rizici.postavke.index', ['tab' => 'pristup']));
        $this->assertSame(0, RiskDepartmentAccess::query()->count());
    }

    public function test_risk_access_service_rules(): void
    {
        $alfa = Department::query()->create(['name' => 'Alfa']);
        $beta = Department::query()->create(['name' => 'Beta']);
        $gama = Department::query()->create(['name' => 'Gama']);

        $admin = User::factory()->create(['isadmin' => true, 'funkcija' => 'IT']);
        $szoi = $this->szoi();
        $user = User::factory()->create(['funkcija' => 'Radnik']);
        $nobody = User::factory()->create(['funkcija' => 'Radnik']);

        RiskDepartmentAccess::query()->create(['user_id' => $user->id, 'department_id' => $alfa->id, 'level' => 'write']);
        RiskDepartmentAccess::query()->create(['user_id' => $user->id, 'department_id' => $beta->id, 'level' => 'read']);

        $access = new RiskAccess();

        foreach ([$admin, $szoi] as $manager) {
            $this->assertTrue($access->isManager($manager));
            $this->assertSame([$alfa->id => 'write', $beta->id => 'write', $gama->id => 'write'], $access->departmentLevels($manager));
            $this->assertTrue($access->canWrite($manager, $gama->id));
        }

        $this->assertFalse($access->isManager($user));
        $this->assertSame([$alfa->id => 'write', $beta->id => 'read'], $access->departmentLevels($user));
        $this->assertTrue($access->canWrite($user, $alfa->id));
        $this->assertTrue($access->canRead($user, $beta->id));
        $this->assertFalse($access->canWrite($user, $beta->id));
        $this->assertFalse($access->canRead($user, $gama->id));
        $this->assertTrue($access->hasAnyDepartmentAccess($user));

        $this->assertSame([], $access->departmentLevels($nobody));
        $this->assertFalse($access->hasAnyDepartmentAccess($nobody));
        $this->assertFalse($access->isManager(null));
    }

    private function szoi(): User
    {
        return User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Šef službe za SZOI']);
    }

    private function createMinimalSchema(): void
    {
        foreach (['risk_department_access', 'risk_items', 'risk_processes', 'risk_assessments', 'departments', 'sessions', 'password_reset_tokens', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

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

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('risk_assessments', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->string('status')->default('draft');
            $table->unsignedBigInteger('prepared_by')->nullable();
            $table->timestamp('prepared_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('risk_processes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->nullable()->constrained('departments');
            $table->string('name');
            $table->unique(['department_id', 'name']);
            $table->timestamps();
        });

        Schema::create('risk_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_assessment_id')->constrained('risk_assessments')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments');
            $table->string('standard');
            $table->string('process');
            $table->text('risk_description');
            $table->unsignedTinyInteger('probability');
            $table->unsignedTinyInteger('impact');
            $table->string('rating', 3);
            $table->boolean('has_opportunity')->default(false);
            $table->text('opportunity_action')->nullable();
            $table->text('planned_measures')->nullable();
            $table->string('responsible_function')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('risk_department_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->string('level', 10);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'department_id']);
        });
    }
}
