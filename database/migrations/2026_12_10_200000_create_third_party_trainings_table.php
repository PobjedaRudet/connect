<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Treća lica: edukacija o mjerama zaštite. Jedan zapis = jedan potpisani
     * "Spisak radnika koji su prošli edukaciju". Zaključena je kad ima broj protokola.
     */
    public function up(): void
    {
        Schema::create('third_party_trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('external_company_id')->constrained('external_companies')->restrictOnDelete();
            $table->foreignId('announcement_id')->constrained('third_party_announcements')->restrictOnDelete();
            $table->string('protocol_number', 50)->nullable();
            $table->date('training_date');
            $table->date('service_from')->nullable();
            $table->date('service_to')->nullable();
            $table->foreignId('conducted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('scan_path')->nullable();
            $table->timestamps();

            $table->index('protocol_number');
        });

        Schema::create('third_party_training_person', function (Blueprint $table) {
            $table->foreignId('training_id')->constrained('third_party_trainings')->cascadeOnDelete();
            $table->foreignId('third_party_id')->constrained('third_parties')->cascadeOnDelete();
            // Računa se pri zaključenju: training_date + training_validity_months.
            $table->date('valid_until')->nullable();

            $table->primary(['training_id', 'third_party_id']);
            $table->index(['third_party_id', 'valid_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_training_person');
        Schema::dropIfExists('third_party_trainings');
    }
};
