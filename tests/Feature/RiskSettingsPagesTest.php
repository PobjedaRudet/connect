<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskItem;
use App\Models\RiskProcess;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RiskSettingsPagesTest extends TestCase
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

    public function test_only_admin_and_szoi_chief_can_open_settings(): void
    {
        $this->get(route('rizici.postavke.index'))->assertRedirect(route('login'));

        $ppz = User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Šef PPZ']);
        $this->actingAs($ppz)->get(route('rizici.postavke.index'))->assertForbidden();
        $this->actingAs($ppz)->post(route('rizici.postavke.procesi.store'), ['name' => 'X', 'department_id' => 1])->assertForbidden();
        $this->assertSame(0, RiskProcess::query()->count());

        $szoi = User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Šef službe za SZOI']);
        $this->actingAs($szoi)
            ->get(route('rizici.postavke.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Rizici/Postavke'));

        $admin = User::factory()->create(['isadmin' => true, 'funkcija' => 'IT']);
        $this->actingAs($admin)->get(route('rizici.postavke.index'))->assertOk();
    }

    public function test_nav_flag_for_settings_is_computed_on_server(): void
    {
        $admin = User::factory()->create(['isadmin' => true, 'is_admin' => false, 'funkcija' => 'IT']);
        $this->actingAs($admin)->get(route('rizici.index'))
            ->assertInertia(fn (Assert $page) => $page->where('rizici.can_settings', true));

        $szoi = $this->szoi();
        $this->actingAs($szoi)->get(route('rizici.postavke.index'))
            ->assertInertia(fn (Assert $page) => $page->where('rizici.can_settings', true));

        $other = User::factory()->create(['isadmin' => true, 'funkcija' => 'HR']);
        $other->forceFill(['isadmin' => false])->save();
        $this->actingAs($other->fresh())->get(route('rizici.postavke.index'))->assertForbidden();
    }

    public function test_settings_route_is_not_taken_by_assessment_binding(): void
    {
        $admin = User::factory()->create(['isadmin' => true, 'funkcija' => 'IT']);

        $this->actingAs($admin)
            ->get('/rizici/postavke')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Rizici/Postavke'));
    }

    public function test_process_can_be_added_per_department_validated_and_listed_with_usage(): void
    {
        $szoi = $this->szoi();
        $alfa = Department::query()->create(['name' => 'Alfa']);
        $beta = Department::query()->create(['name' => 'Beta']);

        $this->actingAs($szoi)
            ->post(route('rizici.postavke.procesi.store'), ['name' => '  Nabavka   materijala ', 'department_id' => $alfa->id])
            ->assertRedirect(route('rizici.postavke.index'));

        $this->assertSame(['Nabavka materijala'], RiskProcess::namesForDepartment($alfa->id));

        // Isti naziv u istom odjelu nije dozvoljen, u drugom odjelu jeste.
        $this->actingAs($szoi)
            ->post(route('rizici.postavke.procesi.store'), ['name' => 'Nabavka materijala', 'department_id' => $alfa->id])
            ->assertSessionHasErrors('name');
        $this->actingAs($szoi)
            ->post(route('rizici.postavke.procesi.store'), ['name' => 'Nabavka materijala', 'department_id' => $beta->id])
            ->assertSessionHasNoErrors();

        $this->actingAs($szoi)
            ->post(route('rizici.postavke.procesi.store'), ['name' => 'Bez odjela'])
            ->assertSessionHasErrors('department_id');
        $this->actingAs($szoi)
            ->post(route('rizici.postavke.procesi.store'), ['name' => 'Pogrešan odjel', 'department_id' => 999])
            ->assertSessionHasErrors('department_id');
        $this->actingAs($szoi)
            ->post(route('rizici.postavke.procesi.store'), ['name' => '   ', 'department_id' => $alfa->id])
            ->assertSessionHasErrors('name');

        $this->assertSame(2, RiskProcess::query()->count());

        [$assessment] = $this->assessmentWithDepartment(RiskAssessment::STATUS_DRAFT, 2031, $alfa);
        $this->makeItem($assessment, $alfa, $szoi, 'Nabavka materijala');

        $this->actingAs($szoi)
            ->get(route('rizici.postavke.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('processes', 2)
                ->has('departments', 2)
                ->where('processes.0.department_name', 'Alfa')
                ->where('processes.0.items_count', 1)
                ->where('processes.1.department_name', 'Beta')
                ->where('processes.1.items_count', 0));
    }

    public function test_rename_updates_draft_items_of_same_department_only(): void
    {
        $szoi = $this->szoi();
        $alfa = Department::query()->create(['name' => 'Alfa']);
        $beta = Department::query()->create(['name' => 'Beta']);
        $process = RiskProcess::query()->create(['name' => 'Staro', 'department_id' => $alfa->id]);
        RiskProcess::query()->create(['name' => 'Drugo', 'department_id' => $alfa->id]);

        [$draft] = $this->assessmentWithDepartment(RiskAssessment::STATUS_DRAFT, 2031, $alfa);
        [$approved] = $this->assessmentWithDepartment(RiskAssessment::STATUS_APPROVED, 2030, $alfa);

        $draftItem = $this->makeItem($draft, $alfa, $szoi, 'Staro');
        $approvedItem = $this->makeItem($approved, $alfa, $szoi, 'Staro');
        $otherDepartmentItem = $this->makeItem($draft, $beta, $szoi, 'Staro');

        $this->actingAs($szoi)
            ->put(route('rizici.postavke.procesi.update', $process), ['name' => 'Drugo', 'department_id' => $alfa->id])
            ->assertSessionHasErrors('name');

        $this->actingAs($szoi)
            ->put(route('rizici.postavke.procesi.update', $process), ['name' => 'Novo', 'department_id' => $alfa->id])
            ->assertRedirect(route('rizici.postavke.index'));

        $this->assertSame('Novo', $process->fresh()->name);
        $this->assertSame('Novo', $draftItem->fresh()->process);
        $this->assertSame('Staro', $approvedItem->fresh()->process);
        $this->assertSame('Staro', $otherDepartmentItem->fresh()->process);

        // Premještanje u drugi odjel ne mijenja postojeće zapise.
        $this->actingAs($szoi)
            ->put(route('rizici.postavke.procesi.update', $process), ['name' => 'Premješten', 'department_id' => $beta->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($beta->id, (int) $process->fresh()->department_id);
        $this->assertSame('Novo', $draftItem->fresh()->process);
    }

    public function test_delete_keeps_existing_items(): void
    {
        $szoi = $this->szoi();
        [$assessment, $department] = $this->assessmentWithDepartment();
        $process = RiskProcess::query()->create(['name' => 'Za brisanje', 'department_id' => $department->id]);
        $item = $this->makeItem($assessment, $department, $szoi, 'Za brisanje');

        $this->actingAs($szoi)
            ->delete(route('rizici.postavke.procesi.destroy', $process))
            ->assertRedirect(route('rizici.postavke.index'));

        $this->assertSame(0, RiskProcess::query()->count());
        $this->assertSame('Za brisanje', $item->fresh()->process);
    }

    private function szoi(): User
    {
        return User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Šef službe za SZOI']);
    }

    /**
     * @return array{0: RiskAssessment, 1: Department}
     */
    private function assessmentWithDepartment(string $status = RiskAssessment::STATUS_DRAFT, int $year = 2031, ?Department $department = null): array
    {
        $department ??= Department::query()->create(['name' => 'Alfa']);
        $assessment = RiskAssessment::query()->create(['year' => $year, 'status' => $status]);

        return [$assessment, $department];
    }

    private function makeItem(RiskAssessment $assessment, Department $department, User $user, string $process): RiskItem
    {
        return RiskItem::query()->create([
            'risk_assessment_id' => $assessment->id,
            'department_id' => $department->id,
            'standard' => 'ISO 9001',
            'process' => $process,
            'risk_description' => 'Opis',
            'probability' => 1,
            'impact' => 1,
            'has_opportunity' => false,
            'created_by' => $user->id,
        ]);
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
