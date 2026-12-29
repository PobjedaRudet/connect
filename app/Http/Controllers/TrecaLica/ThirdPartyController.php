<?php

namespace App\Http\Controllers\TrecaLica;

use App\Http\Controllers\Controller;
use App\Models\ThirdParty;
use App\Models\ThirdPartyAnnouncement;
use App\Models\ThirdPartyTraining;
use App\Models\ThirdPartyVehicle;
use App\Models\ThirdPartyVisit;
use App\Services\ThirdPartyStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ThirdPartyController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q', ''));

        $persons = ThirdParty::query()
            ->with('company:id,name')
            ->withCount('announcements')
            ->when($search !== '', function ($query) use ($search) {
                // Prezime, ime i broj LK: prefiks (koristi indekse); firma: bilo gdje u nazivu.
                $prefix = $search.'%';
                $idCard = ThirdParty::normalizeIdCard($search).'%';
                $query->where(function ($q) use ($prefix, $idCard, $search) {
                    $q->where('last_name', 'like', $prefix)
                        ->orWhere('first_name', 'like', $prefix)
                        ->orWhere('id_card_number', 'like', $idCard)
                        ->orWhereHas('company', fn ($c) => $c->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ThirdParty $p) => [
                'id' => (int) $p->id,
                'full_name' => $p->full_name,
                'company' => $p->company?->name,
                'job_description' => $p->job_description,
                'id_card_number' => $p->id_card_number,
                'active' => (bool) $p->active,
                'announcements_count' => (int) $p->announcements_count,
            ]);

        return Inertia::render('TrecaLica/Lica/Index', [
            'persons' => $persons,
            'filters' => ['q' => $search],
        ]);
    }

    public function show(ThirdParty $thirdParty, ThirdPartyStatusService $statusService): Response
    {
        $thirdParty->load('company:id,name,contact_person,phone');

        $announcements = $thirdParty->announcements()
            ->with('company:id,name')
            ->orderByDesc('valid_to')
            ->get()
            ->map(fn (ThirdPartyAnnouncement $a) => [
                'id' => (int) $a->id,
                'form_number' => $a->form_number,
                'form_date' => $a->form_date?->toDateString(),
                'company' => $a->company?->name,
                'service' => $a->service,
                'valid_from' => $a->valid_from?->toDateString(),
                'valid_to' => $a->valid_to?->toDateString(),
                'status' => $a->statusKey(),
            ])
            ->values();

        $trainings = $thirdParty->trainings()
            ->with(['company:id,name', 'conductedBy:id,name'])
            ->orderByDesc('training_date')
            ->orderByDesc('third_party_trainings.id')
            ->get()
            ->map(fn (ThirdPartyTraining $t) => [
                'id' => (int) $t->id,
                'protocol_number' => $t->protocol_number,
                'training_date' => $t->training_date?->toDateString(),
                'valid_until' => $t->pivot->valid_until ? substr((string) $t->pivot->valid_until, 0, 10) : null,
                'company' => $t->company?->name,
                'conducted_by' => $t->conductedBy?->name,
                'closed' => $t->isClosed(),
                'has_scan' => !empty($t->scan_path),
            ])
            ->values();

        $visits = $thirdParty->visits()
            ->with(['vehicle:id,registration', 'enteredBy:id,name', 'exitedBy:id,name', 'announcement:id,form_number,service'])
            ->orderByDesc('entered_at')
            ->limit(100)
            ->get()
            ->map(fn (ThirdPartyVisit $v) => [
                'id' => (int) $v->id,
                'entered_at' => $v->entered_at?->toIso8601String(),
                'exited_at' => $v->exited_at?->toIso8601String(),
                'type' => $v->type,
                'vehicle' => $v->vehicle?->registration,
                'announcement' => $v->announcement ? ($v->announcement->form_number ?: $v->announcement->service) : null,
                'entered_by' => $v->enteredBy?->name,
                'exited_by' => $v->exitedBy?->name,
                'note' => $v->note,
            ])
            ->values();

        $state = $statusService->evaluate($thirdParty);

        return Inertia::render('TrecaLica/Lica/Show', [
            'trainings' => $trainings,
            'visits' => $visits,
            'gate_status' => [
                'status' => $state['status'],
                'valid_until' => $state['valid_until']?->toDateString(),
                'days_left' => $state['days_left'],
                'in_premises' => $state['has_open_visit'],
            ],
            'person' => [
                'id' => (int) $thirdParty->id,
                'last_name' => $thirdParty->last_name,
                'first_name' => $thirdParty->first_name,
                'job_description' => $thirdParty->job_description,
                'id_card_number' => $thirdParty->id_card_number,
                'id_card_issued_at' => $thirdParty->id_card_issued_at,
                'active' => (bool) $thirdParty->active,
                'company' => $thirdParty->company ? [
                    'id' => (int) $thirdParty->company->id,
                    'name' => $thirdParty->company->name,
                    'contact_person' => $thirdParty->company->contact_person,
                    'phone' => $thirdParty->company->phone,
                ] : null,
            ],
            'announcements' => $announcements,
            'has_active_announcement' => $announcements->contains(fn ($a) => $a['status'] === 'aktivna'),
        ]);
    }

    /**
     * Provjera da li lice s datim brojem LK već postoji (za ponudu u obrascu najave).
     */
    public function lookupPerson(Request $request): JsonResponse
    {
        $idCard = ThirdParty::normalizeIdCard($request->query('broj_lk'));

        if ($idCard === '') {
            return response()->json(['person' => null]);
        }

        $person = ThirdParty::withTrashed()->with('company:id,name')->where('id_card_number', $idCard)->first();

        return response()->json([
            'person' => $person ? [
                'id' => (int) $person->id,
                'last_name' => $person->last_name,
                'first_name' => $person->first_name,
                'job_description' => $person->job_description,
                'id_card_number' => $person->id_card_number,
                'id_card_issued_at' => $person->id_card_issued_at,
                'company_id' => (int) $person->external_company_id,
                'company' => $person->company?->name,
            ] : null,
        ]);
    }

    /**
     * Provjera da li vozilo s datom tablicom već postoji (normalizovano poređenje).
     */
    public function lookupVehicle(Request $request): JsonResponse
    {
        $normalized = ThirdPartyVehicle::normalizeRegistration($request->query('tablica'));

        if ($normalized === '') {
            return response()->json(['vehicle' => null]);
        }

        $vehicle = ThirdPartyVehicle::query()->with('company:id,name')->where('registration_normalized', $normalized)->first();

        return response()->json([
            'vehicle' => $vehicle ? [
                'id' => (int) $vehicle->id,
                'description' => $vehicle->description,
                'registration' => $vehicle->registration,
                'company_id' => (int) $vehicle->external_company_id,
                'company' => $vehicle->company?->name,
            ] : null,
        ]);
    }
}
