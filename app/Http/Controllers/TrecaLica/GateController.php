<?php

namespace App\Http\Controllers\TrecaLica;

use App\Http\Controllers\Controller;
use App\Models\ModuleSetting;
use App\Models\ThirdParty;
use App\Models\ThirdPartyAnnouncement;
use App\Models\ThirdPartyEmergencyRequest;
use App\Models\ThirdPartyTraining;
use App\Models\ThirdPartyVehicle;
use App\Models\ThirdPartyVisit;
use App\Services\ThirdPartyStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpWord\TemplateProcessor;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kapija za treća lica: pretraga lica, edukacija (Spisak), ulaz i izlaz.
 * Sve provjere statusa se rade ovdje, UI ih samo prikazuje.
 */
class GateController extends Controller
{
    public const TEMPLATE_PATH = 'app/treca-lica/spisak_edukacije_template.docx';

    private const RESULT_LIMIT = 20;

    private const ACTIVE_ANNOUNCEMENTS_LIMIT = 100;

    public function __construct(private readonly ThirdPartyStatusService $statusService)
    {
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        $results = mb_strlen($search) >= 2 ? $this->search($search) : [];

        $pending = ThirdPartyTraining::query()
            ->pending()
            ->with(['company:id,name', 'persons:id,last_name,first_name', 'announcement:id,form_number,service'])
            ->orderByDesc('training_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ThirdPartyTraining $t) => $this->trainingPayload($t))
            ->values();

        return Inertia::render('TrecaLica/Kapija', [
            'filters' => ['q' => $search],
            'results' => $results,
            'training_groups' => $this->trainingGroups($results),
            'pending_trainings' => $pending,
            'highlight_training' => $request->integer('edukacija') ?: null,
            'training_validity_months' => ModuleSetting::trainingValidityMonths(),
            'present_count' => ThirdPartyVisit::query()->open()->count(),
            'emergency_requests' => $this->emergencyRequestsForGate(),
            'active_announcements' => $this->activeAnnouncementsForGate(),
        ]);
    }

    /**
     * Najave koje danas važe, s licima i njihovim statusom na kapiji (fiksan broj upita).
     */
    private function activeAnnouncementsForGate(): array
    {
        $announcements = ThirdPartyAnnouncement::query()
            ->active()
            ->with([
                'company:id,name',
                'persons' => fn ($q) => $q->orderBy('last_name')->orderBy('first_name'),
                'vehicles:third_party_vehicles.id,registration,description',
            ])
            ->orderBy('valid_to')
            ->orderBy('id')
            ->limit(self::ACTIVE_ANNOUNCEMENTS_LIMIT)
            ->get();

        $persons = $announcements->flatMap(fn (ThirdPartyAnnouncement $a) => $a->persons)->unique('id')->values();
        $states = $this->statusService->evaluateMany($persons);

        return $announcements->map(fn (ThirdPartyAnnouncement $a) => [
            'id' => (int) $a->id,
            'form_number' => $a->form_number,
            'service' => $a->service,
            'company' => $a->company?->name,
            'valid_from' => $a->valid_from?->toDateString(),
            'valid_to' => $a->valid_to?->toDateString(),
            'persons' => $a->persons->map(fn (ThirdParty $p) => [
                'id' => (int) $p->id,
                'full_name' => $p->full_name,
                'id_card_number' => $p->id_card_number,
                'status' => $states[$p->id]['status'] ?? ThirdPartyStatusService::NOT_ANNOUNCED,
                'in_premises' => (bool) ($states[$p->id]['has_open_visit'] ?? false),
            ])->values()->all(),
            'vehicles' => $a->vehicles->map(fn (ThirdPartyVehicle $v) => trim($v->registration.($v->description ? ' ('.$v->description.')' : '')))->values()->all(),
        ])->values()->all();
    }

    /**
     * Faza 3: današnji zahtjevi za hitni ulaz (Kapija ih osvježava pollingom).
     */
    private function emergencyRequestsForGate(): array
    {
        return ThirdPartyEmergencyRequest::query()
            ->forGateToday()
            ->with(['requestedBy:id,name', 'decidedBy:id,name', 'visit:id,entered_at,exited_at'])
            ->orderByRaw("case status when 'approved' then 0 when 'pending' then 1 else 2 end")
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ThirdPartyEmergencyRequest $r) => $r->toListPayload())
            ->values()
            ->all();
    }

    /**
     * Nova edukacija: izabrana lica iste (aktivne) najave kojima treba obuka.
     */
    public function storeTraining(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'announcement_id' => ['required', 'integer'],
            'person_ids' => ['required', 'array', 'min:1'],
            'person_ids.*' => ['integer', 'distinct'],
            'q' => ['nullable', 'string', 'max:100'],
        ], [
            'announcement_id.required' => 'Najava nije izabrana.',
            'person_ids.required' => 'Izaberite barem jedno lice za edukaciju.',
            'person_ids.min' => 'Izaberite barem jedno lice za edukaciju.',
        ]);

        $announcement = ThirdPartyAnnouncement::query()->find($data['announcement_id']);

        if (!$announcement || !$announcement->isActive()) {
            throw ValidationException::withMessages(['announcement_id' => 'Najava ne postoji ili danas ne važi.']);
        }

        $persons = $announcement->persons()->whereIn('third_parties.id', $data['person_ids'])->get();

        if ($persons->count() !== count($data['person_ids'])) {
            throw ValidationException::withMessages(['person_ids' => 'Sva izabrana lica moraju biti na istoj najavi.']);
        }

        $errors = [];
        $states = $this->statusService->evaluateMany($persons);
        $pendingIds = $this->pendingTrainingIds($persons->pluck('id')->all());
        $pendingTrainings = ThirdPartyTraining::query()->whereIn('id', array_values($pendingIds))->get()->keyBy('id');

        foreach ($persons as $person) {
            $status = $states[$person->id]['status'];
            if (!in_array($status, [ThirdPartyStatusService::TRAINING_REQUIRED, ThirdPartyStatusService::EXPIRING], true)) {
                $errors[] = $person->full_name.': obuka nije potrebna ('.$this->statusLabel($status).').';
                continue;
            }

            $pending = isset($pendingIds[$person->id]) ? $pendingTrainings->get($pendingIds[$person->id]) : null;
            if ($pending) {
                $errors[] = $person->full_name.': već je na edukaciji od '.$pending->training_date->format('d.m.Y.').' koja čeka broj protokola.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages(['person_ids' => implode(' ', $errors)]);
        }

        $training = DB::transaction(function () use ($announcement, $persons, $request) {
            $training = ThirdPartyTraining::query()->create([
                'external_company_id' => $announcement->external_company_id,
                'announcement_id' => $announcement->id,
                'protocol_number' => null,
                'training_date' => Carbon::today(),
                'service_from' => $announcement->valid_from,
                'service_to' => $announcement->valid_to,
                'conducted_by' => $request->user()->id,
            ]);

            $training->persons()->attach($persons->pluck('id')->all());

            return $training;
        });

        return redirect()
            ->route('treca-lica.kapija', array_filter(['q' => $data['q'] ?? null, 'edukacija' => $training->id]))
            ->with('success', 'Edukacija je kreirana. Odštampajte Spisak, dajte ga na potpis i protokolišite.');
    }

    /**
     * Word: "Spisak radnika koji su prošli edukaciju" popunjen podacima edukacije.
     */
    public function printTraining(ThirdPartyTraining $training): BinaryFileResponse
    {
        $templatePath = storage_path(self::TEMPLATE_PATH);
        if (!file_exists($templatePath)) {
            abort(500, 'Nedostaje Word šablon storage/app/treca-lica/spisak_edukacije_template.docx.');
        }

        $training->loadMissing(['company:id,name', 'persons', 'announcement.vehicles']);

        try {
            $tpl = new TemplateProcessor($templatePath);
        } catch (\Throwable $e) {
            abort(500, 'Ne mogu otvoriti Word šablon: '.$e->getMessage());
        }

        $date = $training->training_date?->format('d.m.Y.') ?? '';

        $tpl->setValue('broj', (string) ($training->protocol_number ?? ''));
        $tpl->setValue('datum', $date);
        $tpl->setValue('firma', (string) ($training->company?->name ?? ''));
        $tpl->setValue('period_od', $training->service_from?->format('d.m.Y.') ?? '___________');
        $tpl->setValue('period_do', $training->service_to?->format('d.m.Y.') ?? '___________');

        $persons = $training->persons->sortBy(fn (ThirdParty $p) => $p->full_name, SORT_NATURAL | SORT_FLAG_CASE)->values();
        $rows = $persons->map(fn (ThirdParty $p, int $i) => [
            'r_rb' => ($i + 1).'.',
            'r_ime' => trim($p->first_name.' '.$p->last_name),
            'r_datum' => $date,
        ])->all();
        $this->cloneRows($tpl, 'r_rb', $rows, ['r_rb', 'r_ime', 'r_datum']);

        $vehicles = $training->announcement?->vehicles ?? collect();
        $vehicleRows = $vehicles->values()->map(fn (ThirdPartyVehicle $v, int $i) => [
            'v_rb' => ($i + 1).'.',
            'v_opis' => (string) ($v->description ?? ''),
            'v_reg' => (string) $v->registration,
        ])->all();
        $this->cloneRows($tpl, 'v_rb', $vehicleRows, ['v_rb', 'v_opis', 'v_reg']);

        $tmpPath = tempnam(sys_get_temp_dir(), 'spisak_edukacije_');
        if ($tmpPath === false) {
            abort(500, 'Neuspješno kreiranje privremene datoteke.');
        }
        $outPath = $tmpPath.'.docx';

        try {
            $tpl->saveAs($outPath);
        } catch (\Throwable $e) {
            @unlink($tmpPath);
            abort(500, 'Greška pri snimanju Word dokumenta: '.$e->getMessage());
        }
        @unlink($tmpPath);

        $company = preg_replace('/[^\pL\pN]+/u', '-', (string) ($training->company?->name ?? 'firma'));
        $fileName = sprintf('Spisak_edukacije_%s_%s.docx', trim($company, '-'), $training->training_date?->format('Y-m-d'));

        return response()->download($outPath, $fileName)->deleteFileAfterSend(true);
    }

    /**
     * Zaključenje edukacije: broj protokola (obavezan) i opcionalni sken.
     * valid_until = datum edukacije + važenje iz postavke u tom trenutku.
     */
    public function closeTraining(Request $request, ThirdPartyTraining $training): RedirectResponse
    {
        $data = $request->validate([
            'protocol_number' => ['required', 'string', 'max:50'],
            'scan' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'q' => ['nullable', 'string', 'max:100'],
        ], [
            'protocol_number.required' => 'Broj protokola je obavezan.',
            'protocol_number.max' => 'Broj protokola može imati najviše 50 znakova.',
            'scan.mimes' => 'Sken mora biti PDF, JPG ili PNG.',
            'scan.max' => 'Sken može imati najviše 10 MB.',
        ]);

        if ($training->isClosed()) {
            throw ValidationException::withMessages(['protocol_number' => 'Edukacija je već zaključena (broj '.$training->protocol_number.').']);
        }

        $months = ModuleSetting::trainingValidityMonths();
        $validUntil = $training->training_date->copy()->addMonthsNoOverflow($months)->toDateString();

        DB::transaction(function () use ($training, $data, $request, $validUntil) {
            $attributes = ['protocol_number' => trim($data['protocol_number'])];

            if ($request->hasFile('scan')) {
                $attributes['scan_path'] = $request->file('scan')->store(ThirdPartyTraining::SCAN_DIRECTORY, ThirdPartyTraining::SCAN_DISK);
            }

            $training->update($attributes);

            DB::table('third_party_training_person')
                ->where('training_id', $training->id)
                ->update(['valid_until' => $validUntil]);
        });

        return redirect()
            ->route('treca-lica.kapija', array_filter(['q' => $data['q'] ?? null]))
            ->with('success', 'Edukacija je zaključena. Obuka važi do '.Carbon::parse($validUntil)->format('d.m.Y.').'.');
    }

    public function trainingScan(ThirdPartyTraining $training): StreamedResponse
    {
        $disk = Storage::disk(ThirdPartyTraining::SCAN_DISK);

        abort_if(!$training->scan_path || !$disk->exists($training->scan_path), 404, 'Sken nije pronađen.');

        $extension = pathinfo($training->scan_path, PATHINFO_EXTENSION);
        $name = 'Spisak-edukacije-'.($training->protocol_number ? str_replace(['/', '\\'], '-', $training->protocol_number) : $training->id)
            .($extension ? '.'.$extension : '');

        return $disk->response($training->scan_path, $name);
    }

    /**
     * Upis ulaza: samo za status valid/expiring i bez otvorene posjete.
     */
    public function storeEntry(Request $request, ThirdParty $thirdParty): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($thirdParty, $data, $request) {
            // Zaključaj lice da dva čuvara ne upišu ulaz u isto vrijeme.
            $person = ThirdParty::query()->lockForUpdate()->findOrFail($thirdParty->id);
            $state = $this->statusService->evaluate($person);

            if ($state['has_open_visit']) {
                throw ValidationException::withMessages(['entry' => $person->full_name.' je već u krugu (ulaz '.$state['open_visit']->entered_at->format('d.m.Y. H:i').'). Prvo upišite izlaz.']);
            }

            if (!in_array($state['status'], ThirdPartyStatusService::ENTRY_ALLOWED, true)) {
                $message = match ($state['status']) {
                    ThirdPartyStatusService::NOT_ANNOUNCED => 'Ulaz nije dozvoljen: lice nema najavu koja danas važi.',
                    default => 'Ulaz nije dozvoljen: lice nema važeću obuku o mjerama zaštite.',
                };
                throw ValidationException::withMessages(['entry' => $message]);
            }

            /** @var ThirdPartyAnnouncement $announcement */
            $announcement = $state['announcement'];
            $vehicleId = $data['vehicle_id'] ?? null;

            if ($vehicleId) {
                $allowed = $person->announcements()
                    ->active()
                    ->whereHas('vehicles', fn ($q) => $q->where('third_party_vehicles.id', $vehicleId))
                    ->exists();

                if (!$allowed) {
                    throw ValidationException::withMessages(['vehicle_id' => 'Vozilo nije na najavi koja danas važi.']);
                }
            }

            ThirdPartyVisit::query()->create([
                'third_party_id' => $person->id,
                'announcement_id' => $announcement->id,
                'third_party_vehicle_id' => $vehicleId,
                'entered_at' => Carbon::now(),
                'type' => ThirdPartyVisit::TYPE_REGULAR,
                'entered_by' => $request->user()->id,
                'note' => $data['note'] ?? null,
            ]);
        });

        return redirect()
            ->route('treca-lica.kapija', array_filter(['q' => $data['q'] ?? null]))
            ->with('success', 'Upisan ulaz: '.$thirdParty->full_name.'.');
    }

    public function storeExit(Request $request, ThirdPartyVisit $visit): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $updated = ThirdPartyVisit::query()
            ->whereKey($visit->id)
            ->whereNull('exited_at')
            ->update([
                'exited_at' => Carbon::now(),
                'exited_by' => $request->user()->id,
                'updated_at' => Carbon::now(),
            ]);

        if ($updated === 0) {
            throw ValidationException::withMessages(['exit' => 'Izlaz je već upisan za ovu posjetu.']);
        }

        $visit->loadMissing(['person', 'emergencyRequest']);

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Upisan izlaz: '.($visit->displayName() ?? 'lice').'.']);
        }

        return back()->with('success', 'Upisan izlaz: '.($visit->displayName() ?? 'lice').'.');
    }

    /**
     * Trenutno u krugu: sve otvorene posjete (i za evakuaciju).
     */
    public function present(Request $request): Response
    {
        $visits = ThirdPartyVisit::query()
            ->open()
            ->with(['person.company:id,name', 'emergencyRequest', 'vehicle:id,registration,description', 'enteredBy:id,name'])
            ->orderBy('entered_at')
            ->get()
            ->map(function (ThirdPartyVisit $v) {
                // Hitni ulaz (faza 3): lice nije u registru, podaci su na zahtjevu.
                $emergency = $v->emergencyRequest;

                return [
                    'id' => (int) $v->id,
                    'person_id' => $v->third_party_id ? (int) $v->third_party_id : null,
                    'full_name' => $v->displayName(),
                    'id_card_number' => $v->person?->id_card_number ?? $emergency?->id_card_number,
                    'company' => $v->person?->company?->name ?? $emergency?->company_name,
                    'vehicle' => $v->vehicle
                        ? trim($v->vehicle->registration.' '.($v->vehicle->description ? '('.$v->vehicle->description.')' : ''))
                        : $emergency?->vehicle_registration,
                    'entered_at' => $v->entered_at?->toIso8601String(),
                    'entered_by' => $v->enteredBy?->name,
                    'type' => $v->type,
                    'emergency_reason' => $emergency?->reason,
                    // Hitni ulaz važi samo na dan ulaza; nakon toga ga treba upozoriti.
                    'overstayed' => $v->type === ThirdPartyVisit::TYPE_EMERGENCY && $v->entered_at && !$v->entered_at->isToday(),
                ];
            })
            ->values();

        $user = $request->user();

        return Inertia::render('TrecaLica/UKrugu', [
            'visits' => $visits,
            'can_exit' => (bool) ($user->isadmin ?? false) || in_array(trim((string) $user->funkcija), ['Kapija', 'Šef PPZ', 'PPZ'], true),
            'generated_at' => Carbon::now()->toIso8601String(),
        ]);
    }

    /**
     * Pretraga po imenu/prezimenu, broju LK ili registarskoj oznaci vozila s najave.
     */
    private function search(string $search): array
    {
        $terms = array_values(array_filter(preg_split('/\s+/u', $search) ?: []));
        $plate = ThirdPartyVehicle::normalizeRegistration($search);
        $idCard = ThirdParty::normalizeIdCard($search);

        $persons = ThirdParty::query()
            ->with('company:id,name')
            ->where(function ($query) use ($terms, $plate, $idCard) {
                $query->where(function ($q) use ($terms) {
                    // Prefiks pretraga (term%) koristi indekse last_name/first_name.
                    foreach ($terms as $term) {
                        $like = $term.'%';
                        $q->where(fn ($w) => $w->where('last_name', 'like', $like)->orWhere('first_name', 'like', $like));
                    }
                })
                    ->orWhere('id_card_number', 'like', $idCard.'%')
                    ->when(mb_strlen($plate) >= 3, fn ($q) => $q->orWhereHas(
                        'announcements',
                        fn ($a) => $a->active()->whereHas('vehicles', fn ($v) => $v->where('registration_normalized', 'like', $plate.'%'))
                    ));
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(self::RESULT_LIMIT)
            ->get();

        // Status, najave, vozila i edukacije na čekanju za sve rezultate odjednom (bez N+1).
        $states = $this->statusService->evaluateMany($persons);
        $pending = $this->pendingTrainingIds($persons->pluck('id')->all());

        return $persons
            ->map(fn (ThirdParty $p) => $this->personPayload($p, $states[$p->id], $pending[$p->id] ?? null))
            ->values()
            ->all();
    }

    /**
     * Id edukacije koja čeka broj protokola, po licu.
     *
     * @param  array<int, int>  $personIds
     * @return array<int, int>
     */
    private function pendingTrainingIds(array $personIds): array
    {
        if ($personIds === []) {
            return [];
        }

        return DB::table('third_party_training_person as tp')
            ->join('third_party_trainings as t', 't.id', '=', 'tp.training_id')
            ->whereIn('tp.third_party_id', $personIds)
            ->whereNull('t.protocol_number')
            ->orderBy('t.id')
            ->get(['tp.third_party_id', 't.id'])
            ->unique('third_party_id')
            ->mapWithKeys(fn ($r) => [(int) $r->third_party_id => (int) $r->id])
            ->all();
    }

    private function personPayload(ThirdParty $person, array $state, ?int $pendingTrainingId): array
    {
        /** @var ThirdPartyAnnouncement|null $announcement */
        $announcement = $state['announcement'];

        return [
            'id' => (int) $person->id,
            'full_name' => $person->full_name,
            'job_description' => $person->job_description,
            'id_card_number' => $person->id_card_number,
            'company' => $person->company?->name,
            'status' => $state['status'],
            'valid_until' => $state['valid_until']?->toDateString(),
            'days_left' => $state['days_left'],
            'can_enter' => $state['can_enter'],
            'announcement' => $announcement ? [
                'id' => (int) $announcement->id,
                'form_number' => $announcement->form_number,
                'service' => $announcement->service,
                'valid_from' => $announcement->valid_from?->toDateString(),
                'valid_to' => $announcement->valid_to?->toDateString(),
            ] : null,
            'vehicles' => $announcement
                ? $announcement->vehicles->map(fn (ThirdPartyVehicle $v) => [
                    'id' => (int) $v->id,
                    'registration' => $v->registration,
                    'description' => $v->description,
                ])->values()->all()
                : [],
            'open_visit' => $state['open_visit'] ? [
                'id' => (int) $state['open_visit']->id,
                'entered_at' => $state['open_visit']->entered_at?->toIso8601String(),
            ] : null,
            'pending_training_id' => $pendingTrainingId,
            'needs_training' => $announcement !== null && $pendingTrainingId === null
                && in_array($state['status'], [ThirdPartyStatusService::TRAINING_REQUIRED, ThirdPartyStatusService::EXPIRING], true),
        ];
    }

    /**
     * Za najave iz rezultata u kojima neko treba obuku: sva lica te najave kojima
     * treba obuka (za izbor više lica u "Nova edukacija").
     */
    private function trainingGroups(array $results): array
    {
        $announcementIds = collect($results)
            ->filter(fn (array $r) => $r['announcement'] && $r['needs_training'])
            ->pluck('announcement.id')
            ->unique()
            ->values();

        $announcements = ThirdPartyAnnouncement::query()
            ->whereIn('id', $announcementIds)
            ->with(['company:id,name', 'persons' => fn ($q) => $q->orderBy('last_name')->orderBy('first_name')])
            ->get();

        $allPersons = $announcements->flatMap(fn (ThirdPartyAnnouncement $a) => $a->persons)->unique('id')->values();
        $states = $this->statusService->evaluateMany($allPersons);
        $pending = $this->pendingTrainingIds($allPersons->pluck('id')->all());

        return $announcements
            ->map(fn (ThirdPartyAnnouncement $a) => [
                'id' => (int) $a->id,
                'form_number' => $a->form_number,
                'service' => $a->service,
                'company' => $a->company?->name,
                'persons' => $a->persons
                    ->map(function (ThirdParty $p) use ($states, $pending) {
                        $status = $states[$p->id]['status'];

                        return [
                            'id' => (int) $p->id,
                            'full_name' => $p->full_name,
                            'id_card_number' => $p->id_card_number,
                            'status' => $status,
                            'needs_training' => in_array($status, [ThirdPartyStatusService::TRAINING_REQUIRED, ThirdPartyStatusService::EXPIRING], true)
                                && !isset($pending[$p->id]),
                        ];
                    })
                    ->filter(fn (array $p) => $p['needs_training'])
                    ->values()
                    ->all(),
            ])
            ->keyBy('id')
            ->all();
    }

    private function trainingPayload(ThirdPartyTraining $t): array
    {
        return [
            'id' => (int) $t->id,
            'company' => $t->company?->name,
            'training_date' => $t->training_date?->toDateString(),
            'announcement' => $t->announcement ? trim(($t->announcement->form_number ? $t->announcement->form_number.' · ' : '').$t->announcement->service) : null,
            'persons' => $t->persons->map(fn (ThirdParty $p) => $p->full_name)->values()->all(),
        ];
    }

    private function cloneRows(TemplateProcessor $tpl, string $anchor, array $rows, array $keys): void
    {
        if ($rows === []) {
            $tpl->cloneRow($anchor, 1);
            foreach ($keys as $key) {
                $tpl->setValue($key.'#1', '');
            }

            return;
        }

        $tpl->cloneRowAndSetValues($anchor, $rows);
    }

    private function statusLabel(string $status): string
    {
        return [
            ThirdPartyStatusService::NOT_ANNOUNCED => 'nije najavljeno',
            ThirdPartyStatusService::TRAINING_REQUIRED => 'potrebna obuka',
            ThirdPartyStatusService::EXPIRING => 'obuka uskoro ističe',
            ThirdPartyStatusService::VALID => 'obuka važi',
        ][$status] ?? $status;
    }
}
