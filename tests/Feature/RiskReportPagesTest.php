<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskItem;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

class RiskReportPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        Schema::dropIfExists('risk_items');
        Schema::dropIfExists('risk_assessments');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_guest_and_non_admin_cannot_open_or_change_the_report(): void
    {
        $assessment = $this->makeAssessment();

        $this->get(route('rizici.obrazac', $assessment))->assertRedirect(route('login'));
        $this->get(route('rizici.obrazac.docx', $assessment))->assertRedirect(route('login'));
        $this->post(route('rizici.odobri', $assessment))->assertRedirect(route('login'));

        $user = User::factory()->create([
            'isadmin' => false,
            'is_admin' => false,
            'funkcija' => 'Šef PPZ',
        ]);
        $assessment->update([
            'status' => RiskAssessment::STATUS_APPROVED,
            'approved_by' => $user->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('rizici.vrati', $assessment))
            ->assertForbidden();

        $this->assertSame(RiskAssessment::STATUS_APPROVED, $assessment->fresh()->status);
    }

    public function test_szoi_chief_can_open_and_approve_the_report(): void
    {
        $szoi = User::factory()->create(['isadmin' => false, 'is_admin' => false, 'funkcija' => 'Šef službe za SZOI']);
        $assessment = RiskAssessment::query()->create(['year' => 2033, 'status' => RiskAssessment::STATUS_DRAFT]);

        $this->actingAs($szoi)->get(route('rizici.obrazac', $assessment))->assertOk();
        $this->actingAs($szoi)
            ->post(route('rizici.odobri', $assessment))
            ->assertRedirect(route('rizici.obrazac', $assessment));

        $this->assertSame(RiskAssessment::STATUS_APPROVED, $assessment->fresh()->status);
        $this->assertSame($szoi->id, (int) $assessment->fresh()->approved_by);

        // Vraćanje u nacrt i dalje samo admin.
        $this->actingAs($szoi)->post(route('rizici.vrati', $assessment))->assertForbidden();
    }

    public function test_report_numbers_rows_by_standard_then_department_then_id(): void
    {
        $admin = $this->admin();
        $alfa = Department::query()->create(['name' => 'Alfa']);
        $beta = Department::query()->create(['name' => 'Beta']);
        $assessment = $this->makeAssessment();

        $this->makeItem($assessment, $alfa, $admin, [
            'process' => 'Prvi',
            'risk_description' => 'Rizik prvi',
            'probability' => 5,
            'impact' => 5,
            'planned_measures' => 'Mjera',
            'responsible_function' => 'Šef kvaliteta',
        ]);
        $this->makeItem($assessment, $beta, $admin, [
            'process' => 'Beta proces',
            'risk_description' => 'Rizik beta',
        ]);
        $this->makeItem($assessment, $alfa, $admin, [
            'process' => 'Drugi',
            'risk_description' => 'Rizik drugi',
        ]);
        $this->makeItem($assessment, $alfa, $admin, [
            'standard' => 'ISO 14001',
            'process' => 'Energija',
            'risk_description' => 'Potrošnja',
            'has_opportunity' => true,
            'opportunity_action' => 'Smanjiti potrošnju',
        ]);
        $this->makeItem($assessment, $beta, $admin, [
            'standard' => 'ISO 50001',
            'process' => 'Energetski',
            'risk_description' => 'Gubitak',
            'has_opportunity' => false,
            'opportunity_action' => 'Ne smije se vidjeti',
        ]);

        $this->actingAs($admin)
            ->get(route('rizici.obrazac', $assessment))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rizici/Obrazac')
                ->where('title', 'PROCJENA RIZIKA I PRILIKA "POBJEDA-RUDET" SA MJERAMA za 2031. godinu')
                ->where('groups.0.standard', 'ISO 9001')
                ->where('groups.0.rows.0.number', 1)
                ->where('groups.0.rows.0.department', 'Alfa')
                ->where('groups.0.rows.0.process', 'Prvi')
                ->where('groups.0.rows.0.risk', 'Rizik prvi')
                ->where('groups.0.rows.0.probability', 5)
                ->where('groups.0.rows.0.impact', 5)
                ->where('groups.0.rows.0.rating', 'VVR')
                ->where('groups.0.rows.0.opportunity', 'Ne')
                ->where('groups.0.rows.0.planned_measures', 'Mjera')
                ->where('groups.0.rows.0.responsible_function', 'Šef kvaliteta')
                ->where('groups.0.rows.1.number', 2)
                ->where('groups.0.rows.1.process', 'Drugi')
                ->where('groups.0.rows.2.number', 3)
                ->where('groups.0.rows.2.department', 'Beta')
                ->where('groups.1.standard', 'ISO 14001')
                ->where('groups.1.rows.0.number', 4)
                ->where('groups.1.rows.0.opportunity', 'Smanjiti potrošnju')
                ->where('groups.2.standard', 'ISO 45001')
                ->where('groups.2.rows', [])
                ->where('groups.3.standard', 'ISO 50001')
                ->where('groups.3.rows.0.number', 5)
                ->where('groups.3.rows.0.opportunity', 'Ne')
                ->where('prepared.name', null)
                ->where('approved.name', null)
                ->where('can_approve', true)
                ->where('can_revert', false)
            );
    }

    public function test_word_export_downloads_the_annual_form(): void
    {
        Carbon::setTestNow(Carbon::parse('2031-06-15 10:30:00'));

        $author = $this->admin('Autor Izvjestaja', 'Tehnolog');
        $approver = $this->admin('Odobravatelj Obrasca', 'Rukovodilac kvaliteta');
        $alfa = Department::query()->create(['name' => 'Alfa']);
        $beta = Department::query()->create(['name' => 'Beta']);
        $assessment = $this->makeAssessment();
        $assessment->update([
            'prepared_by' => $author->id,
            'prepared_at' => Carbon::parse('2031-01-10 08:00:00'),
        ]);

        $this->makeItem($assessment, $alfa, $author, [
            'process' => 'Prvi',
            'risk_description' => 'Rizik prvi',
            'probability' => 5,
            'impact' => 5,
            'planned_measures' => 'Mjera',
            'responsible_function' => 'Šef kvaliteta',
        ]);
        $this->makeItem($assessment, $beta, $author, [
            'process' => 'Beta proces',
            'risk_description' => 'Rizik beta',
        ]);
        $this->makeItem($assessment, $alfa, $author, [
            'process' => 'Drugi',
            'risk_description' => 'Rizik drugi',
        ]);
        $this->makeItem($assessment, $alfa, $author, [
            'standard' => 'ISO 14001',
            'process' => 'Energija',
            'risk_description' => 'Potrošnja',
            'has_opportunity' => true,
            'opportunity_action' => 'Smanjiti potrošnju',
        ]);
        $this->makeItem($assessment, $beta, $author, [
            'standard' => 'ISO 50001',
            'process' => 'Energetski',
            'risk_description' => 'Gubitak',
            'has_opportunity' => false,
            'opportunity_action' => 'Ne smije se vidjeti',
        ]);

        $response = $this->actingAs($author)->get(route('rizici.obrazac.docx', $assessment));
        $response->assertOk();
        $response->assertDownload('Obrazac-6.1.01.2-rizici-2031.docx');
        $response->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        );

        $xml = $this->documentXml($response);
        $this->assertStringContainsString('w:orient="landscape"', $xml);
        $this->assertMatchesRegularExpression('/w:w="1683[0-9.]+" w:h="1190[0-9.]+"/', $xml);
        $this->assertSame(1, substr_count($xml, 'w:tblHeader'));
        $this->assertStringNotContainsString('w:noWrap', $xml);
        $this->assertStringContainsString('Obrazac br. 6.1.01.2', $xml);
        $this->assertStringContainsString('PROCJENA RIZIKA I PRILIKA "POBJEDA-RUDET" SA MJERAMA za 2031. godinu', $xml);
        $this->assertStringContainsString('Ocjena (V×U)', $xml);
        $this->assertStringContainsString('5×5 VVR', $xml);
        $this->assertStringContainsString('Rizik prvi', $xml);
        $this->assertStringContainsString('Smanjiti potrošnju', $xml);
        $this->assertStringNotContainsString('Ne smije se vidjeti', $xml);
        $this->assertStringContainsString('Izradio', $xml);
        $this->assertStringContainsString('Autor Izvjestaja', $xml);
        $this->assertStringContainsString('Tehnolog', $xml);
        $this->assertStringContainsString('10.01.2031. 08:00', $xml);
        $this->assertStringContainsString('Odobrio', $xml);
        $this->assertStringNotContainsString('Odobravatelj Obrasca', $xml);

        $iso45001 = strpos($xml, 'ISO 45001');
        $empty = strpos($xml, 'Nema zapisa.');
        $iso50001 = strpos($xml, 'ISO 50001');
        $this->assertNotFalse($iso45001);
        $this->assertNotFalse($empty);
        $this->assertNotFalse($iso50001);
        $this->assertTrue($iso45001 < $empty && $empty < $iso50001);
        $this->assertTrue(strpos($xml, 'Rizik prvi') < strpos($xml, 'Rizik drugi'));
        $this->assertTrue(strpos($xml, 'Rizik drugi') < strpos($xml, 'Rizik beta'));

        $this->assertSame(RiskAssessment::STATUS_DRAFT, $assessment->fresh()->status);

        $assessment->update([
            'status' => RiskAssessment::STATUS_APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => Carbon::parse('2031-06-15 10:30:00'),
        ]);

        $approved = $this->actingAs($author)->get(route('rizici.obrazac.docx', $assessment));
        $approvedXml = $this->documentXml($approved);
        $this->assertStringContainsString('Odobravatelj Obrasca', $approvedXml);
        $this->assertStringContainsString('Rukovodilac kvaliteta', $approvedXml);
        $this->assertStringContainsString('15.06.2031. 10:30', $approvedXml);
        $this->assertSame(RiskAssessment::STATUS_APPROVED, $assessment->fresh()->status);
    }

    public function test_approve_fills_empty_prepared_by_and_locks_the_year(): void
    {
        Carbon::setTestNow(Carbon::parse('2031-06-15 10:30:00'));

        $admin = $this->admin('Maja', 'Rukovodilac kvaliteta');
        $department = Department::query()->create(['name' => 'Alfa']);
        $assessment = $this->makeAssessment();

        $this->actingAs($admin)
            ->post(route('rizici.odobri', $assessment))
            ->assertRedirect(route('rizici.obrazac', $assessment));

        $assessment->refresh();
        $this->assertSame(RiskAssessment::STATUS_APPROVED, $assessment->status);
        $this->assertSame($admin->id, (int) $assessment->prepared_by);
        $this->assertSame($admin->id, (int) $assessment->approved_by);
        $this->assertSame('2031-06-15 10:30:00', $assessment->prepared_at->format('Y-m-d H:i:s'));
        $this->assertSame('2031-06-15 10:30:00', $assessment->approved_at->format('Y-m-d H:i:s'));

        $this->actingAs($admin)
            ->post(route('rizici.odobri', $assessment))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('rizici.obrazac', $assessment))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can_approve', false)
                ->where('can_revert', true)
                ->where('prepared.name', 'Maja')
                ->where('prepared.funkcija', 'Rukovodilac kvaliteta')
                ->where('prepared.at', '15.06.2031. 10:30')
                ->where('approved.name', 'Maja')
                ->where('approved.at', '15.06.2031. 10:30')
            );

        $this->actingAs($admin)
            ->get(route('rizici.odjel', [$assessment, $department]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('assessment.editable', false)
            );
    }

    public function test_approve_keeps_existing_prepared_by(): void
    {
        Carbon::setTestNow(Carbon::parse('2031-06-15 10:30:00'));

        $author = $this->admin('Autor', 'Tehnolog');
        $approver = $this->admin('Odobravatelj', 'HR');
        $preparedAt = Carbon::parse('2031-01-10 08:00:00');
        $assessment = $this->makeAssessment();
        $assessment->update([
            'prepared_by' => $author->id,
            'prepared_at' => $preparedAt,
        ]);

        $this->actingAs($approver)
            ->post(route('rizici.odobri', $assessment))
            ->assertRedirect(route('rizici.obrazac', $assessment));

        $assessment->refresh();
        $this->assertSame($author->id, (int) $assessment->prepared_by);
        $this->assertSame('2031-01-10 08:00:00', $assessment->prepared_at->format('Y-m-d H:i:s'));
        $this->assertSame($approver->id, (int) $assessment->approved_by);
        $this->assertSame('2031-06-15 10:30:00', $assessment->approved_at->format('Y-m-d H:i:s'));
    }

    public function test_revert_clears_approval_and_returns_draft(): void
    {
        $admin = $this->admin();
        $author = $this->admin('Autor', 'Tehnolog');
        $preparedAt = Carbon::parse('2031-01-10 08:00:00');
        $assessment = $this->makeAssessment(RiskAssessment::STATUS_APPROVED);
        $assessment->update([
            'prepared_by' => $author->id,
            'prepared_at' => $preparedAt,
            'approved_by' => $admin->id,
            'approved_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('rizici.vrati', $assessment))
            ->assertRedirect(route('rizici.obrazac', $assessment));

        $assessment->refresh();
        $this->assertSame(RiskAssessment::STATUS_DRAFT, $assessment->status);
        $this->assertNull($assessment->approved_by);
        $this->assertNull($assessment->approved_at);
        $this->assertSame($author->id, (int) $assessment->prepared_by);
        $this->assertSame('2031-01-10 08:00:00', $assessment->prepared_at->format('Y-m-d H:i:s'));

        $this->actingAs($admin)
            ->post(route('rizici.vrati', $assessment))
            ->assertForbidden();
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

    /**
     * @param  array<string, mixed>  $overrides
     */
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

    private function documentXml(TestResponse $response): string
    {
        $response->assertOk();

        $file = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($file) === true);

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertIsString($xml);

        return $xml;
    }

    private function createMinimalSchema(): void
    {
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
    }
}
