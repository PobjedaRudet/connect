<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskDepartmentAccess;
use App\Models\RiskItem;
use App\Models\RiskProcess;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RiskDepartmentEntryTest extends TestCase
{
    private Department $alfa;

    private Department $beta;

    private RiskAssessment $draft;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();

        $this->alfa = Department::query()->create(['name' => 'Alfa']);
        $this->beta = Department::query()->create(['name' => 'Beta']);
        RiskProcess::query()->create(['name' => 'Nabavka', 'department_id' => $this->alfa->id]);
        RiskProcess::query()->create(['name' => 'Samo Beta', 'department_id' => $this->beta->id]);
        $this->draft = RiskAssessment::query()->create(['year' => 2031, 'status' => RiskAssessment::STATUS_DRAFT]);
    }

    protected function tearDown(): void
    {
        foreach (['risk_department_access', 'risk_items', 'risk_processes', 'risk_assessments', 'departments', 'sessions', 'password_reset_tokens', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_user_without_access_is_forbidden(): void
    {
        $user = $this->userWith([]);

        $this->get(route('rizici.unos.index'))->assertRedirect(route('login'));
        $this->actingAs($user)->get(route('rizici.unos.index'))->assertForbidden();
        $this->actingAs($user)->get(route('rizici.unos.odjel', [$this->draft, $this->alfa]))->assertForbidden();
    }

    public function test_read_user_sees_own_department_only_and_cannot_change(): void
    {
        $user = $this->userWith([$this->alfa->id => 'read']);
        $item = $this->makeItem($this->alfa, $user);

        $this->actingAs($user)
            ->get(route('rizici.unos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rizici/Unos/Index')
                ->where('assessment.year', 2031)
                ->has('departments', 1)
                ->where('departments.0.name', 'Alfa')
                ->where('departments.0.level', 'read')
                ->where('departments.0.total', 1));

        $this->actingAs($user)
            ->get(route('rizici.unos.odjel', [$this->draft, $this->alfa]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rizici/Odjel')
                ->where('can_write', false)
                ->where('routes.edit', 'rizici.unos.edit')
                ->has('items', 1));

        $this->actingAs($user)->get(route('rizici.unos.odjel', [$this->draft, $this->beta]))->assertForbidden();
        $this->actingAs($user)->get(route('rizici.unos.create', [$this->draft, $this->alfa]))->assertForbidden();
        $this->actingAs($user)->post(route('rizici.unos.store', [$this->draft, $this->alfa]), $this->payload())->assertForbidden();
        $this->actingAs($user)->put(route('rizici.unos.update', [$this->draft, $this->alfa, $item]), $this->payload())->assertForbidden();
        $this->actingAs($user)->delete(route('rizici.unos.destroy', [$this->draft, $this->alfa, $item]))->assertForbidden();

        $this->assertSame(1, RiskItem::query()->count());
    }

    public function test_write_user_manages_own_department_in_draft_year(): void
    {
        $user = $this->userWith([$this->alfa->id => 'write']);

        $this->actingAs($user)
            ->get(route('rizici.unos.odjel', [$this->draft, $this->alfa]))
            ->assertInertia(fn (Assert $page) => $page->where('can_write', true)->where('back.label', 'Moji odjeli'));

        $this->actingAs($user)
            ->get(route('rizici.unos.create', [$this->draft, $this->alfa]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rizici/Zapisnik')
                ->where('processes', ['Nabavka'])
                ->where('routes.store', 'rizici.unos.store'));

        $this->actingAs($user)
            ->post(route('rizici.unos.store', [$this->draft, $this->alfa]), $this->payload())
            ->assertRedirect(route('rizici.unos.odjel', [$this->draft, $this->alfa]));

        $item = RiskItem::query()->firstOrFail();
        $this->assertSame($user->id, (int) $item->created_by);

        $this->actingAs($user)
            ->put(route('rizici.unos.update', [$this->draft, $this->alfa, $item]), $this->payload(['probability' => 5, 'impact' => 5]))
            ->assertRedirect(route('rizici.unos.odjel', [$this->draft, $this->alfa]));
        $this->assertSame('VVR', $item->fresh()->rating);

        // Proces drugog odjela se odbija.
        $this->actingAs($user)
            ->post(route('rizici.unos.store', [$this->draft, $this->alfa]), $this->payload(['process' => 'Samo Beta']))
            ->assertSessionHasErrors('process');

        // Tuđi odjel.
        $this->actingAs($user)
            ->post(route('rizici.unos.store', [$this->draft, $this->beta]), $this->payload(['department_id' => $this->beta->id, 'process' => 'Samo Beta']))
            ->assertForbidden();

        $this->actingAs($user)
            ->delete(route('rizici.unos.destroy', [$this->draft, $this->alfa, $item]))
            ->assertRedirect(route('rizici.unos.odjel', [$this->draft, $this->alfa]));
        $this->assertSame(0, RiskItem::query()->count());
    }

    public function test_approved_year_is_read_only_even_for_write_user(): void
    {
        $user = $this->userWith([$this->alfa->id => 'write']);
        $approved = RiskAssessment::query()->create(['year' => 2030, 'status' => RiskAssessment::STATUS_APPROVED]);
        $item = $this->makeItem($this->alfa, $user, $approved);

        $this->actingAs($user)
            ->get(route('rizici.unos.odjel', [$approved, $this->alfa]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can_write', false));

        $this->actingAs($user)->get(route('rizici.unos.create', [$approved, $this->alfa]))->assertForbidden();
        $this->actingAs($user)->post(route('rizici.unos.store', [$approved, $this->alfa]), $this->payload())->assertForbidden();
        $this->actingAs($user)->put(route('rizici.unos.update', [$approved, $this->alfa, $item]), $this->payload())->assertForbidden();
        $this->actingAs($user)->delete(route('rizici.unos.destroy', [$approved, $this->alfa, $item]))->assertForbidden();
    }

    public function test_default_year_is_latest_draft_and_message_when_no_year(): void
    {
        $user = $this->userWith([$this->alfa->id => 'read']);
        RiskAssessment::query()->create(['year' => 2032, 'status' => RiskAssessment::STATUS_APPROVED]);

        $this->actingAs($user)->get(route('rizici.unos.index'))
            ->assertInertia(fn (Assert $page) => $page->where('assessment.year', 2031)->has('assessments', 2));

        $this->actingAs($user)->get(route('rizici.unos.index', ['godina' => 2032]))
            ->assertInertia(fn (Assert $page) => $page->where('assessment.year', 2032)->where('assessment.editable', false));

        RiskAssessment::query()->delete();
        $this->actingAs($user)->get(route('rizici.unos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('assessment', null)->has('departments', 1));
    }

    public function test_department_user_still_cannot_open_risk_assessment(): void
    {
        $user = $this->userWith([$this->alfa->id => 'write']);

        $this->actingAs($user)->get(route('rizici.index'))->assertForbidden();
        $this->actingAs($user)->get(route('rizici.odjel', [$this->draft, $this->alfa]))->assertForbidden();
        $this->actingAs($user)->post(route('rizici.items.store', [$this->draft, $this->alfa]), $this->payload())->assertForbidden();
    }

    public function test_manager_sees_all_departments(): void
    {
        foreach ([
            User::factory()->create(['isadmin' => true, 'funkcija' => 'IT']),
            User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Šef službe za SZOI']),
        ] as $manager) {
            $this->actingAs($manager)
                ->get(route('rizici.unos.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('departments', 2)
                    ->where('departments.0.level', 'write')
                    ->where('departments.1.level', 'write')
                    ->where('is_manager', true));

            $this->actingAs($manager)->get(route('rizici.unos.odjel', [$this->draft, $this->beta]))
                ->assertInertia(fn (Assert $page) => $page->where('can_write', true));
        }
    }

    public function test_manager_page_keeps_its_own_routes(): void
    {
        $admin = User::factory()->create(['isadmin' => true, 'funkcija' => 'IT']);

        $this->actingAs($admin)
            ->get(route('rizici.odjel', [$this->draft, $this->alfa]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('routes.edit', 'rizici.items.edit')
                ->where('can_write', true)
                ->where('back.url', route('rizici.show', $this->draft)));
    }

    /**
     * @param  array<int, string>  $levels
     */
    private function userWith(array $levels): User
    {
        $user = User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Radnik']);
        foreach ($levels as $departmentId => $level) {
            RiskDepartmentAccess::query()->create(['user_id' => $user->id, 'department_id' => $departmentId, 'level' => $level]);
        }

        return $user;
    }

    private function makeItem(Department $department, User $user, ?RiskAssessment $assessment = null): RiskItem
    {
        return RiskItem::query()->create([
            'risk_assessment_id' => ($assessment ?? $this->draft)->id,
            'department_id' => $department->id,
            'standard' => 'ISO 9001',
            'process' => 'Nabavka',
            'risk_description' => 'Opis',
            'probability' => 1,
            'impact' => 1,
            'has_opportunity' => false,
            'created_by' => $user->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'department_id' => $this->alfa->id,
            'standard' => 'ISO 9001',
            'process' => 'Nabavka',
            'risk_description' => 'Kašnjenje isporuke',
            'probability' => 3,
            'impact' => 3,
            'has_opportunity' => false,
            'opportunity_action' => null,
            'planned_measures' => null,
            'responsible_function' => null,
            ...$overrides,
        ];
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
