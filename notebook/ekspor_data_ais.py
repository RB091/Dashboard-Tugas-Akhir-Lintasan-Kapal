"""
Basis data Data Explorer AIS (panel Koridor).

Mengubah data pemodelan AIS terinterpolasi 1 menit (parquet notebook IDCMSA_MSIFE.ipynb) menjadi satu
berkas SQLite ringkas yang dibaca Laravel secara bertahap (paginasi di server). Isi data tidak diubah:
kolom yang disalin hanya trajectory_id, TimeStamp, Latitude, Longitude, SOG, dan COG. MMSI adalah bagian
trajectory_id sebelum garis bawah. Angka disimpan sebagai bilangan bulat agar berkas kecil:
lintang dan bujur x 1e6, SOG dan COG x 10.

Cara pakai (butuh pandas dan pyarrow, misalnya venv notebook):
    python notebook/ekspor_data_ais.py "D:/Tugas Akhir/Modelling" storage/app/private/ais/data_ais.sqlite
"""
import json
import os
import sqlite3
import sys
import time

import numpy as np
import pyarrow.parquet as pq

SUMBER = {
    "sunda": (1, "Data Modeling IDCMSA Selat Sunda 60s.parquet"),
    "madura": (2, "Data Modeling IDCMSA Selat Madura 60s.parquet"),
}
KOLOM = ["trajectory_id", "TimeStamp", "Latitude", "Longitude", "SOG", "COG"]

SKEMA = """
CREATE TABLE meta (kunci TEXT PRIMARY KEY, nilai TEXT NOT NULL);
CREATE TABLE lintasan (
    id INTEGER PRIMARY KEY, koridor INTEGER NOT NULL, kode TEXT NOT NULL, mmsi INTEGER NOT NULL,
    waktu_mulai INTEGER NOT NULL, waktu_selesai INTEGER NOT NULL, n_titik INTEGER NOT NULL
);
CREATE INDEX lintasan_kode ON lintasan (kode);
CREATE TABLE titik (
    koridor INTEGER NOT NULL, waktu INTEGER NOT NULL, lintasan_id INTEGER NOT NULL,
    lat INTEGER, lon INTEGER, sog INTEGER, cog INTEGER,
    PRIMARY KEY (koridor, waktu, lintasan_id)
) WITHOUT ROWID;
"""


def bulat(x, skala):
    """float -> int berskala, NaN menjadi None."""
    return [None if np.isnan(v) else int(round(v * skala)) for v in x]


def main(dir_modelling, keluaran):
    os.makedirs(os.path.dirname(os.path.abspath(keluaran)), exist_ok=True)
    sementara = keluaran + ".baru"
    if os.path.exists(sementara):
        os.remove(sementara)
    db = sqlite3.connect(sementara)
    db.executescript("PRAGMA journal_mode = OFF; PRAGMA synchronous = OFF;" + SKEMA)
    meta, id_berikut, semua_mmsi = {}, 1, set()

    for nama, (kode_koridor, berkas) in SUMBER.items():
        t0 = time.time()
        df = pq.read_table(os.path.join(dir_modelling, berkas), columns=KOLOM).to_pandas()
        df["trajectory_id"] = df["trajectory_id"].astype(str)
        df["waktu"] = (df["TimeStamp"].astype("int64") // 10**9).astype("int64")
        df["mmsi"] = df["trajectory_id"].str.split("_").str[0].astype("int64")

        ringkas = (df.groupby("trajectory_id", sort=True)
                   .agg(mmsi=("mmsi", "first"), mulai=("waktu", "min"), selesai=("waktu", "max"), n=("waktu", "size"))
                   .reset_index())
        ringkas["id"] = np.arange(id_berikut, id_berikut + len(ringkas))
        id_berikut += len(ringkas)
        db.executemany("INSERT INTO lintasan VALUES (?, ?, ?, ?, ?, ?, ?)",
                       [(int(r.id), kode_koridor, r.trajectory_id, int(r.mmsi), int(r.mulai), int(r.selesai), int(r.n))
                        for r in ringkas.itertuples()])
        df["lintasan_id"] = df["trajectory_id"].map(dict(zip(ringkas["trajectory_id"], ringkas["id"]))).astype("int64")

        df = df.sort_values(["waktu", "lintasan_id"], kind="stable")
        lat, lon = bulat(df["Latitude"].to_numpy(float), 1e6), bulat(df["Longitude"].to_numpy(float), 1e6)
        sog, cog = bulat(df["SOG"].to_numpy(float), 10), bulat(df["COG"].to_numpy(float), 10)
        waktu, lid = df["waktu"].to_numpy(), df["lintasan_id"].to_numpy()
        for a in range(0, len(df), 500_000):
            b = min(a + 500_000, len(df))
            db.executemany("INSERT INTO titik VALUES (?, ?, ?, ?, ?, ?, ?)",
                           zip([kode_koridor] * (b - a), waktu[a:b].tolist(), lid[a:b].tolist(),
                               lat[a:b], lon[a:b], sog[a:b], cog[a:b]))
        db.commit()
        mmsi = set(ringkas["mmsi"].tolist())
        semua_mmsi |= mmsi
        meta[nama] = {"kode": kode_koridor, "n_titik": int(len(df)), "n_kapal": len(mmsi), "n_lintasan": int(len(ringkas)),
                      "waktu_min": int(df["waktu"].min()), "waktu_max": int(df["waktu"].max()), "berkas": berkas}
        print(f"{nama}: {len(df):,} titik, {len(mmsi):,} kapal, {len(ringkas):,} lintasan ({time.time() - t0:.0f} detik)")
        del df

    print("membuat indeks lintasan_id ...")
    db.execute("CREATE INDEX titik_lintasan ON titik (lintasan_id, waktu)")
    meta["semua"] = {"n_titik": sum(m["n_titik"] for m in meta.values()), "n_kapal": len(semua_mmsi),
                     "n_lintasan": sum(m["n_lintasan"] for m in meta.values()),
                     "waktu_min": min(m["waktu_min"] for m in meta.values()),
                     "waktu_max": max(m["waktu_max"] for m in meta.values())}
    meta["catatan"] = {"isi": "Data AIS terinterpolasi 1 menit (dataset pemodelan notebook IDCMSA_MSIFE.ipynb).",
                       "skala": {"lat_lon": 1e6, "sog_cog": 10}, "dibuat": time.strftime("%Y-%m-%dT%H:%M:%S")}
    db.executemany("INSERT INTO meta VALUES (?, ?)", [(k, json.dumps(v)) for k, v in meta.items()])
    db.commit()
    db.execute("ANALYZE")
    db.close()
    if os.path.exists(keluaran):
        os.remove(keluaran)
    os.replace(sementara, keluaran)
    print(f"Tersimpan {keluaran} ({os.path.getsize(keluaran) / 1e6:.0f} MB)")


if __name__ == "__main__":
    main(sys.argv[1] if len(sys.argv) > 1 else r"D:\Tugas Akhir\Modelling",
         sys.argv[2] if len(sys.argv) > 2 else os.path.join("storage", "app", "private", "ais", "data_ais.sqlite"))
