<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Elektronski zapisnik procjene rizika.
     * Ocjenu (rating) upisuje App\Services\RiskRating, nije unos korisnika.
     */
    public function up(): void
    {
        Schema::create('risk_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('risk_assessment_id')->constrained('risk_assessments')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->enum('standard', ['ISO 9001', 'ISO 14001', 'ISO 45001', 'ISO 50001']);
            $table->string('process');
            $table->text('risk_description');
            $table->unsignedTinyInteger('probability');
            $table->unsignedTinyInteger('impact');
            $table->string('rating', 3);
            $table->boolean('has_opportunity')->default(false);
            $table->text('opportunity_action')->nullable();
            $table->text('planned_measures')->nullable();
            $table->string('responsible_function')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['risk_assessment_id', 'department_id'], 'risk_items_assessment_department_index');
            $table->index(['risk_assessment_id', 'standard'], 'risk_items_assessment_standard_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_items');
    }
};
