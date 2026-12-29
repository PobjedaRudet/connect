<?php

namespace App\Http\Controllers\Rizici;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Rizici\Concerns\HandlesRiskItems;
use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskDepartmentAccess;
use App\Models\RiskItem;
use App\Services\RiskAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kartica "Unos za odjel": korisnik vidi i unosi rizike samo za odjele koji su mu dodijeljeni
 * u Postavke → Prava pristupa. Pravo na pojedinačni odjel provjerava middleware riskDepartment.
 */
class RiskDepartmentEntryController extends Controller
{
    use HandlesRiskItems;

    private const RATING_ORDER = ['NR', 'SR', 'VR', 'VVR'];

    public function __construct(private readonly RiskAccess $access)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $levels = $this->access->departmentLevels($user);

        if ($levels === []) {
            abort(403, 'Nemate dodijeljen nijedan odjel u modulu Rizici.');
        }

        $assessments = RiskAssessment::query()->orderByDesc('year')->get(['id', 'year', 'status']);

        // Zadano: najnovija godina u nacrtu, inače najnovija uopšte.
        $requestedYear = (int) $request->query('godina', 0);
        $selected = $assessments->firstWhere('year', $requestedYear)
            ?? $assessments->firstWhere('status', RiskAssessment::STATUS_DRAFT)
            ?? $assessments->first();

        $stats = [];
        if ($selected) {
            RiskItem::query()
                ->where('risk_assessment_id', $selected->id)
                ->whereIn('department_id', array_keys($levels))
                ->get(['department_id', 'rating'])
                ->each(function (RiskItem $item) use (&$stats): void {
                    $id = (int) $item->department_id;
                    $stats[$id] ??= array_fill_keys(self::RATING_ORDER, 0);
                    if (isset($stats[$id][$item->rating])) {
                        $stats[$id][$item->rating]++;
                    }
                });
        }

        $departments = Department::query()
            ->whereIn('id', array_keys($levels))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(function (Department $department) use ($levels, $stats) {
                $ratings = $stats[(int) $department->id] ?? array_fill_keys(self::RATING_ORDER, 0);
                $highest = null;
                foreach (self::RATING_ORDER as $rating) {
                    if ($ratings[$rating] > 0) {
                        $highest = $rating;
                    }
                }

                return [
                    'id' => (int) $department->id,
                    'name' => $department->name,
                    'level' => $levels[(int) $department->id],
                    'total' => array_sum($ratings),
                    'critical' => $ratings['VR'] + $ratings['VVR'],
                    'highest_rating' => $highest,
                    'ratings' => $ratings,
                ];
            })
            ->values();

        return Inertia::render('Rizici/Unos/Index', [
            'assessments' => $assessments->map(fn (RiskAssessment $a) => [
                'id' => (int) $a->id,
                'year' => (int) $a->year,
                'status' => $a->status,
            ])->values(),
            'assessment' => $selected ? $this->assessmentPayload($selected) : null,
            'departments' => $departments,
            'is_manager' => $this->access->isManager($user),
        ]);
    }

    public function odjel(Request $request, RiskAssessment $riskAssessment, Department $department): Response
    {
        return $this->departmentPage($request, $riskAssessment, $department);
    }

    public function create(Request $request, RiskAssessment $riskAssessment, Department $department): Response
    {
        $this->ensureDraft($riskAssessment);

        return $this->formPage($request, $riskAssessment, $department, null);
    }

    public function store(Request $request, RiskAssessment $riskAssessment, Department $department): RedirectResponse
    {
        return $this->storeItem($request, $riskAssessment, $department);
    }

    public function edit(Request $request, RiskAssessment $riskAssessment, Department $department, RiskItem $riskItem): Response
    {
        $this->ensureDraft($riskAssessment);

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
            'odjel' => 'rizici.unos.odjel',
            'create' => 'rizici.unos.create',
            'store' => 'rizici.unos.store',
            'edit' => 'rizici.unos.edit',
            'update' => 'rizici.unos.update',
            'destroy' => 'rizici.unos.destroy',
        ];
    }

    protected function riskBackLink(RiskAssessment $assessment): array
    {
        return ['url' => route('rizici.unos.index', ['godina' => $assessment->year]), 'label' => 'Moji odjeli'];
    }

    protected function canWriteDepartment(Request $request, Department $department): bool
    {
        return $this->access->canWrite($request->user(), (int) $department->id);
    }
}
