<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Treća lica: najava ulaska radnika i vozila (jedan zapis = jedan Obrazac 8.4.01.5).
     */
    public function up(): void
    {
        Schema::create('third_party_announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('external_company_id')->constrained('external_companies')->restrictOnDelete();
            $table->string('form_number', 50)->nullable();
            $table->date('form_date');
            $table->string('service');
            $table->string('service_type_contract')->nullable();
            $table->date('valid_from');
            $table->date('valid_to');
            $table->string('scan_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['valid_from', 'valid_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_announcements');
    }
};
