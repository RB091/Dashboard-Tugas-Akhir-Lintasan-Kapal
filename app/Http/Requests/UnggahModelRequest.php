<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UnggahModelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'berkas' => [
                'required', 'file',
                'max:'.config('msife.unggah.maks_model_kb'),
                'extensions:'.implode(',', config('msife.unggah.ekstensi_model')),
            ],
            'koridor' => ['required', Rule::in(array_keys(config('msife.koridor')))],
            'metode' => ['required', Rule::in(array_keys(config('msife.metode')))],
            'nama' => ['nullable', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'aktifkan' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        $ekstensi = '.'.implode(', .', config('msife.unggah.ekstensi_model'));

        return [
            'berkas.required' => 'Pilih berkas model lebih dulu.',
            'berkas.extensions' => "Berkas model harus berekstensi {$ekstensi} (hasil torch.save di notebook).",
            'berkas.max' => 'Berkas model terlalu besar. Salin ke storage/app/private/model lalu daftarkan dari sana.',
            'berkas.uploaded' => 'Unggahan gagal, biasanya karena melebihi upload_max_filesize atau post_max_size di php.ini.',
        ];
    }

    public function attributes(): array
    {
        return ['berkas' => 'berkas model', 'koridor' => 'koridor', 'metode' => 'metode', 'nama' => 'nama model'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['aktifkan' => $this->boolean('aktifkan')]);
    }
}
