# =============================================================================
# SEL EKSPOR UNTUK DASHBOARD (notebook interval 1 menit, prediksi langsung)
#
# Cara pakai: salin seluruh isi berkas ini ke satu sel baru di akhir notebook
# IDCMSA_MSIFE.ipynb. Jalankan dulu sel-sel definisi fungsi:
#   - "Multi Source Information Fusion Enhanced" sampai "Analisis Lanjutan"
#     (KONFIG, HORIZON, evaluasi, ci_bootstrap, kategori_haluan, ...),
#   - fungsi di "Perbandingan Model Kedua Pendekatan" (galat_per_jendela,
#     bandingkan_berpasangan) dan "Aplikasi Model Prediksi" (bangun_jendela_sinkron,
#     bandingkan_cpa).
#
# Sel ini TIDAK melatih apa pun. Ia memuat berkas .pt hasil simpan_hasil() dan data
# parquet 60 detik, lalu menghitung ulang SEMUA horizon (1, 3, 5, 10 menit) untuk kedua
# selat dalam satu sesi: evaluasi uji, CI bootstrap, kondisi haluan, uji berpasangan,
# uji Diebold-Mariano, uji KS, dan CPA. Dengan begitu angka per horizon dan uji berpasangan
# pasti berasal dari model dan jendela yang sama.
#
# Uji statistik dua tahap:
#   1. PERMANOVA dan PERMDISP subset uji MDS-DTW vs FDA-BFPCA (sel skbio di notebook). Sel ini
#      membaca <DIR_MODELLING>\Sunda\tabel_permanova.csv dan ...\Madura\tabel_permanova.csv,
#      jadi simpan tabel_permanova ke CSV di kedua selat sebelum menjalankan ekspor.
#   2. Diebold-Mariano: dm_test(nol, ADE_mds, ADE_fda, loss=|u - v|) pada ADE per lintasan kapal
#      bergerak, sama dengan sel dm_test di notebook, untuk setiap horizon.
#
# Panel Risiko Tabrakan memakai "skenario_cpa": pasangan kapal dari siapkan_skenario_cpa(),
# kandidat_skenario_cpa(), dan _ambil_skenario() di sel "Visualisasi Skenario DCPA-TCPA".
# Jalankan sel definisi fungsi tersebut sebelum sel ekspor ini.
#
# Keluaran di FOLDER_EKSPOR:
#   hasil_notebook.json      -> unggah di dashboard, halaman "Data notebook"
#   lintasan_uji_sunda.csv   -> data masukan untuk halaman "Prediksi baru"
#   lintasan_uji_madura.csv     (semua lintasan uji bersama kedua pendekatan, lengkap dengan klasternya;
#                                salin ke storage/app/private/masukan/, bukan contoh/, agar tidak ditandai sintetis)
#
# hasil_notebook.json juga memuat "contoh_prediksi": beberapa lintasan uji bersama dengan
# prediksi kedua pendekatan untuk tiap horizon (1, 3, 5, 10 menit) dari konteks yang sama.
# Dashboard memakainya untuk kanvas peta di halaman Prediksi dan proyeksi di Beranda.
#
# Bagian yang berkasnya tidak ditemukan dilewati dengan pemberitahuan.
# =============================================================================
import gc
import json
import os
import time

import numpy as np
import pandas as pd
import torch
from dieboldmariano import dm_test
from scipy.stats import ks_2samp

FOLDER_EKSPOR = globals().get("FOLDER_EKSPOR", r"D:\Tugas Akhir\Modelling\ekspor_dashboard")
DIR_MODELLING = globals().get("DIR_MODELLING", r"D:\Tugas Akhir\Modelling")

# Lokasi data dan model tiap selat/pendekatan. Awalan berkas model berbeda antarfolder
# (sunda_ di model IDCMSA/Sunda dan model FDA/Sunda, msife_ di folder Madura), jadi
# ditulis eksplisit di sini.
SUMBER = {
    "sunda": {
        "mds_dtw": {"data": "Data Modeling IDCMSA Selat Sunda 60s.parquet",
                    "folder": r"model IDCMSA\Sunda", "awalan": "sunda", "hasil": "sunda_hasil.csv"},
        "fda_bfpca": {"data": "Data Modeling FDA Selat Sunda 60s.parquet",
                      "folder": r"model FDA\Sunda", "awalan": "sunda", "hasil": "msife_hasil.csv"},
    },
    "madura": {
        "mds_dtw": {"data": "Data Modeling IDCMSA Selat Madura 60s.parquet",
                    "folder": r"model IDCMSA\Madura", "awalan": "msife", "hasil": "msife_hasil.csv"},
        "fda_bfpca": {"data": "Data Modeling FDA Selat Madura 60s.parquet",
                      "folder": r"model FDA\Madura", "awalan": "msife", "hasil": "msife_hasil.csv"},
    },
}
SUBSET_EKSPOR = "test"
HORIZON_UTAMA = "10 menit"
FOLDER_HASIL = {"sunda": "Sunda", "madura": "Madura"}   # folder tabel_permanova.csv per selat
N_PERMUTASI = 9999                 # sel PERMANOVA dan PERMDISP di notebook
HORIZON_TUNING = "5 menit"        # N_TUNING = HORIZON["5 menit"] di notebook
LURUS_DEG, MANUVER_DEG = 5, 30     # kategori_haluan(J, lurus_deg=5, manuver_deg=30)
JARAK_CPA_KM, RADIUS_BERSAMA_KM, AMBANG_DCPA_M = 3.0, 5.0, 500.0
N_LINTASAN_PETA = 20       # cuplikan lintasan per klaster untuk peta klaster
N_TITIK_PETA = 50          # jumlah titik per lintasan pada peta klaster
N_LINTASAN_UJI = None      # None = semua lintasan uji bersama (ada di subset uji MDS-DTW dan FDA-BFPCA)
N_CONTOH_LINTASAN = 6      # lintasan uji bersama untuk contoh prediksi multi-horizon
MAKS_JENDELA_CONTOH = 24   # jendela (titik awal prediksi) per lintasan contoh
MAKS_TITIK_JALUR = 300     # titik jalur penuh per lintasan contoh (diperjarang)
ID_UTAMA = {"sunda": ["525701487_153"], "madura": ["525016549_0"]}
# Skenario DCPA-TCPA yang dipilih notebook (sel "Visualisasi Skenario DCPA-TCPA", plot_skenario_cpa).
SKENARIO_CPA_NOTEBOOK = {
    "sunda": ("525001125_100", "525022330_90", "2026-08-22 00:51:00"),
    "madura": ("355106000_1", "525110742_4", "2026-08-05 13:43:00"),
}
N_SKENARIO_CPA = 6         # skenario per koridor untuk panel Risiko Tabrakan (termasuk pilihan notebook)
N_SKENARIO_BERISIKO = 2    # pasangan dengan DCPA asli di bawah ambang, diambil dari tabel bandingkan_cpa()
L_RIWAYAT_CPA = 6          # titik riwayat sebelum waktu acuan, seperti plot_skenario_cpa(L=6)
KOL_METEO_EKSPOR = [
    "tinggi_gelombang_signifikan_m", "periode_gelombang_s", "tinggi_wind_wave_m",
    "periode_wind_wave_s", "tinggi_swell_m", "periode_swell_s", "kecepatan_angin_knot",
    "hembusan_angin_knot", "kecepatan_arus_knot", "arah_gelombang_deg",
    "arah_wind_wave_deg", "arah_arus_deg", "arah_angin_deg",
]


def _bersih(x, desimal=6):
    """Ubah tipe numpy/pandas menjadi tipe JSON; NaN dan tak hingga menjadi None."""
    if isinstance(x, dict):
        return {str(k): _bersih(v, desimal) for k, v in x.items()}
    if isinstance(x, (list, tuple, np.ndarray, pd.Series, pd.Index)):
        return [_bersih(v, desimal) for v in list(x)]
    if isinstance(x, (np.bool_, bool)):
        return bool(x)
    if isinstance(x, (np.integer, int)):
        return int(x)
    if isinstance(x, (np.floating, float)):
        return round(float(x), desimal) if np.isfinite(x) else None
    return x


def _ci(ids, nilai, n_boot=2000, seed=42):
    """Rumus ci_bootstrap() notebook untuk nilai per jendela sembarang (resampling per lintasan)."""
    if len(nilai) == 0:
        return None
    agg = pd.DataFrame({"id": ids, "v": nilai}).groupby("id")["v"].agg(["sum", "count"])
    s, c = agg["sum"].to_numpy(), agg["count"].to_numpy()
    idx = np.random.default_rng(seed).integers(0, len(s), (n_boot, len(s)))
    return np.percentile(s[idx].sum(1) / c[idx].sum(1), [2.5, 97.5])


def _muat_mk(src, label):
    path = os.path.join(DIR_MODELLING, src["folder"], f"{src['awalan']}_{nama_file('msife ' + label)}.pt")
    if not os.path.exists(path):
        print(f"    model tidak ditemukan: {path}")
        return None
    return torch.load(path, map_location="cpu", weights_only=False)


def bagian_pelatihan(src):
    """Tabel HASIL (simpan_hasil -> <awalan>_hasil.csv): kandidat, stride, dan validasi tiap horizon."""
    path = os.path.join(DIR_MODELLING, src["folder"], src["hasil"])
    if not os.path.exists(path):
        print(f"    {path} tidak ada; tabel pelatihan dilewati.")
        return {}
    tabel = pd.read_csv(path)
    tabel["nama"] = tabel["nama"].str.replace("_", " ")
    kol = ["nama", "horizon_menit", "n_langkah", "optimizer", "hidden_size", "n_layer", "lr",
           "langkah_jendela", "ADE_val", "FDE_val", "MDE_val", "ADE_val_bergerak", "FDE_val_bergerak",
           "n_klaster", "n_jendela_val", "n_bergerak_val", "n_sekuens_latih", "epoch_per_klaster",
           "menit_latih"]
    kol = [k for k in kol if k in tabel.columns]
    kandidat = tabel[~tabel["nama"].str.startswith(("stride", "msife"))]
    stride = tabel[tabel["nama"].str.startswith("stride")]
    horizon = tabel[tabel["nama"].str.startswith("msife")]
    hasil = {"kandidat": _bersih(kandidat[kol].to_dict("records")),
             "stride": _bersih(stride[kol].to_dict("records")),
             "horizon": _bersih(horizon[kol].to_dict("records"))}
    if not kandidat.empty:
        hasil["terpilih"] = str(kandidat.loc[kandidat["ADE_val_bergerak"].idxmin(), "nama"])
    if not stride.empty:                                     # aturan sel "Tuning Stride"
        batas = stride["ADE_val_bergerak"].min() * 1.02
        hasil["stride_terpilih"] = int(stride.loc[stride["ADE_val_bergerak"] <= batas, "langkah_jendela"].max())
    return hasil


def bagian_uji(nama, df, mk, label):
    """evaluasi() + ci_bootstrap() + kategori_haluan() untuk satu model satu horizon."""
    MODEL[nama] = mk
    R = evaluasi(nama, df, SUBSET_EKSPOR)
    J = R["J"]
    metrik = {}
    for _, r in R["ringkas"].iterrows():
        metrik.setdefault(str(r["strata"]), {})[str(r["metode"])] = {
            "n_jendela": int(r["n_jendela"]), **{k: _bersih(r[k]) for k in ("ADE_km", "FDE_km", "MDE_km")}}
    derajat = {str(r["strata"]): {k: _bersih(r[k], 7) for k in ("ADE_deg", "FDE_deg", "MDE_deg")}
               for _, r in R["derajat"].iterrows()}
    g = J["galat"]["model"]
    t = pd.DataFrame({"cluster": J["cluster"], "id": J["id"], "gerak": J["gerak"],
                      "ADE": g.mean(1), "FDE": g[:, -1], "MDE": g.max(1)})
    per_klaster = []
    for c, d in t.groupby("cluster"):
        b = d[d["gerak"]]
        per_klaster.append({
            "cluster": int(c), "n_lintasan": int(d["id"].nunique()), "n_jendela": int(len(d)),
            "n_bergerak": int(len(b)), "epoch": _bersih(mk[c].get("epoch")),
            **{f"{m}_km_semua": _bersih(d[m].mean()) for m in ("ADE", "FDE", "MDE")},
            **{f"{m}_km_bergerak": (_bersih(b[m].mean()) if len(b) else None) for m in ("ADE", "FDE", "MDE")},
        })
    kat, _ = kategori_haluan(J, lurus_deg=LURUS_DEG, manuver_deg=MANUVER_DEG)
    haluan = {"lurus_deg": LURUS_DEG, "manuver_deg": MANUVER_DEG,
              "jumlah": {k: int((kat == k).sum()) for k in ("lurus", "manuver", "antara")},
              "metrik": {}, "unggul_dari_cv_persen": {}}
    for k in ("lurus", "manuver"):
        m = kat == k
        haluan["metrik"][k] = {mm: _bersih(metrik_fn(J["galat"][mm][m])) for mm in ("model", "cv")}
        haluan["unggul_dari_cv_persen"][k] = (
            _bersih((J["galat"]["model"][m].mean(1) < J["galat"]["cv"][m].mean(1)).mean() * 100, 2)
            if m.any() else None)
    uji = {
        "menit": HORIZON[label] * INTERVAL_S / 60, "n_langkah": HORIZON[label],
        "n_lintasan": int(len(np.unique(J["id"]))), "n_jendela": int(len(J["id"])),
        "n_bergerak": int(J["gerak"].sum()), "n_klaster": int(len(mk)),
        "metrik": metrik, "derajat": derajat,
        "ci95_ADE_bergerak": _bersih(ci_bootstrap(J)),
        "ci95_selisih_model_cv": _bersih(ci_bootstrap(J, "model", "cv")),
    }
    kurva = {"menit": _bersih(R["kurva"].index, 3),
             **{k: _bersih(R["kurva"][k], 5) for k in ("model", "cv", "diam") if k in R["kurva"].columns}}
    del MODEL[nama], R, J
    gc.collect()
    return uji, per_klaster, haluan, kurva


def bagian_pasangan(df_mds, df_fda, mk_mds, mk_fda):
    """bandingkan_berpasangan() + CI bootstrap selisih ADE (FDA - MDS) pada kapal bergerak."""
    r, gab = bandingkan_berpasangan(df_mds, df_fda, mk_mds, mk_fda, SUBSET_EKSPOR)
    strata = {}
    for _, b in r.iterrows():
        nama = str(b["strata"])
        m = np.ones(len(gab), bool) if nama == "semua" else gab["bergerak_mds"].to_numpy()
        strata[nama] = {
            "n_lintasan": int(b["n_lintasan"]), "n_jendela": int(b["n_jendela"]),
            **{f"{mm}_{s}": _bersih(b[f"{mm}_{s}"]) for mm in ("ADE", "FDE", "MDE") for s in ("mds", "fda")},
            "fda_lebih_baik_persen": _bersih(b["FDA_lebih_baik_%"], 4),
            "median_selisih_ADE": _bersih(b["median_selisih_ADE"]),
            "ci95_selisih_ADE_km": _bersih(_ci(gab.loc[m, "id"].to_numpy(),
                                               (gab.loc[m, "ADE_fda"] - gab.loc[m, "ADE_mds"]).to_numpy())),
        }
    cocok = bool(np.allclose(gab["t0_lon_mds"], gab["t0_lon_fda"]) and np.allclose(gab["t0_lat_mds"], gab["t0_lat_fda"]))
    return {"lintasan_bersama": int(gab["id"].nunique()), "jendela": int(len(gab)),
            "titik_awal_identik": cocok, "strata": strata}, gab


def bagian_dm(per_lintasan):
    """Diebold-Mariano seperti sel dm_test notebook: ADE per lintasan kapal bergerak, galat absolut."""
    nol = [0.0] * len(per_lintasan)
    try:
        statistik, p = dm_test(nol, per_lintasan["ADE_mds"].tolist(), per_lintasan["ADE_fda"].tolist(),
                               loss=lambda u, v: abs(u - v))
    except Exception as galat:            # varians nol, sampel terlalu sedikit, dsb.
        print(f"    uji DM dilewati: {galat}")
        return None
    return {"statistik": _bersih(statistik, 6), "p": _bersih(p, 6), "n_lintasan": int(len(per_lintasan))}


def bagian_permanova(kunci):
    """tabel_permanova.csv hasil sel PERMANOVA dan PERMDISP (skbio) di folder selat."""
    path = os.path.join(DIR_MODELLING, FOLDER_HASIL[kunci], "tabel_permanova.csv")
    dasar = {"n_permutasi": N_PERMUTASI, "pembanding": "subset uji MDS-DTW dan subset uji FDA-BFPCA"}
    if not os.path.exists(path):
        print(f"  [{kunci}] {path} tidak ada; PERMANOVA dan PERMDISP ditandai belum tersedia.")
        return {**dasar, "status": "belum tersedia",
                "catatan": "Sel PERMANOVA dan PERMDISP di notebook belum menghasilkan keluaran."}
    t = pd.read_csv(path)
    baris = []
    for _, r in t.iterrows():
        isi = {"jarak": str(r.get("jarak", "DTW")),
               "n_mds_dtw": int(r.get("n_mds_dtw", 0) or 0), "n_fda_bfpca": int(r.get("n_fda_bfpca", 0) or 0),
               "pseudo_F": _bersih(r.get("pseudo_F"), 6), "p_permanova": _bersih(r.get("p_PERMANOVA"), 6),
               "F_permdisp": _bersih(r.get("F_PERMDISP"), 6), "p_permdisp": _bersih(r.get("p_PERMDISP"), 6)}
        if "R2" in t.columns:
            isi["R2"] = _bersih(r.get("R2"), 6)
        baris.append(isi)
    print(f"  [{kunci}] PERMANOVA dan PERMDISP: {len(baris)} varian jarak dari {os.path.basename(path)}")
    return {**dasar, "status": "tersedia", "jarak": baris}


def bagian_ks(df_mds, df_fda):
    """Port sel uji KS: karakteristik lintasan uji kedua pendekatan."""
    def ringkas_lintasan(df):
        uji = df[df["subset"] == SUBSET_EKSPOR]
        return uji.groupby("trajectory_id").agg(
            n_titik=("SOG", "size"),
            durasi_menit=("TimeStamp", lambda t: (t.max() - t.min()).total_seconds() / 60),
            sog_rata=("SOG", "mean"),
            proporsi_diam=("SOG", lambda s: (s < 0.5).mean()))

    r_mds, r_fda = ringkas_lintasan(df_mds), ringkas_lintasan(df_fda)
    baris = []
    for kol in r_mds.columns:
        u = ks_2samp(r_mds[kol], r_fda[kol])
        baris.append({"variabel": kol, "median_mds": _bersih(r_mds[kol].median(), 4),
                      "median_fda": _bersih(r_fda[kol].median(), 4),
                      "statistik": _bersih(u.statistic, 4), "p": _bersih(u.pvalue, 4)})
    return {"n_mds": int(len(r_mds)), "n_fda": int(len(r_fda)),
            "lintasan_sama": int(len(set(r_mds.index) & set(r_fda.index))), "variabel": baris}


def bagian_cpa(df, mk, jarak_maks_km):
    J = bangun_jendela_sinkron(df, mk, subset=SUBSET_EKSPOR)
    _, ringkas = bandingkan_cpa(J, jarak_maks_km, AMBANG_DCPA_M)
    if ringkas is None:
        return None
    return {"n_waktu_acuan": int(J["meta"]["t_ref"].nunique()), "n_jendela_kapal": int(len(J["meta"])),
            "jarak_maks_km": jarak_maks_km, "ambang_dcpa_m": AMBANG_DCPA_M,
            "horizon_s": int(J["n_langkah"] * J["dt"]), **_bersih(ringkas, 4)}


def bagian_klaster(df):
    """Jumlah lintasan per klaster dan subset (tabel pembagian 80/10/10)."""
    t = df.drop_duplicates("trajectory_id")[["cluster", "subset"]]
    tab = pd.crosstab(t["cluster"], t["subset"])
    baris = []
    for c, r in tab.iterrows():
        baris.append({"cluster": int(c), "training": int(r.get("training", 0)),
                      "uji": int(r.get("test", 0) + r.get("uji", 0)),
                      "validation": int(r.get("validation", 0)), "total": int(r.sum())})
    return {"n_lintasan": int(len(t)), "n_klaster": int(len(tab)), "klaster": baris}


def bagian_lintasan_klaster(df, seed=42):
    """Cuplikan lintasan per klaster (diperjarang) untuk peta di halaman Perbandingan."""
    rng = np.random.default_rng(seed)
    label = df.drop_duplicates("trajectory_id")[["trajectory_id", "cluster"]]
    pilih = {}
    for c, g in label.groupby("cluster"):
        ids = g["trajectory_id"].to_numpy()
        for tid in rng.choice(ids, size=min(N_LINTASAN_PETA, len(ids)), replace=False):
            pilih[tid] = int(c)
    d = df.loc[df["trajectory_id"].isin(list(pilih)), ["trajectory_id", "TimeStamp", "Longitude", "Latitude"]]
    keluar = []
    for tid, g in d.sort_values(["trajectory_id", "TimeStamp"]).groupby("trajectory_id", sort=False):
        idx = np.unique(np.linspace(0, len(g) - 1, min(N_TITIK_PETA, len(g))).round().astype(int))
        titik = g[["Longitude", "Latitude"]].to_numpy()[idx]
        keluar.append({"cluster": pilih[tid], "id": str(tid), "jalur": np.round(titik, 5).tolist()})
    return sorted(keluar, key=lambda x: (x["cluster"], x["id"]))


def urutan_bersama(kunci, df_mds, df_fda, gab):
    """Lintasan uji bersama: lintasan gambar notebook dulu, lalu yang punya jendela bergerak."""
    bersama = (set(df_mds.loc[df_mds["subset"] == SUBSET_EKSPOR, "trajectory_id"])
               & set(df_fda.loc[df_fda["subset"] == SUBSET_EKSPOR, "trajectory_id"]))
    urut = [t for t in ID_UTAMA.get(kunci, []) if t in bersama]
    if gab is not None:
        urut += [t for t in gab.loc[gab["bergerak_mds"], "id"].drop_duplicates() if t in bersama and t not in urut]
    return urut + [t for t in sorted(bersama) if t not in urut]


def bagian_skenario_cpa(kunci, df, mk):
    """Pasangan kapal untuk panel Risiko Tabrakan, memakai fungsi notebook apa adanya.

    siapkan_skenario_cpa() menghitung CPA kedua pendekatan pada lintasan uji bersama, kandidat_skenario_cpa()
    memilih pasangan yang saling mendekat, dan _ambil_skenario() memberi posisi asli serta prediksi dalam meter.
    Koordinat ditulis relatif terhadap titik tengah kedua kapal pada waktu acuan (sumbu x ke timur, y ke utara).
    """
    mk_m, mk_f = mk["mds_dtw"][HORIZON_UTAMA], mk["fda_bfpca"][HORIZON_UTAMA]
    if mk_m is None or mk_f is None:
        return None
    hasil = siapkan_skenario_cpa(df["mds_dtw"], df["fda_bfpca"], mk_m, mk_f, subset=SUBSET_EKSPOR,
                                 jarak_maks_km=RADIUS_BERSAMA_KM, ambang_dcpa_m=AMBANG_DCPA_M)
    if hasil["IDCMSA"]["T"] is None or hasil["FDA"]["T"] is None:
        return None
    kand = kandidat_skenario_cpa(hasil)

    pilihan = []
    a0, b0, w0 = SKENARIO_CPA_NOTEBOOK.get(kunci, (None, None, None))
    if a0:
        pilihan.append((a0, b0, pd.Timestamp(w0).tz_localize("UTC").timestamp(), True))
    def sudah_ada(a, b, t):
        return any({x[0], x[1]} == {a, b} and abs(x[2] - t) < 180 for x in pilihan)

    # pasangan berisiko (DCPA asli < ambang) dari tabel CPA notebook, yang paling banyak mendekat lebih dulu
    kunci_t = ["t_ref", "kapal_a", "kapal_b"]
    gab = hasil["IDCMSA"]["T"].merge(hasil["FDA"]["T"], on=kunci_t, suffixes=("_IDCMSA", "_FDA"))
    risiko = gab[gab["DCPA_asli_m_IDCMSA"] < AMBANG_DCPA_M].assign(
        turun=lambda x: x["jarak_awal_m_IDCMSA"] - x["DCPA_asli_m_IDCMSA"]).sort_values("turun", ascending=False)
    n_risiko = 0
    for _, k in risiko.iterrows():
        if n_risiko >= N_SKENARIO_BERISIKO:
            break
        if any({x[0], x[1]} == {k["kapal_a"], k["kapal_b"]} for x in pilihan):
            continue
        pilihan.append((k["kapal_a"], k["kapal_b"], float(k["t_ref"]), False))
        n_risiko += 1

    for _, k in kand.iterrows():
        if len(pilihan) >= N_SKENARIO_CPA:
            break
        pasangan = {k["kapal_a"], k["kapal_b"]}
        if any({x[0], x[1]} == pasangan and abs(x[2] - float(k["t_ref"])) < 180 for x in pilihan):
            continue                                   # pasangan yang sama boleh muncul lagi bila waktunya berjarak 3 menit
        pilihan.append((k["kapal_a"], k["kapal_b"], float(k["t_ref"]), False))

    df_asal = hasil["IDCMSA"]["df"]
    # titik asal proyeksi ke_meter yang sama dengan _ambil_skenario(), untuk georeferensi pusat skenario di peta
    J_ref = hasil["IDCMSA"]["J"]
    lon_ref, lat_ref = float(J_ref["asli"][:, 0, 0].mean()), float(J_ref["asli"][:, 0, 1].mean())
    keluar = []
    for a, b, t_ref, dari_notebook in pilihan:
        try:
            S = {p: _ambil_skenario(hasil[p], a, b, t_ref) for p in ("IDCMSA", "FDA")}
        except (ValueError, IndexError) as galat:
            print(f"  [{kunci}] skenario {a} dan {b} dilewati: {galat}")
            continue
        s0 = S["IDCMSA"]
        bulat = lambda x, pusat: np.round(np.asarray(x) - pusat, 1).tolist()   # noqa: E731
        riwayat = {}
        for kode, tid in (("A", a), ("B", b)):
            g = df_asal[df_asal[KOL_ID] == tid].sort_values(KOL_WAKTU)
            t = ke_detik(g[KOL_WAKTU])
            g = g[(t <= t_ref + 30) & (t > t_ref - L_RIWAYAT_CPA * INTERVAL_S - 30)]
            riwayat[kode] = ke_meter(g[["Longitude", "Latitude"]].to_numpy(), s0["lon0"], s0["lat0"])
        pusat = {p: (S[p]["A"][0] + S[p]["B"][0]) / 2 for p in S}
        cpa = {"asli": {"dcpa_m": _bersih(s0["row"]["DCPA_asli_m"], 1), "tcpa_s": _bersih(s0["row"]["TCPA_asli_s"], 1),
                        "di_ujung": bool(s0["row"]["CPA_di_ujung_asli"])}}
        for p, m in (("IDCMSA", "mds_dtw"), ("FDA", "fda_bfpca")):
            row = S[p]["row"]
            cpa[m] = {"dcpa_m": _bersih(row["DCPA_pred_m"], 1), "tcpa_s": _bersih(row["TCPA_pred_s"], 1),
                      "di_ujung": bool(row["CPA_di_ujung_pred"])}
        keluar.append({
            "kapal_a": str(a), "kapal_b": str(b), "dari_notebook": dari_notebook,
            "waktu_acuan": pd.Timestamp(t_ref, unit="s", tz="UTC").strftime("%Y-%m-%dT%H:%M:%SZ"),
            "lokasi": [round(float(s0["lonlat_A"][0]), 5), round(float(s0["lonlat_A"][1]), 5)],
            "jarak_awal_m": _bersih(s0["row"]["jarak_awal_m"], 1),
            # lon/lat titik tengah kedua kapal (asal koordinat meter skenario), kebalikan ke_meter dengan R 6371000 m
            "pusat_lonlat": [
                round(lon_ref + float(np.degrees(pusat["IDCMSA"][0] / (6371000.0 * np.cos(np.radians(lat_ref))))), 6),
                round(lat_ref + float(np.degrees(pusat["IDCMSA"][1] / 6371000.0)), 6),
            ],
            "klaster": {"mds_dtw": [int(S["IDCMSA"]["klaster_A"]), int(S["IDCMSA"]["klaster_B"])],
                        "fda_bfpca": [int(S["FDA"]["klaster_A"]), int(S["FDA"]["klaster_B"])]},
            "riwayat": {k: bulat(v, pusat["IDCMSA"]) for k, v in riwayat.items()},
            "asli": {"A": bulat(s0["A"], pusat["IDCMSA"]), "B": bulat(s0["B"], pusat["IDCMSA"])},
            "prediksi": {m: {"A": bulat(S[p]["Ap"], pusat[p]), "B": bulat(S[p]["Bp"], pusat[p])}
                         for p, m in (("IDCMSA", "mds_dtw"), ("FDA", "fda_bfpca"))},
            "cpa": cpa,
        })
    print(f"  [{kunci}] skenario CPA: {len(keluar)} pasangan ({len(kand)} kandidat)")
    return {"horizon": HORIZON_UTAMA, "dt_s": INTERVAL_S, "ambang_dcpa_m": AMBANG_DCPA_M,
            "radius_km": RADIUS_BERSAMA_KM, "satuan": "meter relatif terhadap titik tengah kedua kapal",
            "skenario": keluar}


def bagian_contoh_prediksi(kunci, df, mk, gab):
    """Prediksi kedua pendekatan untuk tiap horizon dari konteks yang sama, pada lintasan uji bersama.

    Titik awal jendela bergeser 10 menit (horizon terpanjang), sehingga satu jendela memuat posisi
    asli 10 menit dan prediksi model 1, 3, 5, dan 10 menit dari enam titik konteks yang sama.
    """
    label = list(HORIZON)
    n_maks = max(HORIZON.values())
    keluar = []
    for tid in urutan_bersama(kunci, df["mds_dtw"], df["fda_bfpca"], gab):
        if len(keluar) >= N_CONTOH_LINTASAN:
            break
        d = {m: df[m][df[m]["trajectory_id"] == tid].sort_values("TimeStamp") for m in df}
        klaster = {m: int(d[m]["cluster"].iloc[0]) for m in d}
        if any(mk[m][h] is None or klaster[m] not in mk[m][h] for m in d for h in label):
            continue
        L = mk["mds_dtw"][label[-1]][klaster["mds_dtw"]]["panjang"]
        pos = d["mds_dtw"][["Longitude", "Latitude"]].to_numpy(np.float64)
        if len(pos) < L + n_maks or not np.allclose(pos, d["fda_bfpca"][["Longitude", "Latitude"]].to_numpy()):
            continue
        mulai = np.arange(0, len(pos) - L - n_maks + 1, n_maks)
        mulai = mulai[np.unique(np.linspace(0, len(mulai) - 1, min(MAKS_JENDELA_CONTOH, len(mulai))).round().astype(int))]
        pred = {}
        for m in d:
            pred[m] = {}
            for h in label:
                info = mk[m][h][klaster[m]]
                arr = d[m][info["konfig"]["fitur"]].to_numpy(np.float64)
                awal = np.stack([arr[s:s + L] for s in mulai])
                pred[m][h] = prediksi(muat_model(info), awal, info["mi"], info["ma"])
        waktu = pd.to_datetime(d["mds_dtw"]["TimeStamp"], utc=True).to_numpy()
        jendela = []
        for i, s in enumerate(mulai):
            p0, v = pos[s + L - 1], pos[s + L - 1] - pos[s + L - 2]
            asli = pos[s + L:s + L + n_maks]
            pindah = jarak_m(p0[1], p0[0], asli[-1, 1], asli[-1, 0])
            jendela.append({
                "waktu": pd.Timestamp(waktu[s + L - 1]).strftime("%Y-%m-%dT%H:%M:%SZ"),
                "konteks": np.round(pos[s:s + L], 6).tolist(),
                "asli": np.round(asli, 6).tolist(),
                "cv": np.round(p0 + v * np.arange(1, n_maks + 1)[:, None], 6).tolist(),
                "prediksi": {m: {h: np.round(pred[m][h][i], 6).tolist() for h in label} for m in pred},
                "pindah_m": round(float(pindah), 1),
                "bergerak": bool(pindah >= GERAK_M_PER_MENIT * n_maks * INTERVAL_S / 60),
            })
        idx = np.unique(np.linspace(0, len(pos) - 1, min(MAKS_TITIK_JALUR, len(pos))).round().astype(int))
        keluar.append({"id": str(tid), "klaster": klaster, "n_titik": int(len(pos)),
                       "waktu_mulai": pd.Timestamp(waktu[0]).strftime("%Y-%m-%dT%H:%M:%SZ"),
                       "waktu_selesai": pd.Timestamp(waktu[-1]).strftime("%Y-%m-%dT%H:%M:%SZ"),
                       "jalur": np.round(pos[idx], 5).tolist(), "jendela": jendela})
    print(f"  [{kunci}] contoh prediksi: {len(keluar)} lintasan, "
          f"{sum(len(l['jendela']) for l in keluar)} jendela")
    return {"horizon": label, "interval_s": INTERVAL_S, "lintasan": keluar}


def tulis_csv_uji(kunci, df_mds, df_fda, gab, path):
    """Lintasan uji bersama, dengan klaster kedua pendekatan, sebagai masukan halaman Prediksi."""
    urut = urutan_bersama(kunci, df_mds, df_fda, gab)[:N_LINTASAN_UJI]
    if not urut:
        print(f"  [{kunci}] tidak ada lintasan uji bersama; CSV tidak ditulis.")
        return 0
    kolom = ["trajectory_id", "TimeStamp", "Latitude", "Longitude", "SOG", "COG"] + \
            [k for k in KOL_METEO_EKSPOR if k in df_mds.columns]
    d = df_mds.loc[df_mds["trajectory_id"].isin(urut), kolom].copy()
    k_mds = df_mds.drop_duplicates("trajectory_id").set_index("trajectory_id")["cluster"]
    k_fda = df_fda.drop_duplicates("trajectory_id").set_index("trajectory_id")["cluster"]
    d["cluster_mds"] = d["trajectory_id"].map(k_mds).astype(int)
    d["cluster_fda"] = d["trajectory_id"].map(k_fda).astype(int)
    d["subset"] = SUBSET_EKSPOR
    d["TimeStamp"] = pd.to_datetime(d["TimeStamp"], utc=True).dt.strftime("%Y-%m-%dT%H:%M:%SZ")
    d[["Latitude", "Longitude"]] = d[["Latitude", "Longitude"]].round(7)
    lain = [k for k in kolom if k not in ("trajectory_id", "TimeStamp", "Latitude", "Longitude")]
    d[lain] = d[lain].round(4)
    d["_urut"] = d["trajectory_id"].map({t: i for i, t in enumerate(urut)})
    d.sort_values(["_urut", "TimeStamp"]).drop(columns="_urut").to_csv(path, index=False)
    print(f"  [{kunci}] {os.path.basename(path)}: {len(urut)} lintasan, {len(d):,} baris")
    return len(urut)


def ekspor_selat(kunci, hasil):
    print(f"\n=== Selat {kunci.capitalize()} ===")
    df, mk = {}, {}
    for metode, src in SUMBER[kunci].items():
        path = os.path.join(DIR_MODELLING, src["data"])
        if not os.path.exists(path):
            print(f"  data {path} tidak ada; {metode} dilewati.")
            continue
        d = pd.read_parquet(path)
        d["trajectory_id"] = d["trajectory_id"].astype(str)
        hasil["embedding"].setdefault(kunci, {})[metode] = bagian_klaster(d)
        hasil["lintasan_klaster"].setdefault(kunci, {})[metode] = bagian_lintasan_klaster(d)
        df[metode] = dekomposisi_arah(d[d["subset"] == SUBSET_EKSPOR])     # sisanya tidak dipakai lagi
        del d
        gc.collect()
        mk[metode] = {label: _muat_mk(src, label) for label in HORIZON}

        bagian = {**bagian_pelatihan(src), "uji": {}, "per_klaster": {}, "haluan": {}, "kurva": {}}
        for label in HORIZON:
            if mk[metode][label] is None:
                continue
            t0 = time.time()
            uji, pk, hal, kurva = bagian_uji(f"{kunci} {metode} {label}", df[metode], mk[metode][label], label)
            bagian["uji"][label], bagian["per_klaster"][label] = uji, pk
            bagian["haluan"][label], bagian["kurva"][label] = hal, kurva
            print(f"    {metode} {label}: ADE bergerak {uji['metrik']['bergerak']['model']['ADE_km']:.4f} km "
                  f"({time.time() - t0:.0f} detik)")
        hasil["model"].setdefault(kunci, {})[metode] = bagian
        cpa = bagian_cpa(df[metode], mk[metode][HORIZON_UTAMA], JARAK_CPA_KM) if mk[metode][HORIZON_UTAMA] else None
        if cpa:
            hasil["cpa"].setdefault(kunci, {})[metode] = cpa

    pembanding = {"status": "belum tersedia"}
    gab_utama = None
    if len(df) == 2:
        pembanding = {"status": "tersedia", "horizon": {}, "uji_ks": bagian_ks(df["mds_dtw"], df["fda_bfpca"]),
                      "uji_permanova": bagian_permanova(kunci),
                      "uji_dm": {"metode": "Diebold-Mariano", "pustaka": "dieboldmariano.dm_test",
                                 "koreksi_hln": True, "h": 1, "sisi": "dua sisi", "alpha": 0.05,
                                 "fungsi_galat": "ADE per lintasan (galat absolut)",
                                 "urutan": "MDS-DTW dikurangi FDA-BFPCA", "strata": "bergerak", "horizon": {}}}
        for label in HORIZON:
            if mk["mds_dtw"][label] is None or mk["fda_bfpca"][label] is None:
                continue
            pembanding["horizon"][label], gab = bagian_pasangan(df["mds_dtw"], df["fda_bfpca"],
                                                                 mk["mds_dtw"][label], mk["fda_bfpca"][label])
            # ADE per lintasan (kapal bergerak) tiap horizon: sebaran galat dan rasio menang/kalah
            per = gab[gab["bergerak_mds"]].groupby("id")[["ADE_mds", "ADE_fda"]].mean()
            per = per.assign(selisih=per["ADE_mds"] - per["ADE_fda"]).sort_values("selisih")
            baris = [{"id": str(i), "ADE_mds": _bersih(r["ADE_mds"], 4), "ADE_fda": _bersih(r["ADE_fda"], 4)}
                     for i, r in per.iterrows()]
            pembanding.setdefault("per_lintasan", {})[label] = baris
            dm = bagian_dm(per)
            if dm:
                dm["n_jendela"] = pembanding["horizon"][label]["strata"]["bergerak"]["n_jendela"]
                pembanding["uji_dm"]["horizon"][label] = dm
                print(f"    uji DM {label}: statistik {dm['statistik']:.4f}, p {dm['p']:.4f}")
            if label == HORIZON_UTAMA:
                gab_utama = gab
                pembanding["per_lintasan_10_menit"] = baris
        ids = (set(df["mds_dtw"]["trajectory_id"]) & set(df["fda_bfpca"]["trajectory_id"]))
        if mk["mds_dtw"][HORIZON_UTAMA] and mk["fda_bfpca"][HORIZON_UTAMA]:
            pembanding["cpa_bersama"] = {
                "horizon": HORIZON_UTAMA, "radius_km": RADIUS_BERSAMA_KM, "ambang_dcpa_m": AMBANG_DCPA_M,
                "n_lintasan": len(ids),
                **{m: bagian_cpa(df[m][df[m]["trajectory_id"].isin(ids)], mk[m][HORIZON_UTAMA], RADIUS_BERSAMA_KM)
                   for m in ("mds_dtw", "fda_bfpca")}}
        tulis_csv_uji(kunci, df["mds_dtw"], df["fda_bfpca"], gab_utama,
                      os.path.join(FOLDER_EKSPOR, f"lintasan_uji_{kunci}.csv"))
        hasil["contoh_prediksi"][kunci] = bagian_contoh_prediksi(kunci, df, mk, gab_utama)
        skenario = bagian_skenario_cpa(kunci, df, mk)
        if skenario:
            pembanding["skenario_cpa"] = skenario
    hasil["perbandingan"][kunci] = pembanding
    del df, mk
    gc.collect()


def bagian_navstatus_smi():
    """Distribusi kode Navstatus dan SMI (sel "Status Navigasi" dan "Special Manouvre Indicator").

    Butuh df_sunda dan df_madura (data AIS di dalam batas koridor, sel awal notebook) di sesi ini;
    bila tidak ada, bagian ini dilewati dan dashboard memakai angka bawaannya.
    """
    keluar = {}
    for kunci, nama in (("sunda", "df_sunda"), ("madura", "df_madura")):
        d = globals().get(nama)
        if d is None or "Navstatus" not in d.columns:
            print(f"  [{kunci}] {nama} tidak ada di sesi; distribusi Navstatus/SMI dilewati.")
            continue
        keluar[kunci] = {}
        for kol in ("Navstatus", "smi"):
            v = pd.to_numeric(d[kol], errors="coerce").dropna().astype(int).value_counts().sort_index()
            keluar[kunci][kol.lower()] = {"n": int(v.sum()), "kode": {str(k): int(n) for k, n in v.items()}}
    return keluar


metrik_fn = metrik            # metrik() notebook; nama lokal agar tidak tertimpa variabel lain
if globals().get("JALANKAN_EKSPOR", True):
    os.makedirs(FOLDER_EKSPOR, exist_ok=True)
    hasil = {"meta": {"kerangka": {
        "interval_s": INTERVAL_S, "panjang_sekuens": KONFIG["panjang_sekuens"],
        "horizon_menit": [HORIZON[h] * INTERVAL_S / 60 for h in HORIZON],
        "horizon_utama": HORIZON_UTAMA, "horizon_tuning": HORIZON_TUNING,
        "prediksi": "langsung", "langkah_jendela_evaluasi": "sama dengan horizon (tidak tumpang tindih)",
        "ambang_gerak_m_per_menit": GERAK_M_PER_MENIT, "n_fitur": len(FITUR), "fitur": FITUR,
        "haluan_deg": {"lurus": LURUS_DEG, "manuver": MANUVER_DEG},
        "n_bootstrap": 2000, "subset_uji": SUBSET_EKSPOR,
    }}, "embedding": {}, "model": {}, "perbandingan": {}, "cpa": {}, "lintasan_klaster": {},
        "contoh_prediksi": {}}
    for kunci in SUMBER:
        ekspor_selat(kunci, hasil)
    nav = bagian_navstatus_smi()
    if nav:
        hasil["koridor"] = nav
    hasil = {k: v for k, v in hasil.items() if v}
    path_json = os.path.join(FOLDER_EKSPOR, "hasil_notebook.json")
    with open(path_json, "w", encoding="utf-8") as berkas:
        json.dump(_bersih(hasil), berkas, ensure_ascii=False, allow_nan=False)
    print(f"\nTersimpan: {path_json} ({os.path.getsize(path_json) / 1e3:.0f} KB), bagian: {list(hasil)}")
    print("Model untuk halaman Prediksi: unggah <awalan>_msife_10_menit.pt dari tiap folder model "
          "(kedua pendekatan harus ber-horizon sama).")
