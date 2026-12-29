<?php

namespace App\Services;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PassMonthGridService
{
    /**
     * @param  iterable<int, array<string, mixed>>  $passes
     * @return array<int, array<string, array<string, mixed>>>
     */
    public function build(iterable $passes): array
    {
        $tz = config('app.timezone');
        $grid = [];

        foreach ($passes as $pass) {
            $start = $pass['start'] ?? null;
            if (!$start) {
                continue;
            }

            $employeeId = (int) ($pass['employee_id'] ?? 0);
            if ($employeeId <= 0) {
                continue;
            }

            $date = Carbon::parse($start)->timezone($tz)->toDateString();
            $type = $this->normalizeType((string) ($pass['type'] ?? ''));
            $approved = (bool) ($pass['approved'] ?? false);

            if (!isset($grid[$employeeId][$date])) {
                $grid[$employeeId][$date] = $this->emptyCell();
            }

            $bucket = $type === 'službeni' ? 'business' : 'private';
            $minutes = $this->minutes($pass, $start);
            $grid[$employeeId][$date][$bucket . '_total']++;
            if ($approved) {
                $grid[$employeeId][$date][$bucket . '_approved']++;
            }
            if ($minutes !== null) {
                $minutesKey = $bucket . '_minutes';
                $grid[$employeeId][$date][$minutesKey] = (int) ($grid[$employeeId][$date][$minutesKey] ?? 0) + $minutes;
            }

            $grid[$employeeId][$date]['passes'][] = [
                'id' => (int) ($pass['id'] ?? 0),
                'type' => $type,
                'approved' => $approved,
                'status' => (string) ($pass['status'] ?? ''),
                'start' => Carbon::parse($start)->timezone($tz)->format('H:i'),
                'end' => !empty($pass['end'])
                    ? Carbon::parse($pass['end'])->timezone($tz)->format('H:i')
                    : null,
                'minutes' => $minutes,
                'reason' => trim((string) ($pass['reason'] ?? '')),
            ];
        }

        return $grid;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function download(array $data): StreamedResponse
    {
        $spreadsheet = $this->spreadsheet($data);
        $month = (string) ($data['month'] ?? 'izlaznice');
        $filename = 'izlaznice-' . $month . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function spreadsheet(array $data): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Izlaznice');

        $days = $data['days'] ?? [];
        $employees = $data['employees'] ?? [];
        $grid = $data['grid'] ?? [];

        $sheet->setCellValue('A1', 'Izlaznice po danima');
        $sheet->setCellValue('A2', 'P = privatna, S = službena. Broj je potvrđene/ukupno, iza njega je trajanje (sati:minute).');
        $sheet->setCellValue('A3', (string) ($data['department_name'] ?? ''));

        $sheet->setCellValue('A5', 'Radnik');
        $sheet->setCellValue('B5', 'Ukupno P');
        $sheet->setCellValue('C5', 'Ukupno S');

        $column = 4;
        foreach ($days as $day) {
            $sheet->setCellValue([$column, 5], (int) ($day['day'] ?? 0));
            $sheet->getStyle([$column, 5])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            if (!empty($day['isWeekend'])) {
                $sheet->getStyle([$column, 5])->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('F3F4F6');
            }
            $column++;
        }

        $sheet->getStyle('A5:C5')->getFont()->setBold(true);
        $sheet->freezePane('D6');
        $sheet->getColumnDimension('A')->setWidth(28);
        $sheet->getColumnDimension('B')->setWidth(16);
        $sheet->getColumnDimension('C')->setWidth(16);

        $row = 6;
        foreach ($employees as $employee) {
            $employeeId = (int) ($employee['id'] ?? 0);
            $daysForEmployee = $grid[$employeeId] ?? $grid[(string) $employeeId] ?? [];
            $totals = $this->totals($daysForEmployee);

            $sheet->setCellValue('A' . $row, (string) ($employee['full_name'] ?? ''));
            $sheet->setCellValue('B' . $row, $this->bucketText(
                (int) $totals['private_approved'],
                (int) $totals['private_total'],
                $totals['private_minutes']
            ));
            $sheet->setCellValue('C' . $row, $this->bucketText(
                (int) $totals['business_approved'],
                (int) $totals['business_total'],
                $totals['business_minutes']
            ));

            $column = 4;
            foreach ($days as $day) {
                $date = (string) ($day['date'] ?? '');
                $cell = $daysForEmployee[$date] ?? null;
                $text = $this->cellText(is_array($cell) ? $cell : null);
                $sheet->setCellValue([$column, $row], $text);
                $sheet->getStyle([$column, $row])->getAlignment()
                    ->setWrapText(true)
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setVertical(Alignment::VERTICAL_CENTER);

                if ($text !== '') {
                    $approved = (int) ($cell['private_approved'] ?? 0) + (int) ($cell['business_approved'] ?? 0);
                    $total = (int) ($cell['private_total'] ?? 0) + (int) ($cell['business_total'] ?? 0);
                    $color = $approved === $total ? 'ECFDF5' : 'FFFBEB';
                    $sheet->getStyle([$column, $row])->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB($color);
                } elseif (!empty($day['isWeekend'])) {
                    $sheet->getStyle([$column, $row])->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('F9FAFB');
                }

                $column++;
            }

            $sheet->getRowDimension($row)->setRowHeight(32);
            $row++;
        }

        $this->writeDetails($spreadsheet, $employees, $grid);

        return $spreadsheet;
    }

    /**
     * @param  array<string, mixed>|null  $cell
     */
    public function cellText(?array $cell): string
    {
        if ($cell === null) {
            return '';
        }

        $lines = [];
        $private = $this->fraction((int) ($cell['private_approved'] ?? 0), (int) ($cell['private_total'] ?? 0));
        $business = $this->fraction((int) ($cell['business_approved'] ?? 0), (int) ($cell['business_total'] ?? 0));

        if ($private !== '') {
            $lines[] = 'P ' . $this->withDuration($private, $cell['private_minutes'] ?? null);
        }
        if ($business !== '') {
            $lines[] = 'S ' . $this->withDuration($business, $cell['business_minutes'] ?? null);
        }

        return implode("\n", $lines);
    }

    public function formatMinutes(int $minutes): string
    {
        $minutes = max($minutes, 0);
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return sprintf('%d:%02d', $hours, $rest);
    }

    public function fraction(int $approved, int $total): string
    {
        if ($total <= 0) {
            return '';
        }

        return $approved . '/' . $total;
    }

    /**
     * @return array{private_total: int, private_approved: int, business_total: int, business_approved: int, passes: list<array<string, mixed>>}
     */
    private function emptyCell(): array
    {
        return [
            'private_total' => 0,
            'private_approved' => 0,
            'private_minutes' => null,
            'business_total' => 0,
            'business_approved' => 0,
            'business_minutes' => null,
            'passes' => [],
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $days
     * @return array{private_total: int, private_approved: int, business_total: int, business_approved: int}
     */
    private function totals(array $days): array
    {
        $totals = [
            'private_total' => 0,
            'private_approved' => 0,
            'private_minutes' => null,
            'business_total' => 0,
            'business_approved' => 0,
            'business_minutes' => null,
        ];

        foreach ($days as $cell) {
            $totals['private_total'] += (int) ($cell['private_total'] ?? 0);
            $totals['private_approved'] += (int) ($cell['private_approved'] ?? 0);
            $totals['business_total'] += (int) ($cell['business_total'] ?? 0);
            $totals['business_approved'] += (int) ($cell['business_approved'] ?? 0);
            foreach (['private_minutes', 'business_minutes'] as $key) {
                if (!array_key_exists($key, $cell) || $cell[$key] === null) {
                    continue;
                }
                $totals[$key] = (int) ($totals[$key] ?? 0) + (int) $cell[$key];
            }
        }

        return $totals;
    }

    /**
     * @param  list<array<string, mixed>>  $employees
     * @param  array<int|string, array<string, array<string, mixed>>>  $grid
     */
    private function writeDetails(Spreadsheet $spreadsheet, array $employees, array $grid): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Detalji');

        $headers = ['Radnik', 'Datum', 'Tip', 'Potvrđena', 'Status', 'Od', 'Do', 'Trajanje', 'Razlog'];
        foreach ($headers as $index => $header) {
            $sheet->setCellValue([$index + 1, 1], $header);
        }
        $sheet->getStyle('A1:I1')->getFont()->setBold(true);
        $sheet->freezePane('A2');

        $names = [];
        foreach ($employees as $employee) {
            $names[(int) ($employee['id'] ?? 0)] = (string) ($employee['full_name'] ?? '');
        }

        $row = 2;
        foreach ($grid as $employeeId => $days) {
            $name = $names[(int) $employeeId] ?? '';
            if ($name === '' && !array_key_exists((int) $employeeId, $names)) {
                continue;
            }

            foreach ($days as $date => $cell) {
                foreach ($cell['passes'] ?? [] as $pass) {
                    $sheet->setCellValue('A' . $row, $name);
                    $sheet->setCellValue('B' . $row, (string) $date);
                    $sheet->setCellValue('C' . $row, ($pass['type'] ?? '') === 'službeni' ? 'Službena' : 'Privatna');
                    $sheet->setCellValue('D' . $row, !empty($pass['approved']) ? 'Da' : 'Ne');
                    $sheet->setCellValue('E' . $row, (string) ($pass['status'] ?? ''));
                    $sheet->setCellValue('F' . $row, (string) ($pass['start'] ?? ''));
                    $sheet->setCellValue('G' . $row, (string) ($pass['end'] ?? ''));
                    $sheet->setCellValue('H' . $row, isset($pass['minutes']) && $pass['minutes'] !== null
                        ? $this->formatMinutes((int) $pass['minutes'])
                        : '');
                    $sheet->setCellValue('I' . $row, (string) ($pass['reason'] ?? ''));
                    $row++;
                }
            }
        }

        foreach (range('A', 'I') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
    }

    private function normalizeType(string $type): string
    {
        $type = mb_strtolower(trim($type));

        if (in_array($type, ['službeni', 'sluzbeni'], true)) {
            return 'službeni';
        }

        return 'privatni';
    }

    /**
     * @param  array<string, mixed>  $pass
     */
    private function minutes(array $pass, mixed $start): ?int
    {
        if (isset($pass['minutes']) && $pass['minutes'] !== null && $pass['minutes'] !== '') {
            return max((int) $pass['minutes'], 0);
        }

        if (empty($pass['end']) || !$start) {
            return null;
        }

        return max((int) round(abs(Carbon::parse($start)->diffInMinutes(Carbon::parse($pass['end'])))), 0);
    }

    private function withDuration(string $count, mixed $minutes): string
    {
        if ($minutes === null || $minutes === '') {
            return $count;
        }

        return $count . ' · ' . $this->formatMinutes((int) $minutes);
    }

    private function bucketText(int $approved, int $total, mixed $minutes): string
    {
        $count = $this->fraction($approved, $total);
        if ($count === '') {
            return '';
        }

        return $this->withDuration($count, $minutes);
    }
}
