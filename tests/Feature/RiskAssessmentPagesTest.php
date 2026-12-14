<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskDepartmentAccess;
use App\Models\RiskItem;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RiskAssessmentPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('risk_department_access');
        Schema::dropIfExists('risk_items');
        Schema::dropIfExists('risk_assessments');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_guest_is_redirected_from_risk_pages(): void
    {
        $this->get(route('rizici.index'))->assertRedirect(route('login'));
    }

    public function test_non_admin_is_forbidden(): void
    {
        $user = User::factory()->create([
            'isadmin' => false,
            'is_admin' => false,
            'funkcija' => 'Šef PPZ',
        ]);

        $this->actingAs($user)->get(route('rizici.index'))->assertForbidden();
    }

    public function test_admin_can_open_a_unique_year_and_see_departments(): void
    {
        $admin = User::factory()->create([
            'isadmin' => true,
            'funkcija' => 'HR',
        ]);

        $alpha = Department::query()->create(['name' => 'Alfa']);
        $beta = Department::query()->create(['name' => 'Beta']);
        Department::query()->create(['name' => 'Centa']);

        $this->actingAs($admin)
            ->post(route('rizici.store'), ['year' => 2031])
            ->assertRedirect();

        $assessment = RiskAssessment::query()->where('year', 2031)->firstOrFail();
        $this->assertSame(RiskAssessment::STATUS_DRAFT, $assessment->status);

        $this->makeItem($assessment, $alpha, $admin, 1, 1);
        $this->makeItem($assessment, $alpha, $admin, 5, 5);
        $this->makeItem($assessment, $beta, $admin, 2, 3);

        $this->actingAs($admin)
            ->post(route('rizici.store'), ['year' => 2031])
            ->assertSessionHasErrors('year');

        $this->actingAs($admin)
            ->get(route('rizici.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rizici/Index')
                ->where('assessments.0.year', 2031)
                ->where('assessments.0.status_label', 'nacrt')
                ->where('assessments.0.risk_count', 3)
            );

        $this->actingAs($admin)
            ->get(route('rizici.show', $assessment))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rizici/Show')
                ->where('assessment.year', 2031)
                ->where('departments.0.name', 'Alfa')
                ->where('departments.0.risk_count', 2)
                ->where('departments.0.highest_rating', 'VVR')
                ->where('departments.1.name', 'Beta')
                ->where('departments.1.risk_count', 1)
                ->where('departments.1.highest_rating', 'SR')
                ->where('departments.2.name', 'Centa')
                ->where('departments.2.risk_count', 0)
                ->where('departments.2.highest_rating', null)
            );
    }

    public function test_index_dashboard_summarises_selected_year(): void
    {
        $admin = User::factory()->create(['isadmin' => true, 'funkcija' => 'IT']);
        $alpha = Department::query()->create(['name' => 'Alfa']);
        $beta = Department::query()->create(['name' => 'Beta']);
        Department::query()->create(['name' => 'Centa']);

        $old = RiskAssessment::query()->create(['year' => 2030, 'status' => RiskAssessment::STATUS_APPROVED]);
        $current = RiskAssessment::query()->create(['year' => 2031, 'status' => RiskAssessment::STATUS_DRAFT]);

        $this->makeItem($old, $alpha, $admin, 5, 5);
        $this->makeItem($current, $alpha, $admin, 1, 1); // NR
        $this->makeItem($current, $alpha, $admin, 5, 5); // VVR 25
        $this->makeItem($current, $beta, $admin, 4, 3);  // VR 12
        $this->makeItem($current, $beta, $admin, 2, 3);  // SR 6

        $this->actingAs($admin)
            ->get(route('rizici.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rizici/Index')
                ->where('dashboard.assessment.year', 2031)
                ->where('dashboard.kpi.total', 4)
                ->where('dashboard.kpi.critical', 2)
                ->where('dashboard.kpi.very_high', 1)
                ->where('dashboard.kpi.departments_with_risks', 2)
                ->where('dashboard.kpi.departments_total', 3)
                ->where('dashboard.by_rating', ['NR' => 1, 'SR' => 1, 'VR' => 1, 'VVR' => 1])
                ->where('dashboard.matrix.5.5', 1)
                ->where('dashboard.by_standard.0', ['standard' => 'ISO 9001', 'total' => 4])
                ->has('dashboard.top', 3)
                ->where('dashboard.top.0.rating', 'VVR')
                ->where('dashboard.top.0.department', 'Alfa')
                ->where('dashboard.top.1.rating', 'VR')
                ->where('dashboard.top.2.rating', 'SR')
                ->where('dashboard.by_department.0.name', 'Alfa')
                ->where('dashboard.by_department.0.critical', 1)
                ->where('dashboard.by_department.2.name', 'Centa')
                ->where('dashboard.by_department.2.total', 0)
            );

        $this->actingAs($admin)
            ->get(route('rizici.index', ['godina' => 2030]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('dashboard.assessment.year', 2030)
                ->where('dashboard.kpi.total', 1)
                ->where('assessments.1.status_label', 'odobreno'));
    }

    public function test_index_without_assessments_has_no_dashboard(): void
    {
        $admin = User::factory()->create(['isadmin' => true, 'funkcija' => 'IT']);

        $this->actingAs($admin)
            ->get(route('rizici.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('dashboard', null)->has('assessments', 0));
    }

    public function test_szoi_chief_manages_risk_assessment_and_department_users_do_not(): void
    {
        $department = Department::query()->create(['name' => 'Alfa']);
        $szoi = User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Šef službe za SZOI']);

        $this->actingAs($szoi)
            ->get(route('rizici.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('rizici.can_manage', true)
                ->where('rizici.can_settings', true)
                ->where('rizici.has_department_access', true));

        $this->actingAs($szoi)->post(route('rizici.store'), ['year' => 2032])->assertRedirect();
        $assessment = RiskAssessment::query()->where('year', 2032)->firstOrFail();

        $this->actingAs($szoi)->get(route('rizici.show', $assessment))->assertOk();
        $this->actingAs($szoi)->get(route('rizici.odjel', [$assessment, $department]))->assertOk();

        // Korisnik s pravom Unos na odjel ne ulazi u Procjenu rizika.
        $owner = User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Radnik']);
        RiskDepartmentAccess::query()->create(['user_id' => $owner->id, 'department_id' => $department->id, 'level' => 'write']);

        $this->actingAs($owner)->get(route('rizici.index'))->assertForbidden();
        $this->actingAs($owner)->get(route('rizici.show', $assessment))->assertForbidden();
        $this->actingAs($owner)->get(route('rizici.odjel', [$assessment, $department]))->assertForbidden();
        $this->actingAs($owner)->post(route('rizici.odobri', $assessment))->assertForbidden();

        $ppz = User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Šef PPZ']);
        $this->actingAs($ppz)->get(route('rizici.show', $assessment))->assertForbidden();
    }

    public function test_home_page_flags_for_risk_card(): void
    {
        $department = Department::query()->create(['name' => 'Alfa']);
        $admin = User::factory()->create(['isadmin' => true, 'funkcija' => 'IT']);
        $owner = User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Radnik']);
        RiskDepartmentAccess::query()->create(['user_id' => $owner->id, 'department_id' => $department->id, 'level' => 'read']);
        $ppz = User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Šef PPZ']);

        $this->actingAs($admin)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('rizici.can_manage', true)->where('rizici.has_department_access', true));

        $this->actingAs($owner)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('rizici.can_manage', false)->where('rizici.can_settings', false)->where('rizici.has_department_access', true));

        $this->actingAs($ppz)->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('rizici.can_manage', false)->where('rizici.has_department_access', false));
    }

    private function makeItem(RiskAssessment $assessment, Department $department, User $user, int $probability, int $impact): void
    {
        RiskItem::query()->create([
            'risk_assessment_id' => $assessment->id,
            'department_id' => $department->id,
            'standard' => 'ISO 9001',
            'process' => 'Proces',
            'risk_description' => 'Opis',
            'probability' => $probability,
            'impact' => $impact,
            'has_opportunity' => false,
            'created_by' => $user->id,
        ]);
    }

    private function createMinimalSchema(): void
    {
        Schema::dropIfExists('risk_department_access');
        Schema::dropIfExists('risk_items');
        Schema::dropIfExists('risk_assessments');
        Schema::dropIfExists('departments');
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
