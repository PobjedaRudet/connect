<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Treća lica, faza 3: zahtjevi za hitni/privremeni ulaz nenajavljenog lica.
     * Lice se NE upisuje u registar (third_parties); podaci ostaju na zahtjevu.
     */
    public function up(): void
    {
        Schema::create('third_party_emergency_requests', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('company_name', 255);
            $table->foreignId('external_company_id')->nullable()->constrained('external_companies')->nullOnDelete();
            $table->string('id_card_number', 30);
            $table->string('vehicle_registration', 30)->nullable();
            $table->text('reason');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            // Pokazivač na posjetu (bez FK, da ne bude kružne veze; veza je third_party_visits.emergency_request_id).
            $table->unsignedBigInteger('visit_id')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('decided_at');
            $table->index('visit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_emergency_requests');
    }
};
