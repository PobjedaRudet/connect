<?php

namespace App\Http\Requests\TrecaLica;

use Illuminate\Foundation\Http\FormRequest;

class ExternalCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Pristup kontroliše middleware adminOrFunkcije na grupi ruta.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'jib' => $this->filled('jib') ? preg_replace('/\s+/', '', (string) $this->input('jib')) : null,
            'active' => $this->boolean('active', true),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'jib' => ['nullable', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:2000'],
            'active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Naziv firme je obavezan.',
            'name.max' => 'Naziv firme može imati najviše 255 znakova.',
            'contact_person.max' => 'Kontakt osoba može imati najviše 255 znakova.',
            'phone.max' => 'Telefon može imati najviše 50 znakova.',
            'email.email' => 'Email adresa nije ispravna.',
            'jib.max' => 'JIB može imati najviše 20 znakova.',
            'note.max' => 'Napomena može imati najviše 2000 znakova.',
        ];
    }
}
