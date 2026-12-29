<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Šifarnik procesa za procjenu rizika.
     * risk_items.process i dalje čuva naziv procesa kao tekst (snimak u trenutku unosa),
     * pa odobrene procjene ostaju nepromijenjene i kad se proces kasnije preimenuje ili obriše.
     * Postojeći upisani nazivi procesa se prenose u šifarnik.
     */
    public function up(): void
    {
        Schema::create('risk_processes', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        if (! Schema::hasTable('risk_items')) {
            return;
        }

        $now = now();
        $seen = [];

        DB::table('risk_items')
            ->select('process')
            ->distinct()
            ->orderBy('process')
            ->pluck('process')
            ->each(function ($process) use (&$seen, $now): void {
                $name = trim((string) $process);
                $key = mb_strtolower($name);
                if ($name === '' || isset($seen[$key])) {
                    return;
                }
                $seen[$key] = true;

                DB::table('risk_processes')->insert([
                    'name' => mb_substr($name, 0, 255),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_processes');
    }
};
