<?php

namespace App\Http\Controllers\Rizici;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RiskAssessmentPagesController extends Controller
{
    private const RATING_RANK = [
        'NR' => 1,
        'SR' => 2,
        'VR' => 3,
        'VVR' => 4,
    ];

    public function index(Request $request): Response
    {
        $assessments = RiskAssessment::query()
            ->withCount('items')
            ->with('approvedBy:id,name')
            ->orderByDesc('year')
            ->get();

        // Dashboard prikazuje odabranu godinu (?godina=), inače najnoviju.
        $requestedYear = (int) $request->query('godina', 0);
        $selected = $assessments->firstWhere('year', $requestedYear) ?? $assessments->first();

        return Inertia::render('Rizici/Index', [
            'assessments' => $assessments
                ->map(fn (RiskAssessment $assessment) => [
                    'id' => (int) $assessment->id,
                    'year' => (int) $assessment->year,
                    'status' => $assessment->status,
                    'status_label' => $this->statusLabel($assessment->status),
                    'risk_count' => (int) $assessment->items_count,
                    'approved_by' => $assessment->approvedBy?->name,
                    'approved_at' => $assessment->approved_at?->timezone(config('app.timezone'))->format('d.m.Y.'),
                ])
                ->values(),
            'dashboard' => $selected ? $this->dashboard($selected) : null,
        ]);
    }

    /**
     * Sažetak jedne godine za dashboard na /rizici.
     *
     * @return array<string, mixed>
     */
    private function dashboard(RiskAssessment $assessment): array
    {
        $items = RiskItem::query()
            ->where('risk_assessment_id', $assessment->id)
            ->get(['id', 'department_id', 'standard', 'process', 'risk_description', 'probability', 'impact', 'rating', 'has_opportunity', 'responsible_function']);

        $departments = Department::query()->orderBy('name')->get(['id', 'name']);
        $departmentNames = $departments->pluck('name', 'id');
        $emptyRatings = array_fill_keys(array_keys(self::RATING_RANK), 0);

        $byRating = $emptyRatings;
        $matrix = [];
        $byDepartment = [];
        $byStandard = [];

        foreach ($items as $item) {
            $rating = (string) $item->rating;
            $departmentId = (int) $item->department_id;

            if (isset($byRating[$rating])) {
                $byRating[$rating]++;
            }

            $matrix[(int) $item->probability][(int) $item->impact] = ($matrix[(int) $item->probability][(int) $item->impact] ?? 0) + 1;

            $byDepartment[$departmentId] ??= ['total' => 0, 'ratings' => $emptyRatings];
            $byDepartment[$departmentId]['total']++;
            if (isset($byDepartment[$departmentId]['ratings'][$rating])) {
                $byDepartment[$departmentId]['ratings'][$rating]++;
            }

            $byStandard[$item->standard] = ($byStandard[$item->standard] ?? 0) + 1;
        }

        $departmentRows = $departments
            ->map(function (Department $department) use ($byDepartment, $emptyRatings) {
                $row = $byDepartment[(int) $department->id] ?? ['total' => 0, 'ratings' => $emptyRatings];

                return [
                    'id' => (int) $department->id,
                    'name' => $department->name,
                    'total' => (int) $row['total'],
                    'critical' => (int) ($row['ratings']['VR'] + $row['ratings']['VVR']),
                    'ratings' => $row['ratings'],
                ];
            })
            ->sort(fn ($a, $b) => [$b['critical'], $b['total'], $a['name']] <=> [$a['critical'], $a['total'], $b['name']])
            ->values();

        $standards = collect(app(\App\Services\RiskRating::class)->standards())
            ->map(fn (string $standard) => ['standard' => $standard, 'total' => (int) ($byStandard[$standard] ?? 0)])
            ->values();

        $top = $items
            ->sort(function (RiskItem $a, RiskItem $b): int {
                return [$this->ratingRank($b->rating), $b->probability * $b->impact, $b->impact, $a->id]
                    <=> [$this->ratingRank($a->rating), $a->probability * $a->impact, $a->impact, $b->id];
            })
            ->filter(fn (RiskItem $item) => $this->ratingRank($item->rating) >= self::RATING_RANK['SR'])
            ->take(10)
            ->map(fn (RiskItem $item) => [
                'id' => (int) $item->id,
                'department_id' => (int) $item->department_id,
                'department' => $departmentNames[$item->department_id] ?? '—',
                'process' => $item->process,
                'standard' => $item->standard,
                'description' => $item->risk_description,
                'probability' => (int) $item->probability,
                'impact' => (int) $item->impact,
                'score' => (int) ($item->probability * $item->impact),
                'rating' => $item->rating,
                'responsible_function' => $item->responsible_function,
            ])
            ->values();

        $total = $items->count();

        return [
            'assessment' => [
                'id' => (int) $assessment->id,
                'year' => (int) $assessment->year,
                'status' => $assessment->status,
                'status_label' => $this->statusLabel($assessment->status),
                'editable' => $assessment->status === RiskAssessment::STATUS_DRAFT,
            ],
            'kpi' => [
                'total' => $total,
                'critical' => (int) ($byRating['VR'] + $byRating['VVR']),
                'very_high' => (int) $byRating['VVR'],
                'opportunities' => (int) $items->where('has_opportunity', true)->count(),
                'departments_with_risks' => count($byDepartment),
                'departments_total' => $departments->count(),
                'average_score' => $total ? round($items->avg(fn (RiskItem $item) => $item->probability * $item->impact), 1) : 0,
            ],
            'by_rating' => $byRating,
            'by_department' => $departmentRows,
            'by_standard' => $standards,
            'matrix' => $matrix,
            'rating_matrix' => app(\App\Services\RiskRating::class)->matrix()['ratings'],
            'top' => $top,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100', Rule::unique('risk_assessments', 'year')],
        ], [
            'year.required' => 'Godina je obavezna.',
            'year.integer' => 'Godina mora biti cijeli broj.',
            'year.min' => 'Godina mora biti između 2000 i 2100.',
            'year.max' => 'Godina mora biti između 2000 i 2100.',
            'year.unique' => 'Procjena za tu godinu već postoji.',
        ]);

        $assessment = RiskAssessment::query()->create([
            'year' => (int) $validated['year'],
            'status' => RiskAssessment::STATUS_DRAFT,
        ]);

        return redirect()->route('rizici.show', $assessment);
    }

    public function show(RiskAssessment $riskAssessment): Response
    {
        $stats = [];

        RiskItem::query()
            ->where('risk_assessment_id', $riskAssessment->id)
            ->get(['department_id', 'rating'])
            ->each(function (RiskItem $item) use (&$stats): void {
                $departmentId = (int) $item->department_id;
                $current = $stats[$departmentId]['highest_rating'] ?? null;

                $stats[$departmentId]['risk_count'] = ($stats[$departmentId]['risk_count'] ?? 0) + 1;

                if ($current === null || $this->ratingRank($item->rating) > $this->ratingRank($current)) {
                    $stats[$departmentId]['highest_rating'] = $item->rating;
                }
            });

        $departments = Department::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(function (Department $department) use ($stats) {
                $departmentStats = $stats[(int) $department->id] ?? null;

                return [
                    'id' => (int) $department->id,
                    'name' => $department->name,
                    'risk_count' => (int) ($departmentStats['risk_count'] ?? 0),
                    'highest_rating' => $departmentStats['highest_rating'] ?? null,
                ];
            })
            ->values();

        return Inertia::render('Rizici/Show', [
            'assessment' => [
                'id' => (int) $riskAssessment->id,
                'year' => (int) $riskAssessment->year,
                'status' => $riskAssessment->status,
                'status_label' => $this->statusLabel($riskAssessment->status),
            ],
            'departments' => $departments,
        ]);
    }

    private function statusLabel(string $status): string
    {
        return $status === RiskAssessment::STATUS_APPROVED ? 'odobreno' : 'nacrt';
    }

    private function ratingRank(?string $rating): int
    {
        return self::RATING_RANK[$rating] ?? 0;
    }
}
