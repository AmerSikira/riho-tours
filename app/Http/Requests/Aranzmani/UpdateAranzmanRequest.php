<?php

namespace App\Http\Requests\Aranzmani;

use App\Models\Arrangement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAranzmanRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $aranzmanId = $this->route('aranzman')?->id;

        return [
            'sifra' => [
                'required',
                'string',
                'max:100',
                Rule::unique('arrangements', 'sifra')->ignore($aranzmanId),
            ],
            'destinacija' => ['required', 'string', 'max:255'],
            'naziv_putovanja' => ['required', 'string', 'max:255'],
            'opis_putovanja' => ['nullable', 'string'],
            'plan_putovanja' => ['nullable', 'string'],
            'proforma_payment_days' => ['nullable', 'integer', Rule::in(Arrangement::PAYMENT_TERM_DAYS)],
            'full_payment_days_before_departure' => ['nullable', 'integer', Rule::in(Arrangement::PAYMENT_TERM_DAYS)],
            'datum_polaska' => ['required', 'date'],
            'datum_povratka' => ['required', 'date', 'after_or_equal:datum_polaska'],
            'tip_prevoza' => ['nullable', 'string', 'max:100'],
            'tip_smjestaja' => ['nullable', 'string', 'max:100'],
            'napomena' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
            'subagentski_aranzman' => ['nullable', 'boolean'],
            'supplier_id' => ['nullable', 'uuid', 'exists:suppliers,id'],
            'paketi' => ['required', 'array', 'min:1'],
            'paketi.*.id' => ['nullable', 'string'],
            'paketi.*.naziv' => ['required', 'string', 'max:255'],
            'paketi.*.opis' => ['nullable', 'string'],
            'paketi.*.cijena' => ['required', 'numeric', 'min:0'],
            'paketi.*.smjestaj_trosak' => ['nullable', 'numeric', 'min:0'],
            'paketi.*.transport_trosak' => ['nullable', 'numeric', 'min:0'],
            'paketi.*.fakultativne_stvari_trosak' => ['nullable', 'numeric', 'min:0'],
            'paketi.*.ostalo_trosak' => ['nullable', 'numeric', 'min:0'],
            'paketi.*.commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'paketi.*.is_active' => ['required', 'boolean'],
            'zadrzane_slike' => ['nullable', 'array'],
            'zadrzane_slike.*' => ['string'],
            'nove_slike' => ['nullable', 'array'],
            'nove_slike.*' => ['image', 'max:5120'],
            'main_image_selection' => ['nullable', 'regex:/^(existing:[A-Za-z0-9-]+|new:\d+)$/'],
        ];
    }

    /**
     * Get custom validation messages for end users.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proforma_payment_days.in' => 'Odaberite ponuđeni rok plaćanja predračuna.',
            'full_payment_days_before_departure.in' => 'Odaberite ponuđeni rok pune uplate prije polaska.',
            'sifra.required' => 'Šifra aranžmana je obavezna.',
            'sifra.unique' => 'Aranžman sa ovom šifrom već postoji.',
            'destinacija.required' => 'Destinacija je obavezna.',
            'naziv_putovanja.required' => 'Naziv putovanja je obavezan.',
            'datum_polaska.required' => 'Datum polaska je obavezan.',
            'datum_povratka.required' => 'Datum povratka je obavezan.',
            'datum_povratka.after_or_equal' => 'Datum povratka mora biti nakon polaska.',
            'supplier_id.exists' => 'Odabrani dobavljač nije validan.',
            'paketi.required' => 'Dodajte najmanje jedan paket.',
            'paketi.min' => 'Dodajte najmanje jedan paket.',
            'paketi.*.naziv.required' => 'Naziv paketa je obavezan.',
            'paketi.*.cijena.required' => 'Cijena paketa je obavezna.',
            'paketi.*.commission_percent.numeric' => 'Procenat zarade mora biti broj.',
            'paketi.*.commission_percent.min' => 'Procenat zarade ne može biti negativan.',
            'paketi.*.commission_percent.max' => 'Procenat zarade ne može biti veći od 100.',
            'paketi.*.is_active.required' => 'Status paketa je obavezan.',
            'nove_slike.*.image' => 'Svaka nova datoteka mora biti validna slika.',
            'nove_slike.*.max' => 'Slika može imati maksimalno 5MB.',
        ];
    }
}
