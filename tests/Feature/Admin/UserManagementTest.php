<?php

namespace Tests\Feature\Admin;

use App\Models\Funkcija;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('funkcije');

        Schema::create('funkcije', function (Blueprint $table) {
            $table->string('Funkcija', 50)->primary();
            $table->string('Opis', 255)->nullable();
            $table->integer('Redosljed');
            $table->boolean('is_absent')->default(false);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('funkcija', 50)->nullable();
            $table->boolean('isadmin')->default(false);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('two_factor_secret')->nullable();
            $table->string('two_factor_recovery_codes')->nullable();
            $table->string('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->foreignId('current_team_id')->nullable();
            $table->string('profile_photo_path', 2048)->nullable();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function test_non_admin_cannot_open_user_management(): void
    {
        $user = User::factory()->create(['isadmin' => false]);

        $this->actingAs($user)->get(route('admin.korisnici'))->assertForbidden();
    }

    public function test_admin_can_create_update_and_reset_a_user(): void
    {
        Funkcija::query()->create([
            'Funkcija' => 'HR',
            'Opis' => 'Ljudski resursi',
            'Redosljed' => 1,
        ]);

        $admin = User::factory()->create(['isadmin' => true]);

        $this->actingAs($admin)
            ->get(route('admin.korisnici'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Korisnici'));

        $this->actingAs($admin)->post(route('admin.korisnici.store'), [
            'name' => 'Nova Osoba',
            'email' => 'nova@example.com',
            'funkcija' => 'HR',
            'isadmin' => false,
            'password' => 'lozinka123',
            'password_confirmation' => 'lozinka123',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $created = User::query()->where('email', 'nova@example.com')->first();
        $this->assertNotNull($created);
        $this->assertSame('HR', $created->funkcija);
        $this->assertFalse($created->isadmin);
        $this->assertTrue(Hash::check('lozinka123', $created->password));

        $this->actingAs($admin)->put(route('admin.korisnici.update', $created), [
            'name' => 'Nova Osoba',
            'email' => 'nova@example.com',
            'funkcija' => null,
            'isadmin' => true,
        ])->assertSessionHasNoErrors();

        $created->refresh();
        $this->assertNull($created->funkcija);
        $this->assertTrue($created->isadmin);

        $this->actingAs($admin)->put(route('admin.korisnici.lozinka', $created), [
            'password' => 'druga-lozinka',
            'password_confirmation' => 'druga-lozinka',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('druga-lozinka', $created->fresh()->password));
    }

    public function test_admin_cannot_remove_own_admin_flag(): void
    {
        $admin = User::factory()->create(['isadmin' => true]);

        $this->actingAs($admin)->from(route('admin.korisnici'))->put(route('admin.korisnici.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'funkcija' => null,
            'isadmin' => false,
        ])->assertSessionHasErrors('isadmin');

        $this->assertTrue($admin->fresh()->isadmin);
    }
}
