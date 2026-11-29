<?php

/*
| Pesan validasi berbahasa Indonesia untuk aturan yang dipakai dashboard.
| Aturan lain jatuh ke pesan bawaan Laravel (bahasa Inggris).
*/

return [
    'required' => ':Attribute wajib diisi.',
    'required_if' => ':Attribute wajib diisi.',
    'string' => ':Attribute harus berupa teks.',
    'integer' => ':Attribute harus bilangan bulat.',
    'numeric' => ':Attribute harus berupa angka.',
    'boolean' => ':Attribute harus ya atau tidak.',
    'email' => ':Attribute harus alamat email yang sah.',
    'array' => ':Attribute tidak sah.',
    'in' => ':Attribute yang dipilih tidak sah.',
    'exists' => ':Attribute yang dipilih tidak ditemukan.',
    'file' => ':Attribute harus berupa berkas.',
    'uploaded' => ':Attribute gagal diunggah. Periksa batas upload_max_filesize dan post_max_size di php.ini.',
    'extensions' => ':Attribute harus berekstensi: :values.',
    'between' => [
        'numeric' => ':Attribute harus antara :min dan :max.',
        'file' => ':Attribute harus berukuran antara :min dan :max kilobyte.',
        'string' => ':Attribute harus antara :min dan :max karakter.',
    ],
    'max' => [
        'numeric' => ':Attribute tidak boleh lebih dari :max.',
        'file' => ':Attribute tidak boleh lebih dari :max kilobyte.',
        'string' => ':Attribute tidak boleh lebih dari :max karakter.',
    ],
    'min' => [
        'numeric' => ':Attribute minimal :min.',
        'string' => ':Attribute minimal :min karakter.',
    ],

    'attributes' => [
        'email' => 'email',
        'password' => 'kata sandi',
        'berkas' => 'berkas',
        'koridor' => 'koridor',
        'metode' => 'pendekatan',
        'nama' => 'nama',
    ],
];
