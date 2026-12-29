<?php

namespace App\Http\Controllers\Rizici;

use App\Http\Controllers\Controller;
use App\Models\RiskDepartmentAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Postavke → Prava pristupa (admin i Šef službe za SZOI).
 */
class RiskAccessSettingsController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'department_ids' => ['required', 'array', 'min:1'],
            'department_ids.*' => ['integer', 'distinct', Rule::exists('departments', 'id')],
            'level' => ['required', 'string', Rule::in(RiskDepartmentAccess::LEVELS)],
        ], $this->messages());

        $grantedBy = (int) $request->user()->id;
        $count = 0;

        DB::transaction(function () use ($validated, $grantedBy, &$count): void {
            foreach (array_unique(array_map('intval', $validated['department_ids'])) as $departmentId) {
                RiskDepartmentAccess::query()->updateOrCreate(
                    ['user_id' => (int) $validated['user_id'], 'department_id' => $departmentId],
                    ['level' => $validated['level'], 'granted_by' => $grantedBy],
                );
                $count++;
            }
        });

        return $this->back($count === 1 ? 'Pravo je sačuvano.' : "Sačuvano je {$count} prava.");
    }

    public function update(Request $request, RiskDepartmentAccess $access): RedirectResponse
    {
        $validated = $request->validate([
            'level' => ['required', 'string', Rule::in(RiskDepartmentAccess::LEVELS)],
        ], $this->messages());

        $access->level = $validated['level'];
        $access->granted_by = (int) $request->user()->id;
        $access->save();

        return $this->back('Nivo pristupa je izmijenjen.');
    }

    public function destroy(RiskDepartmentAccess $access): RedirectResponse
    {
        $access->delete();

        return $this->back('Pravo je obrisano.');
    }

    private function back(string $message): RedirectResponse
    {
        return redirect()->route('rizici.postavke.index', ['tab' => 'pristup'])->with('success', $message);
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'user_id.required' => 'Odaberite korisnika.',
            'user_id.integer' => 'Odaberite korisnika s liste.',
            'user_id.exists' => 'Odaberite korisnika s liste.',
            'department_ids.required' => 'Odaberite barem jedan odjel.',
            'department_ids.array' => 'Odaberite barem jedan odjel.',
            'department_ids.min' => 'Odaberite barem jedan odjel.',
            'department_ids.*.integer' => 'Odaberite odjel s liste.',
            'department_ids.*.distinct' => 'Isti odjel je odabran više puta.',
            'department_ids.*.exists' => 'Odaberite odjel s liste.',
            'level.required' => 'Odaberite nivo pristupa.',
            'level.in' => 'Nivo pristupa može biti Čitanje ili Unos.',
        ];
    }
}
