<?php

namespace App\Http\Controllers\TrecaLica;

use App\Http\Controllers\Controller;
use App\Http\Requests\TrecaLica\AnnouncementRequest;
use App\Models\ExternalCompany;
use App\Models\ThirdParty;
use App\Models\ThirdPartyAnnouncement;
use App\Models\ThirdPartyVehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnouncementController extends Controller
{
    private const STATUSES = ['aktivne', 'istekle', 'najavljene', 'sve'];

    public function index(Request $request): Response
    {
        $companyId = $request->integer('firma') ?: null;
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'aktivne';

        $announcements = ThirdPartyAnnouncement::query()
            ->with('company:id,name')
            ->withCount(['persons', 'vehicles'])
            ->when($companyId, fn ($q) => $q->where('external_company_id', $companyId))
            ->when($status === 'aktivne', fn ($q) => $q->active())
            ->when($status === 'istekle', fn ($q) => $q->expired())
            ->when($status === 'najavljene', fn ($q) => $q->upcoming())
            ->orderByDesc('valid_to')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ThirdPartyAnnouncement $a) => [
                'id' => (int) $a->id,
                'form_number' => $a->form_number,
                'form_date' => $a->form_date?->toDateString(),
                'company' => $a->company?->name,
                'service' => $a->service,
                'valid_from' => $a->valid_from?->toDateString(),
                'valid_to' => $a->valid_to?->toDateString(),
                'status' => $a->statusKey(),
                'persons_count' => (int) $a->persons_count,
                'vehicles_count' => (int) $a->vehicles_count,
                'has_scan' => !empty($a->scan_path),
            ]);

        return Inertia::render('TrecaLica/Najave/Index', [
            'announcements' => $announcements,
            'companies' => $this->companyOptions(),
            'filters' => ['firma' => $companyId, 'status' => $status],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('TrecaLica/Najave/Form', [
            'announcement' => null,
            'companies' => $this->companyOptions(activeOnly: true),
            'defaultCompanyId' => $request->integer('firma') ?: null,
        ]);
    }

    public function store(AnnouncementRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $announcement = DB::transaction(function () use ($request, $data) {
            $announcement = ThirdPartyAnnouncement::query()->create([
                ...$this->headerData($data),
                'created_by' => $request->user()?->id,
            ]);

            $this->syncRows($announcement, $data);

            return $announcement;
        });

        if ($request->hasFile('scan')) {
            $this->storeScan($announcement, $request);
        }

        return redirect()
            ->route('treca-lica.najave.edit', $announcement)
            ->with('success', 'Najava je sačuvana.');
    }

    public function edit(ThirdPartyAnnouncement $announcement): Response
    {
        $announcement->load([
            'persons' => fn ($q) => $q->withTrashed()->orderBy('last_name')->orderBy('first_name'),
            'vehicles' => fn ($q) => $q->orderBy('registration'),
            'company:id,name',
            'createdBy:id,name',
        ]);

        return Inertia::render('TrecaLica/Najave/Form', [
            'announcement' => [
                'id' => (int) $announcement->id,
                'external_company_id' => (int) $announcement->external_company_id,
                'form_number' => $announcement->form_number,
                'form_date' => $announcement->form_date?->toDateString(),
                'service' => $announcement->service,
                'service_type_contract' => $announcement->service_type_contract,
                'valid_from' => $announcement->valid_from?->toDateString(),
                'valid_to' => $announcement->valid_to?->toDateString(),
                'status' => $announcement->statusKey(),
                'has_scan' => !empty($announcement->scan_path),
                'created_by' => $announcement->createdBy?->name,
                'created_at' => $announcement->created_at?->format('d.m.Y. H:i'),
                'persons' => $announcement->persons->map(fn (ThirdParty $p) => [
                    'id' => (int) $p->id,
                    'last_name' => $p->last_name,
                    'first_name' => $p->first_name,
                    'job_description' => $p->job_description,
                    'id_card_number' => $p->id_card_number,
                    'id_card_issued_at' => $p->id_card_issued_at,
                ])->values(),
                'vehicles' => $announcement->vehicles->map(fn (ThirdPartyVehicle $v) => [
                    'id' => (int) $v->id,
                    'description' => $v->description,
                    'registration' => $v->registration,
                ])->values(),
            ],
            'companies' => $this->companyOptions(includeId: (int) $announcement->external_company_id),
            'defaultCompanyId' => null,
        ]);
    }

    public function update(AnnouncementRequest $request, ThirdPartyAnnouncement $announcement): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($announcement, $data) {
            $announcement->update($this->headerData($data));
            $this->syncRows($announcement, $data);
        });

        if ($request->hasFile('scan')) {
            $this->storeScan($announcement, $request);
        } elseif (!empty($data['remove_scan']) && $announcement->scan_path) {
            Storage::disk(ThirdPartyAnnouncement::SCAN_DISK)->delete($announcement->scan_path);
            $announcement->update(['scan_path' => null]);
        }

        return redirect()
            ->route('treca-lica.najave.edit', $announcement)
            ->with('success', 'Najava je sačuvana.');
    }

    public function destroy(ThirdPartyAnnouncement $announcement): RedirectResponse
    {
        $announcement->delete();

        return redirect()
            ->route('treca-lica.najave.index')
            ->with('success', 'Najava je obrisana.');
    }

    /**
     * Sken obrasca se servira samo kroz ovu (autorizovanu) rutu, s privatnog diska.
     */
    public function scan(ThirdPartyAnnouncement $announcement): StreamedResponse
    {
        $disk = Storage::disk(ThirdPartyAnnouncement::SCAN_DISK);

        abort_if(!$announcement->scan_path || !$disk->exists($announcement->scan_path), 404, 'Sken nije pronađen.');

        $extension = pathinfo($announcement->scan_path, PATHINFO_EXTENSION);
        $name = 'Obrazac-8.4.01.5-najava-'.$announcement->id.($extension ? '.'.$extension : '');

        return $disk->response($announcement->scan_path, $name);
    }

    private function headerData(array $data): array
    {
        return [
            'external_company_id' => (int) $data['external_company_id'],
            'form_number' => $data['form_number'] ?? null,
            'form_date' => $data['form_date'],
            'service' => $data['service'],
            'service_type_contract' => $data['service_type_contract'] ?? null,
            'valid_from' => $data['valid_from'],
            'valid_to' => $data['valid_to'],
        ];
    }

    /**
     * Povezuje lica i vozila s najavom. Postojeće lice (isti broj LK) i postojeće
     * vozilo (ista normalizovana tablica) se ponovo koriste i ažuriraju posljednjim
     * podacima iz obrasca, umjesto da se pravi duplikat.
     */
    private function syncRows(ThirdPartyAnnouncement $announcement, array $data): void
    {
        $companyId = (int) $data['external_company_id'];

        $personIds = collect($data['persons'] ?? [])->map(function (array $row) use ($companyId) {
            $idCard = ThirdParty::normalizeIdCard($row['id_card_number']);

            $person = ThirdParty::withTrashed()->where('id_card_number', $idCard)->first()
                ?? new ThirdParty(['id_card_number' => $idCard]);

            if ($person->trashed()) {
                $person->restore();
            }

            $person->fill([
                'external_company_id' => $companyId,
                'last_name' => $row['last_name'],
                'first_name' => $row['first_name'],
                'job_description' => $row['job_description'] ?? null,
                'id_card_issued_at' => $row['id_card_issued_at'] ?? null,
                'active' => true,
            ])->save();

            return (int) $person->id;
        })->unique()->values()->all();

        $vehicleIds = collect($data['vehicles'] ?? [])->map(function (array $row) use ($companyId) {
            $normalized = ThirdPartyVehicle::normalizeRegistration($row['registration']);

            $vehicle = ThirdPartyVehicle::query()->where('registration_normalized', $normalized)->first()
                ?? new ThirdPartyVehicle();

            $vehicle->fill([
                'external_company_id' => $companyId,
                'registration' => $row['registration'],
                'description' => $row['description'] ?? $vehicle->description,
            ])->save();

            return (int) $vehicle->id;
        })->unique()->values()->all();

        $announcement->persons()->sync($personIds);
        $announcement->vehicles()->sync($vehicleIds);
    }

    private function storeScan(ThirdPartyAnnouncement $announcement, Request $request): void
    {
        $disk = Storage::disk(ThirdPartyAnnouncement::SCAN_DISK);
        $old = $announcement->scan_path;

        $path = $request->file('scan')->store(ThirdPartyAnnouncement::SCAN_DIRECTORY, ThirdPartyAnnouncement::SCAN_DISK);

        $announcement->update(['scan_path' => $path]);

        if ($old && $old !== $path) {
            $disk->delete($old);
        }
    }

    private function companyOptions(bool $activeOnly = false, ?int $includeId = null): array
    {
        return ExternalCompany::query()
            ->when($activeOnly || $includeId, function ($q) use ($includeId) {
                $q->where(function ($q) use ($includeId) {
                    $q->where('active', true);
                    if ($includeId) {
                        $q->orWhere('id', $includeId);
                    }
                });
            })
            ->orderBy('name')
            ->get(['id', 'name', 'active'])
            ->map(fn (ExternalCompany $c) => [
                'id' => (int) $c->id,
                'name' => $c->name,
                'active' => (bool) $c->active,
            ])
            ->all();
    }
}
