<?php

namespace Tests\Feature;

use App\Mail\ThirdPartyExpiryMail;
use App\Models\ExternalCompany;
use App\Models\ModuleSetting;
use App\Models\ThirdParty;
use App\Models\ThirdPartyAnnouncement;
use App\Models\ThirdPartyEmergencyRequest;
use App\Models\ThirdPartyTraining;
use App\Models\ThirdPartyVehicle;
use App\Models\ThirdPartyVisit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\CreatesTrecaLicaSchema;
use Tests\TestCase;

/**
 * Modul Evidencija trećih lica — faza 4: evidencija posjeta, export, postavke,
 * mjesečni podsjetnik, autorizacija ruta i N+1 na kapiji.
 */
class TrecaLicaFaza4Test extends TestCase
{
    use CreatesTrecaLicaSchema;

    private ExternalCompany $company;

    private ExternalCompany $otherCompany;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->createTrecaLicaSchema();
        Carbon::setTestNow('2026-12-10 09:00:00');

        $this->company = ExternalCompany::query()->create(['name' => 'Elektro d.o.o.']);
        $this->otherCompany = ExternalCompany::query()->create(['name' => 'Bravar d.o.o.']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->dropTrecaLicaSchema();
        parent::tearDown();
    }

    // ── Autorizacija ────────────────────────────────────────────────────

    public function test_every_module_route_requires_auth_and_a_function_check(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => str_starts_with((string) $r->getName(), 'treca-lica.'));

        $this->assertGreaterThan(20, $routes->count());

        foreach ($routes as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth', $middleware, $route->getName().' nema auth.');
            $this->assertTrue(
                collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'adminOrFunkcije:')),
                $route->getName().' nema provjeru funkcije.'
            );
        }
    }

    public function test_guest_is_redirected_from_every_get_route_of_the_module(): void
    {
        $visit = $this->regularVisit();

        foreach (['treca-lica.posjete.index', 'treca-lica.posjete.export', 'treca-lica.postavke.edit', 'treca-lica.u-krugu', 'treca-lica.kapija', 'treca-lica.najave.index'] as $name) {
            $this->get(route($name))->assertRedirect(route('login'));
        }

        $this->put(route('treca-lica.postavke.update'), ['training_validity_months' => 6])->assertRedirect(route('login'));
        $this->post(route('treca-lica.posjete.izlaz', $visit))->assertRedirect(route('login'));
    }

    public function test_visit_log_access_by_function(): void
    {
        foreach (['Šef PPZ', 'PPZ', 'HR', 'Šef HR'] as $funkcija) {
            $this->actingAs($this->user($funkcija))->get(route('treca-lica.posjete.index'))->assertOk();
            $this->actingAs($this->user($funkcija))->get(route('treca-lica.posjete.export'))->assertOk();
        }

        $this->actingAs($this->user('', true))->get(route('treca-lica.posjete.index'))->assertOk();

        foreach (['Kapija', 'Prodaja', ''] as $funkcija) {
            $this->actingAs($this->user($funkcija))->get(route('treca-lica.posjete.index'))->assertForbidden();
            $this->actingAs($this->user($funkcija))->get(route('treca-lica.posjete.export'))->assertForbidden();
        }
    }

    // ── Evidencija posjeta ──────────────────────────────────────────────

    public function test_visit_log_lists_regular_and_emergency_visits_with_duration(): void
    {
        $regular = $this->regularVisit('2026-12-09 08:00:00', '2026-12-09 10:30:00');
        $emergency = $this->emergencyVisit('2026-12-10 07:15:00');

        $this->actingAs($this->user('HR'))
            ->get(route('treca-lica.posjete.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TrecaLica/Posjete')
                ->where('filters.od', '2026-12-01')
                ->where('filters.do', '2026-12-10')
                ->where('visits.total', 2)
                // Najnovija prva: hitna posjeta bez lica u registru, ime sa zahtjeva.
                ->where('visits.data.0.id', $emergency->id)
                ->where('visits.data.0.type', 'emergency')
                ->where('visits.data.0.person_id', null)
                ->where('visits.data.0.full_name', 'Ibrić Mirza')
                ->where('visits.data.0.company', 'Servis Lift d.o.o.')
                ->where('visits.data.0.vehicle', 'T12-E-999')
                ->where('visits.data.0.exited_at', null)
                ->where('visits.data.0.duration_label', 'u krugu')
                ->where('visits.data.1.id', $regular->id)
                ->where('visits.data.1.full_name', 'Hodžić Amir')
                ->where('visits.data.1.company', 'Elektro d.o.o.')
                ->where('visits.data.1.vehicle', 'A12-K-345 (Teretno vozilo)')
                ->where('visits.data.1.duration_minutes', 150)
                ->where('visits.data.1.duration_label', '2 h 30 min')
                ->where('visits.data.1.entered_by', 'Čuvar Kapija')
                ->where('visits.data.1.exited_by', 'Čuvar Kapija'));
    }

    public function test_visit_log_filters(): void
    {
        $this->regularVisit('2026-11-20 08:00:00', '2026-11-20 09:00:00');
        $inPeriod = $this->regularVisit('2026-12-02 08:00:00', '2026-12-02 12:00:00');
        $emergency = $this->emergencyVisit('2026-12-03 07:00:00', '2026-12-03 08:00:00', $this->company->id);
        $other = $this->regularVisit('2026-12-04 08:00:00', null, $this->otherCompany, 'Bešić', 'Edin', '7B1111111');

        $hr = $this->user('Šef HR');
        $ids = fn ($response) => collect($response->viewData('page')['props']['visits']['data'])->pluck('id')->sort()->values()->all();

        // Period
        $this->assertSame([$inPeriod->id, $emergency->id, $other->id], $ids($this->actingAs($hr)->get(route('treca-lica.posjete.index', ['od' => '2026-12-01', 'do' => '2026-12-31']))));
        $this->assertCount(4, $ids($this->actingAs($hr)->get(route('treca-lica.posjete.index', ['od' => '2026-11-01', 'do' => '2026-12-31']))));
        // Obrnut period se zamijeni.
        $this->assertSame([$inPeriod->id], $ids($this->actingAs($hr)->get(route('treca-lica.posjete.index', ['od' => '2026-12-02', 'do' => '2026-12-02']))));

        // Tip
        $this->assertSame([$emergency->id], $ids($this->actingAs($hr)->get(route('treca-lica.posjete.index', ['tip' => 'hitni']))));
        $this->assertSame([$inPeriod->id, $other->id], $ids($this->actingAs($hr)->get(route('treca-lica.posjete.index', ['tip' => 'redovan']))));

        // Firma: redovne po firmi s najave + hitne s izabranom firmom.
        $this->assertSame([$inPeriod->id, $emergency->id], $ids($this->actingAs($hr)->get(route('treca-lica.posjete.index', ['firma' => $this->company->id]))));
        $this->assertSame([$other->id], $ids($this->actingAs($hr)->get(route('treca-lica.posjete.index', ['firma' => $this->otherCompany->id]))));

        // Lice: prezime, ime + prezime, broj LK (i na hitnom zahtjevu).
        $this->assertSame([$other->id], $ids($this->actingAs($hr)->get(route('treca-lica.posjete.index', ['lice' => 'beš']))));
        $this->assertSame([$inPeriod->id], $ids($this->actingAs($hr)->get(route('treca-lica.posjete.index', ['lice' => 'amir hodž']))));
        $this->assertSame([$emergency->id], $ids($this->actingAs($hr)->get(route('treca-lica.posjete.index', ['lice' => '5h 55']))));

        $this->actingAs($hr)->get(route('treca-lica.posjete.index', ['od' => '10.12.2026']))->assertSessionHasErrors('od');
    }

    public function test_visit_log_export_is_xlsx_with_all_filtered_rows(): void
    {
        $this->regularVisit('2026-12-09 08:00:00', '2026-12-09 10:30:00');
        $this->emergencyVisit('2026-12-10 07:15:00');

        $response = $this->actingAs($this->user('PPZ'))
            ->get(route('treca-lica.posjete.export', ['od' => '2026-12-01', 'do' => '2026-12-10']));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Posjete_trecih_lica_2026-12-01_2026-12-10.xlsx', (string) $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'posjete_').'.xlsx';
        file_put_contents($path, $response->streamedContent());

        try {
            $sheet = IOFactory::load($path)->getActiveSheet();

            $this->assertSame('Lice', $sheet->getCell('B4')->getValue());
            $this->assertSame('Ibrić Mirza', $sheet->getCell('B5')->getValue());
            $this->assertSame('Hitni', $sheet->getCell('E5')->getValue());
            $this->assertSame('u krugu', $sheet->getCell('H5')->getValue());
            $this->assertSame('Hodžić Amir', $sheet->getCell('B6')->getValue());
            $this->assertSame('1E2345678', $sheet->getCell('C6')->getValue());
            $this->assertSame('Elektro d.o.o.', $sheet->getCell('D6')->getValue());
            $this->assertSame('09.12.2026. 08:00', $sheet->getCell('G6')->getValue());
            $this->assertSame('2 h 30 min', $sheet->getCell('I6')->getValue());
            $this->assertSame('Čuvar Kapija', $sheet->getCell('J6')->getValue());
            $this->assertSame('Ukupno posjeta: 2', $sheet->getCell('A8')->getValue());
        } finally {
            @unlink($path);
        }
    }

    // ── Postavke ────────────────────────────────────────────────────────

    public function test_settings_only_for_sef_ppz_and_admin(): void
    {
        ModuleSetting::set(ModuleSetting::TRAINING_VALIDITY_MONTHS, 12);

        $this->actingAs($this->user('Šef PPZ'))->get(route('treca-lica.postavke.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TrecaLica/Postavke')
                ->where('settings.training_validity_months', 12)
                ->where('limits.max', 60));
        $this->actingAs($this->user('', true))->get(route('treca-lica.postavke.edit'))->assertOk();

        foreach (['PPZ', 'Kapija', 'HR', 'Šef HR'] as $funkcija) {
            $this->actingAs($this->user($funkcija))->get(route('treca-lica.postavke.edit'))->assertForbidden();
            $this->actingAs($this->user($funkcija))->put(route('treca-lica.postavke.update'), ['training_validity_months' => 6])->assertForbidden();
        }

        $this->assertSame(12, ModuleSetting::trainingValidityMonths());
    }

    public function test_settings_validation_and_update(): void
    {
        $sef = $this->user('Šef PPZ');

        foreach ([0, 61, 'abc', '', 2.5] as $bad) {
            $this->actingAs($sef)->put(route('treca-lica.postavke.update'), ['training_validity_months' => $bad])
                ->assertSessionHasErrors('training_validity_months');
        }

        $this->actingAs($sef)->put(route('treca-lica.postavke.update'), ['training_validity_months' => 60])
            ->assertRedirect(route('treca-lica.postavke.edit'))
            ->assertSessionHas('success');
        $this->assertSame(60, ModuleSetting::trainingValidityMonths());

        $this->actingAs($sef)->put(route('treca-lica.postavke.update'), ['training_validity_months' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, ModuleSetting::trainingValidityMonths());
    }

    public function test_changed_validity_applies_only_to_trainings_closed_afterwards(): void
    {
        ModuleSetting::set(ModuleSetting::TRAINING_VALIDITY_MONTHS, 12);
        [$person, $second, $announcement] = $this->announcedPersons();

        $old = $this->training([$person], $announcement);
        $this->actingAs($this->user('Kapija'))->post(route('treca-lica.edukacije.zakljuci', $old), ['protocol_number' => '01-1/26'])->assertSessionHasNoErrors();

        $this->actingAs($this->user('Šef PPZ'))->put(route('treca-lica.postavke.update'), ['training_validity_months' => 6]);

        $new = $this->training([$second], $announcement);
        $this->actingAs($this->user('Kapija'))->post(route('treca-lica.edukacije.zakljuci', $new), ['protocol_number' => '01-2/26'])->assertSessionHasNoErrors();

        $this->assertSame('2027-12-10', substr((string) DB::table('third_party_training_person')->where('training_id', $old->id)->value('valid_until'), 0, 10));
        $this->assertSame('2027-06-10', substr((string) DB::table('third_party_training_person')->where('training_id', $new->id)->value('valid_until'), 0, 10));
    }

    // ── Mjesečni podsjetnik ─────────────────────────────────────────────

    public function test_expiry_mail_lists_expiring_trainings_and_announcements(): void
    {
        Mail::fake();
        $sef = $this->user('Šef PPZ', false, 'sef.ppz@example.com');
        $ppz = $this->user('PPZ', false, 'ppz@example.com');
        $this->user('HR', false, 'hr@example.com');

        // Najava ističe 2026-12-31 (unutar 30 dana), druga 2027-03-01 (izvan).
        [$expiring, $renewed, $announcement] = $this->announcedPersons('2026-12-01', '2026-12-31');
        $later = ThirdPartyAnnouncement::query()->create([
            'external_company_id' => $this->otherCompany->id,
            'form_date' => '2026-12-01',
            'service' => 'Bravarski radovi',
            'valid_from' => '2026-12-01',
            'valid_to' => '2027-03-01',
        ]);
        $farAway = $this->person($this->otherCompany, 'Bešić', 'Edin', '7B1111111');
        $alreadyExpired = $this->person($this->otherCompany, 'Alić', 'Haris', '3C2222222');
        $later->persons()->attach([$farAway->id, $alreadyExpired->id]);

        $this->closedTrainingWithValidity($expiring, '2027-01-05');          // ističe za 26 dana
        $this->closedTrainingWithValidity($renewed, '2026-12-20');           // stara obuka ističe...
        $this->closedTrainingWithValidity($renewed, '2027-12-20');           // ...ali je obnovljena
        $this->closedTrainingWithValidity($farAway, '2027-02-01');           // izvan 30 dana
        $this->closedTrainingWithValidity($alreadyExpired, '2026-12-01');    // već istekla

        $this->artisan('app:send-third-party-expiry-mail')->assertSuccessful();

        Mail::assertSent(ThirdPartyExpiryMail::class, function (ThirdPartyExpiryMail $mail) use ($sef, $ppz, $expiring, $announcement) {
            $this->assertTrue($mail->hasTo($sef->email));
            $this->assertTrue($mail->hasTo($ppz->email));
            $this->assertFalse($mail->hasTo('hr@example.com'));
            $this->assertSame([$expiring->id], array_column($mail->persons, 'id'));
            $this->assertSame('2027-01-05', $mail->persons[0]['valid_until']->toDateString());
            $this->assertSame([$announcement->id], array_column($mail->announcements, 'id'));

            $html = $mail->render();
            $this->assertStringContainsString('Hodžić Amir', $html);
            $this->assertStringContainsString('05.01.2027.', $html);
            $this->assertStringContainsString('Servis trafostanice', $html);

            return true;
        });
    }

    public function test_expiry_mail_is_not_sent_when_nothing_expires(): void
    {
        Mail::fake();
        $this->user('Šef PPZ', false, 'sef.ppz@example.com');

        $this->artisan('app:send-third-party-expiry-mail')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_expiry_mail_is_scheduled_monthly(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'app:send-third-party-expiry-mail'));

        $this->assertNotNull($event, 'Komanda nije u rasporedu (routes/console.php).');
        $this->assertSame('0 8 3 * *', $event->expression);
    }

    // ── Aktivne najave na ekranu Kapija ────────────────────────────────

    public function test_gate_screen_lists_active_announcements_with_person_status(): void
    {
        [$person, $second, $announcement] = $this->announcedPersons('2026-12-01', '2026-12-31');
        $this->closedTrainingWithValidity($person, '2027-06-01');
        $announcement->vehicles()->attach(ThirdPartyVehicle::query()->create([
            'external_company_id' => $this->company->id, 'description' => 'Kombi', 'registration' => 'K11-A-111',
        ])->id);

        // Istekla i buduća najava se ne prikazuju.
        foreach ([['2026-11-01', '2026-11-30'], ['2026-12-20', '2026-12-31']] as [$from, $to]) {
            ThirdPartyAnnouncement::query()->create([
                'external_company_id' => $this->otherCompany->id, 'form_date' => $from,
                'service' => 'Ne prikazuje se', 'valid_from' => $from, 'valid_to' => $to,
            ]);
        }

        $this->actingAs($this->user('Kapija'))->get(route('treca-lica.kapija'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TrecaLica/Kapija')
                ->has('active_announcements', 1)
                ->where('active_announcements.0.id', $announcement->id)
                ->where('active_announcements.0.company', 'Elektro d.o.o.')
                ->where('active_announcements.0.vehicles', ['K11-A-111 (Kombi)'])
                ->has('active_announcements.0.persons', 2)
                ->where('active_announcements.0.persons.0.full_name', 'Hodžić Amir')
                ->where('active_announcements.0.persons.0.status', 'valid')
                ->where('active_announcements.0.persons.1.full_name', 'Kovač Senad')
                ->where('active_announcements.0.persons.1.status', 'training_required'));
    }

    public function test_kapija_dashboard_data_has_third_party_announcements(): void
    {
        // Minimalne tabele koje /kapija/data čita za uposlenike (stare migracije ne rade na sqlite).
        \Illuminate\Support\Facades\Schema::create('employees', function ($t) {
            $t->id();
            $t->string('firstName')->nullable();
            $t->string('lastName')->nullable();
            $t->boolean('Active')->nullable();
        });
        \Illuminate\Support\Facades\Schema::create('attendance_records', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id')->nullable();
            $t->string('status')->nullable();
            $t->dateTime('entry_time')->nullable();
            $t->dateTime('exit_time')->nullable();
            $t->timestamps();
        });
        \Illuminate\Support\Facades\Schema::create('passes', function ($t) {
            $t->id();
            $t->unsignedBigInteger('employee_id')->nullable();
            $t->string('status')->nullable();
            $t->string('type')->nullable();
            $t->dateTime('start_time')->nullable();
            $t->dateTime('end_time')->nullable();
            $t->timestamps();
        });

        try {
            $visit = $this->regularVisit('2026-12-10 08:00:00', null);
            $this->emergencyVisit('2026-12-10 08:30:00');

            $pending = \App\Models\ThirdPartyEmergencyRequest::query()->create([
                'first_name' => 'Edin', 'last_name' => 'Mujić', 'company_name' => 'Hitna servis d.o.o.',
                'id_card_number' => '1E999', 'reason' => 'Kvar.', 'status' => 'pending',
            ]);

            foreach (['Kapija' => true, 'HR' => false, 'Šef PPZ' => true] as $funkcija => $canEmergency) {
                $response = $this->actingAs($this->user($funkcija))->getJson(route('kapija.data'))
                    ->assertOk()
                    ->assertJsonPath('canEmergency', $canEmergency)
                    ->assertJsonCount($canEmergency ? 2 : 0, 'emergencyRequests');
                if ($canEmergency) {
                    // Zahtjev koji čeka je prvi; drugi je zahtjev hitne posjete koja je u krugu.
                    $response->assertJsonPath('emergencyRequests.0.id', $pending->id)
                        ->assertJsonPath('emergencyRequests.0.status', 'pending');
                }
                $response
                    ->assertJsonPath('thirdPartiesPresent', 2)
                    ->assertJsonCount(1, 'thirdPartyAnnouncements')
                    ->assertJsonPath('thirdPartyAnnouncements.0.id', $visit->announcement_id)
                    ->assertJsonPath('thirdPartyAnnouncements.0.company', 'Elektro d.o.o.')
                    ->assertJsonPath('thirdPartyAnnouncements.0.valid_to', '31.12.2026.')
                    ->assertJsonPath('thirdPartyAnnouncements.0.persons', 1)
                    ->assertJsonPath('thirdPartyAnnouncements.0.in_premises', 1);
            }

            // Najave vidi svako ko može otvoriti dashboard (npr. IT).
            $this->actingAs($this->user('IT'))->getJson(route('kapija.data'))
                ->assertOk()
                ->assertJsonPath('canEmergency', false)
                ->assertJsonCount(0, 'emergencyRequests')
                ->assertJsonPath('thirdPartiesPresent', 2)
                ->assertJsonCount(1, 'thirdPartyAnnouncements');
        } finally {
            foreach (['passes', 'attendance_records', 'employees'] as $table) {
                \Illuminate\Support\Facades\Schema::dropIfExists($table);
            }
        }
    }

    // ── N+1 na kapiji ───────────────────────────────────────────────────

    public function test_gate_search_query_count_does_not_grow_with_results(): void
    {
        $gate = $this->user('Kapija');

        $count = function (int $persons) use ($gate): int {
            DB::table('third_party_visits')->delete();
            DB::table('third_party_training_person')->delete();
            DB::table('third_party_trainings')->delete();
            DB::table('announcement_person')->delete();
            DB::table('announcement_vehicle')->delete();
            ThirdPartyAnnouncement::query()->forceDelete();
            ThirdParty::query()->forceDelete();

            $announcement = ThirdPartyAnnouncement::query()->create([
                'external_company_id' => $this->company->id,
                'form_date' => '2026-12-01',
                'service' => 'Servis',
                'valid_from' => '2026-12-01',
                'valid_to' => '2026-12-31',
            ]);
            for ($i = 0; $i < $persons; $i++) {
                $p = $this->person($this->company, 'Testić', 'Osoba'.$i, 'X'.str_pad((string) $i, 8, '0', STR_PAD_LEFT));
                $announcement->persons()->attach($p->id);
                if ($i % 2 === 0) {
                    $this->closedTrainingWithValidity($p, '2027-06-01');
                }
            }

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($gate)->get(route('treca-lica.kapija', ['q' => 'testić']))->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $few = $count(2);
        $many = $count(12);

        $this->assertSame($few, $many, "Broj upita raste s brojem rezultata ($few vs $many).");
    }

    // ── Pomoćne metode ──────────────────────────────────────────────────

    private function user(string $funkcija, bool $admin = false, ?string $email = null): User
    {
        return User::factory()->create([
            'name' => $funkcija === 'Kapija' ? 'Čuvar Kapija' : 'Korisnik '.$funkcija,
            'funkcija' => $funkcija ?: null,
            'isadmin' => $admin,
            'email' => $email ?? fake()->unique()->safeEmail(),
        ]);
    }

    private function person(ExternalCompany $company, string $last, string $first, string $idCard): ThirdParty
    {
        return ThirdParty::query()->create([
            'external_company_id' => $company->id,
            'last_name' => $last,
            'first_name' => $first,
            'id_card_number' => $idCard,
        ]);
    }

    /**
     * @return array{0: ThirdParty, 1: ThirdParty, 2: ThirdPartyAnnouncement}
     */
    private function announcedPersons(string $from = '2026-12-01', string $to = '2026-12-31', ?ExternalCompany $company = null): array
    {
        $company ??= $this->company;

        $announcement = ThirdPartyAnnouncement::query()->create([
            'external_company_id' => $company->id,
            'form_number' => '12/2026',
            'form_date' => $from,
            'service' => 'Servis trafostanice',
            'valid_from' => $from,
            'valid_to' => $to,
        ]);

        $first = ThirdParty::query()->where('id_card_number', '1E2345678')->first()
            ?? $this->person($company, 'Hodžić', 'Amir', '1E2345678');
        $second = ThirdParty::query()->where('id_card_number', '9K8765432')->first()
            ?? $this->person($company, 'Kovač', 'Senad', '9K8765432');

        $announcement->persons()->syncWithoutDetaching([$first->id, $second->id]);

        return [$first, $second, $announcement];
    }

    private function training(array $persons, ThirdPartyAnnouncement $announcement): ThirdPartyTraining
    {
        $training = ThirdPartyTraining::query()->create([
            'external_company_id' => $announcement->external_company_id,
            'announcement_id' => $announcement->id,
            'training_date' => '2026-12-10',
            'service_from' => $announcement->valid_from,
            'service_to' => $announcement->valid_to,
        ]);
        $training->persons()->attach(collect($persons)->pluck('id')->all());

        return $training;
    }

    private function closedTrainingWithValidity(ThirdParty $person, string $validUntil): ThirdPartyTraining
    {
        $announcement = $person->announcements()->firstOrFail();

        $training = ThirdPartyTraining::query()->create([
            'external_company_id' => $announcement->external_company_id,
            'announcement_id' => $announcement->id,
            'protocol_number' => '01-'.random_int(100, 999).'/26',
            'training_date' => Carbon::parse($validUntil)->subYear()->toDateString(),
        ]);
        $training->persons()->attach($person->id, ['valid_until' => $validUntil]);

        return $training;
    }

    private function regularVisit(
        string $enteredAt = '2026-12-09 08:00:00',
        ?string $exitedAt = '2026-12-09 10:30:00',
        ?ExternalCompany $company = null,
        string $last = 'Hodžić',
        string $first = 'Amir',
        string $idCard = '1E2345678',
    ): ThirdPartyVisit {
        $company ??= $this->company;
        $guard = User::query()->where('name', 'Čuvar Kapija')->first() ?? $this->user('Kapija');

        $person = ThirdParty::query()->where('id_card_number', $idCard)->first() ?? $this->person($company, $last, $first, $idCard);
        $announcement = ThirdPartyAnnouncement::query()->create([
            'external_company_id' => $company->id,
            'form_date' => '2026-11-01',
            'service' => 'Servis',
            'valid_from' => '2026-11-01',
            'valid_to' => '2026-12-31',
        ]);
        $announcement->persons()->attach($person->id);
        $vehicle = ThirdPartyVehicle::query()->where('registration_normalized', 'A12K345')->first()
            ?? ThirdPartyVehicle::query()->create(['external_company_id' => $company->id, 'description' => 'Teretno vozilo', 'registration' => 'A12-K-345']);

        return ThirdPartyVisit::query()->create([
            'third_party_id' => $person->id,
            'announcement_id' => $announcement->id,
            'third_party_vehicle_id' => $company->is($this->company) ? $vehicle->id : null,
            'entered_at' => $enteredAt,
            'exited_at' => $exitedAt,
            'type' => ThirdPartyVisit::TYPE_REGULAR,
            'entered_by' => $guard->id,
            'exited_by' => $exitedAt ? $guard->id : null,
        ]);
    }

    private function emergencyVisit(string $enteredAt, ?string $exitedAt = null, ?int $companyId = null): ThirdPartyVisit
    {
        $guard = User::query()->where('name', 'Čuvar Kapija')->first() ?? $this->user('Kapija');

        $request = ThirdPartyEmergencyRequest::query()->create([
            'first_name' => 'Mirza',
            'last_name' => 'Ibrić',
            'company_name' => 'Servis Lift d.o.o.',
            'external_company_id' => $companyId,
            'id_card_number' => '5H5555555',
            'vehicle_registration' => 'T12-E-999',
            'reason' => 'Kvar lifta',
            'requested_by' => $guard->id,
            'status' => ThirdPartyEmergencyRequest::STATUS_APPROVED,
            'decided_at' => $enteredAt,
        ]);

        $visit = ThirdPartyVisit::query()->create([
            'third_party_id' => null,
            'emergency_request_id' => $request->id,
            'entered_at' => $enteredAt,
            'exited_at' => $exitedAt,
            'type' => ThirdPartyVisit::TYPE_EMERGENCY,
            'entered_by' => $guard->id,
            'exited_by' => $exitedAt ? $guard->id : null,
        ]);
        $request->update(['visit_id' => $visit->id]);

        return $visit;
    }
}
