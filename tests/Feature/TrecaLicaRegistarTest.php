<?php

namespace Tests\Feature;

use App\Models\ExternalCompany;
use App\Models\ModuleSetting;
use App\Models\ThirdParty;
use App\Models\ThirdPartyAnnouncement;
use App\Models\ThirdPartyVehicle;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Modul Evidencija trećih lica — faza 1 (registar).
 */
class TrecaLicaRegistarTest extends TestCase
{
    private const MODULE_MIGRATIONS = [
        '2026_12_10_100000_create_external_companies_table.php',
        '2026_12_10_100001_create_third_party_announcements_table.php',
        '2026_12_10_100002_create_third_parties_table.php',
        '2026_12_10_100003_create_third_party_vehicles_table.php',
        '2026_12_10_100004_create_announcement_pivot_tables.php',
        '2026_12_10_100005_create_module_settings_table.php',
        // Faza 2: kartica lica čita obuke i posjete.
        '2026_12_10_200000_create_third_party_trainings_table.php',
        '2026_12_10_200001_create_third_party_visits_table.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
    }

    protected function tearDown(): void
    {
        foreach (array_reverse(self::MODULE_MIGRATIONS) as $file) {
            (require database_path('migrations/'.$file))->down();
        }

        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('treca-lica.najave.index'))->assertRedirect(route('login'));
    }

    public function test_user_without_ppz_funkcija_gets_403(): void
    {
        $user = User::factory()->create(['funkcija' => null, 'isadmin' => false]);
        $company = ExternalCompany::query()->create(['name' => 'Elektro d.o.o.']);

        $this->actingAs($user)->get(route('treca-lica.najave.index'))->assertForbidden();
        $this->actingAs($user)->get(route('treca-lica.firme.index'))->assertForbidden();
        $this->actingAs($user)
            ->post(route('treca-lica.najave.store'), $this->payload($company))
            ->assertForbidden();

        $kapija = User::factory()->create(['funkcija' => 'Kapija', 'isadmin' => false]);
        $this->actingAs($kapija)->get(route('treca-lica.najave.index'))->assertForbidden();

        $this->assertSame(0, ThirdPartyAnnouncement::query()->count());
    }

    public function test_ppz_can_create_announcement_with_persons_vehicles_and_scan(): void
    {
        Storage::fake('local');

        $user = $this->ppzUser();
        $company = ExternalCompany::query()->create(['name' => 'Elektro d.o.o.']);

        $payload = $this->payload($company);
        $payload['scan'] = UploadedFile::fake()->create('obrazac.pdf', 120, 'application/pdf');
        // prazan red iz tabele se ignoriše
        $payload['persons'][] = ['last_name' => '', 'first_name' => '', 'id_card_number' => ''];

        $response = $this->actingAs($user)->post(route('treca-lica.najave.store'), $payload);

        $announcement = ThirdPartyAnnouncement::query()->firstOrFail();
        $response->assertRedirect(route('treca-lica.najave.edit', $announcement));

        $this->assertSame($user->id, (int) $announcement->created_by);
        $this->assertSame('12/2026', $announcement->form_number);
        $this->assertSame(2, $announcement->persons()->count());
        $this->assertSame(1, $announcement->vehicles()->count());

        $person = ThirdParty::query()->where('id_card_number', '1E2345678')->firstOrFail();
        $this->assertSame($company->id, (int) $person->external_company_id);

        $vehicle = ThirdPartyVehicle::query()->firstOrFail();
        $this->assertSame('A12K345', $vehicle->registration_normalized);
        $this->assertSame('A12-K-345', $vehicle->registration);

        $this->assertNotNull($announcement->scan_path);
        $this->assertStringStartsWith('treca-lica/', $announcement->scan_path);
        Storage::disk('local')->assertExists($announcement->scan_path);

        $this->actingAs($user)->get(route('treca-lica.najave.sken', $announcement))->assertOk();

        $outsider = User::factory()->create(['funkcija' => 'Radnik']);
        $this->actingAs($outsider)->get(route('treca-lica.najave.sken', $announcement))->assertForbidden();
    }

    public function test_duplicate_id_card_number_reuses_existing_person(): void
    {
        $user = $this->ppzUser();
        $company = ExternalCompany::query()->create(['name' => 'Elektro d.o.o.']);

        $this->actingAs($user)->post(route('treca-lica.najave.store'), $this->payload($company))->assertSessionHasNoErrors();
        $existing = ThirdParty::query()->where('id_card_number', '1E2345678')->firstOrFail();

        $second = $this->payload($company, [
            'form_number' => '13/2026',
            'persons' => [[
                'last_name' => 'Hodžić',
                'first_name' => 'Amir',
                'job_description' => 'Poslovođa',
                'id_card_number' => ' 1e2 345678 ',
                'id_card_issued_at' => 'Goražde',
            ]],
            'vehicles' => [['description' => 'Kombi', 'registration' => 'a12 k 345']],
        ]);

        $this->actingAs($user)->post(route('treca-lica.najave.store'), $second)->assertSessionHasNoErrors();

        $this->assertSame(2, ThirdPartyAnnouncement::query()->count());
        $this->assertSame(1, ThirdParty::query()->where('id_card_number', '1E2345678')->count());
        $this->assertSame(2, ThirdParty::query()->count());
        $this->assertSame(1, ThirdPartyVehicle::query()->count());

        $existing->refresh();
        $this->assertSame(2, $existing->announcements()->count());
        $this->assertSame('Poslovođa', $existing->job_description);
    }

    public function test_validation_messages_are_in_bosnian(): void
    {
        $user = $this->ppzUser();
        $company = ExternalCompany::query()->create(['name' => 'Elektro d.o.o.']);

        $payload = $this->payload($company, [
            'valid_from' => '2026-12-20',
            'valid_to' => '2026-12-10',
            'persons' => [
                ['last_name' => 'A', 'first_name' => 'B', 'id_card_number' => 'X1'],
                ['last_name' => 'C', 'first_name' => 'D', 'id_card_number' => 'x1'],
            ],
            'vehicles' => [],
        ]);

        $this->actingAs($user)
            ->post(route('treca-lica.najave.store'), $payload)
            ->assertSessionHasErrors([
                'valid_to' => 'Kraj perioda važenja ne može biti prije početka.',
                'persons.1.id_card_number' => 'Broj lične karte se ponavlja u spisku (red 2).',
            ]);

        $this->actingAs($user)
            ->post(route('treca-lica.najave.store'), $this->payload($company, ['persons' => [], 'vehicles' => []]))
            ->assertSessionHasErrors(['persons' => 'Unesite barem jednog radnika ili jedno vozilo.']);

        $this->assertSame(0, ThirdPartyAnnouncement::query()->count());
    }

    public function test_update_syncs_rows_and_active_scope(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');

        $user = $this->ppzUser();
        $company = ExternalCompany::query()->create(['name' => 'Elektro d.o.o.']);

        $this->actingAs($user)->post(route('treca-lica.najave.store'), $this->payload($company))->assertSessionHasNoErrors();
        $announcement = ThirdPartyAnnouncement::query()->firstOrFail();

        $this->actingAs($user)->put(route('treca-lica.najave.update', $announcement), $this->payload($company, [
            'valid_from' => '2026-11-01',
            'valid_to' => '2026-11-30',
            'persons' => [['last_name' => 'Hodžić', 'first_name' => 'Amir', 'id_card_number' => '1E2345678']],
            'vehicles' => [],
        ]))->assertSessionHasNoErrors();

        $announcement->refresh();
        $this->assertSame(1, $announcement->persons()->count());
        $this->assertSame(0, $announcement->vehicles()->count());
        $this->assertSame(0, ThirdPartyAnnouncement::query()->active()->count());
        $this->assertSame(1, ThirdPartyAnnouncement::query()->expired()->count());
        $this->assertSame('istekla', $announcement->statusKey());

        Carbon::setTestNow();
    }

    public function test_pages_render_for_sef_ppz(): void
    {
        $user = User::factory()->create(['funkcija' => 'Šef PPZ', 'isadmin' => false]);
        $company = ExternalCompany::query()->create(['name' => 'Elektro d.o.o.']);
        $this->actingAs($user)->post(route('treca-lica.najave.store'), $this->payload($company))->assertSessionHasNoErrors();
        $announcement = ThirdPartyAnnouncement::query()->firstOrFail();
        $person = ThirdParty::query()->firstOrFail();

        $this->actingAs($user)->get(route('treca-lica.firme.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TrecaLica/Firme/Index')
                ->where('companies.data.0.persons_count', 2)
                ->where('companies.data.0.vehicles_count', 1));

        $this->actingAs($user)->get(route('treca-lica.najave.index', ['status' => 'sve', 'firma' => $company->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('TrecaLica/Najave/Index')->has('announcements.data', 1));

        $this->actingAs($user)->get(route('treca-lica.najave.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('TrecaLica/Najave/Form'));

        $this->actingAs($user)->get(route('treca-lica.najave.edit', $announcement))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('TrecaLica/Najave/Form')->has('announcement.persons', 2));

        $this->actingAs($user)->get(route('treca-lica.lica.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('TrecaLica/Lica/Index'));

        $this->actingAs($user)->get(route('treca-lica.lica.show', $person))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('TrecaLica/Lica/Show')->has('announcements', 1));

        $this->actingAs($user)->getJson(route('treca-lica.provjera.lice', ['broj_lk' => '1e2345678']))
            ->assertOk()
            ->assertJsonPath('person.id', $person->id);

        $this->actingAs($user)->getJson(route('treca-lica.provjera.vozilo', ['tablica' => 'a12 k 345']))
            ->assertOk()
            ->assertJsonPath('vehicle.registration', 'A12-K-345');
    }

    public function test_company_crud_and_default_setting(): void
    {
        $user = $this->ppzUser();

        $this->actingAs($user)->post(route('treca-lica.firme.store'), ['name' => ''])
            ->assertSessionHasErrors(['name' => 'Naziv firme je obavezan.']);

        $this->actingAs($user)->post(route('treca-lica.firme.store'), [
            'name' => 'Servis plus',
            'contact_person' => 'Edin',
            'active' => true,
        ])->assertSessionHasNoErrors();

        $company = ExternalCompany::query()->firstOrFail();
        $this->assertNull($company->jib);

        $this->actingAs($user)->put(route('treca-lica.firme.update', $company), [
            'name' => 'Servis plus d.o.o.',
            'jib' => '4200000000001',
            'active' => false,
        ])->assertSessionHasNoErrors();

        $company->refresh();
        $this->assertSame('Servis plus d.o.o.', $company->name);
        $this->assertFalse($company->active);

        $this->assertSame(12, ModuleSetting::trainingValidityMonths());
    }

    private function ppzUser(): User
    {
        return User::factory()->create(['funkcija' => 'PPZ', 'isadmin' => false]);
    }

    private function payload(ExternalCompany $company, array $overrides = []): array
    {
        return array_merge([
            'external_company_id' => $company->id,
            'form_number' => '12/2026',
            'form_date' => '2026-12-09',
            'service' => 'Servis trafostanice',
            'service_type_contract' => 'Servis, narudžba 45/26',
            'valid_from' => '2026-12-01',
            'valid_to' => '2026-12-31',
            'persons' => [
                [
                    'last_name' => 'Hodžić',
                    'first_name' => 'Amir',
                    'job_description' => 'Elektromonter',
                    'id_card_number' => '1E2345678',
                    'id_card_issued_at' => 'Goražde',
                ],
                [
                    'last_name' => 'Kovač',
                    'first_name' => 'Senad',
                    'job_description' => 'Pomoćni radnik',
                    'id_card_number' => '9K8765432',
                    'id_card_issued_at' => 'Sarajevo',
                ],
            ],
            'vehicles' => [
                ['description' => 'Teretno vozilo', 'registration' => 'A12-K-345'],
            ],
        ], $overrides);
    }

    private function createMinimalSchema(): void
    {
        foreach (array_reverse(self::MODULE_MIGRATIONS) as $file) {
            (require database_path('migrations/'.$file))->down();
        }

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

        // Prave migracije modula, da test provjeri i njih.
        foreach (self::MODULE_MIGRATIONS as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }
}
