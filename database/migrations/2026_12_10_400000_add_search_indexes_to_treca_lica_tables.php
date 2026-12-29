<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faza 4: indeksi za evidenciju posjeta, mjesečni podsjetnik i pretragu.
 *
 * Već postoje iz ranijih faza: third_parties.id_card_number (unique),
 * third_parties (last_name, first_name), third_party_vehicles.registration_normalized (unique).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('third_party_visits', function (Blueprint $table) {
            $table->index('entered_at', 'tpv_entered_at_idx');
            $table->index(['type', 'entered_at'], 'tpv_type_entered_at_idx');
        });

        Schema::table('third_party_training_person', function (Blueprint $table) {
            $table->index('valid_until', 'tptp_valid_until_idx');
        });

        Schema::table('third_party_announcements', function (Blueprint $table) {
            $table->index('valid_to', 'tpa_valid_to_idx');
        });

        Schema::table('third_party_emergency_requests', function (Blueprint $table) {
            $table->index('id_card_number', 'tper_id_card_number_idx');
            $table->index('last_name', 'tper_last_name_idx');
        });
    }

    public function down(): void
    {
        // Sigurno i kad tabela/indeks ne postoji (npr. djelimično izvršene migracije).
        $indexes = [
            'third_party_emergency_requests' => ['tper_last_name_idx', 'tper_id_card_number_idx'],
            'third_party_announcements' => ['tpa_valid_to_idx'],
            'third_party_training_person' => ['tptp_valid_until_idx'],
            'third_party_visits' => ['tpv_type_entered_at_idx', 'tpv_entered_at_idx'],
        ];

        foreach ($indexes as $table => $names) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($names as $name) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }
};
