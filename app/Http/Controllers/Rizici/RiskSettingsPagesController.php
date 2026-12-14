<?php

namespace App\Http\Controllers\Rizici;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\RiskAssessment;
use App\Models\RiskDepartmentAccess;
use App\Models\RiskItem;
use App\Models\RiskProcess;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Postavke modula procjene rizika (admin i Šef službe za SZOI).
 */
class RiskSettingsPagesController extends Controller
{
    public function index(): Response
    {
        $usage = RiskItem::query()
            ->select('department_id', 'process', DB::raw('COUNT(*) as total'))
            ->groupBy('department_id', 'process')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->department_id.'|'.$row->process => (int) $row->total]);

        $processes = RiskProcess::query()
            ->with('department:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (RiskProcess $process) => [
                'id' => (int) $process->id,
                'name' => $process->name,
                'department_id' => $process->department_id ? (int) $process->department_id : null,
                'department_name' => $process->department?->name,
                'items_count' => (int) ($usage[$process->department_id.'|'.$process->name] ?? 0),
            ])
            ->values();

        $departments = Department::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Department $department) => ['id' => (int) $department->id, 'name' => $department->name])
            ->values();

        $accesses = RiskDepartmentAccess::query()
            ->with(['user:id,name,funkcija', 'department:id,name', 'grantedBy:id,name'])
            ->get()
            ->sortBy(fn (RiskDepartmentAccess $access) => mb_strtolower(($access->user?->name ?? '').'|'.($access->department?->name ?? '')))
            ->map(fn (RiskDepartmentAccess $access) => [
                'id' => (int) $access->id,
                'user_id' => (int) $access->user_id,
                'user_name' => $access->user?->name,
                'user_funkcija' => $access->user?->funkcija,
                'department_id' => (int) $access->department_id,
                'department_name' => $access->department?->name,
                'level' => $access->level,
                'granted_by_name' => $access->grantedBy?->name,
                'updated_at' => $access->updated_at?->timezone(config('app.timezone'))->format('d.m.Y. H:i'),
            ])
            ->values();

        // Samo ime i funkcija; e-mail i ostali podaci korisnika se ne šalju.
        $users = User::query()
            ->orderBy('name')
            ->get(['id', 'name', 'funkcija'])
            ->map(fn (User $user) => [
                'id' => (int) $user->id,
                'name' => $user->name,
                'funkcija' => $user->funkcija,
            ])
            ->values();

        return Inertia::render('Rizici/Postavke', [
            'processes' => $processes,
            'departments' => $departments,
            'accesses' => $accesses,
            'users' => $users,
        ]);
    }

    public function storeProcess(Request $request): RedirectResponse
    {
        RiskProcess::query()->create($this->validated($request, null));

        return redirect()->route('rizici.postavke.index')->with('success', 'Proces je dodan.');
    }

    public function updateProcess(Request $request, RiskProcess $riskProcess): RedirectResponse
    {
        $data = $this->validated($request, $riskProcess);
        $oldName = $riskProcess->name;
        $oldDepartmentId = $riskProcess->department_id ? (int) $riskProcess->department_id : null;

        DB::transaction(function () use ($riskProcess, $data, $oldName, $oldDepartmentId): void {
            $riskProcess->fill($data);
            $riskProcess->save();

            // Ako je odjel isti, zapisi tog odjela u procjenama koje su još nacrt prate novi naziv.
            // Odobrene procjene i zapisi drugih odjela se ne mijenjaju.
            if ($oldDepartmentId !== null && $oldDepartmentId === $data['department_id'] && $oldName !== $data['name']) {
                RiskItem::query()
                    ->where('department_id', $oldDepartmentId)
                    ->where('process', $oldName)
                    ->whereIn('risk_assessment_id', RiskAssessment::query()
                        ->where('status', RiskAssessment::STATUS_DRAFT)
                        ->select('id'))
                    ->update(['process' => $data['name']]);
            }
        });

        return redirect()->route('rizici.postavke.index')->with('success', 'Proces je izmijenjen.');
    }

    public function destroyProcess(RiskProcess $riskProcess): RedirectResponse
    {
        // Postojeći zapisi zadržavaju upisani naziv; proces samo više nije ponuđen za nove zapise.
        $riskProcess->delete();

        return redirect()->route('rizici.postavke.index')->with('success', 'Proces je obrisan.');
    }

    /**
     * @return array{name: string, department_id: int}
     */
    private function validated(Request $request, ?RiskProcess $current): array
    {
        $value = $request->input('name');
        if (is_string($value)) {
            $request->merge(['name' => trim(preg_replace('/\s+/u', ' ', $value))]);
        }

        $validated = $request->validate([
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('risk_processes', 'name')
                    ->where(fn ($query) => $query->where('department_id', (int) $request->input('department_id')))
                    ->ignore($current?->id),
            ],
        ], [
            'department_id.required' => 'Odjel je obavezan.',
            'department_id.integer' => 'Odaberite odjel s liste.',
            'department_id.exists' => 'Odaberite odjel s liste.',
            'name.required' => 'Naziv procesa je obavezan.',
            'name.max' => 'Naziv procesa može imati najviše 255 znakova.',
            'name.unique' => 'Ovaj odjel već ima proces s tim nazivom.',
        ]);

        return [
            'name' => $validated['name'],
            'department_id' => (int) $validated['department_id'],
        ];
    }
}
