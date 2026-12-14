<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskItem;
use App\Models\RiskProcess;
use App\Models\User;
use App\Services\RiskRating;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RiskItemPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();

        // Svaki odjel iz testa dobija iste procese u šifarniku.
        Department::created(function (Department $department): void {
            foreach (['Proces', 'Izmijenjen proces', 'Nabavka'] as $name) {
                RiskProcess::query()->create(['name' => $name, 'department_id' => $department->id]);
            }
        });
    }

    protected function tearDown(): void
    {
        Department::flushEventListeners();

        Schema::dropIfExists('risk_items');
        Schema::dropIfExists('risk_processes');
        Schema::dropIfExists('risk_assessments');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_guest_and_non_admin_cannot_open_department_risks(): void
    {
        $department = Department::query()->create(['name' => 'Alfa']);
        $assessment = $this->makeAssessment();

        $this->get(route('rizici.odjel', [$assessment, $department]))
            ->assertRedirect(route('login'));

        $user = User::factory()->create([
            'isadmin' => false,
            'is_admin' => false,
            'funkcija' => 'Šef PPZ',
        ]);

        $this->actingAs($user)
            ->get(route('rizici.odjel', [$assessment, $department]))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('rizici.items.store', [$assessment, $department]), $this->payload($department))
            ->assertForbidden();
    }

    public function test_szoi_chief_can_enter_risks(): void
    {
        $szoi = User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Šef službe za SZOI']);
        $department = Department::query()->create(['name' => 'Alfa']);
        $assessment = $this->makeAssessment();

        $this->actingAs($szoi)
            ->post(route('rizici.items.store', [$assessment, $department]), $this->payload($department))
            ->assertRedirect(route('rizici.odjel', [$assessment, $department]));

        $this->assertSame($szoi->id, (int) RiskItem::query()->firstOrFail()->created_by);
    }

    public function test_department_page_lists_risks(): void
    {
        $admin = $this->admin();
        $department = Department::query()->create(['name' => 'Alfa']);
        $assessment = $this->makeAssessment();

        $this->makeItem($assessment, $department, $admin, [
            'process' => 'Nabavka',
            'standard' => 'ISO 9001',
            'risk_description' => 'Kašnjenje isporuke',
            'probability' => 4,
            'impact' => 2,
            'responsible_function' => 'Šef nabave',
        ]);

        $this->actingAs($admin)
            ->get(route('rizici.odjel', [$assessment, $department]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rizici/Odjel')
                ->where('assessment.year', 2031)
                ->where('assessment.editable', true)
                ->where('department.name', 'Alfa')
                ->where('items.0.process', 'Nabavka')
                ->where('items.0.standard', 'ISO 9001')
                ->where('items.0.risk_description', 'Kašnjenje isporuke')
                ->where('items.0.probability', 4)
                ->where('items.0.impact', 2)
                ->where('items.0.rating', 'SR')
                ->where('items.0.has_opportunity', false)
                ->where('items.0.responsible_function', 'Šef nabave')
            );
    }

    public function test_store_rates_on_the_server_and_ignores_client_fields(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create(['isadmin' => true, 'funkcija' => 'HR']);
        $department = Department::query()->create(['name' => 'Alfa']);
        $assessment = $this->makeAssessment();

        $this->actingAs($admin)
            ->post(route('rizici.items.store', [$assessment, $department]), [
                ...$this->payload($department, [
                    'probability' => 4,
                    'impact' => 2,
                    'has_opportunity' => true,
                    'opportunity_action' => 'Uvesti kontrolu dobavljača',
                    'planned_measures' => 'Kvartalni pregled',
                    'responsible_function' => 'Šef nabave',
                ]),
                'rating' => 'VVR',
                'conclusion' => 'Pogrešan zaključak',
                'created_by' => $other->id,
            ])
            ->assertRedirect(route('rizici.odjel', [$assessment, $department]));

        $item = RiskItem::query()->firstOrFail();
        $this->assertSame('SR', $item->rating);
        $this->assertSame($admin->id, (int) $item->created_by);
        $this->assertSame($department->id, (int) $item->department_id);
        $this->assertSame($assessment->id, (int) $item->risk_assessment_id);
        $this->assertTrue($item->has_opportunity);
        $this->assertSame('Uvesti kontrolu dobavljača', $item->opportunity_action);
        $this->assertSame('Kvartalni pregled', $item->planned_measures);
        $this->assertSame('Šef nabave', $item->responsible_function);
    }

    public function test_store_rejects_invalid_item(): void
    {
        $admin = $this->admin();
        $department = Department::query()->create(['name' => 'Alfa']);
        $other = Department::query()->create(['name' => 'Beta']);
        $assessment = $this->makeAssessment();

        $this->actingAs($admin)
            ->post(route('rizici.items.store', [$assessment, $department]), $this->payload($department, [
                'standard' => 'ISO 9999',
            ]))
            ->assertSessionHasErrors('standard');

        $this->actingAs($admin)
            ->post(route('rizici.items.store', [$assessment, $department]), $this->payload($department, [
                'process' => '   ',
            ]))
            ->assertSessionHasErrors('process');

        $this->actingAs($admin)
            ->post(route('rizici.items.store', [$assessment, $department]), $this->payload($department, [
                'probability' => 6,
            ]))
            ->assertSessionHasErrors('probability');

        $this->actingAs($admin)
            ->post(route('rizici.items.store', [$assessment, $department]), $this->payload($department, [
                'has_opportunity' => true,
                'opportunity_action' => '   ',
            ]))
            ->assertSessionHasErrors('opportunity_action');

        $this->actingAs($admin)
            ->post(route('rizici.items.store', [$assessment, $department]), $this->payload($other))
            ->assertSessionHasErrors('department_id');

        $this->assertSame(0, RiskItem::query()->count());
    }

    public function test_update_keeps_author_and_recalculates_rating(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create(['isadmin' => true, 'funkcija' => 'HR']);
        $department = Department::query()->create(['name' => 'Alfa']);
        $assessment = $this->makeAssessment();
        $item = $this->makeItem($assessment, $department, $admin, [
            'has_opportunity' => true,
            'opportunity_action' => 'Stara aktivnost',
            'probability' => 4,
            'impact' => 2,
        ]);

        $this->actingAs($admin)
            ->put(route('rizici.items.update', [$assessment, $department, $item]), $this->payload($department, [
                'process' => 'Izmijenjen proces',
                'probability' => 5,
                'impact' => 4,
                'has_opportunity' => false,
                'opportunity_action' => 'Ne treba ostati',
                'rating' => 'NR',
                'conclusion' => 'Ignorisati',
                'created_by' => $other->id,
            ]))
            ->assertRedirect(route('rizici.odjel', [$assessment, $department]));

        $item->refresh();
        $this->assertSame('Izmijenjen proces', $item->process);
        $this->assertSame('VVR', $item->rating);
        $this->assertFalse($item->has_opportunity);
        $this->assertNull($item->opportunity_action);
        $this->assertSame($admin->id, (int) $item->created_by);
    }

    public function test_process_must_come_from_catalog_but_old_value_stays_editable(): void
    {
        $admin = $this->admin();
        $department = Department::query()->create(['name' => 'Alfa']);
        $assessment = $this->makeAssessment();

        $this->actingAs($admin)
            ->get(route('rizici.items.create', [$assessment, $department]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rizici/Zapisnik')
                ->where('processes', ['Izmijenjen proces', 'Nabavka', 'Proces']));

        $this->actingAs($admin)
            ->post(route('rizici.items.store', [$assessment, $department]), $this->payload($department, [
                'process' => 'Nepostojeći proces',
            ]))
            ->assertSessionHasErrors('process');
        $this->assertSame(0, RiskItem::query()->count());

        $item = $this->makeItem($assessment, $department, $admin, ['process' => 'Stari slobodni tekst']);

        $this->actingAs($admin)
            ->get(route('rizici.items.edit', [$assessment, $department, $item]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('processes', ['Izmijenjen proces', 'Nabavka', 'Proces', 'Stari slobodni tekst']));

        $this->actingAs($admin)
            ->put(route('rizici.items.update', [$assessment, $department, $item]), $this->payload($department, [
                'process' => 'Stari slobodni tekst',
                'probability' => 2,
            ]))
            ->assertRedirect(route('rizici.odjel', [$assessment, $department]));
        $this->assertSame(2, (int) $item->fresh()->probability);
    }

    public function test_only_processes_of_the_department_are_offered(): void
    {
        $admin = $this->admin();
        $department = Department::query()->create(['name' => 'Alfa']);
        $other = Department::query()->create(['name' => 'Beta']);
        RiskProcess::query()->create(['name' => 'Samo Beta', 'department_id' => $other->id]);
        RiskProcess::query()->create(['name' => 'Bez odjela', 'department_id' => null]);
        $assessment = $this->makeAssessment();

        $this->actingAs($admin)
            ->get(route('rizici.items.create', [$assessment, $department]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('processes', ['Izmijenjen proces', 'Nabavka', 'Proces']));

        $this->actingAs($admin)
            ->post(route('rizici.items.store', [$assessment, $department]), $this->payload($department, [
                'process' => 'Samo Beta',
            ]))
            ->assertSessionHasErrors('process');

        $this->actingAs($admin)
            ->post(route('rizici.items.store', [$assessment, $other]), $this->payload($other, [
                'process' => 'Samo Beta',
            ]))
            ->assertRedirect(route('rizici.odjel', [$assessment, $other]));
    }

    public function test_approved_assessment_rejects_changes(): void
    {
        $admin = $this->admin();
        $department = Department::query()->create(['name' => 'Alfa']);
        $assessment = $this->makeAssessment(RiskAssessment::STATUS_APPROVED);
        $item = $this->makeItem($assessment, $department, $admin);

        $this->actingAs($admin)
            ->post(route('rizici.items.store', [$assessment, $department]), $this->payload($department))
            ->assertForbidden();

        $this->actingAs($admin)
            ->put(route('rizici.items.update', [$assessment, $department, $item]), $this->payload($department, [
                'process' => 'Ne smije',
            ]))
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete(route('rizici.items.destroy', [$assessment, $department, $item]))
            ->assertForbidden();

        $this->assertSame(1, RiskItem::query()->count());
        $this->assertSame('Proces', $item->fresh()->process);
    }

    public function test_destroy_removes_draft_item(): void
    {
        $admin = $this->admin();
        $department = Department::query()->create(['name' => 'Alfa']);
        $assessment = $this->makeAssessment();
        $item = $this->makeItem($assessment, $department, $admin);

        $this->actingAs($admin)
            ->delete(route('rizici.items.destroy', [$assessment, $department, $item]))
            ->assertRedirect(route('rizici.odjel', [$assessment, $department]));

        $this->assertSame(0, RiskItem::query()->count());
    }

    public function test_item_outside_department_or_assessment_is_not_found(): void
    {
        $admin = $this->admin();
        $department = Department::query()->create(['name' => 'Alfa']);
        $otherDepartment = Department::query()->create(['name' => 'Beta']);
        $assessment = $this->makeAssessment();
        $otherAssessment = $this->makeAssessment(RiskAssessment::STATUS_DRAFT, 2032);
        $item = $this->makeItem($assessment, $department, $admin);

        $this->actingAs($admin)
            ->get(route('rizici.items.edit', [$assessment, $otherDepartment, $item]))
            ->assertNotFound();

        $this->actingAs($admin)
            ->put(route('rizici.items.update', [$otherAssessment, $department, $item]), $this->payload($department))
            ->assertNotFound();

        $this->actingAs($admin)
            ->delete(route('rizici.items.destroy', [$assessment, $otherDepartment, $item]))
            ->assertNotFound();

        $this->assertNotNull($item->fresh());
    }

    public function test_form_pages_receive_matrix_and_conclusions_from_service(): void
    {
        $admin = $this->admin('Maja', 'Rukovodilac kvaliteta');
        $department = Department::query()->create(['name' => 'Alfa']);
        $assessment = $this->makeAssessment();
        $rating = app(RiskRating::class);
        $conclusions = [];

        foreach ($rating->matrix()['ratings'] as $row) {
            foreach ($row as $code) {
                $conclusions[$code] = $rating->conclusion($code);
            }
        }

        $this->actingAs($admin)
            ->get(route('rizici.items.create', [$assessment, $department]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rizici/Zapisnik')
                ->where('item', null)
                ->where('assessment.year', 2031)
                ->where('department.name', 'Alfa')
                ->where('standards', $rating->standards())
                ->where('matrix.probabilities.1', $rating->probabilityLabels()[1])
                ->where('matrix.impacts.5', $rating->impactLabels()[5])
                ->where('matrix.ratings.1.1', 'NR')
                ->where('matrix.ratings.5.5', 'VVR')
                ->where('matrix.ratings.4.2', 'SR')
                ->where('conclusions', $conclusions)
                ->where('izradio.name', 'Maja')
                ->where('izradio.funkcija', 'Rukovodilac kvaliteta')
                ->where('izradio.date', now()->format('d.m.Y.'))
            );

        $author = User::factory()->create([
            'name' => 'Autor Zapisa',
            'isadmin' => true,
            'funkcija' => 'Tehnolog',
        ]);
        $item = $this->makeItem($assessment, $department, $author, [
            'probability' => 5,
            'impact' => 5,
        ]);

        $this->actingAs($admin)
            ->get(route('rizici.items.edit', [$assessment, $department, $item]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rizici/Zapisnik')
                ->where('item.process', 'Proces')
                ->where('item.probability', 5)
                ->where('item.impact', 5)
                ->where('izradio.name', 'Autor Zapisa')
                ->where('izradio.funkcija', 'Tehnolog')
                ->where('izradio.date', $item->created_at->timezone(config('app.timezone'))->format('d.m.Y.'))
            );
    }

    private function admin(string $name = 'Admin', string $funkcija = 'HR'): User
    {
        return User::factory()->create([
            'name' => $name,
            'isadmin' => true,
            'funkcija' => $funkcija,
        ]);
    }

    private function makeAssessment(string $status = RiskAssessment::STATUS_DRAFT, int $year = 2031): RiskAssessment
    {
        return RiskAssessment::query()->create([
            'year' => $year,
            'status' => $status,
        ]);
    }

    private function makeItem(RiskAssessment $assessment, Department $department, User $user, array $overrides = []): RiskItem
    {
        return RiskItem::query()->create([
            'risk_assessment_id' => $assessment->id,
            'department_id' => $department->id,
            'standard' => 'ISO 9001',
            'process' => 'Proces',
            'risk_description' => 'Opis',
            'probability' => 1,
            'impact' => 1,
            'has_opportunity' => false,
            'created_by' => $user->id,
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Department $department, array $overrides = []): array
    {
        return [
            'department_id' => $department->id,
            'standard' => 'ISO 14001',
            'process' => 'Proces',
            'risk_description' => 'Opis rizika',
            'probability' => 1,
            'impact' => 1,
            'has_opportunity' => false,
            'opportunity_action' => null,
            'planned_measures' => null,
            'responsible_function' => null,
            ...$overrides,
        ];
    }

    private function createMinimalSchema(): void
    {
        Schema::dropIfExists('risk_items');
        Schema::dropIfExists('risk_processes');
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
    }
}
