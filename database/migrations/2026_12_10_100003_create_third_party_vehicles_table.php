<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Treća lica: vozila eksternih firmi. registration_normalized = velika slova,
     * bez razmaka i crtica (npr. "a12-k-345" -> "A12K345"), jedinstveno.
     */
    public function up(): void
    {
        Schema::create('third_party_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('external_company_id')->constrained('external_companies')->restrictOnDelete();
            $table->string('description')->nullable();
            $table->string('registration', 30);
            $table->string('registration_normalized', 30)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_vehicles');
    }
};
