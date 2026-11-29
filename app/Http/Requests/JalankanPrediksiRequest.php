<?php

namespace App\Http\Requests;

use App\Models\ModelTerlatih;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class JalankanPrediksiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $metode = array_keys(config('msife.metode'));

        return [
            'judul' => ['nullable', 'string', 'max:120'],
            'koridor' => ['required', Rule::in(array_keys(config('msife.koridor')))],
            'model' => ['required', 'array:'.implode(',', $metode)],
            'model.*' => ['nullable', 'integer', Rule::exists('model_terlatih', 'id')],
            'klaster' => ['nullable', 'array:'.implode(',', $metode)],
            'klaster.*' => ['nullable', 'integer', 'between:0,99999'],
            'sumber' => ['required', Rule::in(['unggah', 'server'])],
            'berkas' => [
                'nullable', 'required_if:sumber,unggah', 'file',
                'max:'.config('msife.unggah.maks_data_kb'),
                'extensions:'.implode(',', config('msife.unggah.ekstensi_data')),
            ],
            'berkas_server' => ['nullable', 'required_if:sumber,server', 'string', 'max:255'],
            'langkah' => ['nullable', 'integer', 'between:1,720'],
            'interpolasi' => ['required', Rule::in(['otomatis', 'selalu', 'tidak'])],
            'ambang_gerak_m_per_menit' => ['required', 'numeric', 'between:0,1000'],
            'subset' => ['nullable', Rule::in(['uji', 'validation', 'training'])],
            'prakiraan_ujung' => ['boolean'],
            'analisis_pengaruh' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $dipilih = array_filter((array) $this->input('model'));
                if (! $dipilih) {
                    $validator->errors()->add('model', 'Pilih minimal satu model.');

                    return;
                }
                $model = ModelTerlatih::findMany($dipilih);
                foreach ($model as $m) {
                    $kunci = array_search($m->id, array_map('intval', $dipilih), true);
                    if ($m->koridor !== $this->input('koridor') || $m->metode !== $kunci) {
                        $validator->errors()->add("model.{$kunci}", "Model \"{$m->nama}\" bukan model {$kunci} untuk koridor ini.");
                    }
                }
                // Dua pendekatan hanya sebanding bila horizonnya sama (mis. keduanya "msife 10 menit").
                $horizon = $model->map(fn (ModelTerlatih $m) => $m->nLangkah())->filter()->unique();
                if ($horizon->count() > 1) {
                    $validator->errors()->add('model', 'Kedua model harus ber-horizon sama; yang dipilih: '
                        .$model->map(fn (ModelTerlatih $m) => $m->labelHorizon())->implode(' dan ').'.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'berkas.required_if' => 'Pilih berkas data AIS yang akan diprediksi.',
            'berkas.extensions' => 'Data harus berupa CSV (atau .parquet bila pyarrow terpasang di layanan Python).',
            'berkas.max' => 'Berkas data terlalu besar. Kirim beberapa lintasan saja.',
            'berkas.uploaded' => 'Unggahan gagal, biasanya karena melebihi upload_max_filesize atau post_max_size di php.ini.',
            'berkas_server.required_if' => 'Pilih salah satu berkas yang tersedia di server.',
        ];
    }

    public function attributes(): array
    {
        return [
            'langkah' => 'jarak antarjendela', 'ambang_gerak_m_per_menit' => 'ambang bergerak per menit',
            'berkas' => 'berkas data', 'judul' => 'judul',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'prakiraan_ujung' => $this->boolean('prakiraan_ujung'),
            'analisis_pengaruh' => $this->boolean('analisis_pengaruh'),
        ]);
    }
}
