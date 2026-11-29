<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Kegagalan saat berbicara dengan layanan inferensi Python.
 * Pesannya sudah berbahasa pengguna dan aman ditampilkan di halaman.
 */
class GalatLayanan extends RuntimeException
{
    public function __construct(string $pesan, public readonly ?int $status = null)
    {
        parent::__construct($pesan);
    }
}
