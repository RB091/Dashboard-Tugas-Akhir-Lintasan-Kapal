"""API jembatan antara Laravel dan model PyTorch (FastAPI).

Jalankan:
    uvicorn app:app --host 127.0.0.1 --port 8001

Laravel menyimpan berkas model dan data masukan di storage/app/private, lalu mengirim
PATH RELATIF-nya ke layanan ini. Layanan membaca berkas itu dari MSIFE_DIR_DATA, sehingga
kedua proses harus melihat folder yang sama (satu mesin, atau volume bersama).

Endpoint:
    GET  /health          status layanan (tanpa token)
    POST /berkas/ada      apakah sebuah berkas terlihat dari layanan ini
    POST /model/periksa   periksa berkas model dan kembalikan metadatanya
    POST /prediksi        jalankan inferensi untuk satu berkas data
"""

from __future__ import annotations

import hmac
import logging
import os
from pathlib import Path
from typing import Literal

DIR_INI = Path(__file__).resolve().parent


def _muat_env(path: Path) -> None:
    """Baca python-service/.env (KUNCI=nilai) tanpa menimpa variabel yang sudah ada."""
    if not path.is_file():
        return
    for baris in path.read_text(encoding="utf-8").splitlines():
        baris = baris.strip()
        if not baris or baris.startswith("#") or "=" not in baris:
            continue
        kunci, nilai = baris.split("=", 1)
        os.environ.setdefault(kunci.strip(), nilai.strip().strip('"').strip("'"))


_muat_env(DIR_INI / ".env")

import numpy as np                                        # noqa: E402
import torch                                              # noqa: E402
from fastapi import Depends, FastAPI, Header, HTTPException  # noqa: E402
from fastapi.responses import JSONResponse                # noqa: E402
from pydantic import BaseModel, Field                     # noqa: E402

from msife import VERSI                                   # noqa: E402
from msife.inferensi import OpsiPrediksi, jalankan_prediksi, jalur_aman  # noqa: E402
from msife.pemuat import (GalatBundel, interval_bawaan, izinkan_pickle,  # noqa: E402
                          muat_bundel, ringkasan_bundel)
from msife.praproses import GalatData                     # noqa: E402

log = logging.getLogger("msife")
logging.basicConfig(level=os.environ.get("MSIFE_LOG", "INFO"),
                    format="%(asctime)s %(levelname)s %(name)s: %(message)s")

DIR_DATA = Path(os.environ.get("MSIFE_DIR_DATA") or (DIR_INI.parent / "storage" / "app" / "private")).resolve()
TOKEN = os.environ.get("MSIFE_TOKEN", "").strip()
MAKS_BARIS = int(os.environ.get("MSIFE_MAKS_BARIS", "300000"))

torch.set_num_threads(max(1, int(os.environ.get("MSIFE_THREAD", str(min(4, os.cpu_count() or 1))))))
if not TOKEN:
    log.warning("MSIFE_TOKEN kosong: layanan menerima permintaan tanpa token. "
                "Aman hanya bila layanan terikat ke 127.0.0.1.")

app = FastAPI(title="Layanan inferensi MSIFE", version=VERSI, docs_url="/docs", redoc_url=None)


def wajib_token(x_token: str | None = Header(default=None)) -> None:
    if TOKEN and not hmac.compare_digest(TOKEN.encode(), (x_token or "").encode()):
        raise HTTPException(status_code=401, detail="Token layanan tidak cocok.")


class PermintaanPeriksa(BaseModel):
    path: str = Field(min_length=1, max_length=500)
    sertakan_loss: bool = True


class PermintaanBerkas(BaseModel):
    path: str = Field(min_length=1, max_length=500)


class ModelMasuk(BaseModel):
    kunci: str = Field(pattern=r"^[a-z0-9_]{1,40}$")
    label: str | None = Field(default=None, max_length=80)
    path: str = Field(min_length=1, max_length=500)
    kolom_klaster: str | None = Field(default=None, max_length=60)
    klaster_tetap: int | None = None


class OpsiMasuk(BaseModel):
    # Horizon (n_langkah) dan interval kini ditentukan berkas model, tidak dikirim lagi.
    langkah: int | None = Field(default=None, ge=1, le=100000)     # None = n_langkah model
    interpolasi: Literal["otomatis", "selalu", "tidak"] = "otomatis"
    ambang_gerak_m_per_menit: float = Field(default=50.0, ge=0, le=10000)
    prakiraan_ujung: bool = True
    analisis_pengaruh: bool = False
    n_ulang_pengaruh: int = Field(default=3, ge=1, le=20)
    n_bootstrap: int = Field(default=2000, ge=100, le=20000)
    subset: str | None = Field(default=None, max_length=40)
    lintasan: list[str] | None = Field(default=None, max_length=1000)
    maks_lintasan: int = Field(default=60, ge=1, le=1000)
    maks_jendela_rinci: int = Field(default=1500, ge=1, le=20000)


class PermintaanPrediksi(BaseModel):
    daftar_model: list[ModelMasuk] = Field(min_length=1, max_length=4)
    data: str = Field(min_length=1, max_length=500)
    opsi: OpsiMasuk = Field(default_factory=OpsiMasuk)


@app.exception_handler(GalatBundel)
@app.exception_handler(GalatData)
async def galat_masukan(_, galat):
    return JSONResponse(status_code=422, content={"detail": str(galat)})


@app.exception_handler(Exception)
async def galat_lain(_, galat):
    log.exception("Galat tak terduga")
    return JSONResponse(status_code=500, content={
        "detail": f"Galat di layanan inferensi: {type(galat).__name__}. Lihat log layanan Python."})


@app.get("/health")
def health():
    return {
        "interval_bawaan_s": interval_bawaan(),
        "prediksi": "langsung",
        "status": "ok",
        "versi": VERSI,
        "torch": torch.__version__,
        "numpy": np.__version__,
        "perangkat": "cpu",
        "thread": torch.get_num_threads(),
        "dir_data_ada": DIR_DATA.is_dir(),
        "token_aktif": bool(TOKEN),
        "pickle_bebas": izinkan_pickle(),
    }


@app.post("/berkas/ada", dependencies=[Depends(wajib_token)])
def berkas_ada(permintaan: PermintaanBerkas):
    """Dipakai Laravel untuk memastikan kedua proses membaca folder data yang sama."""
    return {"ada": jalur_aman(DIR_DATA, permintaan.path).is_file()}


@app.post("/model/periksa", dependencies=[Depends(wajib_token)])
def periksa_model(permintaan: PermintaanPeriksa):
    bundel = muat_bundel(jalur_aman(DIR_DATA, permintaan.path))
    return ringkasan_bundel(bundel, sertakan_loss=permintaan.sertakan_loss)


@app.post("/prediksi", dependencies=[Depends(wajib_token)])
def prediksi(permintaan: PermintaanPrediksi):
    opsi = OpsiPrediksi(**permintaan.opsi.model_dump(), maks_baris=MAKS_BARIS)
    return jalankan_prediksi(DIR_DATA, [m.model_dump() for m in permintaan.daftar_model],
                             permintaan.data, opsi)


if __name__ == "__main__":
    import uvicorn

    uvicorn.run(app, host=os.environ.get("MSIFE_HOST", "127.0.0.1"),
                port=int(os.environ.get("MSIFE_PORT", "8001")))
