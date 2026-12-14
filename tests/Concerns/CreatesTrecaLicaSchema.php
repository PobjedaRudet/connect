<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Minimalna šema (users/sessions) + prave migracije modula Treća lica,
 * jer stare migracije projekta ne rade na sqlite.
 */
trait CreatesTrecaLicaSchema
{
    protected static array $trecaLicaMigrations = [
        '2026_12_10_100000_create_external_companies_table.php',
        '2026_12_10_100001_create_third_party_announcements_table.php',
        '2026_12_10_100002_create_third_parties_table.php',
        '2026_12_10_100003_create_third_party_vehicles_table.php',
        '2026_12_10_100004_create_announcement_pivot_tables.php',
        '2026_12_10_100005_create_module_settings_table.php',
        '2026_12_10_200000_create_third_party_trainings_table.php',
        '2026_12_10_200001_create_third_party_visits_table.php',
        '2026_12_10_300000_create_third_party_emergency_requests_table.php',
        '2026_12_10_300001_add_emergency_request_to_third_party_visits_table.php',
        '2026_12_10_400000_add_search_indexes_to_treca_lica_tables.php',
    ];

    protected function createTrecaLicaSchema(): void
    {
        $this->dropTrecaLicaSchema();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('funkcija', 50)->nullable();
            $table->boolean('isadmin')->default(false);
            $table->boolean('is_admin')->default(false);
            $table->string('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->unsignedBigInteger('current_team_id')->nullable();
            $table->string('profile_photo_path', 2048)->nullable();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        foreach (static::$trecaLicaMigrations as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    protected function dropTrecaLicaSchema(): void
    {
        foreach (array_reverse(static::$trecaLicaMigrations) as $file) {
            (require database_path('migrations/'.$file))->down();
        }

        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
}
