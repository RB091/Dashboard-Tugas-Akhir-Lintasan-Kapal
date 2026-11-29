"""Uji layanan inferensi dengan berkas contoh sintetis di database/contoh.

Jalankan dari folder python-service:
    pip install -r requirements-dev.txt
    pytest -q

Model contoh dilatih dengan coba() notebook baru (interval 1 menit, prediksi langsung,
horizon 10 menit) pada lintasan sintetis. Nilai acuan di nilai_acuan.json dihitung saat
berkas contoh dibuat; bila uji ini lolos, pemasangan torch/numpy di mesin ini menghasilkan
angka yang sama.
"""

import importlib
import json
import os
import pickle
import shutil
import sys
from pathlib import Path

import pytest

DIR_LAYANAN = Path(__file__).resolve().parents[1]
DIR_CONTOH = DIR_LAYANAN.parent / "database" / "contoh"
DIR_UJI = Path(__file__).resolve().parent / "data"
sys.path.insert(0, str(DIR_LAYANAN))

from msife.inferensi import OpsiPrediksi, ci_bootstrap, jalankan_prediksi, jalur_aman  # noqa: E402
from msife.pemuat import GalatBundel, baca_bundel, kosongkan_cache, ringkasan_bundel  # noqa: E402
from msife.praproses import GalatData  # noqa: E402

ACUAN = json.loads((Path(__file__).parent / "nilai_acuan.json").read_text())
KORIDOR = ("sunda", "madura")


def daftar_model(koridor):
    return [
        {"kunci": "mds_dtw", "label": "MDS-DTW", "kolom_klaster": "cluster_mds",
         "path": f"contoh/contoh_sintetis_{koridor}_mds_dtw.pt"},
        {"kunci": "fda_bfpca", "label": "FDA-BFPCA", "kolom_klaster": "cluster_fda",
         "path": f"contoh/contoh_sintetis_{koridor}_fda_bfpca.pt"},
    ]


@pytest.fixture()
def dir_data(tmp_path):
    shutil.copytree(DIR_CONTOH, tmp_path / "contoh")
    shutil.copytree(DIR_UJI, tmp_path / "uji")
    kosongkan_cache()
    return tmp_path


@pytest.mark.parametrize("koridor", KORIDOR)
def test_bundel_contoh_terbaca_dengan_mode_aman(dir_data, koridor):
    for m in daftar_model(koridor):
        ringkas = ringkasan_bundel(baca_bundel(dir_data / m["path"]))
        assert ringkas["format"] == "msife_langsung"
        assert ringkas["jumlah_klaster"] >= 2
        assert len(ringkas["fitur"]) == 22 and ringkas["fitur"][:2] == ["Longitude", "Latitude"]
        seragam = ringkas["seragam"]
        assert seragam["panjang_sekuens"] == 6 and seragam["interval_s"] == 60
        assert ringkas["n_langkah"] == seragam["n_langkah"] == 10 and ringkas["horizon_menit"] == 10
        assert all(k["riwayat_loss"] for k in ringkas["klaster"])


@pytest.mark.parametrize("koridor", KORIDOR)
def test_prediksi_lintasan_sama_dengan_nilai_acuan(dir_data, koridor):
    hasil = jalankan_prediksi(dir_data, daftar_model(koridor),
                              f"contoh/contoh_sintetis_lintasan_{koridor}.csv", OpsiPrediksi())
    acuan, ringkas = ACUAN[koridor]["lintasan"], hasil["ringkas"]
    assert ringkas["n_lintasan"] == acuan["n_lintasan"]
    assert ringkas["n_jendela"] == acuan["n_jendela"]
    assert ringkas["n_bergerak"] == acuan["n_bergerak"]
    for kunci, nilai in acuan["ADE_km"].items():
        assert ringkas["metrik"]["semua"][kunci]["ADE_km"] == pytest.approx(nilai, abs=1e-4)
    assert {l["klaster"]["mds_dtw"]["cara"] for l in hasil["lintasan"]} == {"kolom"}
    jendela = hasil["lintasan"][0]["jendela"][0]
    assert len(jendela["konteks"]) == 6 and len(jendela["asli"]) == 10
    assert len(jendela["prediksi"]["fda_bfpca"]) == 10 and len(jendela["galat_km"]["cv"]) == 10
    kerangka = hasil["kerangka"]
    assert kerangka["prediksi"] == "langsung" and kerangka["horizon_menit"] == 10
    assert kerangka["langkah_jendela"] == 10 and kerangka["ambang_gerak_m"] == 500
    assert ringkas["kurva"]["menit"] == list(range(1, 11))
    assert ringkas["kurva"]["detik"] == [60 * i for i in range(1, 11)]
    assert ringkas["berpasangan"]["a"] == "mds_dtw"
    assert "ci95_selisih_ADE_km" in ringkas["berpasangan"]["strata"]["bergerak"]
    assert {"dm_statistik", "dm_p"} <= set(ringkas["berpasangan"]["strata"]["bergerak"])
    lo, hi = ringkas["ci95_ADE_bergerak"]["mds_dtw"]
    assert lo <= ringkas["metrik"]["bergerak"]["mds_dtw"]["ADE_km"] <= hi
    haluan = ringkas["haluan"]
    assert sum(haluan["jumlah"].values()) == ringkas["n_jendela"]
    assert set(haluan["metrik"]) == {"lurus", "manuver"}
    assert ringkas["pengaruh"] is None


@pytest.mark.parametrize("koridor", KORIDOR)
def test_ais_mentah_diinterpolasi_dan_klaster_dipilih_otomatis(dir_data, koridor):
    hasil = jalankan_prediksi(dir_data, daftar_model(koridor),
                              f"contoh/contoh_sintetis_ais_mentah_{koridor}.csv", OpsiPrediksi())
    acuan = ACUAN[koridor]["mentah"]
    assert hasil["ringkas"]["n_lintasan"] == acuan["n_lintasan"]
    assert hasil["ringkas"]["n_jendela"] == acuan["n_jendela"]
    for kunci, nilai in acuan["ADE_km"].items():
        assert hasil["ringkas"]["metrik"]["semua"][kunci]["ADE_km"] == pytest.approx(nilai, abs=1e-4)
    for lintasan in hasil["lintasan"]:
        assert lintasan["diinterpolasi"] is True
        assert lintasan["klaster"]["fda_bfpca"]["cara"] == "otomatis"
        assert len(lintasan["prakiraan"]["prediksi"]["mds_dtw"]) == 10
    gabung = " ".join(hasil["peringatan"])
    assert "nilai tengah rentang data latih" in gabung and "hindcast" in gabung


def test_klaster_manual_satu_model_dan_langkah_jendela(dir_data):
    model = [dict(daftar_model("sunda")[1], klaster_tetap=2, kolom_klaster=None)]
    hasil = jalankan_prediksi(dir_data, model, "contoh/contoh_sintetis_lintasan_sunda.csv",
                              OpsiPrediksi(langkah=3, prakiraan_ujung=False))
    assert {l["klaster"]["fda_bfpca"]["id"] for l in hasil["lintasan"]} == {2}
    assert {l["klaster"]["fda_bfpca"]["cara"] for l in hasil["lintasan"]} == {"manual"}
    assert hasil["ringkas"]["berpasangan"] is None and hasil["lintasan"][0]["prakiraan"] is None
    assert hasil["kerangka"]["langkah_jendela"] == 3
    assert hasil["ringkas"]["n_jendela"] > ACUAN["sunda"]["lintasan"]["n_jendela"]


def test_analisis_pengaruh_permutasi(dir_data):
    hasil = jalankan_prediksi(dir_data, daftar_model("sunda"), "contoh/contoh_sintetis_lintasan_sunda.csv",
                              OpsiPrediksi(analisis_pengaruh=True, n_ulang_pengaruh=2))
    pengaruh = hasil["ringkas"]["pengaruh"]
    assert pengaruh["n_ulang"] == 2 and set(pengaruh["model"]) == {"mds_dtw", "fda_bfpca"}
    grup = {g["grup"] for g in pengaruh["model"]["mds_dtw"]["grup"]}
    assert grup == {"kinematik: COG", "kinematik: SOG", "meteo-oseanografi"}
    dasar = pengaruh["model"]["mds_dtw"]["dasar"]["ADE_semua_km"]
    assert dasar == pytest.approx(hasil["ringkas"]["metrik"]["semua"]["mds_dtw"]["ADE_km"], abs=1e-6)


def test_pengaruh_meteo_dilewati_bila_kolom_meteo_tidak_ada(dir_data):
    hasil = jalankan_prediksi(dir_data, daftar_model("sunda"), "contoh/contoh_sintetis_ais_mentah_sunda.csv",
                              OpsiPrediksi(analisis_pengaruh=True, n_ulang_pengaruh=1))
    grup = {g["grup"] for g in hasil["ringkas"]["pengaruh"]["model"]["mds_dtw"]["grup"]}
    assert grup == {"kinematik: COG", "kinematik: SOG"}
    assert "grup meteo-oseanografi dilewati" in " ".join(hasil["peringatan"])


def test_model_beda_horizon_ditolak(dir_data):
    model = [daftar_model("sunda")[0],
             {"kunci": "fda_bfpca", "label": "FDA 5 menit", "path": "uji/uji_sunda_fda_5_menit.pt",
              "kolom_klaster": "cluster_fda"}]
    assert ringkasan_bundel(baca_bundel(dir_data / "uji/uji_sunda_fda_5_menit.pt"))["n_langkah"] == 5
    with pytest.raises(GalatData, match="horizonnya berbeda"):
        jalankan_prediksi(dir_data, model, "contoh/contoh_sintetis_lintasan_sunda.csv")


def test_model_format_lama_ditolak(dir_data):
    import torch

    bundel = torch.load(dir_data / "contoh/contoh_sintetis_sunda_mds_dtw.pt", weights_only=False)
    for isi in bundel.values():
        isi.pop("n_langkah")
        isi["konfig"]["indeks"] = {"lon": 0, "lat": 1, "cog_sin": 2, "cog_cos": 3, "sog": 4}
        isi["konfig"]["interval_s"] = 10
    torch.save({"model_klaster": bundel, "fitur": bundel[1]["konfig"]["fitur"], "n_langkah": 6},
               dir_data / "lama.pt")
    with pytest.raises(GalatBundel, match="format lama"):
        baca_bundel(dir_data / "lama.pt")


def test_ci_bootstrap_sama_dengan_rumus_notebook():
    import numpy as np

    ids = np.array(["a", "a", "b", "c", "c", "c"])
    nilai = np.array([1.0, 3.0, 2.0, 4.0, 4.0, 4.0])
    lo, hi = ci_bootstrap(ids, nilai, n_boot=500)
    assert 1.0 <= lo <= hi <= 4.0
    assert ci_bootstrap(np.array([]), np.array([])) is None


def test_klaster_tidak_dikenal_ditolak(dir_data):
    model = [dict(daftar_model("sunda")[0], klaster_tetap=99)]
    with pytest.raises(GalatData, match="Klaster 99 tidak ada"):
        jalankan_prediksi(dir_data, model, "contoh/contoh_sintetis_lintasan_sunda.csv")


def test_csv_tanpa_kolom_wajib_ditolak(dir_data):
    (dir_data / "buruk.csv").write_text("a,b\n1,2\n")
    with pytest.raises(GalatData, match="Kolom wajib tidak ada"):
        jalankan_prediksi(dir_data, daftar_model("sunda"), "buruk.csv")


class _Jahat:
    def __reduce__(self):
        return (os.system, ("echo disusupi > disusupi.txt",))


def test_pickle_berbahaya_ditolak_tanpa_dijalankan(dir_data, monkeypatch):
    monkeypatch.chdir(dir_data)
    monkeypatch.delenv("MSIFE_IZINKAN_PICKLE", raising=False)
    import torch

    jahat = dir_data / "jahat.pt"
    torch.save({"model_klaster": _Jahat()}, jahat)
    with pytest.raises(GalatBundel, match="di luar daftar aman"):
        baca_bundel(jahat)
    assert not (dir_data / "disusupi.txt").exists()

    mentah = dir_data / "jahat.pkl"
    mentah.write_bytes(pickle.dumps(_Jahat()))
    with pytest.raises(GalatBundel, match="pickle bebas"):
        baca_bundel(mentah)
    assert not (dir_data / "disusupi.txt").exists()

    with pytest.raises(GalatBundel, match="tidak didukung"):
        (dir_data / "model.h5").write_bytes(b"x")
        baca_bundel(dir_data / "model.h5")


def test_path_keluar_folder_data_ditolak(dir_data):
    for jahat in ("../rahasia.pt", "contoh/../../etc/passwd"):
        with pytest.raises(GalatData, match="di luar folder data"):
            jalur_aman(dir_data, jahat)
    assert jalur_aman(dir_data, "/contoh/x.pt") == (dir_data / "contoh" / "x.pt").resolve()


@pytest.fixture()
def klien(dir_data, monkeypatch):
    from fastapi.testclient import TestClient

    monkeypatch.setenv("MSIFE_DIR_DATA", str(dir_data))
    monkeypatch.setenv("MSIFE_TOKEN", "rahasia-uji")
    import app as modul

    modul = importlib.reload(modul)
    return TestClient(modul.app)


def test_api_health_token_dan_prediksi(klien):
    sehat = klien.get("/health").json()
    assert sehat["status"] == "ok" and sehat["token_aktif"] is True and sehat["dir_data_ada"] is True
    assert sehat["prediksi"] == "langsung" and sehat["interval_bawaan_s"] == 60

    badan = {"daftar_model": daftar_model("madura"), "data": "contoh/contoh_sintetis_lintasan_madura.csv"}
    assert klien.post("/prediksi", json=badan).status_code == 401
    assert klien.post("/prediksi", json=badan, headers={"X-Token": "salah"}).status_code == 401

    kepala = {"X-Token": "rahasia-uji"}
    respons = klien.post("/prediksi", json=badan, headers=kepala)
    assert respons.status_code == 200
    assert respons.json()["ringkas"]["n_jendela"] == ACUAN["madura"]["lintasan"]["n_jendela"]

    opsi = {"langkah": None, "interpolasi": "otomatis", "ambang_gerak_m_per_menit": 50,
            "prakiraan_ujung": True, "analisis_pengaruh": False, "n_ulang_pengaruh": 3,
            "n_bootstrap": 2000, "subset": None, "maks_lintasan": 2, "maks_jendela_rinci": 1500}
    respons = klien.post("/prediksi", json={**badan, "opsi": opsi}, headers=kepala)
    assert respons.status_code == 200 and respons.json()["ringkas"]["n_lintasan"] == 2

    periksa = klien.post("/model/periksa", json={"path": badan["daftar_model"][0]["path"]}, headers=kepala)
    assert periksa.status_code == 200 and periksa.json()["format"] == "msife_langsung"
    assert periksa.json()["n_langkah"] == 10

    beda = {"daftar_model": [daftar_model("sunda")[0],
                             {"kunci": "fda_bfpca", "path": "uji/uji_sunda_fda_5_menit.pt"}],
            "data": "contoh/contoh_sintetis_lintasan_sunda.csv"}
    ditolak = klien.post("/prediksi", json=beda, headers=kepala)
    assert ditolak.status_code == 422 and "horizon" in ditolak.json()["detail"]

    hilang = klien.post("/model/periksa", json={"path": "contoh/tidak_ada.pt"}, headers=kepala)
    assert hilang.status_code == 422 and "tidak ditemukan" in hilang.json()["detail"]

    keluar = klien.post("/model/periksa", json={"path": "../../etc/passwd"}, headers=kepala)
    assert keluar.status_code == 422

    salah = klien.post("/prediksi", json={"daftar_model": [], "data": "x.csv"}, headers=kepala)
    assert salah.status_code == 422


def test_uji_diebold_mariano_setara_dm_test_notebook():
    """HLN, h = 1, dua sisi: statistik = rata(d) / sqrt(var0 / n) * sqrt((n - 1) / n), p dari t(n - 1)."""
    from scipy.stats import t

    from msife.inferensi import uji_diebold_mariano

    a, b = [2.0, 4.0, 6.0, 8.0], [1.0, 2.0, 3.0, 4.0]      # d = 1, 2, 3, 4
    statistik, p = uji_diebold_mariano(a, b)
    harap = 2.5 / (1.25 / 4) ** 0.5 * (3 / 4) ** 0.5
    assert statistik == pytest.approx(harap, rel=1e-12)
    assert p == pytest.approx(2 * t.sf(harap, 3), rel=1e-9)
    assert uji_diebold_mariano(b, a)[0] == pytest.approx(-harap)   # tanda menunjukkan model bergalat lebih besar
    assert uji_diebold_mariano([1.0, 1.0], [1.0, 1.0]) == (None, None)
