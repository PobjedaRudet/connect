<?php

namespace App\Http\Controllers\TrecaLica;

use App\Http\Controllers\Controller;
use App\Models\ModuleSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Faza 4: postavke modula Treća lica. Samo Šef PPZ i admin.
 */
class SettingsController extends Controller
{
    public const MIN_MONTHS = 1;

    public const MAX_MONTHS = 60;

    public function edit(): Response
    {
        return Inertia::render('TrecaLica/Postavke', [
            'settings' => [
                'training_validity_months' => ModuleSetting::trainingValidityMonths(),
            ],
            'limits' => ['min' => self::MIN_MONTHS, 'max' => self::MAX_MONTHS],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'training_validity_months' => ['required', 'integer', 'min:'.self::MIN_MONTHS, 'max:'.self::MAX_MONTHS],
        ], [
            'training_validity_months.required' => 'Unesite važenje obuke u mjesecima.',
            'training_validity_months.integer' => 'Važenje obuke mora biti cijeli broj mjeseci.',
            'training_validity_months.min' => 'Važenje obuke mora biti najmanje '.self::MIN_MONTHS.' mjesec.',
            'training_validity_months.max' => 'Važenje obuke može biti najviše '.self::MAX_MONTHS.' mjeseci.',
        ]);

        $old = ModuleSetting::trainingValidityMonths();
        $new = (int) $data['training_validity_months'];

        ModuleSetting::set(ModuleSetting::TRAINING_VALIDITY_MONTHS, $new);

        if ($old !== $new) {
            Log::info('Treća lica: promijenjeno važenje obuke', [
                'old' => $old,
                'new' => $new,
                'user_id' => $request->user()?->id,
            ]);
        }

        return redirect()
            ->route('treca-lica.postavke.edit')
            ->with('success', 'Postavke su sačuvane. Važenje od '.$new.' mj. primjenjuje se na edukacije zaključene od sada; postojeće obuke zadržavaju svoj datum važenja.');
    }
}
