<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hitni ulaz nema trajno lice u registru: third_party_id postaje nullable,
     * a posjeta se veže za zahtjev (emergency_request_id).
     */
    public function up(): void
    {
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        // MySQL/MariaDB: FK se skida dok se kolona mijenja, pa vraća isti (restrict).
        if ($mysql) {
            Schema::table('third_party_visits', fn (Blueprint $table) => $table->dropForeign(['third_party_id']));
        }

        Schema::table('third_party_visits', function (Blueprint $table) {
            $table->unsignedBigInteger('third_party_id')->nullable()->change();
        });

        if ($mysql) {
            Schema::table('third_party_visits', fn (Blueprint $table) => $table->foreign('third_party_id')
                ->references('id')->on('third_parties')->restrictOnDelete());
        }

        Schema::table('third_party_visits', function (Blueprint $table) {
            $table->foreignId('emergency_request_id')
                ->nullable()
                ->after('third_party_id')
                ->constrained('third_party_emergency_requests')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('third_party_visits') || !Schema::hasColumn('third_party_visits', 'emergency_request_id')) {
            return;
        }

        // Hitne posjete nemaju lice; bez brisanja kolona ne može nazad u NOT NULL.
        DB::table('third_party_visits')->whereNull('third_party_id')->delete();

        Schema::table('third_party_visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('emergency_request_id');
        });

        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        if ($mysql) {
            Schema::table('third_party_visits', fn (Blueprint $table) => $table->dropForeign(['third_party_id']));
        }

        Schema::table('third_party_visits', function (Blueprint $table) {
            $table->unsignedBigInteger('third_party_id')->nullable(false)->change();
        });

        if ($mysql) {
            Schema::table('third_party_visits', fn (Blueprint $table) => $table->foreign('third_party_id')
                ->references('id')->on('third_parties')->restrictOnDelete());
        }
    }
};
