<?php

namespace App\Http\Requests\TrecaLica;

use App\Models\ThirdParty;
use App\Models\ThirdPartyVehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validacija najave (Obrazac 8.4.01.5) za unos i izmjenu.
 */
class AnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Pristup kontroliše middleware adminOrFunkcije na grupi ruta.
        return true;
    }

    /**
     * Prazni redovi iz tabela se izbacuju, a broj LK i tablice se normalizuju.
     */
    protected function prepareForValidation(): void
    {
        $persons = collect($this->input('persons', []))
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => [
                'id' => $row['id'] ?? null,
                'last_name' => trim((string) ($row['last_name'] ?? '')),
                'first_name' => trim((string) ($row['first_name'] ?? '')),
                'job_description' => trim((string) ($row['job_description'] ?? '')) ?: null,
                'id_card_number' => ThirdParty::normalizeIdCard($row['id_card_number'] ?? ''),
                'id_card_issued_at' => trim((string) ($row['id_card_issued_at'] ?? '')) ?: null,
            ])
            ->reject(fn (array $row) => $row['last_name'] === '' && $row['first_name'] === ''
                && $row['id_card_number'] === '' && $row['job_description'] === null && $row['id_card_issued_at'] === null)
            ->values()
            ->all();

        $vehicles = collect($this->input('vehicles', []))
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => [
                'id' => $row['id'] ?? null,
                'description' => trim((string) ($row['description'] ?? '')) ?: null,
                'registration' => trim((string) ($row['registration'] ?? '')),
                'registration_normalized' => ThirdPartyVehicle::normalizeRegistration($row['registration'] ?? ''),
            ])
            ->reject(fn (array $row) => $row['description'] === null && $row['registration'] === '')
            ->values()
            ->all();

        $this->merge([
            'persons' => $persons,
            'vehicles' => $vehicles,
            'remove_scan' => $this->boolean('remove_scan'),
        ]);
    }

    public function rules(): array
    {
        return [
            'external_company_id' => ['required', 'integer', 'exists:external_companies,id'],
            'form_number' => ['nullable', 'string', 'max:50'],
            'form_date' => ['required', 'date'],
            'service' => ['required', 'string', 'max:255'],
            'service_type_contract' => ['nullable', 'string', 'max:255'],
            'valid_from' => ['required', 'date'],
            'valid_to' => ['required', 'date', 'after_or_equal:valid_from'],
            'scan' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'remove_scan' => ['boolean'],

            'persons' => ['array', 'max:200'],
            'persons.*.id' => ['nullable', 'integer'],
            'persons.*.last_name' => ['required', 'string', 'max:100'],
            'persons.*.first_name' => ['required', 'string', 'max:100'],
            'persons.*.job_description' => ['nullable', 'string', 'max:255'],
            'persons.*.id_card_number' => ['required', 'string', 'max:30', 'distinct'],
            'persons.*.id_card_issued_at' => ['nullable', 'string', 'max:100'],

            'vehicles' => ['array', 'max:100'],
            'vehicles.*.id' => ['nullable', 'integer'],
            'vehicles.*.description' => ['nullable', 'string', 'max:255'],
            'vehicles.*.registration' => ['required', 'string', 'max:30'],
            'vehicles.*.registration_normalized' => ['distinct'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (empty($this->input('persons')) && empty($this->input('vehicles'))) {
                    $validator->errors()->add('persons', 'Unesite barem jednog radnika ili jedno vozilo.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'external_company_id.required' => 'Odaberite firmu.',
            'external_company_id.exists' => 'Odabrana firma ne postoji.',
            'form_number.max' => 'Broj obrasca može imati najviše 50 znakova.',
            'form_date.required' => 'Datum obrasca je obavezan.',
            'form_date.date' => 'Datum obrasca nije ispravan.',
            'service.required' => 'Usluga je obavezna.',
            'service.max' => 'Usluga može imati najviše 255 znakova.',
            'service_type_contract.max' => 'Vrsta usluge i broj ugovora/narudžbe mogu imati najviše 255 znakova.',
            'valid_from.required' => 'Početak perioda važenja je obavezan.',
            'valid_from.date' => 'Početak perioda važenja nije ispravan datum.',
            'valid_to.required' => 'Kraj perioda važenja je obavezan.',
            'valid_to.date' => 'Kraj perioda važenja nije ispravan datum.',
            'valid_to.after_or_equal' => 'Kraj perioda važenja ne može biti prije početka.',
            'scan.file' => 'Sken mora biti fajl.',
            'scan.mimes' => 'Sken mora biti PDF, JPG ili PNG.',
            'scan.max' => 'Sken može imati najviše 10 MB.',

            'persons.max' => 'Najava može imati najviše 200 radnika.',
            'persons.*.last_name.required' => 'Prezime je obavezno (red :position).',
            'persons.*.last_name.max' => 'Prezime može imati najviše 100 znakova (red :position).',
            'persons.*.first_name.required' => 'Ime je obavezno (red :position).',
            'persons.*.first_name.max' => 'Ime može imati najviše 100 znakova (red :position).',
            'persons.*.job_description.max' => 'Opis radnog mjesta može imati najviše 255 znakova (red :position).',
            'persons.*.id_card_number.required' => 'Broj lične karte je obavezan (red :position).',
            'persons.*.id_card_number.max' => 'Broj lične karte može imati najviše 30 znakova (red :position).',
            'persons.*.id_card_number.distinct' => 'Broj lične karte se ponavlja u spisku (red :position).',
            'persons.*.id_card_issued_at.max' => 'Mjesto izdavanja može imati najviše 100 znakova (red :position).',

            'vehicles.max' => 'Najava može imati najviše 100 vozila.',
            'vehicles.*.registration.required' => 'Registarska oznaka je obavezna (red :position).',
            'vehicles.*.registration.max' => 'Registarska oznaka može imati najviše 30 znakova (red :position).',
            'vehicles.*.description.max' => 'Opis vozila može imati najviše 255 znakova (red :position).',
            'vehicles.*.registration_normalized.distinct' => 'Registarska oznaka se ponavlja u spisku (red :position).',
        ];
    }
}
