<?php

namespace App\Http\Controllers\Rizici;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Rizici\Concerns\HandlesRiskItems;
use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

/**
 * Kartica "Procjena rizika": unos za sve odjele (admin i Šef službe za SZOI, provjera je na ruti).
 */
class RiskItemPagesController extends Controller
{
    use HandlesRiskItems;

    public function index(Request $request, RiskAssessment $riskAssessment, Department $department): Response
    {
        return $this->departmentPage($request, $riskAssessment, $department);
    }

    public function create(Request $request, RiskAssessment $riskAssessment, Department $department): Response
    {
        return $this->formPage($request, $riskAssessment, $department, null);
    }

    public function store(Request $request, RiskAssessment $riskAssessment, Department $department): RedirectResponse
    {
        return $this->storeItem($request, $riskAssessment, $department);
    }

    public function edit(Request $request, RiskAssessment $riskAssessment, Department $department, RiskItem $riskItem): Response
    {
        return $this->formPage($request, $riskAssessment, $department, $riskItem);
    }

    public function update(Request $request, RiskAssessment $riskAssessment, Department $department, RiskItem $riskItem): RedirectResponse
    {
        return $this->updateItem($request, $riskAssessment, $department, $riskItem);
    }

    public function destroy(RiskAssessment $riskAssessment, Department $department, RiskItem $riskItem): RedirectResponse
    {
        return $this->destroyItem($riskAssessment, $department, $riskItem);
    }

    protected function riskRoutes(): array
    {
        return [
            'odjel' => 'rizici.odjel',
            'create' => 'rizici.items.create',
            'store' => 'rizici.items.store',
            'edit' => 'rizici.items.edit',
            'update' => 'rizici.items.update',
            'destroy' => 'rizici.items.destroy',
        ];
    }

    protected function riskBackLink(RiskAssessment $assessment): array
    {
        return ['url' => route('rizici.show', $assessment), 'label' => (string) $assessment->year];
    }

    protected function canWriteDepartment(Request $request, Department $department): bool
    {
        return true;
    }
}
