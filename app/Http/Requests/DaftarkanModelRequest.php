<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Mendaftarkan berkas model yang sudah ada di storage/app/private/model (tanpa unggah). */
class DaftarkanModelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'berkas' => ['required', 'string', 'max:255'],
            'koridor' => ['required', Rule::in(array_keys(config('msife.koridor')))],
            'metode' => ['required', Rule::in(array_keys(config('msife.metode')))],
            'nama' => ['nullable', 'string', 'max:120'],
            'aktifkan' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['aktifkan' => $this->boolean('aktifkan')]);
    }
}
