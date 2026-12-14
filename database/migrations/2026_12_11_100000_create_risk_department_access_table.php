<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pravo korisnika na odjel u modulu Rizici: read (čitanje) ili write (unos).
     * Admin i Šef službe za SZOI imaju puni pristup bez zapisa u ovoj tabeli.
     */
    public function up(): void
    {
        Schema::create('risk_department_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->string('level', 10);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'department_id'], 'risk_department_access_user_department_unique');
            $table->index('department_id', 'risk_department_access_department_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_department_access');
    }
};
