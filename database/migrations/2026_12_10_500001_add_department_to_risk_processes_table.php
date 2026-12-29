<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Proces pripada jednom odjelu. Isti naziv može postojati u više odjela.
     * Postojeći procesi se dodjeljuju odjelima u kojima su već korišteni
     * (ako je korišten u više odjela, za svaki odjel nastaje poseban zapis).
     * Proces koji nije nigdje korišten ostaje bez odjela dok ga ne dodijeliš u Postavkama.
     */
    public function up(): void
    {
        Schema::table('risk_processes', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('id')->constrained('departments')->restrictOnDelete();
        });

        Schema::table('risk_processes', function (Blueprint $table) {
            $table->dropUnique('risk_processes_name_unique');
            $table->unique(['department_id', 'name'], 'risk_processes_department_name_unique');
        });

        if (! Schema::hasTable('risk_items')) {
            return;
        }

        $now = now();

        DB::table('risk_processes')->orderBy('id')->get()->each(function ($process) use ($now): void {
            $departmentIds = DB::table('risk_items')
                ->where('process', $process->name)
                ->distinct()
                ->orderBy('department_id')
                ->pluck('department_id')
                ->map(fn ($id) => (int) $id)
                ->values();

            if ($departmentIds->isEmpty()) {
                return;
            }

            DB::table('risk_processes')
                ->where('id', $process->id)
                ->update(['department_id' => $departmentIds->first(), 'updated_at' => $now]);

            $departmentIds->slice(1)->each(function (int $departmentId) use ($process, $now): void {
                DB::table('risk_processes')->insert([
                    'department_id' => $departmentId,
                    'name' => $process->name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
        });
    }

    public function down(): void
    {
        // Duplikati naziva (isti proces u više odjela) se spajaju u jedan zapis.
        $keep = DB::table('risk_processes')
            ->select('name', DB::raw('MIN(id) as id'))
            ->groupBy('name')
            ->pluck('id');

        DB::table('risk_processes')->whereNotIn('id', $keep)->delete();

        Schema::table('risk_processes', function (Blueprint $table) {
            $table->dropUnique('risk_processes_department_name_unique');
            $table->dropConstrainedForeignId('department_id');
        });

        Schema::table('risk_processes', function (Blueprint $table) {
            $table->unique('name');
        });
    }
};
