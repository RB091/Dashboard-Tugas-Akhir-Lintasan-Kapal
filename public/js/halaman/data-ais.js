/*
 * Data Explorer AIS (panel Koridor): pencarian MMSI, filter koridor dan tanggal, paginasi, dan tampilan
 * diperluas. Rekaman dibaca dari rute koridor.data-ais per halaman, jadi browser hanya memegang satu halaman.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const akar = document.querySelector('[data-ais]');
  if (!D || !akar) return;

  const url = akar.dataset.url;
  const form = akar.querySelector('[data-ais-form]');
  const isi = akar.querySelector('[data-ais-isi]');
  const bingkai = akar.querySelector('[data-ais-bingkai]');
  const info = akar.querySelector('[data-ais-info]');
  const posisi = akar.querySelector('[data-ais-posisi]');
  const perluas = akar.querySelector('[data-ais-perluas]');
  const tombolKe = Object.fromEntries(Array.from(akar.querySelectorAll('[data-ais-ke]')).map((b) => [b.dataset.aisKe, b]));
  const NAMA = { sunda: 'Selat Sunda', madura: 'Selat Madura' };
  const BAWAAN = { koridor: 'semua', q: '', mulai: '', selesai: '', halaman: 1, per: 10 };
  const keadaan = Object.assign({}, BAWAAN, { halaman_total: Number((posisi.textContent.match(/dari ([\d.]+)/) || [0, '1'])[1].replace(/\./g, '')) || 1 });
  let pengendali = null;

  const angka = (v, d) => (D.ada(v) ? D.fmt(v, d) : '-');

  function sel(teks, kelas) { return D.el('td', { class: kelas || '', text: teks }); }

  function gambar(hasil) {
    isi.replaceChildren(...hasil.baris.map((r) => {
      const tr = document.createElement('tr');
      tr.append(sel(NAMA[r.koridor] || r.koridor), sel(String(r.mmsi), 'num'), sel(r.lintasan, 'num'), sel(r.waktu, 'num'),
        sel(angka(r.lat, 5), 'angka'), sel(angka(r.lon, 5), 'angka'), sel(angka(r.sog, 1), 'angka'), sel(angka(r.cog, 1), 'angka'));
      return tr;
    }));
    if (!hasil.baris.length) {
      const tr = document.createElement('tr');
      tr.append(D.el('td', { colspan: '8', class: 'redup ais-kosong', text: 'Tidak ada rekaman Automatic Identification System yang cocok dengan filter ini.' }));
      isi.append(tr);
    }
    akar.querySelector('[data-ais-rekaman]').textContent = D.fmt(hasil.rekaman, 0);
    akar.querySelector('[data-ais-kapal]').textContent = D.fmt(hasil.kapal, 0);
    akar.querySelector('[data-ais-lintasan]').textContent = D.fmt(hasil.lintasan, 0);
    akar.querySelector('[data-ais-koridor]').textContent = String(hasil.koridor);
    const awal = hasil.rekaman ? (hasil.halaman - 1) * hasil.per + 1 : 0;
    const akhir = (hasil.halaman - 1) * hasil.per + hasil.baris.length;
    info.textContent = hasil.rekaman
      ? 'Menampilkan rekaman ' + D.fmt(awal, 0) + ' sampai ' + D.fmt(akhir, 0) + ' dari ' + D.fmt(hasil.rekaman, 0) + '.'
      : 'Tidak ada rekaman yang ditampilkan.';
    keadaan.halaman = hasil.halaman;
    keadaan.halaman_total = hasil.halaman_total;
    posisi.textContent = 'Halaman ' + D.fmt(hasil.halaman, 0) + ' dari ' + D.fmt(hasil.halaman_total, 0);
    tombolKe.pertama.disabled = tombolKe.sebelum.disabled = hasil.halaman <= 1;
    tombolKe.berikut.disabled = tombolKe.terakhir.disabled = hasil.halaman >= hasil.halaman_total;
  }

  function muat() {
    if (pengendali) pengendali.abort();
    pengendali = new AbortController();
    const p = new URLSearchParams({ koridor: keadaan.koridor, q: keadaan.q, mulai: keadaan.mulai, selesai: keadaan.selesai,
      halaman: String(keadaan.halaman), per: String(keadaan.per) });
    akar.setAttribute('aria-busy', 'true');
    bingkai.classList.add('memuat');
    fetch(url + '?' + p.toString(), { headers: { Accept: 'application/json' }, signal: pengendali.signal })
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status))))
      .then(gambar)
      .catch((galat) => { if (galat.name !== 'AbortError') info.textContent = 'Data Automatic Identification System gagal dimuat. Coba lagi beberapa saat.'; })
      .finally(() => { akar.removeAttribute('aria-busy'); bingkai.classList.remove('memuat'); });
  }

  // pencarian: tunggu pengguna selesai mengetik, minimal 3 angka (sesuai filter di server)
  let tunda = null;
  form.q.addEventListener('input', () => {
    clearTimeout(tunda);
    tunda = setTimeout(() => {
      const q = form.q.value.replace(/[^0-9_]/g, '');
      const baru = q.length >= 3 ? q : '';
      if (baru === keadaan.q) return;
      keadaan.q = baru;
      keadaan.halaman = 1;
      muat();
    }, 350);
  });
  form.addEventListener('submit', (e) => e.preventDefault());

  D.pilihan('[data-ais-koridor]', (k) => { keadaan.koridor = k; keadaan.halaman = 1; muat(); });

  ['mulai', 'selesai'].forEach((nama) => form[nama].addEventListener('change', () => {
    // jaga urutan rentang: tanggal akhir tidak boleh sebelum tanggal awal
    if (form.mulai.value && form.selesai.value && form.selesai.value < form.mulai.value) {
      form[nama === 'mulai' ? 'selesai' : 'mulai'].value = form[nama].value;
    }
    keadaan.mulai = form.mulai.value;
    keadaan.selesai = form.selesai.value;
    keadaan.halaman = 1;
    muat();
  }));

  form.addEventListener('reset', () => {
    setTimeout(() => {
      Object.assign(keadaan, { koridor: 'semua', q: '', mulai: '', selesai: '', halaman: 1 });
      akar.querySelectorAll('[data-ais-koridor]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.aisKoridor === 'semua')));
      muat();
    });
  });

  const ke = { pertama: () => 1, sebelum: () => keadaan.halaman - 1, berikut: () => keadaan.halaman + 1, terakhir: () => keadaan.halaman_total };
  Object.entries(tombolKe).forEach(([nama, b]) => b.addEventListener('click', () => {
    keadaan.halaman = Math.min(Math.max(1, ke[nama]()), keadaan.halaman_total);
    muat();
  }));

  // tampilan ringkas (10 baris) dan diperluas (50 baris dalam area bergulir dengan kepala tabel menempel)
  perluas.addEventListener('click', () => {
    const terbuka = perluas.getAttribute('aria-expanded') !== 'true';
    perluas.setAttribute('aria-expanded', String(terbuka));
    perluas.textContent = terbuka ? 'Tampilkan ringkas' : 'Lihat seluruh data';
    akar.classList.toggle('diperluas', terbuka);
    const posisiAwal = (keadaan.halaman - 1) * keadaan.per;
    keadaan.per = terbuka ? 50 : 10;
    keadaan.halaman = Math.floor(posisiAwal / keadaan.per) + 1;
    bingkai.scrollTop = 0;
    muat();
    if (!terbuka) akar.scrollIntoView({ block: 'nearest', behavior: D.kurangiGerak ? 'auto' : 'smooth' });
  });
})();
