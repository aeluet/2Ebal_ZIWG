<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// GET /produktuak-en iragazkiak (query string-a).
class BilatuProduktuakRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'bilatu' => ['nullable', 'string', 'max:255'],
            'gehienez' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'gehienez.numeric' => 'Gehienezko prezioak zenbaki bat izan behar du.',
            'gehienez.min' => 'Gehienezko prezioa ezin da negatiboa izan.',
        ];
    }
}
