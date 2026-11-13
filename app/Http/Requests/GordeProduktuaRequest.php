<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GordeProduktuaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'izena' => ['required', 'string', 'max:255'],
            'erreferentzia' => ['required', 'string', 'max:50', 'unique:produktuak,erreferentzia'],
            'prezioa' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'izena.required' => 'Izena derrigorrezkoa da.',
            'erreferentzia.required' => 'Erreferentzia derrigorrezkoa da.',
            'erreferentzia.unique' => 'Erreferentzia hori duen produktu bat badago jada.',
            'prezioa.required' => 'Prezioa derrigorrezkoa da.',
            'prezioa.numeric' => 'Prezioak zenbaki bat izan behar du.',
            'prezioa.min' => 'Prezioa ezin da negatiboa izan.',
        ];
    }
}
