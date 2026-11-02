<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Funkcija;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserPagesController extends Controller
{
    public function index(): Response
    {
        $users = User::query()
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'funkcija', 'isadmin']);

        $funkcije = Funkcija::query()
            ->orderBy('Redosljed')
            ->orderBy('Funkcija')
            ->get(['Funkcija', 'Opis']);

        return Inertia::render('Admin/Korisnici', [
            'users' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'funkcija' => $user->funkcija,
                'isadmin' => (bool) $user->isadmin,
            ])->values(),
            'funkcije' => $funkcije->map(fn (Funkcija $funkcija) => [
                'value' => $funkcija->Funkcija,
                'opis' => $funkcija->Opis,
            ])->values(),
            'currentUserId' => (int) request()->user()->id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateUser($request);

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'funkcija' => $data['funkcija'],
            'isadmin' => $data['isadmin'],
            'password' => $data['password'],
            'email_verified_at' => now(),
        ]);

        return back()->with('success', 'Korisnik je kreiran.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validateUser($request, $user, false);

        if ($user->id === $request->user()->id && !$data['isadmin']) {
            return back()->withErrors([
                'isadmin' => 'Ne možete ukloniti admin pravo sa svog naloga.',
            ]);
        }

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'funkcija' => $data['funkcija'],
            'isadmin' => $data['isadmin'],
        ])->save();

        return back()->with('success', 'Korisnik je ažuriran.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'password.required' => 'Unesite novu lozinku.',
            'password.min' => 'Lozinka mora imati najmanje 8 znakova.',
            'password.confirmed' => 'Lozinke se ne poklapaju.',
        ]);

        $user->password = $data['password'];
        $user->remember_token = null;
        $user->save();

        if ($user->id !== $request->user()->id && Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        return back()->with('success', 'Lozinka je promijenjena.');
    }

    private function validateUser(Request $request, ?User $user = null, bool $withPassword = true): array
    {
        $request->merge([
            'funkcija' => $request->filled('funkcija') ? $request->input('funkcija') : null,
            'isadmin' => $request->boolean('isadmin'),
        ]);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user?->id),
            ],
            'funkcija' => ['nullable', 'string', 'max:50', 'exists:funkcije,Funkcija'],
            'isadmin' => ['boolean'],
        ];

        if ($withPassword) {
            $rules['password'] = ['required', 'string', 'min:8', 'confirmed'];
        }

        $data = $request->validate($rules, [
            'name.required' => 'Unesite ime.',
            'email.required' => 'Unesite email.',
            'email.email' => 'Email nije ispravan.',
            'email.unique' => 'Korisnik s ovim emailom već postoji.',
            'funkcija.exists' => 'Odabrana funkcija ne postoji.',
            'password.required' => 'Unesite lozinku.',
            'password.min' => 'Lozinka mora imati najmanje 8 znakova.',
            'password.confirmed' => 'Lozinke se ne poklapaju.',
        ]);

        $data['funkcija'] = $data['funkcija'] ?: null;
        $data['isadmin'] = (bool) ($data['isadmin'] ?? false);

        return $data;
    }
}
