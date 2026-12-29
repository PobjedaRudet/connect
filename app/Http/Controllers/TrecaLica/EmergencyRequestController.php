<?php

namespace App\Http\Controllers\TrecaLica;

use App\Http\Controllers\Controller;
use App\Jobs\SendThirdPartyEmergencyRequestEmailJob;
use App\Models\ExternalCompany;
use App\Models\ThirdParty;
use App\Models\ThirdPartyEmergencyRequest;
use App\Models\ThirdPartyVisit;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Faza 3: hitni/privremeni ulaz nenajavljenog lica.
 *
 *  Kapija    → store (zahtjev) → mail Šef PPZ / PPZ (signed linkovi)
 *  ZNR i PPZ → decide (ekran) ili emailDecision (link iz maila)
 *  Kapija    → enter (posjeta tipa emergency, bez lica u registru, samo taj dan)
 */
class EmergencyRequestController extends Controller
{
    private const HISTORY_PER_PAGE = 25;

    /**
     * Kapija: novi zahtjev za hitni ulaz.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'company_name' => ['required_without:external_company_id', 'nullable', 'string', 'max:255'],
            'external_company_id' => ['nullable', 'integer', Rule::exists('external_companies', 'id')],
            'id_card_number' => ['required', 'string', 'max:30'],
            'vehicle_registration' => ['nullable', 'string', 'max:30'],
            'reason' => ['required', 'string', 'max:2000'],
            'q' => ['nullable', 'string', 'max:100'],
        ], [
            'first_name.required' => 'Ime je obavezno.',
            'last_name.required' => 'Prezime je obavezno.',
            'company_name.required_without' => 'Upišite firmu ili je izaberite iz registra.',
            'external_company_id.exists' => 'Izabrana firma ne postoji.',
            'id_card_number.required' => 'Broj lične karte je obavezan.',
            'reason.required' => 'Razlog hitnog ulaza je obavezan.',
        ]);

        $companyName = trim((string) ($data['company_name'] ?? ''));
        if (!empty($data['external_company_id'])) {
            $company = ExternalCompany::query()->find($data['external_company_id']);
            $companyName = $companyName !== '' ? $companyName : (string) $company?->name;
        }

        $idCard = ThirdParty::normalizeIdCard($data['id_card_number']);

        $duplicate = ThirdPartyEmergencyRequest::query()
            ->pending()
            ->where('id_card_number', $idCard)
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages([
                'id_card_number' => 'Za ovo lice već postoji zahtjev koji čeka odobrenje.',
            ]);
        }

        $emergency = ThirdPartyEmergencyRequest::query()->create([
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
            'company_name' => $companyName,
            'external_company_id' => $data['external_company_id'] ?? null,
            'id_card_number' => $idCard,
            'vehicle_registration' => isset($data['vehicle_registration']) && trim($data['vehicle_registration']) !== ''
                ? mb_strtoupper(trim($data['vehicle_registration']))
                : null,
            'reason' => trim($data['reason']),
            'requested_by' => $request->user()->id,
            'status' => ThirdPartyEmergencyRequest::STATUS_PENDING,
        ]);

        SendThirdPartyEmergencyRequestEmailJob::dispatch($emergency->id)->afterResponse();

        $message = 'Zahtjev za hitni ulaz ('.$emergency->full_name.') je poslan službi ZNR i PPZ. Sačekajte odobrenje na ovom ekranu.';

        // Dashboard /kapija šalje zahtjev preko axiosa i očekuje JSON.
        if ($request->wantsJson()) {
            return response()->json(['message' => $message, 'id' => (int) $emergency->id], 201);
        }

        return redirect()
            ->route('treca-lica.kapija', array_filter(['q' => $data['q'] ?? null]))
            ->with('success', $message);
    }

    /**
     * ZNR i PPZ: zahtjevi na čekanju i istorija.
     */
    public function index(Request $request): InertiaResponse
    {
        $with = ['requestedBy:id,name', 'decidedBy:id,name', 'visit:id,entered_at,exited_at'];

        $pending = ThirdPartyEmergencyRequest::query()
            ->pending()
            ->with($with)
            ->orderBy('created_at')
            ->get()
            ->map(fn (ThirdPartyEmergencyRequest $r) => $r->toListPayload())
            ->values();

        $history = ThirdPartyEmergencyRequest::query()
            ->where('status', '<>', ThirdPartyEmergencyRequest::STATUS_PENDING)
            ->with($with)
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->paginate(self::HISTORY_PER_PAGE)
            ->withQueryString()
            ->through(fn (ThirdPartyEmergencyRequest $r) => $r->toListPayload());

        return Inertia::render('TrecaLica/Hitni', [
            'pending' => $pending,
            'history' => $history,
            'highlight' => $request->integer('zahtjev') ?: null,
            'link_valid_hours' => ThirdPartyEmergencyRequest::LINK_VALID_HOURS,
        ]);
    }

    /**
     * ZNR i PPZ: odluka s ekrana (s napomenom).
     */
    public function decide(Request $request, ThirdPartyEmergencyRequest $emergencyRequest): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'decision_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $approve = $data['decision'] === 'approve';
        $ok = $this->applyDecision($emergencyRequest, $request->user(), $approve, $data['decision_note'] ?? null);

        if (!$ok) {
            $fresh = $emergencyRequest->fresh(['decidedBy:id,name']);

            throw ValidationException::withMessages([
                'decision' => 'Zahtjev je već riješen: '.mb_strtolower(ThirdPartyEmergencyRequest::statusLabel($fresh->status))
                    .($fresh->decidedBy ? ' ('.$fresh->decidedBy->name.')' : '').'.',
            ]);
        }

        return redirect()
            ->route('treca-lica.hitni.index')
            ->with('success', ($approve ? 'Odobren' : 'Odbijen').' hitni ulaz: '.$emergencyRequest->full_name.'.');
    }

    /**
     * Link iz maila (Odobri / Odbij). Ruta traži prijavu i funkciju Šef PPZ / PPZ,
     * a ovdje se provjerava potpis i rok važenja linka.
     */
    public function emailDecision(Request $request, ThirdPartyEmergencyRequest $emergencyRequest, string $decision): Response
    {
        if (!$request->hasValidSignature()) {
            return $this->resultPage('Link nije važeći', 'Link je nevažeći ili je istekao (važi '.ThirdPartyEmergencyRequest::LINK_VALID_HOURS.' sati). Odluku možete donijeti na ekranu Hitni ulazi.', 'error', null, 403);
        }

        if (!in_array($decision, ['odobri', 'odbij'], true)) {
            return $this->resultPage('Greška', 'Nepoznata odluka.', 'error', $emergencyRequest, 400);
        }

        $approve = $decision === 'odobri';

        if (!$this->applyDecision($emergencyRequest, $request->user(), $approve, null)) {
            $emergencyRequest->refresh()->load('decidedBy:id,name');

            return $this->resultPage(
                'Zahtjev je već riješen',
                'Zahtjev za hitni ulaz ('.$emergencyRequest->full_name.') je već riješen. Vaš klik nije ništa promijenio.',
                'warning',
                $emergencyRequest,
            );
        }

        $emergencyRequest->refresh()->load('decidedBy:id,name');

        return $this->resultPage(
            $approve ? 'Hitni ulaz odobren' : 'Hitni ulaz odbijen',
            $approve
                ? 'Odobren je hitni ulaz za '.$emergencyRequest->full_name.'. Kapija vidi odobrenje i može upisati ulaz danas.'
                : 'Odbijen je hitni ulaz za '.$emergencyRequest->full_name.'. Kapija vidi da ulaz nije dozvoljen.',
            $approve ? 'success' : 'error',
            $emergencyRequest,
        );
    }

    /**
     * Kapija: upis ulaza po odobrenom zahtjevu. Posjeta je tipa emergency,
     * bez lica u registru, i moguća je samo na dan odobrenja.
     */
    public function enter(Request $request, ThirdPartyEmergencyRequest $emergencyRequest): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($emergencyRequest, $request) {
            $locked = ThirdPartyEmergencyRequest::query()->lockForUpdate()->findOrFail($emergencyRequest->id);

            if ($locked->isPending()) {
                throw ValidationException::withMessages(['emergency' => 'Ulaz nije dozvoljen: zahtjev još čeka odobrenje službe ZNR i PPZ.']);
            }
            if ($locked->isRejected()) {
                throw ValidationException::withMessages(['emergency' => 'Ulaz nije dozvoljen: služba ZNR i PPZ je odbila hitni ulaz.']);
            }
            if ($locked->visit_id !== null) {
                throw ValidationException::withMessages(['emergency' => 'Ulaz po ovom odobrenju je već upisan. Za novi ulaz treba novi zahtjev.']);
            }
            if (!$locked->canEnter()) {
                throw ValidationException::withMessages(['emergency' => 'Odobrenje je važilo samo '.$locked->decided_at?->format('d.m.Y.').' Za ulaz treba novi zahtjev.']);
            }

            $visit = ThirdPartyVisit::query()->create([
                'third_party_id' => null,
                'emergency_request_id' => $locked->id,
                'announcement_id' => null,
                'third_party_vehicle_id' => null,
                'entered_at' => Carbon::now(),
                'type' => ThirdPartyVisit::TYPE_EMERGENCY,
                'entered_by' => $request->user()->id,
                'note' => 'Hitni ulaz: '.$locked->reason,
            ]);

            $locked->update(['visit_id' => $visit->id]);
        });

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Upisan hitni ulaz: '.$emergencyRequest->full_name.'.']);
        }

        return redirect()
            ->route('treca-lica.kapija', array_filter(['q' => $data['q'] ?? null]))
            ->with('success', 'Upisan hitni ulaz: '.$emergencyRequest->full_name.'.');
    }

    /**
     * Odluka samo ako je zahtjev još na čekanju (atomično, prvi pobjeđuje).
     */
    private function applyDecision(ThirdPartyEmergencyRequest $emergencyRequest, User $user, bool $approve, ?string $note): bool
    {
        $note = $note !== null && trim($note) !== '' ? trim($note) : null;

        $updated = ThirdPartyEmergencyRequest::query()
            ->whereKey($emergencyRequest->id)
            ->where('status', ThirdPartyEmergencyRequest::STATUS_PENDING)
            ->update([
                'status' => $approve ? ThirdPartyEmergencyRequest::STATUS_APPROVED : ThirdPartyEmergencyRequest::STATUS_REJECTED,
                'decided_by' => $user->id,
                'decided_at' => Carbon::now(),
                'decision_note' => $note,
                'updated_at' => Carbon::now(),
            ]);

        return $updated === 1;
    }

    private function resultPage(string $title, string $message, string $tone, ?ThirdPartyEmergencyRequest $req, int $status = 200): Response
    {
        return response()->view('treca-lica.hitni_rezultat', [
            'title' => $title,
            'message' => $message,
            'tone' => $tone,
            'req' => $req,
        ], $status);
    }
}
