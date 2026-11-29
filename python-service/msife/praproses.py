"""Membaca data AIS masukan dan menyiapkannya dengan cara yang sama seperti notebook.

Urutan kerja untuk tiap lintasan:
1. kolom dinormalkan ke nama yang dipakai notebook (TimeStamp, Longitude, Latitude, SOG, COG, ...);
2. SOG/COG yang kosong atau berkode "tidak tersedia" diturunkan dari perpindahan posisi;
3. bila jarak waktu antartitik belum seragam, lintasan diinterpolasi ke interval model
   (INTERVAL_S notebook, 60 detik) dengan Hermite kubik + limiter Fritsch-Carlson, sama dengan interpolate_segment();
4. fitur model disusun: Longitude, Latitude, cog_sin, cog_cos, SOG, meteo, dan sin/cos arah meteo.
"""

from __future__ import annotations

from pathlib import Path

import numpy as np
import pandas as pd
from scipy.interpolate import CubicHermiteSpline, PchipInterpolator

R_BUMI = 6_371_000.0
KNOT_KE_MPS = 0.514444
MPS_KE_KNOT = 1.943844
MIN_TITIK_INTERPOLASI = 4

KOL_METEO_ANGKA = [
    "tinggi_gelombang_signifikan_m", "periode_gelombang_s",
    "tinggi_wind_wave_m", "periode_wind_wave_s",
    "tinggi_swell_m", "periode_swell_s",
    "kecepatan_angin_knot", "hembusan_angin_knot", "kecepatan_arus_knot",
]
KOL_METEO_ARAH = [
    "arah_gelombang_deg", "arah_wind_wave_deg", "arah_arus_deg", "arah_angin_deg",
]

ALIAS_KOLOM = {
    "TimeStamp": ("timestamp", "time", "waktu", "datetime", "created_at", "date", "tanggal"),
    "Latitude": ("latitude", "lat", "lintang"),
    "Longitude": ("longitude", "lon", "long", "lng", "bujur"),
    "SOG": ("sog", "speed", "kecepatan"),
    "COG": ("cog", "course", "haluan"),
    "trajectory_id": ("trajectory_id", "traj_id", "id_lintasan", "lintasan_id", "lintasan"),
    "mmsi": ("mmsi", "immsi"),
    "subset": ("subset",),
}


class GalatData(ValueError):
    """Data masukan tidak dapat dipakai."""


def jarak_m(lat1, lon1, lat2, lon2):
    """Jarak haversine dalam meter (sama dengan jarak_m di notebook)."""
    p1, p2 = np.radians(lat1), np.radians(lat2)
    dp, dl = p2 - p1, np.radians(np.asarray(lon2) - np.asarray(lon1))
    a = np.sin(dp / 2) ** 2 + np.cos(p1) * np.cos(p2) * np.sin(dl / 2) ** 2
    return 2 * R_BUMI * np.arcsin(np.sqrt(np.clip(a, 0.0, 1.0)))


def arah_deg(lat1, lon1, lat2, lon2):
    """Arah dari titik 1 ke titik 2, derajat dari utara searah jarum jam."""
    p1, p2 = np.radians(lat1), np.radians(lat2)
    dl = np.radians(np.asarray(lon2) - np.asarray(lon1))
    x = np.sin(dl) * np.cos(p2)
    y = np.cos(p1) * np.sin(p2) - np.sin(p1) * np.cos(p2) * np.cos(dl)
    return (np.degrees(np.arctan2(x, y)) + 360) % 360


# --------------------------------------------------------------------------- pembacaan


def _tebak_pemisah(path: Path) -> str:
    with open(path, "r", encoding="utf-8-sig", errors="replace") as berkas:
        kepala = berkas.readline()
    kandidat = {p: kepala.count(p) for p in (",", ";", "\t", "|")}
    return max(kandidat, key=kandidat.get) if any(kandidat.values()) else ","


def baca_tabel(path: Path, maks_baris: int) -> pd.DataFrame:
    """Baca CSV/TSV (atau parquet bila pyarrow terpasang)."""
    path = Path(path)
    if not path.is_file():
        raise GalatData(f"Berkas data tidak ditemukan: {path.name}")
    eks = path.suffix.lower()
    try:
        if eks == ".parquet":
            try:
                df = pd.read_parquet(path)
            except ImportError as galat:
                raise GalatData("Membaca parquet butuh paket pyarrow di layanan Python "
                                "(pip install pyarrow), atau unggah sebagai CSV.") from galat
        elif eks in {".csv", ".txt", ".tsv"}:
            df = pd.read_csv(path, sep=_tebak_pemisah(path), nrows=maks_baris + 1,
                             encoding="utf-8-sig", low_memory=False)
        else:
            raise GalatData(f"Format data {eks or '(kosong)'} tidak didukung. Gunakan CSV.")
    except GalatData:
        raise
    except Exception as galat:                      # CSV rusak, encoding salah, dsb.
        raise GalatData(f"Berkas data tidak bisa dibaca: {str(galat)[:200]}") from galat
    if len(df) > maks_baris:
        raise GalatData(f"Data lebih dari {maks_baris:,} baris. Kirim sebagian lintasan saja "
                        "(misalnya beberapa lintasan uji), atau naikkan MSIFE_MAKS_BARIS.")
    if df.empty:
        raise GalatData("Berkas data kosong.")
    return df


def _urai_waktu(seri: pd.Series) -> pd.Series:
    if pd.api.types.is_datetime64_any_dtype(seri):
        return seri.dt.tz_localize("UTC") if seri.dt.tz is None else seri.dt.tz_convert("UTC")
    if pd.api.types.is_numeric_dtype(seri):
        nilai = pd.to_numeric(seri, errors="coerce").astype("float64")
        median = nilai.dropna().abs().median()
        satuan = "ms" if np.isfinite(median) and median > 1e11 else "s"
        return pd.to_datetime(nilai, unit=satuan, utc=True, errors="coerce")
    return pd.to_datetime(seri.astype("string"), utc=True, errors="coerce", format="mixed")


def normalkan_kolom(df: pd.DataFrame) -> pd.DataFrame:
    """Samakan nama kolom dengan notebook dan buang baris yang tidak punya waktu/posisi."""
    df = df.copy()
    df.columns = [str(k).strip() for k in df.columns]
    kecil = {}
    for kol in df.columns:
        kecil.setdefault(kol.lower(), kol)

    ganti = {}
    for kanonik, alias in ALIAS_KOLOM.items():
        if kanonik in df.columns:
            continue
        for a in alias:
            if a in kecil and kecil[a] not in ganti:
                ganti[kecil[a]] = kanonik
                break
    for kol in KOL_METEO_ANGKA + KOL_METEO_ARAH:
        if kol not in df.columns and kol in kecil and kecil[kol] not in ganti:
            ganti[kecil[kol]] = kol
    for kol in df.columns:
        if kol.lower().startswith(("cluster", "klaster")) and kol != kol.lower() and kol not in ganti:
            ganti[kol] = kol.lower()
    df = df.rename(columns=ganti)
    df = df.loc[:, ~df.columns.duplicated()]

    hilang = [k for k in ("TimeStamp", "Longitude", "Latitude") if k not in df.columns]
    if hilang:
        raise GalatData(f"Kolom wajib tidak ada: {hilang}. Kolom yang terbaca: {list(df.columns)[:30]}")

    df["TimeStamp"] = _urai_waktu(df["TimeStamp"])
    for kol in ["Longitude", "Latitude", "SOG", "COG"] + KOL_METEO_ANGKA + KOL_METEO_ARAH:
        if kol in df.columns:
            df[kol] = pd.to_numeric(df[kol], errors="coerce")

    if "trajectory_id" not in df.columns:
        df["trajectory_id"] = df["mmsi"].astype("string") if "mmsi" in df.columns else "lintasan_1"
    df["trajectory_id"] = df["trajectory_id"].astype("string").fillna("tanpa_id")

    sah = (df["TimeStamp"].notna() & df["Longitude"].between(-180, 180) & df["Latitude"].between(-90, 90))
    df = df.loc[sah]
    if df.empty:
        raise GalatData("Tidak ada baris dengan waktu dan koordinat yang sah.")
    return df.sort_values(["trajectory_id", "TimeStamp"]).reset_index(drop=True)


def kolom_klaster(df: pd.DataFrame) -> list:
    return [k for k in df.columns if k.startswith(("cluster", "klaster"))]


# --------------------------------------------------------------------------- SOG / COG


def lengkapi_sog_cog(g: pd.DataFrame, t: np.ndarray) -> tuple:
    """Isi SOG/COG yang kosong atau berkode tidak tersedia dari perpindahan posisi.

    Mengembalikan (sog, cog, jumlah_sog_diturunkan, jumlah_cog_diturunkan).
    """
    n = len(g)
    lat, lon = g["Latitude"].to_numpy(float), g["Longitude"].to_numpy(float)
    sog = g["SOG"].to_numpy(float).copy() if "SOG" in g.columns else np.full(n, np.nan)
    cog = g["COG"].to_numpy(float).copy() if "COG" in g.columns else np.full(n, np.nan)
    sog[~((sog >= 0) & (sog < 102.3))] = np.nan          # 102,3 knot = kode tidak tersedia
    cog[~((cog >= 0) & (cog <= 360))] = np.nan
    cog = np.where(cog == 360, 0.0, cog)                 # notebook: COG 360 diganti 0

    kosong_sog, kosong_cog = ~np.isfinite(sog), ~np.isfinite(cog)
    if n >= 2 and (kosong_sog.any() or kosong_cog.any()):
        dt = np.diff(t)
        d = jarak_m(lat[:-1], lon[:-1], lat[1:], lon[1:])
        with np.errstate(divide="ignore", invalid="ignore"):
            v = np.where(dt > 0, d / dt * MPS_KE_KNOT, np.nan)
        a = arah_deg(lat[:-1], lon[:-1], lat[1:], lon[1:])
        a = np.where(d >= 1.0, a, np.nan)                # nyaris diam: arah tidak bermakna
        sog_pos, cog_pos = np.r_[v[0], v], np.r_[a[0], a]
        cog_pos = pd.Series(cog_pos).ffill().bfill().to_numpy()
        sog = np.where(kosong_sog, sog_pos, sog)
        cog = np.where(kosong_cog, cog_pos, cog)
    sog = np.nan_to_num(sog, nan=0.0)
    cog = np.nan_to_num(cog, nan=0.0)
    return sog, cog, int(kosong_sog.sum()), int(kosong_cog.sum())


# --------------------------------------------------------------------------- interpolasi


def _batasi_turunan(t, y, d):
    """Limiter Fritsch-Carlson (sama dengan _batasi_turunan di notebook)."""
    d = d.copy()
    delta = np.diff(y) / np.diff(t)
    kiri, kanan = np.r_[delta[0], delta], np.r_[delta, delta[-1]]
    nol = (kiri * kanan <= 0) | (np.sign(d) != np.sign(kiri)) | (np.sign(d) != np.sign(kanan))
    d[nol] = 0.0
    return np.sign(d) * np.minimum(np.abs(d), 3 * np.minimum(np.abs(kiri), np.abs(kanan)))


def _turunan_posisi(lat, lon, sog, cog, t):
    v = sog * KNOT_KE_MPS
    v_utara = np.where(sog == 0, 0.0, v * np.cos(np.radians(cog)))
    v_timur = np.where(sog == 0, 0.0, v * np.sin(np.radians(cog)))
    m_per_derajat_lat = R_BUMI * np.pi / 180
    m_per_derajat_lon = m_per_derajat_lat * np.cos(np.radians(lat))
    dlat, dlon = v_utara / m_per_derajat_lat, v_timur / m_per_derajat_lon
    dlat = np.where(np.isfinite(dlat), dlat, np.gradient(lat, t))
    dlon = np.where(np.isfinite(dlon), dlon, np.gradient(lon, t))
    return dlat, dlon


def interpolasi_segmen(t, lat, lon, sog, cog, meteo_angka: dict, meteo_arah: dict, interval_s: float):
    """Interpolasi satu lintasan ke grid waktu seragam; port dari interpolate_segment() notebook.

    t dalam detik sejak titik pertama (naik tegas). Mengembalikan dict array pada grid baru,
    atau None bila durasinya lebih pendek dari satu interval.
    """
    t_baru = np.arange(0.0, t[-1] + 1e-9, interval_s)
    if len(t_baru) < 2:
        return None
    dlat, dlon = _turunan_posisi(lat, lon, sog, cog, t)
    dlat, dlon = _batasi_turunan(t, lat, dlat), _batasi_turunan(t, lon, dlon)
    hasil = {
        "t": t_baru,
        "Latitude": CubicHermiteSpline(t, lat, dlat)(t_baru),
        "Longitude": CubicHermiteSpline(t, lon, dlon)(t_baru),
        "SOG": np.clip(PchipInterpolator(t, sog)(t_baru), 0.0, None),
    }
    cog_unwrap = np.degrees(np.unwrap(np.radians(cog)))
    hasil["COG"] = np.mod(PchipInterpolator(t, cog_unwrap)(t_baru), 360.0)
    for nama, nilai in meteo_angka.items():
        hasil[nama] = np.interp(t_baru, t, nilai)
    for nama, nilai in meteo_arah.items():
        r = np.radians(nilai)
        s, k = np.interp(t_baru, t, np.sin(r)), np.interp(t_baru, t, np.cos(r))
        hasil[nama] = np.mod(np.degrees(np.arctan2(s, k)), 360.0)
    return hasil


def siapkan_lintasan(g: pd.DataFrame, interval_s: float, mode: str) -> tuple:
    """Jadikan satu lintasan berjarak waktu seragam.

    mode: "otomatis" (interpolasi hanya bila belum seragam), "selalu", atau "tidak".
    Mengembalikan (DataFrame | None, info). DataFrame None berarti lintasan dilewati.
    """
    g = g.sort_values("TimeStamp").drop_duplicates("TimeStamp", keep="last")
    info = {"n_asli": int(len(g)), "diinterpolasi": False, "sog_diturunkan": 0,
            "cog_diturunkan": 0, "alasan": None, "seragam": True}
    if len(g) < 2:
        info["alasan"] = "kurang dari 2 titik"
        return None, info

    t0 = g["TimeStamp"].iloc[0]
    t = (g["TimeStamp"] - t0).dt.total_seconds().to_numpy()
    seragam = bool(np.all(np.abs(np.diff(t) - interval_s) <= 0.5))
    info["seragam"] = seragam
    sog, cog, n_sog, n_cog = lengkapi_sog_cog(g, t)
    info["sog_diturunkan"], info["cog_diturunkan"] = n_sog, n_cog

    angka = {k: g[k].to_numpy(float) for k in KOL_METEO_ANGKA if k in g.columns}
    arah = {k: g[k].to_numpy(float) for k in KOL_METEO_ARAH if k in g.columns}
    # celah di kolom meteo diisi dari titik terdekat dalam lintasan yang sama
    angka = {k: pd.Series(v).interpolate(limit_direction="both").to_numpy() for k, v in angka.items()}
    arah = {k: pd.Series(v).ffill().bfill().to_numpy() for k, v in arah.items()}

    perlu = mode == "selalu" or (mode == "otomatis" and not seragam)
    if perlu:
        if len(g) < MIN_TITIK_INTERPOLASI:
            info["alasan"] = f"kurang dari {MIN_TITIK_INTERPOLASI} titik untuk interpolasi"
            return None, info
        hasil = interpolasi_segmen(
            t, g["Latitude"].to_numpy(float), g["Longitude"].to_numpy(float), sog, cog,
            {k: v for k, v in angka.items() if np.isfinite(v).all()},
            {k: v for k, v in arah.items() if np.isfinite(v).all()}, interval_s)
        if hasil is None:
            info["alasan"] = f"durasi lebih pendek dari {interval_s:g} detik"
            return None, info
        keluar = pd.DataFrame({k: v for k, v in hasil.items() if k != "t"})
        keluar.insert(0, "TimeStamp", t0 + pd.to_timedelta(hasil["t"], unit="s"))
        info["diinterpolasi"] = True
    else:
        keluar = pd.DataFrame({"TimeStamp": g["TimeStamp"].to_numpy(),
                               "Latitude": g["Latitude"].to_numpy(float),
                               "Longitude": g["Longitude"].to_numpy(float),
                               "SOG": sog, "COG": cog})
        keluar["TimeStamp"] = pd.to_datetime(keluar["TimeStamp"], utc=True)
        for k, v in {**angka, **arah}.items():
            keluar[k] = v
    return keluar.reset_index(drop=True), info


# --------------------------------------------------------------------------- fitur


def bangun_fitur(df: pd.DataFrame, fitur: list) -> tuple:
    """Susun array (n, n_fitur) sesuai urutan fitur model.

    Kolom turunan dibuat seperti dekomposisi_arah(): cog_sin/cog_cos dari COG dan
    <nama>_sin/<nama>_cos dari <nama>_deg. Fitur yang sumbernya tidak ada diisi NaN
    dan namanya dikembalikan agar pemanggil bisa memberi peringatan.
    """
    n = len(df)
    arr = np.full((n, len(fitur)), np.nan, dtype=np.float64)
    hilang = []
    for j, nama in enumerate(fitur):
        if nama in df.columns:
            arr[:, j] = df[nama].to_numpy(float)
            continue
        if nama.endswith(("_sin", "_cos")):
            dasar = nama[:-4]
            sumber = "COG" if dasar == "cog" else next(
                (k for k in (f"{dasar}_deg", dasar) if k in df.columns), None)
            if sumber is not None and sumber in df.columns:
                rad = np.radians(df[sumber].to_numpy(float))
                arr[:, j] = np.sin(rad) if nama.endswith("_sin") else np.cos(rad)
                continue
        hilang.append(nama)
    return arr, hilang
