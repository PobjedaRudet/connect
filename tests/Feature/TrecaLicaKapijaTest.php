<?php

namespace Tests\Feature;

use App\Models\ExternalCompany;
use App\Models\ModuleSetting;
use App\Models\ThirdParty;
use App\Models\ThirdPartyAnnouncement;
use App\Models\ThirdPartyTraining;
use App\Models\ThirdPartyVehicle;
use App\Models\ThirdPartyVisit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesTrecaLicaSchema;
use Tests\TestCase;

/**
 * Modul Evidencija trećih lica — faza 2 (kapija).
 */
class TrecaLicaKapijaTest extends TestCase
{
    use CreatesTrecaLicaSchema;

    private ExternalCompany $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTrecaLicaSchema();
        Carbon::setTestNow('2026-12-10 09:00:00');

        $this->company = ExternalCompany::query()->create(['name' => 'Elektro d.o.o.']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->dropTrecaLicaSchema();
        parent::tearDown();
    }

    public function test_entry_is_rejected_without_training(): void
    {
        [$person] = $this->announcedPersons();

        $this->actingAs($this->gateUser())
            ->post(route('treca-lica.posjete.ulaz', $person))
            ->assertSessionHasErrors(['entry' => 'Ulaz nije dozvoljen: lice nema važeću obuku o mjerama zaštite.']);

        // Edukacija bez broja protokola još ne važi.
        $this->createTraining([$person]);

        $this->actingAs($this->gateUser())
            ->post(route('treca-lica.posjete.ulaz', $person))
            ->assertSessionHasErrors('entry');

        $this->assertSame(0, ThirdPartyVisit::query()->count());
    }

    public function test_entry_is_rejected_outside_announcement_period(): void
    {
        [$person] = $this->announcedPersons('2026-11-01', '2026-11-30');
        $this->closedTraining($person, '2026-11-05');

        $this->actingAs($this->gateUser())
            ->post(route('treca-lica.posjete.ulaz', $person))
            ->assertSessionHasErrors(['entry' => 'Ulaz nije dozvoljen: lice nema najavu koja danas važi.']);

        $this->assertSame(0, ThirdPartyVisit::query()->count());
    }

    public function test_entry_with_vehicle_and_two_open_visits_are_not_possible(): void
    {
        [$person, , $announcement] = $this->announcedPersons();
        $this->closedTraining($person, '2026-12-01');
        $vehicle = $announcement->vehicles()->firstOrFail();
        $foreignVehicle = ThirdPartyVehicle::query()->create([
            'external_company_id' => $this->company->id,
            'registration' => 'X99-X-999',
        ]);
        $gate = $this->gateUser();

        $this->actingAs($gate)
            ->post(route('treca-lica.posjete.ulaz', $person), ['vehicle_id' => $foreignVehicle->id])
            ->assertSessionHasErrors(['vehicle_id' => 'Vozilo nije na najavi koja danas važi.']);

        $this->actingAs($gate)
            ->post(route('treca-lica.posjete.ulaz', $person), ['vehicle_id' => $vehicle->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $visit = ThirdPartyVisit::query()->firstOrFail();
        $this->assertSame($vehicle->id, (int) $visit->third_party_vehicle_id);
        $this->assertSame($gate->id, (int) $visit->entered_by);
        $this->assertSame('regular', $visit->type);
        $this->assertNull($visit->exited_at);

        $this->actingAs($gate)
            ->post(route('treca-lica.posjete.ulaz', $person))
            ->assertSessionHasErrors('entry');
        $this->assertSame(1, ThirdPartyVisit::query()->open()->count());

        // Izlaz, pa ponovni izlaz nije moguć, a novi ulaz jeste.
        $this->actingAs($gate)->post(route('treca-lica.posjete.izlaz', $visit))->assertSessionHasNoErrors();
        $visit->refresh();
        $this->assertNotNull($visit->exited_at);
        $this->assertSame($gate->id, (int) $visit->exited_by);

        $this->actingAs($gate)->post(route('treca-lica.posjete.izlaz', $visit))->assertSessionHasErrors('exit');

        $this->actingAs($gate)->post(route('treca-lica.posjete.ulaz', $person))->assertSessionHasNoErrors();
        $this->assertSame(2, ThirdPartyVisit::query()->count());
        $this->assertSame(1, ThirdPartyVisit::query()->open()->count());
    }

    public function test_closing_training_computes_valid_until_from_setting(): void
    {
        Storage::fake('local');
        ModuleSetting::set(ModuleSetting::TRAINING_VALIDITY_MONTHS, 6);

        [$first, $second, $announcement] = $this->announcedPersons();
        $gate = $this->gateUser();

        $this->actingAs($gate)->post(route('treca-lica.edukacije.store'), [
            'announcement_id' => $announcement->id,
            'person_ids' => [$first->id, $second->id],
        ])->assertSessionHasNoErrors();

        $training = ThirdPartyTraining::query()->firstOrFail();
        $this->assertNull($training->protocol_number);
        $this->assertSame('2026-12-10', $training->training_date->toDateString());
        $this->assertSame('2026-12-01', $training->service_from->toDateString());
        $this->assertSame($gate->id, (int) $training->conducted_by);
        $this->assertSame(2, $training->persons()->count());

        // Ista lica ne mogu na drugu edukaciju dok ova ne bude zaključena.
        $this->actingAs($gate)->post(route('treca-lica.edukacije.store'), [
            'announcement_id' => $announcement->id,
            'person_ids' => [$first->id],
        ])->assertSessionHasErrors('person_ids');

        $this->actingAs($gate)
            ->post(route('treca-lica.edukacije.zakljuci', $training), ['protocol_number' => ''])
            ->assertSessionHasErrors(['protocol_number' => 'Broj protokola je obavezan.']);

        $this->actingAs($gate)->post(route('treca-lica.edukacije.zakljuci', $training), [
            'protocol_number' => '01-1234/26',
            'scan' => UploadedFile::fake()->create('spisak.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $training->refresh();
        $this->assertSame('01-1234/26', $training->protocol_number);
        Storage::disk('local')->assertExists($training->scan_path);

        $validUntil = DB::table('third_party_training_person')->where('training_id', $training->id)->pluck('valid_until')->unique()->values()->all();
        $this->assertCount(1, $validUntil);
        $this->assertSame('2027-06-10', substr((string) $validUntil[0], 0, 10));

        // Promjena postavke ne mijenja već zaključene zapise.
        ModuleSetting::set(ModuleSetting::TRAINING_VALIDITY_MONTHS, 24);
        $this->assertSame('2027-06-10', substr((string) DB::table('third_party_training_person')->where('third_party_id', $first->id)->value('valid_until'), 0, 10));

        // Ponovno zaključenje nije moguće.
        $this->actingAs($gate)
            ->post(route('treca-lica.edukacije.zakljuci', $training), ['protocol_number' => '01-9999/26'])
            ->assertSessionHasErrors('protocol_number');

        // Nakon zaključenja ulaz je dozvoljen.
        $this->actingAs($gate)->post(route('treca-lica.posjete.ulaz', $first))->assertSessionHasNoErrors();
        $this->assertSame(1, ThirdPartyVisit::query()->open()->count());

        $this->actingAs($gate)->get(route('treca-lica.edukacije.sken', $training))->assertOk();
    }

    public function test_training_rejects_person_with_valid_training_or_from_other_announcement(): void
    {
        [$first, , $announcement] = $this->announcedPersons();
        $this->closedTraining($first, '2026-12-01');

        $other = ThirdParty::query()->create([
            'external_company_id' => $this->company->id,
            'last_name' => 'Drugi',
            'first_name' => 'Radnik',
            'id_card_number' => 'ZZ1',
        ]);

        $this->actingAs($this->gateUser())->post(route('treca-lica.edukacije.store'), [
            'announcement_id' => $announcement->id,
            'person_ids' => [$first->id],
        ])->assertSessionHasErrors('person_ids');

        $this->actingAs($this->gateUser())->post(route('treca-lica.edukacije.store'), [
            'announcement_id' => $announcement->id,
            'person_ids' => [$other->id],
        ])->assertSessionHasErrors(['person_ids' => 'Sva izabrana lica moraju biti na istoj najavi.']);

        $this->assertSame(1, ThirdPartyTraining::query()->count());
    }

    public function test_print_spisak_fills_word_template(): void
    {
        [$first, $second, $announcement] = $this->announcedPersons();
        $training = $this->createTraining([$first, $second], $announcement);

        $response = $this->actingAs($this->gateUser())->get(route('treca-lica.edukacije.spisak', $training));
        $response->assertOk();
        $this->assertStringContainsString('Spisak_edukacije_Elektro-d-o-o_2026-12-10.docx', (string) $response->headers->get('content-disposition'));

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($response->getFile()->getPathname()));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $this->assertStringContainsString('Elektro d.o.o.', $xml);
        $this->assertStringContainsString('Amir Hodžić', $xml);
        $this->assertStringContainsString('Senad Kovač', $xml);
        $this->assertStringContainsString('A12-K-345', $xml);
        $this->assertStringContainsString('01.12.2026.', $xml);
        $this->assertStringContainsString('31.12.2026.', $xml);
        $this->assertStringNotContainsString('${', $xml);
    }

    public function test_gate_search_returns_status_and_full_id_card(): void
    {
        [$first, $second] = $this->announcedPersons();
        $this->closedTraining($first, '2026-12-01');
        $gate = $this->gateUser();

        $this->actingAs($gate)->get(route('treca-lica.kapija', ['q' => 'hodžić amir']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TrecaLica/Kapija')
                ->has('results', 1)
                ->where('results.0.status', 'valid')
                ->where('results.0.id_card_number', '1E2345678')
                ->where('results.0.can_enter', true)
                ->has('results.0.vehicles', 1));

        $this->actingAs($gate)->get(route('treca-lica.kapija', ['q' => '9k8765432']))
            ->assertInertia(fn (Assert $page) => $page->has('results', 1)->where('results.0.status', 'training_required'));

        $this->actingAs($gate)->get(route('treca-lica.kapija', ['q' => 'a12 k']))
            ->assertInertia(fn (Assert $page) => $page->has('results', 2));
    }

    public function test_access_rules_for_gate_hr_and_others(): void
    {
        [$person] = $this->announcedPersons();
        $this->closedTraining($person, '2026-12-01');
        $this->actingAs($this->gateUser())->post(route('treca-lica.posjete.ulaz', $person))->assertSessionHasNoErrors();
        $visit = ThirdPartyVisit::query()->firstOrFail();

        $hr = User::factory()->create(['funkcija' => 'HR', 'isadmin' => false]);
        $this->actingAs($hr)->get(route('treca-lica.u-krugu'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TrecaLica/UKrugu')
                ->has('visits', 1)
                ->where('visits.0.full_name', 'Hodžić Amir')
                ->where('can_exit', false));
        $this->actingAs($hr)->get(route('treca-lica.kapija'))->assertForbidden();
        $this->actingAs($hr)->post(route('treca-lica.posjete.izlaz', $visit))->assertForbidden();

        $sefHr = User::factory()->create(['funkcija' => 'Šef HR', 'isadmin' => false]);
        $this->actingAs($sefHr)->get(route('treca-lica.u-krugu'))->assertOk();

        $radnik = User::factory()->create(['funkcija' => 'Radnik', 'isadmin' => false]);
        $this->actingAs($radnik)->get(route('treca-lica.u-krugu'))->assertForbidden();
        $this->actingAs($radnik)->post(route('treca-lica.posjete.ulaz', $person))->assertForbidden();

        $ppz = User::factory()->create(['funkcija' => 'PPZ', 'isadmin' => false]);
        $this->actingAs($ppz)->get(route('treca-lica.kapija'))->assertOk();
        $this->actingAs($ppz)->get(route('treca-lica.u-krugu'))
            ->assertInertia(fn (Assert $page) => $page->where('can_exit', true));

        // Kartica lica prikazuje obuke i posjete.
        $this->actingAs($ppz)->get(route('treca-lica.lica.show', $person))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TrecaLica/Lica/Show')
                ->has('trainings', 1)
                ->where('trainings.0.valid_until', '2027-12-01')
                ->has('visits', 1)
                ->where('gate_status.status', 'valid')
                ->where('gate_status.in_premises', true));
    }

    private function gateUser(): User
    {
        return User::factory()->create(['funkcija' => 'Kapija', 'isadmin' => false]);
    }

    /**
     * @return array{0: ThirdParty, 1: ThirdParty, 2: ThirdPartyAnnouncement}
     */
    private function announcedPersons(string $from = '2026-12-01', string $to = '2026-12-31'): array
    {
        $announcement = ThirdPartyAnnouncement::query()->create([
            'external_company_id' => $this->company->id,
            'form_number' => '12/2026',
            'form_date' => $from,
            'service' => 'Servis trafostanice',
            'valid_from' => $from,
            'valid_to' => $to,
        ]);

        $first = ThirdParty::query()->create([
            'external_company_id' => $this->company->id,
            'last_name' => 'Hodžić',
            'first_name' => 'Amir',
            'id_card_number' => '1E2345678',
        ]);
        $second = ThirdParty::query()->create([
            'external_company_id' => $this->company->id,
            'last_name' => 'Kovač',
            'first_name' => 'Senad',
            'id_card_number' => '9K8765432',
        ]);
        $vehicle = ThirdPartyVehicle::query()->create([
            'external_company_id' => $this->company->id,
            'description' => 'Teretno vozilo',
            'registration' => 'A12-K-345',
        ]);

        $announcement->persons()->attach([$first->id, $second->id]);
        $announcement->vehicles()->attach($vehicle->id);

        return [$first, $second, $announcement];
    }

    private function createTraining(array $persons, ?ThirdPartyAnnouncement $announcement = null): ThirdPartyTraining
    {
        $announcement ??= $persons[0]->announcements()->firstOrFail();

        $training = ThirdPartyTraining::query()->create([
            'external_company_id' => $this->company->id,
            'announcement_id' => $announcement->id,
            'training_date' => '2026-12-10',
            'service_from' => $announcement->valid_from,
            'service_to' => $announcement->valid_to,
        ]);
        $training->persons()->attach(collect($persons)->pluck('id')->all());

        return $training;
    }

    private function closedTraining(ThirdParty $person, string $date): ThirdPartyTraining
    {
        $announcement = $person->announcements()->firstOrFail();

        $training = ThirdPartyTraining::query()->create([
            'external_company_id' => $this->company->id,
            'announcement_id' => $announcement->id,
            'protocol_number' => '01-100/26',
            'training_date' => $date,
        ]);
        $training->persons()->attach($person->id, [
            'valid_until' => Carbon::parse($date)->addMonthsNoOverflow(12)->toDateString(),
        ]);

        return $training;
    }
}
