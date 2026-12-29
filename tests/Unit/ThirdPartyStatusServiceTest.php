<?php

namespace Tests\Unit;

use App\Models\ExternalCompany;
use App\Models\ThirdParty;
use App\Models\ThirdPartyAnnouncement;
use App\Models\ThirdPartyTraining;
use App\Models\ThirdPartyVisit;
use App\Services\ThirdPartyStatusService;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesTrecaLicaSchema;
use Tests\TestCase;

class ThirdPartyStatusServiceTest extends TestCase
{
    use CreatesTrecaLicaSchema;

    private ThirdPartyStatusService $service;

    private ExternalCompany $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTrecaLicaSchema();
        Carbon::setTestNow('2026-12-10 09:00:00');

        $this->service = new ThirdPartyStatusService();
        $this->company = ExternalCompany::query()->create(['name' => 'Elektro d.o.o.']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->dropTrecaLicaSchema();
        parent::tearDown();
    }

    public function test_not_announced_without_announcement(): void
    {
        $person = $this->person();

        $this->assertSame(ThirdPartyStatusService::NOT_ANNOUNCED, $this->service->status($person));
    }

    public function test_not_announced_when_announcement_period_does_not_include_today(): void
    {
        $person = $this->person();
        $this->announce($person, '2026-11-01', '2026-12-09');
        $this->announce($person, '2026-12-11', '2026-12-31');
        $this->train($person, '2026-12-01', '2027-12-01');

        $this->assertSame(ThirdPartyStatusService::NOT_ANNOUNCED, $this->service->status($person));
    }

    public function test_not_announced_when_person_inactive(): void
    {
        $person = $this->person(['active' => false]);
        $this->announce($person);
        $this->train($person, '2026-12-01', '2027-12-01');

        $this->assertSame(ThirdPartyStatusService::NOT_ANNOUNCED, $this->service->status($person));
    }

    public function test_training_required_without_training(): void
    {
        $person = $this->person();
        $this->announce($person);

        $this->assertSame(ThirdPartyStatusService::TRAINING_REQUIRED, $this->service->status($person));
    }

    public function test_training_without_protocol_number_does_not_count(): void
    {
        $person = $this->person();
        $this->announce($person);
        $this->train($person, '2026-12-10', '2027-12-10', null);

        $this->assertSame(ThirdPartyStatusService::TRAINING_REQUIRED, $this->service->status($person));
    }

    public function test_training_required_when_expired(): void
    {
        $person = $this->person();
        $this->announce($person);
        $this->train($person, '2025-12-09', '2026-12-09');

        $this->assertSame(ThirdPartyStatusService::TRAINING_REQUIRED, $this->service->status($person));
    }

    public function test_valid_until_today_is_still_valid(): void
    {
        $person = $this->person();
        $this->announce($person);
        $this->train($person, '2025-12-10', '2026-12-10');

        $state = $this->service->evaluate($person);
        $this->assertSame(ThirdPartyStatusService::EXPIRING, $state['status']);
        $this->assertSame(0, $state['days_left']);
    }

    public function test_expiring_within_30_days_and_valid_after(): void
    {
        $person = $this->person();
        $this->announce($person);
        $this->train($person, '2026-01-09', '2027-01-09'); // 30 dana

        $this->assertSame(ThirdPartyStatusService::EXPIRING, $this->service->status($person));

        $other = $this->person(['id_card_number' => 'B2']);
        $this->announce($other);
        $this->train($other, '2026-01-10', '2027-01-10'); // 31 dan

        $this->assertSame(ThirdPartyStatusService::VALID, $this->service->status($other));
    }

    public function test_latest_valid_until_wins(): void
    {
        $person = $this->person();
        $this->announce($person);
        $this->train($person, '2025-01-01', '2026-01-01');
        $this->train($person, '2026-11-01', '2027-11-01');

        $state = $this->service->evaluate($person);
        $this->assertSame(ThirdPartyStatusService::VALID, $state['status']);
        $this->assertSame('2027-11-01', $state['valid_until']->toDateString());
    }

    public function test_open_visit_is_reported_and_blocks_entry(): void
    {
        $person = $this->person();
        $announcement = $this->announce($person);
        $this->train($person, '2026-12-01', '2027-12-01');

        $state = $this->service->evaluate($person);
        $this->assertFalse($state['has_open_visit']);
        $this->assertTrue($state['can_enter']);

        ThirdPartyVisit::query()->create([
            'third_party_id' => $person->id,
            'announcement_id' => $announcement->id,
            'entered_at' => now(),
        ]);

        $state = $this->service->evaluate($person);
        $this->assertSame(ThirdPartyStatusService::VALID, $state['status']);
        $this->assertTrue($state['has_open_visit']);
        $this->assertFalse($state['can_enter']);
        $this->assertTrue($this->service->hasOpenVisit($person));
    }

    private function person(array $attributes = []): ThirdParty
    {
        return ThirdParty::query()->create(array_merge([
            'external_company_id' => $this->company->id,
            'last_name' => 'Hodžić',
            'first_name' => 'Amir',
            'id_card_number' => 'A1',
            'active' => true,
        ], $attributes));
    }

    private function announce(ThirdParty $person, string $from = '2026-12-01', string $to = '2026-12-31'): ThirdPartyAnnouncement
    {
        $announcement = ThirdPartyAnnouncement::query()->create([
            'external_company_id' => $this->company->id,
            'form_date' => $from,
            'service' => 'Servis',
            'valid_from' => $from,
            'valid_to' => $to,
        ]);
        $announcement->persons()->attach($person->id);

        return $announcement;
    }

    private function train(ThirdParty $person, string $date, ?string $validUntil, ?string $protocol = '01-123/26'): ThirdPartyTraining
    {
        $announcement = $person->announcements()->first() ?? $this->announce($person);

        $training = ThirdPartyTraining::query()->create([
            'external_company_id' => $this->company->id,
            'announcement_id' => $announcement->id,
            'protocol_number' => $protocol,
            'training_date' => $date,
        ]);
        $training->persons()->attach($person->id, ['valid_until' => $protocol ? $validUntil : null]);

        return $training;
    }
}
