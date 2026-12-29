<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Treća lica: ulazi/izlazi na kapiji. Otvorena posjeta = exited_at je null.
     */
    public function up(): void
    {
        Schema::create('third_party_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('third_party_id')->constrained('third_parties')->restrictOnDelete();
            $table->foreignId('announcement_id')->nullable()->constrained('third_party_announcements')->nullOnDelete();
            $table->foreignId('third_party_vehicle_id')->nullable()->constrained('third_party_vehicles')->nullOnDelete();
            $table->dateTime('entered_at');
            $table->dateTime('exited_at')->nullable();
            $table->string('type', 20)->default('regular'); // regular | emergency
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('exited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['third_party_id', 'exited_at']);
            $table->index('exited_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('third_party_visits');
    }
};
