<?php

namespace App\Http\Controllers;

use App\Services\DataAis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Data Explorer AIS di panel Koridor: satu halaman rekaman AIS sesuai filter, dalam JSON. */
class DataAisController extends Controller
{
    public function __invoke(Request $request, DataAis $data): JsonResponse
    {
        if (! $data->tersedia()) {
            return response()->json(['tersedia' => false, 'pesan' => 'Basis data AIS belum disiapkan.'], 503);
        }

        $filter = DataAis::filter($request->only(['koridor', 'q', 'mulai', 'selesai']));

        return response()->json(['tersedia' => true] + $data->halaman(
            $filter,
            (int) $request->integer('halaman', 1),
            (int) $request->integer('per', DataAis::UKURAN_HALAMAN[0]),
        ));
    }
}
