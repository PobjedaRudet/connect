<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Treća lica: veza najave s licima i vozilima.
     */
    public function up(): void
    {
        Schema::create('announcement_person', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained('third_party_announcements')->cascadeOnDelete();
            $table->foreignId('third_party_id')->constrained('third_parties')->cascadeOnDelete();

            $table->primary(['announcement_id', 'third_party_id']);
            $table->index('third_party_id');
        });

        Schema::create('announcement_vehicle', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained('third_party_announcements')->cascadeOnDelete();
            $table->foreignId('third_party_vehicle_id')->constrained('third_party_vehicles')->cascadeOnDelete();

            $table->primary(['announcement_id', 'third_party_vehicle_id']);
            $table->index('third_party_vehicle_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_vehicle');
        Schema::dropIfExists('announcement_person');
    }
};
