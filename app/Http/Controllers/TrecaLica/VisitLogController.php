<?php

namespace App\Http\Controllers\TrecaLica;

use App\Http\Controllers\Controller;
use App\Models\ExternalCompany;
use App\Models\ThirdParty;
use App\Models\ThirdPartyVisit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Faza 4: evidencija posjeta trećih lica (redovne i hitne) s exportom u Excel.
 * Pristup: Šef PPZ, PPZ, HR, Šef HR (samo čitanje) i admin.
 *
 * Hitna posjeta nema lice u registru (third_party_id je null): ime, LK i firma
 * se uzimaju sa zahtjeva za hitni ulaz.
 */
class VisitLogController extends Controller
{
    public const PER_PAGE = 50;

    /** Zaštita od pretjerano velikog exporta. */
    public const EXPORT_LIMIT = 20000;

    private const TYPES = [
        'redovan' => ThirdPartyVisit::TYPE_REGULAR,
        'hitni' => ThirdPartyVisit::TYPE_EMERGENCY,
    ];

    private const RELATIONS = [
        'person:id,external_company_id,last_name,first_name,id_card_number,deleted_at',
        'person.company:id,name',
        'announcement:id,external_company_id,form_number,service,deleted_at',
        'announcement.company:id,name',
        'emergencyRequest:id,first_name,last_name,company_name,external_company_id,id_card_number,vehicle_registration,reason',
        'vehicle:id,registration,description',
        'enteredBy:id,name',
        'exitedBy:id,name',
    ];

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        $visits = $this->query($filters)
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (ThirdPartyVisit $v) => $this->row($v));

        return Inertia::render('TrecaLica/Posjete', [
            'visits' => $visits,
            'filters' => [
                'od' => $filters['from']->toDateString(),
                'do' => $filters['to']->toDateString(),
                'firma' => $filters['company_id'],
                'lice' => $filters['person'],
                'tip' => $filters['type_key'],
            ],
            'companies' => ExternalCompany::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (ExternalCompany $c) => ['id' => (int) $c->id, 'name' => $c->name])->values(),
            'export_limit' => self::EXPORT_LIMIT,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Posjete');

        $period = $filters['from']->format('d.m.Y.').' – '.$filters['to']->format('d.m.Y.');
        $sheet->setCellValue('A1', 'Evidencija posjeta trećih lica');
        $sheet->setCellValue('A2', 'Period: '.$period);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $headers = ['Rb.', 'Lice', 'Broj LK', 'Firma', 'Tip', 'Vozilo', 'Ulaz', 'Izlaz', 'Trajanje', 'Čuvar (ulaz)', 'Čuvar (izlaz)', 'Napomena'];
        $sheet->fromArray($headers, null, 'A4');
        $headerStyle = $sheet->getStyle('A4:L4');
        $headerStyle->getFont()->setBold(true);
        $headerStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');

        $rowNumber = 5;
        $count = 0;

        $this->query($filters)->limit(self::EXPORT_LIMIT)->get()->each(function (ThirdPartyVisit $v) use ($sheet, &$rowNumber, &$count) {
            $r = $this->row($v);
            $count++;

            $sheet->fromArray([
                $count,
                $r['full_name'],
                $r['id_card_number'],
                $r['company'],
                $r['type'] === ThirdPartyVisit::TYPE_EMERGENCY ? 'Hitni' : 'Redovan',
                $r['vehicle'],
                $v->entered_at?->format('d.m.Y. H:i'),
                $v->exited_at?->format('d.m.Y. H:i') ?? 'u krugu',
                $r['duration_label'],
                $r['entered_by'],
                $r['exited_by'],
                $r['note'],
            ], null, 'A'.$rowNumber);

            // Broj LK kao tekst (vodeće nule, slova).
            $sheet->setCellValueExplicit('C'.$rowNumber, (string) ($r['id_card_number'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $rowNumber++;
        });

        $sheet->setCellValue('A'.($rowNumber + 1), 'Ukupno posjeta: '.$count);
        $sheet->getStyle('A'.($rowNumber + 1))->getFont()->setBold(true);

        foreach (range('A', 'L') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getStyle('A4:A'.max(4, $rowNumber - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->freezePane('A5');
        if ($rowNumber > 5) {
            $sheet->setAutoFilter('A4:L'.($rowNumber - 1));
        }

        $fileName = sprintf('Posjete_trecih_lica_%s_%s.xlsx', $filters['from']->format('Y-m-d'), $filters['to']->format('Y-m-d'));

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return array{from: Carbon, to: Carbon, company_id: ?int, person: string, type: ?string, type_key: string}
     */
    private function filters(Request $request): array
    {
        $request->validate([
            'od' => ['nullable', 'date_format:Y-m-d'],
            'do' => ['nullable', 'date_format:Y-m-d'],
            'firma' => ['nullable', 'integer'],
            'lice' => ['nullable', 'string', 'max:100'],
            'tip' => ['nullable', 'in:sve,redovan,hitni'],
        ], [
            'od.date_format' => 'Datum "od" nije ispravan.',
            'do.date_format' => 'Datum "do" nije ispravan.',
        ]);

        $from = $request->filled('od') ? Carbon::parse($request->query('od'))->startOfDay() : Carbon::today()->startOfMonth();
        $to = $request->filled('do') ? Carbon::parse($request->query('do'))->startOfDay() : Carbon::today();

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        $typeKey = (string) $request->query('tip', 'sve');

        return [
            'from' => $from,
            'to' => $to,
            'company_id' => $request->integer('firma') ?: null,
            'person' => trim((string) $request->query('lice', '')),
            'type' => self::TYPES[$typeKey] ?? null,
            'type_key' => array_key_exists($typeKey, self::TYPES) ? $typeKey : 'sve',
        ];
    }

    private function query(array $filters): Builder
    {
        $companyId = $filters['company_id'];
        $person = $filters['person'];

        return ThirdPartyVisit::query()
            ->with(self::RELATIONS)
            ->where('entered_at', '>=', $filters['from']->copy()->startOfDay())
            ->where('entered_at', '<', $filters['to']->copy()->addDay()->startOfDay())
            ->when($filters['type'], fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($companyId, function (Builder $q) use ($companyId) {
                // Redovna posjeta: firma s najave (istorijski tačno i ako je lice kasnije prešlo u drugu firmu).
                $q->where(function (Builder $w) use ($companyId) {
                    $w->whereHas('announcement', fn (Builder $a) => $a->where('external_company_id', $companyId))
                        ->orWhere(fn (Builder $n) => $n->whereNull('announcement_id')
                            ->whereHas('person', fn (Builder $p) => $p->where('external_company_id', $companyId)))
                        ->orWhereHas('emergencyRequest', fn (Builder $e) => $e->where('external_company_id', $companyId));
                });
            })
            ->when($person !== '', function (Builder $q) use ($person) {
                $idCard = ThirdParty::normalizeIdCard($person).'%';
                $terms = array_values(array_filter(preg_split('/\s+/u', $person) ?: []));

                $match = function (Builder $w) use ($terms, $idCard) {
                    $w->where(function (Builder $names) use ($terms) {
                        foreach ($terms as $term) {
                            $names->where(fn (Builder $n) => $n->where('last_name', 'like', $term.'%')->orWhere('first_name', 'like', $term.'%'));
                        }
                    })->orWhere('id_card_number', 'like', $idCard);
                };

                $q->where(function (Builder $w) use ($match) {
                    $w->whereHas('person', $match)->orWhereHas('emergencyRequest', $match);
                });
            })
            ->orderByDesc('entered_at')
            ->orderByDesc('id');
    }

    private function row(ThirdPartyVisit $v): array
    {
        $emergency = $v->emergencyRequest;
        $minutes = $v->entered_at && $v->exited_at ? (int) $v->entered_at->diffInMinutes($v->exited_at) : null;

        return [
            'id' => (int) $v->id,
            'type' => $v->type,
            'person_id' => $v->third_party_id ? (int) $v->third_party_id : null,
            'full_name' => $v->displayName(),
            'id_card_number' => $v->person?->id_card_number ?? $emergency?->id_card_number,
            'company' => $v->announcement?->company?->name
                ?? $v->person?->company?->name
                ?? $emergency?->company_name,
            'vehicle' => $v->vehicle
                ? trim($v->vehicle->registration.($v->vehicle->description ? ' ('.$v->vehicle->description.')' : ''))
                : $emergency?->vehicle_registration,
            'entered_at' => $v->entered_at?->toIso8601String(),
            'exited_at' => $v->exited_at?->toIso8601String(),
            'duration_minutes' => $minutes,
            'duration_label' => $minutes === null ? 'u krugu' : self::durationLabel($minutes),
            'entered_by' => $v->enteredBy?->name,
            'exited_by' => $v->exitedBy?->name,
            'note' => $v->type === ThirdPartyVisit::TYPE_EMERGENCY ? ($emergency?->reason ?? $v->note) : $v->note,
        ];
    }

    public static function durationLabel(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $hours > 0 ? sprintf('%d h %02d min', $hours, $rest) : sprintf('%d min', $rest);
    }
}
