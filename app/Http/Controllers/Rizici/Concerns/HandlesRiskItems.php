<?php

namespace App\Http\Controllers\Rizici\Concerns;

use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskItem;
use App\Models\RiskProcess;
use App\Services\RiskRating;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zajednički unos rizika za karticu "Procjena rizika" (RiskItemPagesController)
 * i karticu "Unos za odjel" (RiskDepartmentEntryController).
 * Kontroler određuje imena ruta, link nazad i da li korisnik smije mijenjati odjel.
 */
trait HandlesRiskItems
{
    /**
     * Imena ruta koje koriste stranice Odjel.vue i Zapisnik.vue.
     * Sve primaju parametre [riskAssessment, department] (+ riskItem za edit/update/destroy).
     *
     * @return array{odjel: string, create: string, store: string, edit: string, update: string, destroy: string}
     */
    abstract protected function riskRoutes(): array;

    /**
     * @return array{url: string, label: string}
     */
    abstract protected function riskBackLink(RiskAssessment $assessment): array;

    abstract protected function canWriteDepartment(Request $request, Department $department): bool;

    protected function departmentPage(Request $request, RiskAssessment $assessment, Department $department): Response
    {
        $items = RiskItem::query()
            ->where('risk_assessment_id', $assessment->id)
            ->where('department_id', $department->id)
            ->orderBy('id')
            ->get()
            ->map(fn (RiskItem $item) => [
                'id' => (int) $item->id,
                'process' => $item->process,
                'standard' => $item->standard,
                'risk_description' => $item->risk_description,
                'probability' => (int) $item->probability,
                'impact' => (int) $item->impact,
                'rating' => $item->rating,
                'has_opportunity' => (bool) $item->has_opportunity,
                'responsible_function' => $item->responsible_function,
            ])
            ->values();

        return Inertia::render('Rizici/Odjel', [
            'assessment' => $this->assessmentPayload($assessment),
            'department' => $this->departmentPayload($department),
            'items' => $items,
            'routes' => $this->riskRoutes(),
            'back' => $this->riskBackLink($assessment),
            'can_write' => $assessment->status === RiskAssessment::STATUS_DRAFT && $this->canWriteDepartment($request, $department),
        ]);
    }

    protected function formPage(Request $request, RiskAssessment $assessment, Department $department, ?RiskItem $item): Response
    {
        if ($item) {
            $this->ensureItem($assessment, $department, $item);
        }

        return Inertia::render('Rizici/Zapisnik', $this->formPayload($request, $assessment, $department, $item));
    }

    protected function storeItem(Request $request, RiskAssessment $assessment, Department $department): RedirectResponse
    {
        $this->ensureDraft($assessment);

        RiskItem::query()->create([
            ...$this->validatedItem($request, $department),
            'risk_assessment_id' => $assessment->id,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route($this->riskRoutes()['odjel'], [$assessment, $department]);
    }

    protected function updateItem(Request $request, RiskAssessment $assessment, Department $department, RiskItem $item): RedirectResponse
    {
        $this->ensureItem($assessment, $department, $item);
        $this->ensureDraft($assessment);

        $item->fill($this->validatedItem($request, $department, $item));
        $item->save();

        return redirect()->route($this->riskRoutes()['odjel'], [$assessment, $department]);
    }

    protected function destroyItem(RiskAssessment $assessment, Department $department, RiskItem $item): RedirectResponse
    {
        $this->ensureItem($assessment, $department, $item);
        $this->ensureDraft($assessment);

        $item->delete();

        return redirect()->route($this->riskRoutes()['odjel'], [$assessment, $department]);
    }

    protected function ensureDraft(RiskAssessment $assessment): void
    {
        if ($assessment->status === RiskAssessment::STATUS_APPROVED) {
            abort(403);
        }
    }

    protected function ensureItem(RiskAssessment $assessment, Department $department, RiskItem $item): void
    {
        if ((int) $item->risk_assessment_id !== (int) $assessment->id || (int) $item->department_id !== (int) $department->id) {
            abort(404);
        }
    }

    /**
     * rating, conclusion i created_by iz zahtjeva se ne čitaju.
     * Ocjenu upisuje RiskItem preko RiskRating::rate().
     *
     * @return array<string, mixed>
     */
    protected function validatedItem(Request $request, Department $department, ?RiskItem $item = null): array
    {
        // Proces se bira iz šifarnika (Postavke), samo procesi dodijeljeni ovom odjelu. Kod izmjene je dozvoljen i dosadašnji naziv,
        // da stari zapis ostane ispravan i kad proces više nije u šifarniku.
        $allowedProcesses = $this->processOptions($department, $item);

        foreach (['process', 'risk_description', 'opportunity_action', 'planned_measures', 'responsible_function'] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $request->merge([$field => trim($value)]);
            }
        }

        $validated = $request->validate([
            'standard' => ['required', 'string', Rule::in(app(RiskRating::class)->standards())],
            'process' => ['required', 'string', 'max:255', Rule::in($allowedProcesses)],
            'risk_description' => ['required', 'string'],
            'probability' => ['required', 'integer', 'between:1,5'],
            'impact' => ['required', 'integer', 'between:1,5'],
            'has_opportunity' => ['required', 'boolean'],
            'opportunity_action' => ['nullable', 'string', Rule::requiredIf(fn () => $request->boolean('has_opportunity'))],
            'planned_measures' => ['nullable', 'string'],
            'responsible_function' => ['nullable', 'string', 'max:255'],
            'department_id' => ['required', 'integer', Rule::in([(int) $department->id])],
        ], [
            'standard.required' => 'Standard je obavezan.',
            'standard.in' => 'Standard nije dozvoljen.',
            'process.required' => 'Proces je obavezan.',
            'process.max' => 'Proces može imati najviše 255 znakova.',
            'process.in' => 'Odaberite proces s liste.',
            'risk_description.required' => 'Opis rizika je obavezan.',
            'probability.required' => 'Vjerovatnoća je obavezna.',
            'probability.integer' => 'Vjerovatnoća mora biti cijeli broj od 1 do 5.',
            'probability.between' => 'Vjerovatnoća mora biti cijeli broj od 1 do 5.',
            'impact.required' => 'Uticaj je obavezan.',
            'impact.integer' => 'Uticaj mora biti cijeli broj od 1 do 5.',
            'impact.between' => 'Uticaj mora biti cijeli broj od 1 do 5.',
            'has_opportunity.required' => 'Prilika je obavezna.',
            'has_opportunity.boolean' => 'Prilika mora biti da ili ne.',
            'opportunity_action.required' => 'Aktivnost prilike je obavezna kada zapis sadrži priliku.',
            'responsible_function.max' => 'Odgovorna funkcija može imati najviše 255 znakova.',
            'department_id.required' => 'Odjel je obavezan.',
            'department_id.integer' => 'Odjel mora odgovarati odjelu iz adrese.',
            'department_id.in' => 'Odjel mora odgovarati odjelu iz adrese.',
        ]);

        $hasOpportunity = $request->boolean('has_opportunity');

        return [
            'department_id' => (int) $department->id,
            'standard' => $validated['standard'],
            'process' => $validated['process'],
            'risk_description' => $validated['risk_description'],
            'probability' => (int) $validated['probability'],
            'impact' => (int) $validated['impact'],
            'has_opportunity' => $hasOpportunity,
            'opportunity_action' => $hasOpportunity ? $validated['opportunity_action'] : null,
            'planned_measures' => $validated['planned_measures'] ?? null,
            'responsible_function' => $validated['responsible_function'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formPayload(Request $request, RiskAssessment $assessment, Department $department, ?RiskItem $item): array
    {
        $rating = app(RiskRating::class);

        if ($item) {
            $item->loadMissing('createdBy');
        }

        return [
            'assessment' => $this->assessmentPayload($assessment),
            'department' => $this->departmentPayload($department),
            'routes' => $this->riskRoutes(),
            'item' => $item ? [
                'id' => (int) $item->id,
                'department_id' => (int) $item->department_id,
                'standard' => $item->standard,
                'process' => $item->process,
                'risk_description' => $item->risk_description,
                'probability' => (int) $item->probability,
                'impact' => (int) $item->impact,
                'has_opportunity' => (bool) $item->has_opportunity,
                'opportunity_action' => $item->opportunity_action ?? '',
                'planned_measures' => $item->planned_measures ?? '',
                'responsible_function' => $item->responsible_function ?? '',
            ] : null,
            'standards' => $rating->standards(),
            'processes' => $this->processOptions($department, $item),
            'matrix' => $rating->matrix(),
            'conclusions' => $this->conclusions($rating),
            'izradio' => $this->izradioPayload($request, $item),
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function processOptions(Department $department, ?RiskItem $item): array
    {
        $names = RiskProcess::namesForDepartment((int) $department->id);
        $current = $item?->process;

        if ($current !== null && $current !== '' && ! in_array($current, $names, true)) {
            $names[] = $current;
        }

        return $names;
    }

    /**
     * @return array<string, string>
     */
    protected function conclusions(RiskRating $rating): array
    {
        $conclusions = [];

        foreach ($rating->matrix()['ratings'] as $row) {
            foreach ($row as $code) {
                $conclusions[$code] = $rating->conclusion($code);
            }
        }

        return $conclusions;
    }

    /**
     * @return array{name: ?string, funkcija: ?string, date: string}
     */
    protected function izradioPayload(Request $request, ?RiskItem $item): array
    {
        $user = $item?->createdBy ?? $request->user();
        $date = $item?->created_at ?? now();

        return [
            'name' => $user?->name,
            'funkcija' => $user?->funkcija,
            'date' => $date->timezone(config('app.timezone'))->format('d.m.Y.'),
        ];
    }

    /**
     * @return array{id: int, year: int, status: string, status_label: string, editable: bool}
     */
    protected function assessmentPayload(RiskAssessment $assessment): array
    {
        return [
            'id' => (int) $assessment->id,
            'year' => (int) $assessment->year,
            'status' => $assessment->status,
            'status_label' => $assessment->status === RiskAssessment::STATUS_APPROVED ? 'odobreno' : 'nacrt',
            'editable' => $assessment->status === RiskAssessment::STATUS_DRAFT,
        ];
    }

    /**
     * @return array{id: int, name: string}
     */
    protected function departmentPayload(Department $department): array
    {
        return [
            'id' => (int) $department->id,
            'name' => $department->name,
        ];
    }
}
