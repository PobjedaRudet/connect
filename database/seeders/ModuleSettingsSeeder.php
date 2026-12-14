<?php

namespace Database\Seeders;

use App\Models\ModuleSetting;
use Illuminate\Database\Seeder;

class ModuleSettingsSeeder extends Seeder
{
    /**
     * Zadane postavke modula. Postojeće vrijednosti se ne prepisuju.
     */
    public function run(): void
    {
        $defaults = [
            ModuleSetting::TRAINING_VALIDITY_MONTHS => '12',
        ];

        foreach ($defaults as $key => $value) {
            ModuleSetting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
