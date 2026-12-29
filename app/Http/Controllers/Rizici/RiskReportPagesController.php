<?php

namespace App\Http\Controllers\Rizici;

use App\Http\Controllers\Controller;
use App\Models\RiskAssessment;
use App\Models\RiskItem;
use App\Models\User;
use App\Services\RiskRating;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\TblWidth;
use PhpOffice\PhpWord\Style\Table as TableStyle;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RiskReportPagesController extends Controller
{
    public function show(Request $request, RiskAssessment $riskAssessment): Response
    {
        $riskAssessment->load(['preparedBy:id,name,funkcija', 'approvedBy:id,name,funkcija']);

        return Inertia::render('Rizici/Obrazac', [
            'title' => $this->title($riskAssessment),
            'assessment' => [
                'id' => (int) $riskAssessment->id,
                'year' => (int) $riskAssessment->year,
                'status' => $riskAssessment->status,
                'status_label' => $riskAssessment->status === RiskAssessment::STATUS_APPROVED ? 'odobreno' : 'nacrt',
            ],
            'groups' => $this->groups($riskAssessment),
            'prepared' => $this->signature($riskAssessment->preparedBy, $riskAssessment->prepared_at),
            'approved' => $this->signature($riskAssessment->approvedBy, $riskAssessment->approved_at),
            'can_approve' => $riskAssessment->status === RiskAssessment::STATUS_DRAFT,
            'can_revert' => $riskAssessment->status === RiskAssessment::STATUS_APPROVED
                && (bool) $request->user()?->isadmin,
        ]);
    }

    public function docx(RiskAssessment $riskAssessment): BinaryFileResponse
    {
        $riskAssessment->load(['preparedBy:id,name,funkcija', 'approvedBy:id,name,funkcija']);

        $phpWord = new PhpWord();
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(9);

        $section = $phpWord->addSection([
            'paperSize' => 'A4',
            'orientation' => 'landscape',
            'marginTop' => 700,
            'marginRight' => 600,
            'marginBottom' => 700,
            'marginLeft' => 600,
        ]);

        $tight = ['spaceBefore' => 0, 'spaceAfter' => 0];
        $section->addText('Obrazac br. 6.1.01.2', ['bold' => true, 'size' => 11], $tight);
        $section->addText($this->title($riskAssessment), ['bold' => true, 'size' => 14], [
            'alignment' => 'center',
            'spaceBefore' => 80,
            'spaceAfter' => 200,
        ]);

        $widths = [700, 1450, 1500, 1750, 2650, 1550, 2000, 2100, 1500];
        $columns = count($widths);
        $tableWidth = array_sum($widths);

        $table = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '666666',
            'cellMargin' => 40,
            'width' => $tableWidth,
            'unit' => TblWidth::TWIP,
            'layout' => TableStyle::LAYOUT_FIXED,
        ]);

        $table->addRow(null, ['tblHeader' => true]);
        foreach ([
            'R.br.',
            'Standard',
            'Odjel',
            'Proces',
            'Mogući rizik',
            'Ocjena (V×U)',
            'Utvrđena prilika',
            'Planirane mjere',
            'Odgovorna funkcija',
        ] as $index => $label) {
            $table->addCell($widths[$index], ['bgColor' => 'F1F5F9', 'vAlign' => 'center', 'noWrap' => false])
                ->addText($label, ['bold' => true, 'size' => 8], ['alignment' => 'center', ...$tight]);
        }

        $body = ['size' => 8];

        foreach ($this->groups($riskAssessment) as $group) {
            $table->addRow();
            $table->addCell($tableWidth, [
                'gridSpan' => $columns,
                'bgColor' => 'E2E8F0',
                'vAlign' => 'center',
                'noWrap' => false,
            ])->addText($group['standard'], ['bold' => true, 'size' => 9], $tight);

            if ($group['rows'] === []) {
                $table->addRow();
                $table->addCell($tableWidth, ['gridSpan' => $columns, 'vAlign' => 'center', 'noWrap' => false])
                    ->addText('Nema zapisa.', ['italic' => true, 'size' => 8, 'color' => '64748B'], $tight);

                continue;
            }

            foreach ($group['rows'] as $row) {
                $table->addRow();
                $values = [
                    (string) $row['number'],
                    (string) $row['standard'],
                    (string) ($row['department'] ?? ''),
                    (string) ($row['process'] ?? ''),
                    (string) ($row['risk'] ?? ''),
                    $row['probability'].'×'.$row['impact'].' '.$row['rating'],
                    (string) ($row['opportunity'] ?? ''),
                    (string) ($row['planned_measures'] ?? ''),
                    (string) ($row['responsible_function'] ?? ''),
                ];

                foreach ($values as $index => $value) {
                    $table->addCell($widths[$index], ['vAlign' => 'top', 'noWrap' => false])
                        ->addText($value, $index === 5 ? ['bold' => true, 'size' => 8] : $body, $tight);
                }
            }
        }

        $table->addRow();
        $this->writeSignatureCell(
            $table,
            array_sum(array_slice($widths, 0, 5)),
            5,
            'Izradio',
            $this->signature($riskAssessment->preparedBy, $riskAssessment->prepared_at),
        );
        $this->writeSignatureCell(
            $table,
            array_sum(array_slice($widths, 5)),
            $columns - 5,
            'Odobrio',
            $this->signature($riskAssessment->approvedBy, $riskAssessment->approved_at),
        );

        $tempBase = tempnam(sys_get_temp_dir(), 'obrazac');
        $tempFile = $tempBase.'.docx';
        if (is_file($tempBase)) {
            unlink($tempBase);
        }

        IOFactory::createWriter($phpWord, 'Word2007')->save($tempFile);

        return response()->download($tempFile, 'Obrazac-6.1.01.2-rizici-'.$riskAssessment->year.'.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    public function approve(Request $request, RiskAssessment $riskAssessment): RedirectResponse
    {
        if ($riskAssessment->status !== RiskAssessment::STATUS_DRAFT) {
            abort(403);
        }

        $now = now();
        $riskAssessment->status = RiskAssessment::STATUS_APPROVED;
        $riskAssessment->approved_by = $request->user()->id;
        $riskAssessment->approved_at = $now;

        if ($riskAssessment->prepared_by === null) {
            $riskAssessment->prepared_by = $request->user()->id;
            $riskAssessment->prepared_at = $now;
        }

        $riskAssessment->save();

        return redirect()->route('rizici.obrazac', $riskAssessment);
    }

    public function revert(Request $request, RiskAssessment $riskAssessment): RedirectResponse
    {
        if (! $request->user()?->isadmin) {
            abort(403);
        }

        if ($riskAssessment->status !== RiskAssessment::STATUS_APPROVED) {
            abort(403);
        }

        $riskAssessment->status = RiskAssessment::STATUS_DRAFT;
        $riskAssessment->approved_by = null;
        $riskAssessment->approved_at = null;
        $riskAssessment->save();

        return redirect()->route('rizici.obrazac', $riskAssessment);
    }

    private function title(RiskAssessment $assessment): string
    {
        return 'PROCJENA RIZIKA I PRILIKA "POBJEDA-RUDET" SA MJERAMA za '.$assessment->year.'. godinu';
    }

    /**
     * @return list<array{standard: string, rows: list<array<string, mixed>>}>
     */
    private function groups(RiskAssessment $assessment): array
    {
        $items = RiskItem::query()
            ->with('department:id,name')
            ->where('risk_assessment_id', $assessment->id)
            ->get()
            ->groupBy('standard');

        $number = 0;
        $groups = [];

        foreach (app(RiskRating::class)->standards() as $standard) {
            $rows = ($items->get($standard) ?? collect())
                ->sort(function (RiskItem $left, RiskItem $right): int {
                    $byName = strcmp(
                        mb_strtolower((string) $left->department?->name, 'UTF-8'),
                        mb_strtolower((string) $right->department?->name, 'UTF-8'),
                    );

                    return $byName !== 0 ? $byName : ($left->id <=> $right->id);
                })
                ->values()
                ->map(function (RiskItem $item) use (&$number, $standard) {
                    $number++;
                    $opportunity = trim((string) $item->opportunity_action);

                    return [
                        'number' => $number,
                        'standard' => $standard,
                        'department' => $item->department?->name,
                        'process' => $item->process,
                        'risk' => $item->risk_description,
                        'probability' => (int) $item->probability,
                        'impact' => (int) $item->impact,
                        'rating' => $item->rating,
                        'opportunity' => $item->has_opportunity && $opportunity !== '' ? $item->opportunity_action : 'Ne',
                        'planned_measures' => $item->planned_measures,
                        'responsible_function' => $item->responsible_function,
                    ];
                })
                ->all();

            $groups[] = [
                'standard' => $standard,
                'rows' => $rows,
            ];
        }

        return $groups;
    }

    /**
     * @return array{name: ?string, funkcija: ?string, at: ?string}
     */
    private function signature(?User $user, ?Carbon $at): array
    {
        return [
            'name' => $user?->name,
            'funkcija' => $user?->funkcija,
            'at' => $at?->timezone(config('app.timezone'))->format('d.m.Y. H:i'),
        ];
    }

    /**
     * @param  array{name: ?string, funkcija: ?string, at: ?string}  $signature
     */
    private function writeSignatureCell(Table $table, int $width, int $span, string $label, array $signature): void
    {
        $cell = $table->addCell($width, ['gridSpan' => $span, 'vAlign' => 'top', 'noWrap' => false]);
        $tight = ['spaceBefore' => 0, 'spaceAfter' => 0];

        $cell->addText($label, ['bold' => true, 'size' => 9], ['spaceBefore' => 40, 'spaceAfter' => 60]);

        if ($signature['name']) {
            $cell->addText($signature['name'], ['bold' => true, 'size' => 9], $tight);
        }

        if ($signature['funkcija']) {
            $cell->addText($signature['funkcija'], ['size' => 9], $tight);
        }

        if ($signature['at']) {
            $cell->addText($signature['at'], ['size' => 9], $tight);
        }
    }
}
