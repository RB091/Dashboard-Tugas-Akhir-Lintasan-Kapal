"""Memuat berkas model terlatih (.pt / .pth) untuk inferensi, tanpa pelatihan ulang.

Format utama adalah keluaran simpan_hasil() di notebook (interval 1 menit, prediksi langsung):

    torch.save(mk, f"{folder}/{awalan}_msife_10_menit.pt")

dengan mk[c] = {"state_dict", "mi", "ma", "konfig", "n_langkah", "n_fitur", "panjang",
"epoch", "skor", "riwayat_loss"} untuk tiap klaster c. Bungkus {"model_klaster": mk, ...}
dan satu model tanpa klaster tetap dibaca.

Interval (INTERVAL_S) tidak ikut disimpan notebook; nilainya dibaca dari MSIFE_INTERVAL_S
(bawaan 60 detik). Model format lama (rekursif satu langkah, interval 10 detik) ditolak.

Keamanan: berkas .pt adalah pickle. Pemuatan memakai torch.load(weights_only=True)
dengan daftar izin sempit (tensor, angka, dict, list, array numpy), sehingga berkas
yang disusupi kode tidak ikut dijalankan. Pickle bebas (.pkl/.joblib, atau .pt yang
ditolak daftar izin) hanya dibuka jika MSIFE_IZINKAN_PICKLE=1.
"""

from __future__ import annotations

import importlib
import os
import pickle
import threading
import warnings
import zipfile
from collections import OrderedDict
from dataclasses import dataclass, field
from pathlib import Path

import numpy as np
import torch

from .arsitektur import MSIFE

EKSTENSI_TORCH = {".pt", ".pth"}
EKSTENSI_PICKLE = {".pkl", ".pickle", ".joblib"}
KUNCI_KONFIG_WAJIB = ("fitur", "panjang_sekuens", "n_head", "hidden_size", "n_layer")
INTERVAL_BAWAAN_S = 60.0


class GalatBundel(ValueError):
    """Berkas tidak dapat dipakai sebagai bundel model MSIFE."""


def interval_bawaan() -> float:
    """INTERVAL_S notebook; tidak disimpan di berkas model, jadi dibaca dari MSIFE_INTERVAL_S."""
    try:
        nilai = float(os.environ.get("MSIFE_INTERVAL_S", INTERVAL_BAWAAN_S))
    except ValueError:
        return INTERVAL_BAWAAN_S
    return nilai if np.isfinite(nilai) and nilai > 0 else INTERVAL_BAWAAN_S


def izinkan_pickle() -> bool:
    return os.environ.get("MSIFE_IZINKAN_PICKLE", "").strip().lower() in {"1", "true", "ya", "yes"}


def _global_aman() -> list:
    """Global numpy yang boleh muncul di dalam bundel (mi, ma, skor)."""
    daftar: list = [np.ndarray, np.dtype]
    jalur_modul = ("numpy._core.multiarray", "numpy.core.multiarray")
    with warnings.catch_warnings():
        warnings.simplefilter("ignore")
        for jalur in jalur_modul:
            try:
                modul = importlib.import_module(jalur)
            except Exception:
                continue
            for nama in ("_reconstruct", "scalar"):
                fungsi = getattr(modul, nama, None)
                if fungsi is None:
                    continue
                daftar.append(fungsi)
                # Berkas yang disimpan dengan numpy 1.x memakai jalur "numpy.core...",
                # numpy 2.x memakai "numpy._core...". Daftarkan keduanya.
                for alias in jalur_modul:
                    daftar.append((fungsi, f"{alias}.{nama}"))
    for jenis in (np.float64, np.float32, np.float16, np.int64, np.int32, np.int16,
                  np.int8, np.uint8, np.uint16, np.uint32, np.uint64, np.bool_):
        daftar.append(type(np.dtype(jenis)))
    return daftar


def _muat_torch(path: Path, hanya_bobot: bool):
    if not hanya_bobot:
        return torch.load(path, map_location="cpu", weights_only=False)
    aman = _global_aman()
    konteks = getattr(torch.serialization, "safe_globals", None)
    if konteks is not None:
        try:
            with konteks(aman):
                return torch.load(path, map_location="cpu", weights_only=True)
        except (TypeError, ValueError):
            # torch lama belum menerima pasangan (objek, "nama.lengkap")
            with konteks([g for g in aman if not isinstance(g, tuple)]):
                return torch.load(path, map_location="cpu", weights_only=True)
    torch.serialization.add_safe_globals([g for g in aman if not isinstance(g, tuple)])
    return torch.load(path, map_location="cpu", weights_only=True)


def _muat_objek(path: Path):
    eks = path.suffix.lower()
    if eks in EKSTENSI_TORCH:
        if not zipfile.is_zipfile(path):
            raise GalatBundel("Berkas bukan berkas PyTorch hasil torch.save (isinya bukan arsip model). "
                              "Periksa apakah berkas yang dipilih benar atau unduhannya utuh.")
        try:
            return _muat_torch(path, hanya_bobot=True)
        except pickle.UnpicklingError as galat:
            if izinkan_pickle():
                return _muat_torch(path, hanya_bobot=False)
            raise GalatBundel(
                "Berkas memuat objek di luar daftar aman (tensor, angka, dict, list, array numpy). "
                "Simpan ulang dari notebook dengan simpan_hasil() (torch.save(mk, ...)). "
                "Jika berkas ini Anda buat sendiri dan Anda percaya isinya, jalankan layanan dengan "
                f"MSIFE_IZINKAN_PICKLE=1. Rincian: {str(galat).splitlines()[0][:200]}"
            ) from galat
        except (RuntimeError, EOFError, OSError) as galat:
            raise GalatBundel(f"Berkas rusak atau bukan berkas PyTorch: {str(galat)[:200]}") from galat
    if eks in EKSTENSI_PICKLE:
        if not izinkan_pickle():
            raise GalatBundel(
                f"Berkas {eks} adalah pickle bebas yang bisa menjalankan kode saat dibuka. "
                "Gunakan .pt hasil torch.save, atau set MSIFE_IZINKAN_PICKLE=1 jika berkas buatan sendiri."
            )
        if eks == ".joblib":
            try:
                import joblib
            except ImportError as galat:
                raise GalatBundel("Paket joblib belum terpasang di layanan Python.") from galat
            return joblib.load(path)
        with open(path, "rb") as berkas:
            return pickle.load(berkas)
    raise GalatBundel(
        f"Ekstensi {eks or '(kosong)'} tidak didukung. Model MSIFE dari notebook disimpan sebagai .pt "
        "(PyTorch); .h5 adalah format Keras dan tidak bisa memuat arsitektur ini."
    )


def _ke_int(nilai, nama: str) -> int:
    try:
        angka = float(nilai)
    except (TypeError, ValueError) as galat:
        raise GalatBundel(f"{nama} bukan bilangan: {nilai!r}") from galat
    if angka != int(angka):
        raise GalatBundel(f"{nama} harus bilangan bulat: {nilai!r}")
    return int(angka)


def _ke_float_atau_none(nilai):
    try:
        angka = float(nilai)
    except (TypeError, ValueError):
        return None
    return angka if np.isfinite(angka) else None


@dataclass
class InfoKlaster:
    """Satu model per klaster, setara dengan model_klaster[c] di notebook."""

    id: int
    state_dict: dict
    mi: np.ndarray
    ma: np.ndarray
    konfig: dict
    n_fitur: int
    panjang: int
    n_langkah: int
    interval_s: float
    epoch: int | None = None
    ulangan: int | None = None
    skor: float | None = None
    riwayat_loss: list = field(default_factory=list)
    subset_acuan: str | None = None
    kriteria: str | None = None
    _model: MSIFE | None = field(default=None, repr=False)
    _kunci: threading.Lock = field(default_factory=threading.Lock, repr=False)

    @property
    def fitur(self) -> list:
        return list(self.konfig["fitur"])

    def model(self) -> MSIFE:
        """Rekonstruksi model seperti muat_model() di notebook (dibuat sekali, lalu disimpan)."""
        with self._kunci:
            if self._model is None:
                kf = self.konfig
                model = MSIFE(self.n_fitur, self.panjang, self.n_langkah, kf["n_head"],
                              kf["hidden_size"], kf["n_layer"], kf.get("residual", True))
                try:
                    model.load_state_dict(self.state_dict)
                except RuntimeError as galat:
                    raise GalatBundel(
                        f"Bobot klaster {self.id} tidak cocok dengan konfigurasinya "
                        f"(hidden_size={kf['hidden_size']}, n_layer={kf['n_layer']}, n_head={kf['n_head']}, "
                        f"n_langkah={self.n_langkah}): "
                        f"{str(galat)[:300]}"
                    ) from galat
                model.eval()
                self._model = model
            return self._model

    def n_parameter(self) -> int:
        return int(sum(int(np.prod(t.shape)) for t in self.state_dict.values() if hasattr(t, "shape")))


@dataclass
class Bundel:
    path: Path
    fitur: list
    n_langkah_latih: int | None
    klaster: dict
    ukuran: int
    mtime_ns: int

    def info(self, id_klaster) -> InfoKlaster:
        try:
            return self.klaster[int(id_klaster)]
        except (KeyError, TypeError, ValueError) as galat:
            raise GalatBundel(
                f"Klaster {id_klaster!r} tidak ada di {self.path.name}. "
                f"Klaster tersedia: {sorted(self.klaster)}"
            ) from galat


def _susun_klaster(id_klaster: int, isi) -> InfoKlaster:
    if not isinstance(isi, dict):
        raise GalatBundel(f"Isi klaster {id_klaster} bukan dict.")
    for kunci in ("state_dict", "mi", "ma", "konfig"):
        if kunci not in isi:
            raise GalatBundel(f"Klaster {id_klaster} tidak punya kunci '{kunci}'.")
    konfig = dict(isi["konfig"])
    if "n_langkah" not in isi and ("indeks" in konfig or "idx_eksogen" in konfig):
        raise GalatBundel(
            "Ini model format lama (prediksi rekursif satu langkah, interval 10 detik). Dashboard kini "
            "memakai model prediksi langsung dari notebook interval 1 menit: unggah berkas hasil "
            "simpan_hasil(), misalnya sunda_msife_10_menit.pt.")
    hilang = [k for k in KUNCI_KONFIG_WAJIB if k not in konfig]
    if hilang:
        raise GalatBundel(f"konfig klaster {id_klaster} tidak punya: {hilang}")
    fitur = [str(f) for f in konfig["fitur"]]
    konfig["fitur"] = fitur
    if fitur[:2] != ["Longitude", "Latitude"]:
        raise GalatBundel("Dua fitur pertama harus Longitude lalu Latitude (seperti KONFIG_MSIFE di notebook).")
    for kunci in ("panjang_sekuens", "n_head", "hidden_size", "n_layer"):
        konfig[kunci] = _ke_int(konfig[kunci], kunci)
    if konfig.get("langkah_jendela") is not None:
        konfig["langkah_jendela"] = _ke_int(konfig["langkah_jendela"], "langkah_jendela")

    mi = np.asarray(isi["mi"], dtype=np.float64).reshape(-1)
    ma = np.asarray(isi["ma"], dtype=np.float64).reshape(-1)
    n_fitur = _ke_int(isi.get("n_fitur", len(fitur)), "n_fitur")
    panjang = _ke_int(isi.get("panjang", konfig["panjang_sekuens"]), "panjang")
    if not (len(mi) == len(ma) == n_fitur == len(fitur)):
        raise GalatBundel(
            f"Klaster {id_klaster}: jumlah fitur tidak konsisten "
            f"(fitur={len(fitur)}, mi={len(mi)}, ma={len(ma)}, n_fitur={n_fitur})."
        )
    if not (np.isfinite(mi).all() and np.isfinite(ma).all()):
        raise GalatBundel(f"Klaster {id_klaster}: batas normalisasi mi/ma memuat NaN atau tak hingga.")
    state_dict = isi["state_dict"]
    if not isinstance(state_dict, dict) or not state_dict:
        raise GalatBundel(f"state_dict klaster {id_klaster} kosong.")

    keluaran_fc = getattr(state_dict.get("fc.weight"), "shape", (None,))[0]
    if isi.get("n_langkah") is not None:
        n_langkah = _ke_int(isi["n_langkah"], "n_langkah")
    elif keluaran_fc:
        n_langkah = int(keluaran_fc) // 2
    else:
        raise GalatBundel(f"Klaster {id_klaster}: n_langkah tidak ada dan tidak bisa dibaca dari bobot fc.")
    if n_langkah < 1 or (keluaran_fc and keluaran_fc != 2 * n_langkah):
        raise GalatBundel(f"Klaster {id_klaster}: lapisan fc mengeluarkan {keluaran_fc} nilai, "
                          f"padahal n_langkah={n_langkah} butuh {2 * n_langkah}.")
    interval_s = _ke_float_atau_none(konfig.get("interval_s", isi.get("interval_s"))) or interval_bawaan()

    riwayat = [x for x in (_ke_float_atau_none(v) for v in (isi.get("riwayat_loss") or [])) if x is not None]
    return InfoKlaster(
        id=id_klaster, state_dict=state_dict, mi=mi, ma=ma, konfig=konfig,
        n_fitur=n_fitur, panjang=panjang, n_langkah=n_langkah, interval_s=float(interval_s),
        epoch=None if isi.get("epoch") is None else _ke_int(isi["epoch"], "epoch"),
        ulangan=None if isi.get("ulangan") is None else _ke_int(isi["ulangan"], "ulangan"),
        skor=_ke_float_atau_none(isi.get("skor")),
        riwayat_loss=riwayat,
        subset_acuan=None if isi.get("subset_acuan") is None else str(isi["subset_acuan"]),
        kriteria=None if isi.get("kriteria") is None else str(isi["kriteria"]),
    )


def baca_bundel(path: Path) -> Bundel:
    """Baca dan periksa satu berkas bundel (tanpa cache)."""
    path = Path(path)
    if not path.is_file():
        raise GalatBundel(f"Berkas model tidak ditemukan: {path.name}")
    objek = _muat_objek(path)
    if not isinstance(objek, dict):
        raise GalatBundel("Isi berkas bukan dict. Yang dibutuhkan: {klaster: {'state_dict', 'mi', 'ma', "
                          "'konfig', 'n_langkah', ...}} hasil simpan_hasil() di notebook.")

    if objek and all(isinstance(v, dict) and "state_dict" in v for v in objek.values()):
        mk = objek                      # format utama: torch.save(mk) dari simpan_hasil()
    elif "model_klaster" in objek:
        mk = objek["model_klaster"]     # dibungkus dict
    elif "state_dict" in objek and "konfig" in objek:
        mk = {1: objek}                 # satu model tanpa pembagian klaster
    else:
        raise GalatBundel(
            "Isi berkas tidak dikenali sebagai model MSIFE per klaster. Simpan dari notebook dengan "
            "simpan_hasil(), yang menjalankan torch.save(mk, path)."
        )
    if not isinstance(mk, dict) or not mk:
        raise GalatBundel("'model_klaster' kosong.")

    klaster = {}
    for kunci, isi in mk.items():
        id_klaster = _ke_int(kunci, "ID klaster")
        klaster[id_klaster] = _susun_klaster(id_klaster, isi)
    klaster = dict(sorted(klaster.items()))

    langkah = {info.n_langkah for info in klaster.values()}
    if len(langkah) != 1:
        raise GalatBundel(f"Model klaster di berkas ini memakai horizon berbeda: n_langkah {sorted(langkah)}.")
    fitur = list(next(iter(klaster.values())).fitur)
    stat = path.stat()
    return Bundel(path=path, fitur=fitur, n_langkah_latih=langkah.pop(),
                  klaster=klaster, ukuran=stat.st_size, mtime_ns=stat.st_mtime_ns)


_CACHE: "OrderedDict[str, Bundel]" = OrderedDict()
_KUNCI_CACHE = threading.Lock()


def _batas_cache() -> int:
    try:
        return max(1, int(os.environ.get("MSIFE_CACHE_MODEL", "6")))
    except ValueError:
        return 6


def muat_bundel(path: Path) -> Bundel:
    """Muat bundel dengan cache: berkas yang sama tidak dibaca ulang selama belum berubah."""
    path = Path(path).resolve()
    if not path.is_file():
        raise GalatBundel(f"Berkas model tidak ditemukan: {path.name}")
    stat = path.stat()
    kunci = f"{path}|{stat.st_mtime_ns}|{stat.st_size}"
    with _KUNCI_CACHE:
        if kunci in _CACHE:
            _CACHE.move_to_end(kunci)
            return _CACHE[kunci]
    bundel = baca_bundel(path)
    with _KUNCI_CACHE:
        _CACHE[kunci] = bundel
        _CACHE.move_to_end(kunci)
        while len(_CACHE) > _batas_cache():
            _CACHE.popitem(last=False)
    return bundel


def kosongkan_cache() -> None:
    with _KUNCI_CACHE:
        _CACHE.clear()


def ringkasan_bundel(bundel: Bundel, sertakan_loss: bool = True) -> dict:
    """Metadata bundel untuk ditampilkan di dashboard (tanpa bobot)."""
    daftar = []
    for info in bundel.klaster.values():
        info.model()                    # memastikan bobot benar-benar cocok dengan arsitektur
        kf = info.konfig
        d_model = int(np.ceil(info.n_fitur / kf["n_head"]) * kf["n_head"])
        baris = {
            "id": info.id,
            "epoch": info.epoch,
            "ulangan": info.ulangan,
            "skor_validasi_km": None if info.skor is None else round(info.skor, 6),
            "n_parameter": info.n_parameter(),
            "n_fitur": info.n_fitur,
            "panjang_sekuens": info.panjang,
            "n_langkah": info.n_langkah,
            "interval_s": info.interval_s,
            "horizon_menit": round(info.n_langkah * info.interval_s / 60, 3),
            "langkah_jendela": kf.get("langkah_jendela"),
            "hidden_size": kf["hidden_size"],
            "n_layer": kf["n_layer"],
            "n_head": kf["n_head"],
            "d_model": int(d_model),
            "residual": bool(kf.get("residual", True)),
            "optimizer": None if kf.get("optimizer") is None else str(kf["optimizer"]),
            "lr": _ke_float_atau_none(kf.get("lr")),
            "epochs_dilatih": None if kf.get("epochs") is None else _ke_int(kf["epochs"], "epochs"),
            "subset_acuan": info.subset_acuan,
            "kriteria": info.kriteria,
            "rentang_lon": [round(float(info.mi[0]), 6), round(float(info.ma[0]), 6)],
            "rentang_lat": [round(float(info.mi[1]), 6), round(float(info.ma[1]), 6)],
        }
        if sertakan_loss:
            baris["riwayat_loss"] = [round(x, 6) for x in info.riwayat_loss]
        daftar.append(baris)

    pertama = daftar[0]
    return {
        "format": "msife_langsung",
        "nama_berkas": bundel.path.name,
        "ukuran_byte": bundel.ukuran,
        "fitur": bundel.fitur,
        "n_langkah": bundel.n_langkah_latih,
        "n_langkah_latih": bundel.n_langkah_latih,
        "interval_s": pertama["interval_s"],
        "horizon_menit": pertama["horizon_menit"],
        "jumlah_klaster": len(daftar),
        "klaster": daftar,
        "seragam": {
            kunci: pertama[kunci] if all(k[kunci] == pertama[kunci] for k in daftar) else None
            for kunci in ("panjang_sekuens", "n_langkah", "horizon_menit", "interval_s", "langkah_jendela",
                          "hidden_size", "n_layer", "n_head", "d_model", "residual", "optimizer", "lr",
                          "n_fitur")
        },
    }
