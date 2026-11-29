"""Layanan inferensi MSIFE untuk dashboard lintasan kapal.

Modul di dalam paket ini mengikuti kode notebook IDCMSA_MSIFE.ipynb (interval 1 menit):
arsitektur model, normalisasi min-max per klaster, pemotongan jendela, prediksi
langsung seluruh horizon, serta analisis ci_bootstrap(), kategori_haluan(), dan
importance_permutasi(). Tidak ada kode pelatihan di sini.
"""

VERSI = "2.0.0"
