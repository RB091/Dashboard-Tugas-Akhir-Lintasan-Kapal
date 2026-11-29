"""Prediksi langsung multi-langkah dan evaluasinya, mengikuti notebook (interval 1 menit).

Yang ditiru dari notebook:
- normalisasi()/denormalisasi() min-max per klaster,
- prediksi(): model mengeluarkan seluruh horizon sekaligus (fc -> n_langkah x 2,
  posisi = posisi terakhir + delta.cumsum); tidak ada umpan balik COG/SOG dan tidak
  memakai meteo masa depan,
- kumpulkan_jendela(..., langkah=n): jendela konteks L titik + n_langkah titik kebenaran,
  bergeser sejauh horizon (tidak tumpang tindih),
- evaluasi(): galat haversine (km), strata "bergerak" dari penanda_gerak()
  (perpindahan >= 50 m per menit x horizon), baseline "diam" dan "cv" (kecepatan tetap),
  metrik ADE/FDE/MDE dan versi derajatnya,
- ci_bootstrap(), kategori_haluan(), importance_permutasi(), bandingkan_berpasangan().

Tambahan untuk dashboard: satu jendela prakiraan di ujung lintasan (tanpa kebenaran)
dan pemilihan klaster otomatis bila data tidak membawa label klaster.
"""

from __future__ import annotations

import math
import time
from dataclasses import dataclass, field
from pathlib import Path

import numpy as np
import pandas as pd
import torch
from numpy.lib.stride_tricks import sliding_window_view

from .pemuat import Bundel, GalatBundel, InfoKlaster, muat_bundel
from .praproses import (GalatData, KOL_METEO_ANGKA, KOL_METEO_ARAH, arah_deg, baca_tabel,
                        bangun_fitur, jarak_m, kolom_klaster, normalkan_kolom, siapkan_lintasan)

SINONIM_SUBSET = {
    "uji": {"uji", "test"}, "test": {"uji", "test"},
    "validation": {"validation", "validasi"}, "validasi": {"validation", "validasi"},
    "training": {"training", "latih"}, "latih": {"training", "latih"},
}
BASELINE = ("cv", "diam")
UKURAN_BATCH = 50_000
GERAK_M_PER_MENIT = 50.0
HALUAN_LURUS_DEG, HALUAN_MANUVER_DEG = 5.0, 30.0

# GRUP di notebook (sel importance_permutasi)
FITUR_METEO_OSEANO = KOL_METEO_ANGKA + [f"{k[:-4]}_{t}" for k in KOL_METEO_ARAH for t in ("sin", "cos")]
GRUP_PENGARUH = {
    "kinematik: COG": ["cog_sin", "cog_cos"],
    "kinematik: SOG": ["SOG"],
    "meteo-oseanografi": FITUR_METEO_OSEANO,
}


# --------------------------------------------------------------------------- inti model


def _penyebut(mi, ma):
    p = np.asarray(ma, np.float64) - np.asarray(mi, np.float64)
    return np.where(np.abs(p) < 1e-12, 1.0, p)


def normalisasi(arr, mi, ma):
    return (arr - np.asarray(mi, np.float64)) / _penyebut(mi, ma)


def denormalisasi(arr, mi, ma):
    return arr * _penyebut(mi, ma) + np.asarray(mi, np.float64)


@torch.no_grad()
def prediksi(info: InfoKlaster, awal, batch: int = UKURAN_BATCH):
    """Port prediksi() notebook: awal (b, L, n_fitur) nilai asli -> (b, n_langkah, 2) lon/lat."""
    if len(awal) == 0:
        return np.empty((0, info.n_langkah, 2))
    model = info.model()
    x = normalisasi(awal, info.mi, info.ma)
    hasil = [model(torch.as_tensor(x[s:s + batch], dtype=torch.float32))[0].numpy()
             for s in range(0, len(x), batch)]
    return denormalisasi(np.concatenate(hasil).astype(np.float64), info.mi[:2], info.ma[:2])


def hitung_metrik(galat_km):
    """galat_km: (n_jendela, n_langkah) dalam km. Definisi sama dengan metrik() di notebook."""
    if galat_km.size == 0:
        return {"FDE_km": None, "MDE_km": None, "ADE_km": None}
    return {"FDE_km": float(galat_km[:, -1].mean()),
            "MDE_km": float(galat_km.max(axis=1).mean()),
            "ADE_km": float(galat_km.mean())}


def galat_km(benar, pred):
    return jarak_m(benar[..., 1], benar[..., 0], pred[..., 1], pred[..., 0]) / 1000


def uji_diebold_mariano(galat_a, galat_b, h: int = 1, koreksi_hln: bool = True):
    """Uji Diebold-Mariano dua sisi, setara dieboldmariano.dm_test() di notebook.

    Notebook memanggil dm_test(nol, ADE_mds, ADE_fda, loss=|u - v|) pada ADE per lintasan, jadi selisih
    galatnya d = galat_a - galat_b. Variansi jangka panjang memakai autokovarians sampai lag h - 1,
    statistik dikoreksi Harvey-Leybourne-Newbold, dan nilai p dari sebaran t berderajat bebas n - 1.
    Statistik positif berarti galat a lebih besar. Mengembalikan (None, None) bila uji tidak terdefinisi.
    """
    from scipy.special import betainc

    d = np.asarray(galat_a, dtype=float) - np.asarray(galat_b, dtype=float)
    n = len(d)
    if n < 2 or h < 1 or h > n:
        return None, None
    rata = d.mean()
    autokov = lambda k: float(np.sum((d[k:] - rata) * (d[:n - k] - rata)) / n)  # noqa: E731
    v = sum(autokov(k) * (1 if k == 0 else 2) for k in range(h)) / n
    if not v > 0:
        return None, None
    statistik = rata / math.sqrt(v)
    if koreksi_hln:
        statistik *= math.sqrt((n + 1 - 2 * h + h * (h - 1) / n) / n)
    p = float(betainc(0.5 * (n - 1), 0.5, (n - 1) / ((n - 1) + statistik ** 2)))
    return float(statistik), p


def ci_bootstrap(ids, nilai, n_boot=2000, seed=42):
    """Port ci_bootstrap(): CI 95% rata-rata per jendela, resampling per lintasan."""
    if len(nilai) == 0:
        return None
    agg = pd.DataFrame({"id": ids, "v": nilai}).groupby("id")["v"].agg(["sum", "count"])
    s, c = agg["sum"].to_numpy(), agg["count"].to_numpy()
    idx = np.random.default_rng(seed).integers(0, len(s), (n_boot, len(s)))
    return [_angka(x) for x in np.percentile(s[idx].sum(1) / c[idx].sum(1), [2.5, 97.5])]


def kategori_haluan(awal_pos, benar, interval, lurus_deg=HALUAN_LURUS_DEG, manuver_deg=HALUAN_MANUVER_DEG):
    """Port kategori_haluan(): 'lurus', 'manuver', atau 'antara' per jendela.

    awal_pos: (b, >=2, 2) posisi konteks (lon, lat); benar: (b, n_langkah, 2).
    """
    if len(benar) == 0:
        return np.empty(0, dtype=object), np.empty(0)
    P = np.concatenate([awal_pos[:, -2:], benar], axis=1)
    lat1, lon1, lat2, lon2 = P[:, :-1, 1], P[:, :-1, 0], P[:, 1:, 1], P[:, 1:, 0]
    beda = (np.diff(arah_deg(lat1, lon1, lat2, lon2), axis=1) + 180) % 360 - 180
    haluan = np.abs(beda).sum(1)
    valid = (jarak_m(lat1, lon1, lat2, lon2) >= 0.5 * GERAK_M_PER_MENIT * interval / 60).all(1)
    kat = np.full(len(haluan), "antara", dtype=object)
    kat[valid & (haluan < lurus_deg)] = "lurus"
    kat[valid & (haluan >= manuver_deg)] = "manuver"
    return kat, haluan


# --------------------------------------------------------------------------- struktur kerja


@dataclass
class OpsiPrediksi:
    langkah: int | None = None              # None = sama dengan horizon model (n_langkah)
    interpolasi: str = "otomatis"
    ambang_gerak_m_per_menit: float = GERAK_M_PER_MENIT
    prakiraan_ujung: bool = True
    analisis_pengaruh: bool = False
    n_ulang_pengaruh: int = 3
    n_bootstrap: int = 2000
    subset: str | None = None
    lintasan: list | None = None
    maks_lintasan: int = 60
    maks_jendela_rinci: int = 1500
    maks_baris: int = 300_000


@dataclass
class ModelPakai:
    kunci: str
    label: str
    path: str
    bundel: Bundel
    kolom_klaster: str | None = None
    klaster_tetap: int | None = None


@dataclass
class Lintasan:
    id: str
    df: pd.DataFrame
    posisi: np.ndarray                     # (n, 2): lon, lat
    waktu: pd.Series
    info: dict
    label_klaster: dict
    mulai: np.ndarray                      # indeks awal jendela yang punya kebenaran
    ada_prakiraan: bool
    klaster: dict = field(default_factory=dict)           # kunci model -> {"id", "cara"}
    pred: dict = field(default_factory=dict)              # kunci model -> (n_jendela, n_langkah, 2)
    pred_prakiraan: dict = field(default_factory=dict)    # kunci model -> (n_langkah, 2)
    awal: dict = field(default_factory=dict)              # kunci model -> (n_jendela, L, n_fitur)
    fitur_diisi: set = field(default_factory=set)         # fitur model yang tidak ada di data
    _fitur: dict = field(default_factory=dict, repr=False)

    def fitur_mentah(self, fitur: list):
        kunci = tuple(fitur)
        if kunci not in self._fitur:
            self._fitur[kunci] = bangun_fitur(self.df, fitur)
        return self._fitur[kunci]


class Peringatan:
    """Kumpulan peringatan tanpa duplikat, dibatasi agar respons tidak membengkak."""

    def __init__(self, batas: int = 40):
        self._isi, self._batas, self._lebih = [], batas, 0

    def tambah(self, pesan: str) -> None:
        if pesan in self._isi:
            return
        if len(self._isi) >= self._batas:
            self._lebih += 1
            return
        self._isi.append(pesan)

    def daftar(self) -> list:
        return self._isi + ([f"... dan {self._lebih} peringatan lain."] if self._lebih else [])


def jalur_aman(dir_data: Path, relatif: str) -> Path:
    """Gabungkan path relatif dengan folder data dan tolak upaya keluar dari folder itu."""
    dasar = Path(dir_data).resolve()
    target = (dasar / str(relatif).lstrip("/\\")).resolve()
    if target != dasar and dasar not in target.parents:
        raise GalatData("Path berada di luar folder data layanan.")
    return target


def _modus(seri: pd.Series):
    nilai = seri.dropna()
    if nilai.empty:
        return None
    return nilai.mode().iloc[0]


def _ke_id_klaster(nilai):
    try:
        angka = float(nilai)
    except (TypeError, ValueError):
        return None
    return int(angka) if math.isfinite(angka) and angka == int(angka) else None


def _bulat(arr, desimal: int):
    """Array numpy -> list bersarang berisi float dibulatkan; NaN/inf -> None."""
    arr = np.asarray(arr, dtype=np.float64)
    hasil = np.round(arr, desimal).tolist()

    def bersih(x):
        if isinstance(x, list):
            return [bersih(v) for v in x]
        return x if math.isfinite(x) else None

    return bersih(hasil)


def _angka(x, desimal: int = 6):
    if x is None:
        return None
    x = float(x)
    return round(x, desimal) if math.isfinite(x) else None


def _iso(ts) -> str:
    return pd.Timestamp(ts).strftime("%Y-%m-%dT%H:%M:%SZ")


def _indeks_tersebar(n: int, kuota: int) -> np.ndarray:
    if n <= kuota:
        return np.arange(n)
    return np.unique(np.linspace(0, n - 1, kuota).round().astype(int))


# --------------------------------------------------------------------------- langkah kerja


def _muat_model(dir_data: Path, daftar: list) -> list:
    if not daftar:
        raise GalatData("Pilih minimal satu model.")
    hasil, kunci_terpakai = [], set()
    for m in daftar:
        kunci = str(m["kunci"])
        if kunci in kunci_terpakai or kunci in BASELINE:
            raise GalatData(f"Kunci model ganda atau terlarang: {kunci}")
        kunci_terpakai.add(kunci)
        bundel = muat_bundel(jalur_aman(dir_data, m["path"]))
        hasil.append(ModelPakai(kunci=kunci, label=str(m.get("label") or kunci), path=str(m["path"]),
                                bundel=bundel,
                                kolom_klaster=(str(m["kolom_klaster"]).lower() if m.get("kolom_klaster") else None),
                                klaster_tetap=m.get("klaster_tetap")))
    return hasil


def _samakan_kerangka(daftar_model: list) -> tuple:
    """Semua model harus memakai panjang konteks, interval, dan horizon yang sama."""
    L, interval, n = set(), set(), set()
    for m in daftar_model:
        for info in m.bundel.klaster.values():
            L.add(info.panjang)
            interval.add(float(info.interval_s))
            n.add(info.n_langkah)
    if len(L) != 1 or len(interval) != 1 or len(n) != 1:
        raise GalatData(
            "Model yang dipilih tidak sebanding: panjang konteks, interval, atau horizonnya berbeda "
            f"(panjang={sorted(L)}, interval={sorted(interval)} detik, n_langkah={sorted(n)}). "
            "Pilih model dengan horizon yang sama, misalnya keduanya 'msife 10 menit'.")
    return L.pop(), interval.pop(), n.pop()


def _siapkan_data(dir_data: Path, path_data: str, opsi: OpsiPrediksi, L: int, interval: float,
                  n_langkah: int, peringatan: Peringatan) -> list:
    df = normalkan_kolom(baca_tabel(jalur_aman(dir_data, path_data), opsi.maks_baris))

    if opsi.subset:
        if "subset" in df.columns:
            dicari = SINONIM_SUBSET.get(opsi.subset.lower(), {opsi.subset.lower()})
            df = df[df["subset"].astype("string").str.lower().isin(dicari)]
            if df.empty:
                raise GalatData(f"Tidak ada baris dengan subset '{opsi.subset}'.")
        else:
            peringatan.tambah(f"Kolom 'subset' tidak ada; filter subset '{opsi.subset}' diabaikan.")
    if opsi.lintasan:
        dipilih = {str(x) for x in opsi.lintasan}
        df = df[df["trajectory_id"].isin(dipilih)]
        if df.empty:
            raise GalatData("ID lintasan yang diminta tidak ditemukan di data.")

    urutan = list(pd.unique(df["trajectory_id"]))
    if len(urutan) > opsi.maks_lintasan:
        peringatan.tambah(f"Data berisi {len(urutan)} lintasan; hanya {opsi.maks_lintasan} lintasan "
                          "pertama yang diproses.")
        urutan = urutan[:opsi.maks_lintasan]
        df = df[df["trajectory_id"].isin(set(urutan))]

    kol_k = kolom_klaster(df)
    daftar, n_interpolasi, n_turunan = [], 0, 0
    for tid, g in df.groupby("trajectory_id", sort=False):
        reg, info = siapkan_lintasan(g, interval, opsi.interpolasi)
        if reg is None:
            peringatan.tambah(f"Lintasan {tid} dilewati: {info['alasan']}.")
            continue
        n = len(reg)
        if n < L:
            peringatan.tambah(f"Lintasan {tid} dilewati: hanya {n} titik, butuh minimal {L} titik konteks.")
            continue
        if opsi.interpolasi == "tidak" and not info["seragam"]:
            peringatan.tambah(f"Lintasan {tid}: jarak waktu antartitik tidak seragam {interval:g} detik "
                              "dan interpolasi dimatikan; model dilatih pada data berinterval seragam.")
        n_interpolasi += int(info["diinterpolasi"])
        n_turunan += int(info["sog_diturunkan"] > 0 or info["cog_diturunkan"] > 0)
        mulai = (np.arange(0, n - L - n_langkah + 1, opsi.langkah)
                 if n >= L + n_langkah else np.empty(0, dtype=int))
        daftar.append(Lintasan(
            id=str(tid), df=reg, posisi=reg[["Longitude", "Latitude"]].to_numpy(np.float64),
            waktu=reg["TimeStamp"], info=info,
            label_klaster={k: _ke_id_klaster(_modus(g[k])) for k in kol_k},
            mulai=mulai, ada_prakiraan=opsi.prakiraan_ujung))
    if not daftar:
        raise GalatData("Tidak ada lintasan yang bisa diproses. " + " ".join(peringatan.daftar()[:3]))
    if n_interpolasi:
        peringatan.tambah(f"{n_interpolasi} lintasan diinterpolasi ke interval {interval:g} detik "
                          "(Hermite kubik, sama dengan tahap interpolasi di notebook).")
    if n_turunan:
        peringatan.tambah(f"{n_turunan} lintasan punya SOG/COG kosong atau tidak sah; nilainya "
                          "diturunkan dari perpindahan posisi.")
    return daftar


def _array_klaster(lint: Lintasan, info: InfoKlaster) -> tuple:
    """Fitur lintasan untuk satu klaster; fitur yang tidak tersedia diisi nilai tengah rentang latih."""
    arr, hilang = lint.fitur_mentah(info.fitur)
    if np.isnan(arr).any():
        tengah = (info.mi + info.ma) / 2
        arr = np.where(np.isnan(arr), tengah, arr)
    return arr, hilang


def _jendela(arr: np.ndarray, mulai: np.ndarray, L: int) -> np.ndarray:
    """Konteks (b, L, F) untuk tiap indeks awal (jendela_lintasan() di notebook)."""
    if len(mulai) == 0:
        return np.empty((0, L, arr.shape[1]))
    return np.ascontiguousarray(sliding_window_view(arr, L, axis=0)[mulai].transpose(0, 2, 1))


def _benar(lint: Lintasan, L: int, n_langkah: int) -> np.ndarray:
    if len(lint.mulai) == 0:
        return np.empty((0, n_langkah, 2))
    return np.ascontiguousarray(
        sliding_window_view(lint.posisi, n_langkah, axis=0)[lint.mulai + L].transpose(0, 2, 1))


def _pilih_klaster_otomatis(lint: Lintasan, m: ModelPakai, L: int, n_langkah: int) -> tuple:
    """Pilih klaster dengan galat hindcast terkecil pada sepertiga awal jendela lintasan.

    Ini kemudahan dashboard, bukan bagian metode: penugasan klaster yang sebenarnya berasal
    dari embedding (MDS-DTW atau FDA-BFPCA) di notebook.
    """
    kandidat = sorted(m.bundel.klaster)
    if len(kandidat) == 1:
        return kandidat[0], "satu-satunya"
    if len(lint.mulai) == 0:
        return kandidat[0], "bawaan"
    k = int(min(30, max(1, math.ceil(len(lint.mulai) / 3))))
    mulai = lint.mulai[:k]
    benar = _benar(lint, L, n_langkah)[:k]
    terbaik, skor_terbaik = kandidat[0], math.inf
    for c in kandidat:
        info = m.bundel.klaster[c]
        arr, _ = _array_klaster(lint, info)
        skor = float(galat_km(benar, prediksi(info, _jendela(arr, mulai, L))).mean())
        if math.isfinite(skor) and skor < skor_terbaik:
            terbaik, skor_terbaik = c, skor
    return terbaik, "otomatis"


def _tentukan_klaster(daftar_lint: list, daftar_model: list, L: int, n_langkah: int,
                      peringatan: Peringatan) -> None:
    for m in daftar_model:
        tersedia = set(m.bundel.klaster)
        if m.klaster_tetap is not None and int(m.klaster_tetap) not in tersedia:
            raise GalatData(f"Klaster {m.klaster_tetap} tidak ada di model {m.label}. "
                            f"Klaster tersedia: {sorted(tersedia)}")
        for lint in daftar_lint:
            if m.klaster_tetap is not None:
                lint.klaster[m.kunci] = {"id": int(m.klaster_tetap), "cara": "manual"}
                continue
            label, sumber = None, None
            if m.kolom_klaster and m.kolom_klaster in lint.label_klaster:
                label, sumber = lint.label_klaster[m.kolom_klaster], m.kolom_klaster
            elif len(daftar_model) == 1:
                for umum in ("cluster", "klaster"):
                    if umum in lint.label_klaster:
                        label, sumber = lint.label_klaster[umum], umum
                        break
            if label is not None and label in tersedia:
                lint.klaster[m.kunci] = {"id": int(label), "cara": "kolom", "kolom": sumber}
                continue
            if label is not None:
                peringatan.tambah(f"Lintasan {lint.id}: klaster {label} (kolom {sumber}) tidak ada di "
                                  f"model {m.label}; klaster dipilih otomatis.")
            c, cara = _pilih_klaster_otomatis(lint, m, L, n_langkah)
            lint.klaster[m.kunci] = {"id": int(c), "cara": cara}
            if cara == "otomatis":
                peringatan.tambah(
                    f"Model {m.label}: data tidak membawa label klaster"
                    + (f" (kolom {m.kolom_klaster})" if m.kolom_klaster else "")
                    + ", sehingga klaster dipilih dari galat hindcast terkecil. Galat yang dilaporkan "
                      "untuk lintasan seperti ini cenderung optimistis.")
            elif cara == "bawaan":
                peringatan.tambah(f"Lintasan {lint.id}: terlalu pendek untuk hindcast, model {m.label} "
                                  f"memakai klaster {c} (klaster terbesar).")


def _jalankan_model(daftar_lint: list, daftar_model: list, L: int, opsi: OpsiPrediksi,
                    peringatan: Peringatan) -> None:
    for m in daftar_model:
        kelompok: dict = {}
        for i, lint in enumerate(daftar_lint):
            kelompok.setdefault(lint.klaster[m.kunci]["id"], []).append(i)
        for c, anggota in kelompok.items():
            info = m.bundel.klaster[c]
            awal_semua, awal_ujung, batas = [], [], []
            for i in anggota:
                lint = daftar_lint[i]
                arr, hilang = _array_klaster(lint, info)
                if hilang:
                    lint.fitur_diisi.update(hilang)
                    peringatan.tambah(
                        f"Model {m.label}: kolom {', '.join(hilang[:6])}"
                        + (f" dan {len(hilang) - 6} lainnya" if len(hilang) > 6 else "")
                        + " tidak ada di data; diisi nilai tengah rentang data latih. "
                          "Sertakan kolom meteo agar prediksi setara dengan notebook.")
                lon, lat = lint.posisi[:, 0], lint.posisi[:, 1]
                tol_lon = 0.1 * (info.ma[0] - info.mi[0])
                tol_lat = 0.1 * (info.ma[1] - info.mi[1])
                if (lon.min() < info.mi[0] - tol_lon or lon.max() > info.ma[0] + tol_lon
                        or lat.min() < info.mi[1] - tol_lat or lat.max() > info.ma[1] + tol_lat):
                    peringatan.tambah(f"Lintasan {lint.id} keluar dari rentang posisi data latih klaster "
                                      f"{c} (model {m.label}); prediksi di luar rentang itu kurang andal.")
                awal = _jendela(arr, lint.mulai, L)
                if opsi.analisis_pengaruh:
                    lint.awal[m.kunci] = awal
                awal_semua.append(awal)
                batas.append(len(awal))
                awal_ujung.append(arr[-L:])
            pred = prediksi(info, np.concatenate(awal_semua))
            pred_ujung = prediksi(info, np.stack(awal_ujung)) if opsi.prakiraan_ujung else None
            posisi = 0
            for urut, i in enumerate(anggota):
                lint = daftar_lint[i]
                lint.pred[m.kunci] = pred[posisi:posisi + batas[urut]]
                posisi += batas[urut]
                if pred_ujung is not None:
                    lint.pred_prakiraan[m.kunci] = pred_ujung[urut]


def _baseline(lint: Lintasan, L: int, n_langkah: int) -> dict:
    """Baseline notebook: 'diam' (posisi terakhir) dan 'cv' (kecepatan tetap dari dua titik terakhir)."""
    if len(lint.mulai) == 0:
        kosong = np.empty((0, n_langkah, 2))
        return {"cv": kosong, "diam": kosong}
    p0 = lint.posisi[lint.mulai + L - 1]
    v = p0 - lint.posisi[lint.mulai + L - 2]
    langkah = np.arange(1, n_langkah + 1)[None, :, None]
    return {"cv": p0[:, None] + v[:, None] * langkah,
            "diam": np.repeat(p0[:, None], n_langkah, axis=1)}


def _ringkas_strata(galat: np.ndarray, galat_deg: np.ndarray | None = None) -> dict:
    hasil = {k: _angka(v) for k, v in hitung_metrik(galat).items()}
    hasil["n"] = int(len(galat))
    if galat_deg is not None and galat_deg.size:
        hasil.update({"FDE_deg": _angka(galat_deg[:, -1].mean(), 7),
                      "MDE_deg": _angka(galat_deg.max(axis=1).mean(), 7),
                      "ADE_deg": _angka(galat_deg.mean(), 7)})
    return hasil


def _berpasangan(a: str, b: str, per_lintasan: dict, galat: dict, gerak: np.ndarray,
                 ids: np.ndarray, n_boot: int) -> dict:
    """Bandingkan dua model pada jendela yang sama (setara bandingkan_berpasangan() dan dm_test() di notebook)."""
    hasil = {"a": a, "b": b, "strata": {}}
    for strata in ("semua", "bergerak"):
        ade_a = np.array([v[strata][a] for v in per_lintasan.values() if v[strata].get(a) is not None
                          and v[strata].get(b) is not None], dtype=float)
        ade_b = np.array([v[strata][b] for v in per_lintasan.values() if v[strata].get(a) is not None
                          and v[strata].get(b) is not None], dtype=float)
        m = np.ones(len(gerak), bool) if strata == "semua" else gerak
        baris = {"n_lintasan": int(len(ade_a)), "n_jendela": int(m.sum()),
                 "b_lebih_baik_persen_lintasan": None, "b_lebih_baik_persen_jendela": None,
                 "median_selisih_ADE_km": None, "dm_statistik": None, "dm_p": None,
                 "ci95_selisih_ADE_km": None}
        if len(ade_a):
            baris["b_lebih_baik_persen_lintasan"] = _angka((ade_b < ade_a).mean() * 100, 2)
            baris["median_selisih_ADE_km"] = _angka(np.median(ade_b - ade_a))
        if m.any():
            baris["b_lebih_baik_persen_jendela"] = _angka(
                (galat[b][m].mean(axis=1) < galat[a][m].mean(axis=1)).mean() * 100, 2)
            baris["ci95_selisih_ADE_km"] = ci_bootstrap(
                ids[m], galat[b][m].mean(1) - galat[a][m].mean(1), n_boot)
        if len(ade_a) and np.any(ade_a != ade_b):
            statistik, p = uji_diebold_mariano(ade_a, ade_b)
            baris["dm_statistik"], baris["dm_p"] = _angka(statistik, 6), _angka(p, 6)
        hasil["strata"][strata] = baris
    return hasil


def _ringkas_haluan(kat: np.ndarray, galat: dict, kunci_model: list) -> dict:
    """Galat per kondisi haluan (lurus/manuver), seperti tabel kategori_haluan() di notebook."""
    hasil = {"lurus_deg": HALUAN_LURUS_DEG, "manuver_deg": HALUAN_MANUVER_DEG,
             "jumlah": {k: int((kat == k).sum()) for k in ("lurus", "manuver", "antara")},
             "metrik": {}, "unggul_dari_cv_persen": {}}
    for k in ("lurus", "manuver"):
        m = kat == k
        hasil["metrik"][k] = {p: {kk: _angka(v) for kk, v in hitung_metrik(galat[p][m]).items()}
                              for p in kunci_model + ["cv"]}
        hasil["unggul_dari_cv_persen"][k] = {
            p: (_angka((galat[p][m].mean(1) < galat["cv"][m].mean(1)).mean() * 100, 2) if m.any() else None)
            for p in kunci_model}
    return hasil


def _pengaruh_permutasi(daftar_lint: list, daftar_model: list, L: int, n_langkah: int,
                        gerak_lint: dict, opsi: OpsiPrediksi, peringatan: Peringatan) -> dict:
    """Port importance_permutasi(): kenaikan ADE saat satu grup fitur diacak antar-jendela.

    Pengacakan dilakukan per klaster (rng.permutation(len(awal))) dengan seed 42, sama dengan notebook.
    """
    hasil = {"n_ulang": opsi.n_ulang_pengaruh, "model": {}}
    diisi = set().union(*(l.fitur_diisi for l in daftar_lint)) if daftar_lint else set()
    for m in daftar_model:
        data = []
        for c in sorted(m.bundel.klaster):
            anggota = [l for l in daftar_lint if l.klaster[m.kunci]["id"] == c and len(l.mulai)]
            if not anggota:
                continue
            info = m.bundel.klaster[c]
            data.append((info, np.concatenate([l.awal[m.kunci] for l in anggota]),
                         np.concatenate([_benar(l, L, n_langkah) for l in anggota]),
                         np.concatenate([gerak_lint[l.id] for l in anggota])))
        if not data:
            continue
        rng = np.random.default_rng(42)

        def ade(kolom=None):
            G, M = [], []
            for info, awal, benar, gerak in data:
                x = awal
                if kolom:
                    j = [info.fitur.index(f) for f in kolom]
                    x = awal.copy()
                    x[:, :, j] = awal[rng.permutation(len(awal))][:, :, j]
                G.append(galat_km(benar, prediksi(info, x)))
                M.append(gerak)
            G, M = np.concatenate(G), np.concatenate(M)
            return G.mean(), (G[M].mean() if M.any() else np.nan)

        dasar = ade()
        baris = []
        for nama, kolom in GRUP_PENGARUH.items():
            if any(f not in data[0][0].fitur for f in kolom):
                peringatan.tambah(f"Analisis pengaruh model {m.label}: grup {nama} dilewati karena "
                                  "fiturnya tidak dipakai model.")
                continue
            if nama == "meteo-oseanografi" and diisi & set(kolom):
                peringatan.tambah("Analisis pengaruh: grup meteo-oseanografi dilewati karena kolom "
                                  "meteonya tidak ada di data (nilainya diisi konstan).")
                continue
            for _ in range(opsi.n_ulang_pengaruh):
                semua, bergerak = ade(kolom)
                baris.append({"grup": nama, "naik_semua": semua - dasar[0],
                              "naik_bergerak": bergerak - dasar[1],
                              "naik_bergerak_persen": (100 * (bergerak - dasar[1]) / dasar[1]
                                                       if dasar[1] and np.isfinite(dasar[1]) else np.nan)})
        tabel = pd.DataFrame(baris)
        grup = []
        if not tabel.empty:
            agg = tabel.groupby("grup").agg(["mean", "std"])
            agg = agg.sort_values(("naik_bergerak", "mean"), ascending=False)
            for nama, r in agg.iterrows():
                grup.append({
                    "grup": nama,
                    "naik_ADE_semua_km": _angka(r[("naik_semua", "mean")]),
                    "naik_ADE_semua_km_sd": _angka(r[("naik_semua", "std")]),
                    "naik_ADE_bergerak_km": _angka(r[("naik_bergerak", "mean")]),
                    "naik_ADE_bergerak_km_sd": _angka(r[("naik_bergerak", "std")]),
                    "naik_ADE_bergerak_persen": _angka(r[("naik_bergerak_persen", "mean")], 3),
                    "naik_ADE_bergerak_persen_sd": _angka(r[("naik_bergerak_persen", "std")], 3),
                })
        hasil["model"][m.kunci] = {"dasar": {"ADE_semua_km": _angka(dasar[0]),
                                             "ADE_bergerak_km": _angka(dasar[1])},
                                   "grup": grup}
    return hasil


def _susun_hasil(daftar_lint: list, daftar_model: list, L: int, interval: float, n_langkah: int,
                 opsi: OpsiPrediksi, peringatan: Peringatan) -> dict:
    kunci_model = [m.kunci for m in daftar_model]
    pelaku = kunci_model + list(BASELINE)
    total_jendela = int(sum(len(l.mulai) for l in daftar_lint))
    horizon_menit = n_langkah * interval / 60
    ambang_m = opsi.ambang_gerak_m_per_menit * horizon_menit          # penanda_gerak() notebook

    galat_semua = {p: [] for p in pelaku}
    galat_deg_semua = {k: [] for k in kunci_model}
    gerak_semua, ids_semua, awal_pos_semua, benar_semua = [], [], [], []
    per_lintasan, keluaran_lintasan, gerak_lint = {}, [], {}

    for lint in daftar_lint:
        n = len(lint.posisi)
        benar = _benar(lint, L, n_langkah)
        kandidat = {**{k: lint.pred[k] for k in kunci_model}, **_baseline(lint, L, n_langkah)}
        galat = {p: galat_km(benar, kandidat[p]) for p in pelaku}
        p0 = lint.posisi[lint.mulai + L - 1] if len(lint.mulai) else np.empty((0, 2))
        pindah = (jarak_m(p0[:, 1], p0[:, 0], benar[:, -1, 1], benar[:, -1, 0])
                  if len(lint.mulai) else np.empty(0))
        gerak = pindah >= ambang_m
        gerak_lint[lint.id] = gerak
        for p in pelaku:
            galat_semua[p].append(galat[p])
        for k in kunci_model:
            selisih = lint.pred[k] - benar
            galat_deg_semua[k].append(np.sqrt((selisih ** 2).sum(-1)))
        gerak_semua.append(gerak)
        ids_semua.append(np.full(len(lint.mulai), lint.id, dtype=object))
        awal_pos_semua.append(np.stack([lint.posisi[lint.mulai + L - 2], p0], axis=1)
                              if len(lint.mulai) else np.empty((0, 2, 2)))
        benar_semua.append(benar)

        metrik_lint = {"semua": {}, "bergerak": {}}
        for p in pelaku:
            metrik_lint["semua"][p] = _angka(galat[p].mean()) if galat[p].size else None
            metrik_lint["bergerak"][p] = _angka(galat[p][gerak].mean()) if gerak.any() else None
        per_lintasan[lint.id] = metrik_lint

        kuota = (opsi.maks_jendela_rinci if total_jendela <= opsi.maks_jendela_rinci
                 else max(1, int(opsi.maks_jendela_rinci * len(lint.mulai) / max(total_jendela, 1))))
        jendela = []
        for i in _indeks_tersebar(len(lint.mulai), kuota):
            s = int(lint.mulai[i])
            jendela.append({
                "i": int(i), "waktu": _iso(lint.waktu.iloc[s + L - 1]),
                "konteks": _bulat(lint.posisi[s:s + L], 6),
                "asli": _bulat(benar[i], 6),
                "prediksi": {p: _bulat(kandidat[p][i], 6) for p in pelaku},
                "galat_km": {p: _bulat(galat[p][i], 5) for p in pelaku},
                "pindah_m": _angka(pindah[i], 1), "bergerak": bool(gerak[i]),
            })
        prakiraan = None
        if lint.ada_prakiraan:
            p0u, vu = lint.posisi[-1], lint.posisi[-1] - lint.posisi[-2]
            langkah = np.arange(1, n_langkah + 1)[:, None]
            prakiraan = {
                "waktu": _iso(lint.waktu.iloc[-1]),
                "konteks": _bulat(lint.posisi[-L:], 6),
                "prediksi": {**{k: _bulat(lint.pred_prakiraan[k], 6) for k in kunci_model},
                             "cv": _bulat(p0u[None, :] + vu[None, :] * langkah, 6)},
            }

        langkah_jalur = max(1, math.ceil(n / 1500))
        jalur = lint.posisi[::langkah_jalur]
        if (n - 1) % langkah_jalur:
            jalur = np.vstack([jalur, lint.posisi[-1]])
        keluaran_lintasan.append({
            "id": lint.id, "n_titik": n, "n_titik_asli": lint.info["n_asli"],
            "diinterpolasi": bool(lint.info["diinterpolasi"]),
            "waktu_mulai": _iso(lint.waktu.iloc[0]), "waktu_selesai": _iso(lint.waktu.iloc[-1]),
            "jalur": _bulat(jalur, 6),
            "klaster": lint.klaster,
            "n_jendela": int(len(lint.mulai)), "n_bergerak": int(gerak.sum()),
            "metrik": metrik_lint,
            "jendela": jendela, "prakiraan": prakiraan,
        })

    galat_gab = {p: (np.concatenate(v) if v else np.empty((0, n_langkah))) for p, v in galat_semua.items()}
    deg_gab = {k: np.concatenate(v) for k, v in galat_deg_semua.items()}
    gerak_gab = np.concatenate(gerak_semua) if gerak_semua else np.empty(0, bool)
    ids_gab = np.concatenate(ids_semua) if ids_semua else np.empty(0, dtype=object)
    strata = {"semua": np.ones(len(gerak_gab), bool), "bergerak": gerak_gab, "diam": ~gerak_gab}

    metrik = {s: {p: _ringkas_strata(galat_gab[p][m], deg_gab[p][m] if p in deg_gab else None)
                  for p in pelaku} for s, m in strata.items()}
    kurva = {"menit": [_angka(interval * (i + 1) / 60, 3) for i in range(n_langkah)],
             "detik": [_angka(interval * (i + 1), 3) for i in range(n_langkah)]}
    for s in ("semua", "bergerak"):
        m = strata[s]
        kurva[s] = {p: (_bulat(galat_gab[p][m].mean(axis=0), 5) if m.any() else None) for p in pelaku}

    ci95, ci95_cv = {}, {}
    if gerak_gab.any():
        ci95 = {p: ci_bootstrap(ids_gab[gerak_gab], galat_gab[p][gerak_gab].mean(1), opsi.n_bootstrap)
                for p in pelaku}
        ci95_cv = {k: ci_bootstrap(ids_gab[gerak_gab], galat_gab[k][gerak_gab].mean(1)
                                   - galat_gab["cv"][gerak_gab].mean(1), opsi.n_bootstrap)
                   for k in kunci_model}

    haluan = None
    if total_jendela:
        kat, _ = kategori_haluan(np.concatenate(awal_pos_semua), np.concatenate(benar_semua), interval)
        haluan = _ringkas_haluan(kat, galat_gab, kunci_model)

    pengaruh = None
    if opsi.analisis_pengaruh and total_jendela:
        pengaruh = _pengaruh_permutasi(daftar_lint, daftar_model, L, n_langkah, gerak_lint, opsi, peringatan)

    berpasangan = None
    if len(kunci_model) == 2 and total_jendela:
        berpasangan = _berpasangan(kunci_model[0], kunci_model[1], per_lintasan, galat_gab, gerak_gab,
                                   ids_gab, opsi.n_bootstrap)

    ditampilkan = int(sum(len(l["jendela"]) for l in keluaran_lintasan))
    if ditampilkan < total_jendela:
        peringatan.tambah(f"Peta menampilkan {ditampilkan:,} dari {total_jendela:,} jendela (diambil merata); "
                          "metrik tetap dihitung dari seluruh jendela.")
    if total_jendela == 0:
        peringatan.tambah(f"Tidak ada lintasan yang cukup panjang untuk dievaluasi (butuh {L + n_langkah} "
                          "titik); hanya prakiraan ke depan yang tersedia.")

    return {
        "versi": 2,
        "metode": [{"kunci": m.kunci, "label": m.label, "berkas": Path(m.path).name,
                    "jumlah_klaster": len(m.bundel.klaster)} for m in daftar_model],
        "baseline": [{"kunci": "cv", "label": "Kecepatan tetap (CV)"},
                     {"kunci": "diam", "label": "Diam di tempat"}],
        "kerangka": {"panjang_sekuens": L, "interval_s": interval, "n_langkah": n_langkah,
                     "langkah_jendela": opsi.langkah, "horizon_s": interval * n_langkah,
                     "horizon_menit": _angka(horizon_menit, 3),
                     "ambang_gerak_m_per_menit": opsi.ambang_gerak_m_per_menit,
                     "ambang_gerak_m": _angka(ambang_m, 1), "interpolasi": opsi.interpolasi,
                     "prediksi": "langsung"},
        "ringkas": {"n_lintasan": len(daftar_lint), "n_jendela": total_jendela,
                    "n_bergerak": int(gerak_gab.sum()), "n_jendela_ditampilkan": ditampilkan,
                    "metrik": metrik, "kurva": kurva,
                    "ci95_ADE_bergerak": ci95, "ci95_selisih_cv": ci95_cv,
                    "haluan": haluan, "pengaruh": pengaruh, "berpasangan": berpasangan},
        "lintasan": keluaran_lintasan,
    }


def jalankan_prediksi(dir_data: Path, daftar_model: list, path_data: str,
                      opsi: OpsiPrediksi | None = None) -> dict:
    """Jalankan inferensi untuk satu berkas data dengan satu atau beberapa model."""
    opsi = opsi or OpsiPrediksi()
    if opsi.interpolasi not in {"otomatis", "selalu", "tidak"}:
        raise GalatData("Opsi interpolasi harus 'otomatis', 'selalu', atau 'tidak'.")
    if opsi.langkah is not None and opsi.langkah < 1:
        raise GalatData("Langkah jendela minimal 1.")

    mulai = time.perf_counter()
    peringatan = Peringatan()
    model = _muat_model(dir_data, daftar_model)
    L, interval, n_langkah = _samakan_kerangka(model)
    if L < 2:
        raise GalatData("Panjang sekuens model harus minimal 2.")
    if opsi.langkah is None:
        opsi.langkah = n_langkah
    lintasan = _siapkan_data(dir_data, path_data, opsi, L, interval, n_langkah, peringatan)
    _tentukan_klaster(lintasan, model, L, n_langkah, peringatan)
    _jalankan_model(lintasan, model, L, opsi, peringatan)
    hasil = _susun_hasil(lintasan, model, L, interval, n_langkah, opsi, peringatan)
    hasil["peringatan"] = peringatan.daftar()
    hasil["durasi_detik"] = round(time.perf_counter() - mulai, 3)
    return hasil


__all__ = ["GalatBundel", "GalatData", "OpsiPrediksi", "jalankan_prediksi", "prediksi",
           "ci_bootstrap", "kategori_haluan", "hitung_metrik", "jalur_aman"]
