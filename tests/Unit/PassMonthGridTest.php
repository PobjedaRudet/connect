<?php

namespace Tests\Unit;

use App\Services\PassMonthGridService;
use Tests\TestCase;

class PassMonthGridTest extends TestCase
{
    public function test_day_cell_splits_private_and_business_and_counts_approvals(): void
    {
        config(['app.timezone' => 'Europe/Sarajevo']);

        $grid = (new PassMonthGridService())->build([
            $this->pass(1, 'privatni', true, '2026-10-19 08:00:00', '2026-10-19 08:39:00'),
            $this->pass(1, 'službeni', false, '2026-10-19 10:00:00', '2026-10-19 11:00:00'),
            $this->pass(1, 'sluzbeni', true, '2026-10-19 12:00:00', '2026-10-19 12:20:00'),
            $this->pass(2, 'privatni', false, '2026-10-20 09:00:00', null),
        ]);

        $day = $grid[1]['2026-10-19'];
        $this->assertSame(1, $day['private_total']);
        $this->assertSame(1, $day['private_approved']);
        $this->assertSame(2, $day['business_total']);
        $this->assertSame(1, $day['business_approved']);
        $this->assertSame(30, $day['private_minutes']);
        $this->assertSame(60, $day['business_minutes']);
        $this->assertCount(3, $day['passes']);

        $service = new PassMonthGridService();
        $this->assertSame("P 1/1 · 0:30\nS 1/2 · 1:00", $service->cellText($day));
        $this->assertSame('0/1', $service->fraction(0, 1));
        $this->assertSame('P 0/1 · 0:30', $service->cellText($grid[2]['2026-10-20']));

        $derived = $service->build([[
            'id' => 9,
            'employee_id' => 3,
            'type' => 'privatni',
            'approved' => true,
            'status' => 'closed',
            'start' => '2026-10-19 08:00:00',
            'end' => '2026-10-19 08:39:00',
            'minutes' => null,
            'reason' => '',
        ]]);
        $this->assertSame(39, $derived[3]['2026-10-19']['private_minutes']);
        $this->assertSame('P 1/1 · 0:39', $service->cellText($derived[3]['2026-10-19']));
    }

    /**
     * @return array<string, mixed>
     */
    private function pass(int $employeeId, string $type, bool $approved, string $start, ?string $end): array
    {
        return [
            'id' => $employeeId * 10,
            'employee_id' => $employeeId,
            'type' => $type,
            'approved' => $approved,
            'status' => $end ? 'closed' : 'open',
            'start' => $start,
            'end' => $end,
            'minutes' => 30,
            'reason' => 'Kašnjenje',
        ];
    }
}
