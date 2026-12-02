/*
 * Inti dashboard: pembacaan data halaman, format angka gaya Indonesia,
 * dan pengaturan bawaan Chart.js. Dimuat sebelum skrip halaman.
 *
 * Data dikirim dari Blade lewat <script type="application/json" id="data-halaman">,
 * jadi tidak ada skrip inline dan Content-Security-Policy bisa ketat.
 */
(function () {
  'use strict';

  const akar = getComputedStyle(document.documentElement);
  const w = (nama) => akar.getPropertyValue(nama).trim();

  const W = {
    tinta: w('--tinta'), redup: w('--tinta-redup'), garis: w('--garis'), garisHalus: w('--garis-halus'),
    laut: w('--laut'), darat: w('--darat'), tepiDarat: w('--tepi-darat'), aksen: w('--aksen'),
    sunda: w('--sunda'), madura: w('--madura'),
    mds_dtw: w('--mds'), fda_bfpca: w('--fda'),
    asli: w('--asli'), konteks: w('--konteks'), cv: w('--cv'), diam: w('--diam'),
  };

  // Gaya garis per pelaku: warna saja tidak cukup untuk pembaca buta warna merah-hijau.
  const GAYA = {
    mds_dtw: { warna: W.mds_dtw, putus: [7, 4], titik: 'rect' },
    fda_bfpca: { warna: W.fda_bfpca, putus: [2, 3], titik: 'triangle' },
    cv: { warna: W.cv, putus: [10, 3, 2, 3], titik: 'rectRot' },
    diam: { warna: W.diam, putus: [1, 4], titik: 'circle' },
    asli: { warna: W.asli, putus: [], titik: 'circle' },
    konteks: { warna: W.konteks, putus: [], titik: 'circle' },
  };

  function bacaData(id) {
    const el = document.getElementById(id || 'data-halaman');
    if (!el) return null;
    try { return JSON.parse(el.textContent); } catch (galat) { return null; }
  }

  const ada = (n) => n !== null && n !== undefined && !Number.isNaN(Number(n));

  function fmt(n, desimal) {
    if (!ada(n)) return '-';
    const d = desimal === undefined ? 0 : desimal;
    return Number(n).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
  }
  const persen = (n, d) => (ada(n) ? fmt(n, d === undefined ? 1 : d) + '%' : '-');
  const meter = (km, d) => (ada(km) ? fmt(Number(km) * 1000, d === undefined ? 0 : d) + ' m' : '-');

  function durasi(detik) {
    if (!ada(detik)) return '-';
    if (detik >= 3600) return fmt(detik / 3600, 1) + ' jam';
    if (detik >= 90) return fmt(detik / 60, 1) + ' menit';
    return fmt(detik, 1) + ' detik';
  }

  /** Derajat desimal -> derajat dan menit; desimalMenit > 0 untuk garis peta yang lebih rapat dari 1 menit. */
  function dms(derajat, lebar, desimalMenit) {
    const dm = desimalMenit || 0;
    const mutlak = Math.abs(derajat);
    let d = Math.floor(mutlak + 1e-9);
    let m = Number(((mutlak - d) * 60).toFixed(dm));
    if (m >= 60) { d += 1; m = 0; }
    const menit = m.toFixed(dm).padStart(dm ? dm + 3 : 2, '0').replace('.', ',');
    return String(d).padStart(lebar, '0') + '°' + menit + "'";
  }
  const lintang = (lat, dm) => dms(lat, 2, dm) + (lat < 0 ? ' LS' : ' LU');
  const bujur = (lon, dm) => dms(lon, 3, dm) + (lon < 0 ? ' BB' : ' BT');
  // bentuk lengkap untuk teks penjelasan dan pembacaan koordinat (tanpa singkatan arah mata angin)
  const lintangLengkap = (lat, dm) => dms(lat, 2, dm) + (lat < 0 ? ' Lintang Selatan' : ' Lintang Utara');
  const bujurLengkap = (lon, dm) => dms(lon, 3, dm) + (lon < 0 ? ' Bujur Barat' : ' Bujur Timur');

  // Nama lengkap istilah yang tampil di grafik, legenda, dan tooltip (istilah ilmiah tidak disingkat).
  const NAMA = {
    mds_dtw: 'Multidimensional Scaling berbasis Dynamic Time Warping',
    fda_bfpca: 'Functional Data Analysis dengan Bivariate Functional Principal Component Analysis',
    cv: 'Kecepatan tetap',
    diam: 'Posisi tetap',
    asli: 'Lintasan aktual',
    konteks: 'Riwayat enam menit',
    ADE_km: 'Average Displacement Error',
    FDE_km: 'Final Displacement Error',
    MDE_km: 'Maximum Displacement Error',
  };

  function el(tag, atribut, isi) {
    const simpul = document.createElement(tag);
    Object.entries(atribut || {}).forEach(([k, v]) => {
      if (k === 'class') simpul.className = v;
      else if (k === 'text') simpul.textContent = v;
      else simpul.setAttribute(k, v);
    });
    (Array.isArray(isi) ? isi : isi === undefined ? [] : [isi]).forEach((anak) => {
      simpul.append(anak instanceof Node ? anak : document.createTextNode(String(anak)));
    });
    return simpul;
  }

  // ------------------------------------------------------------------ Chart.js

  if (window.Chart) {
    const C = window.Chart;
    // Semua teks grafik (sumbu, legenda, tooltip, label data) memakai Source Sans 3 seperti teks isi,
    // judul tooltip memakai Manrope seperti judul kartu. Angka sejajar lewat tabular-nums di CSS halaman.
    const TEKS = '"Source Sans 3", "Segoe UI", Arial, sans-serif';
    const JUDUL = '"Manrope", "Segoe UI", Arial, sans-serif';
    C.defaults.font.family = TEKS;
    C.defaults.scale.ticks.font = { family: TEKS, size: 12 };
    C.defaults.scale.title.font = { family: TEKS, size: 12.5, weight: '600' };
    C.defaults.font.size = 13;
    C.defaults.color = W.redup;
    C.defaults.animation = false;
    C.defaults.responsive = true;
    C.defaults.maintainAspectRatio = false;
    C.defaults.plugins.legend.position = 'bottom';
    C.defaults.plugins.legend.labels.boxWidth = 14;
    C.defaults.plugins.legend.labels.boxHeight = 10;
    C.defaults.plugins.legend.labels.padding = 16;
    C.defaults.plugins.tooltip.backgroundColor = W.tinta;
    C.defaults.plugins.tooltip.padding = 10;
    C.defaults.plugins.tooltip.cornerRadius = 10;
    C.defaults.plugins.tooltip.caretPadding = 8;
    C.defaults.plugins.tooltip.titleFont = { family: JUDUL, weight: '600', size: 12.5 };
    C.defaults.plugins.tooltip.bodyFont = { family: TEKS, size: 13 };
    // Grafik digambar di kanvas: gambar ulang setelah font web selesai dimuat agar tidak tertinggal font cadangan.
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(() => Object.values(C.instances || {}).forEach((g) => g.update('none')));
    }
    C.defaults.plugins.legend.labels.usePointStyle = true;
    C.defaults.plugins.tooltip.boxPadding = 4;
    C.defaults.scale.grid.color = W.garisHalus;
    C.defaults.scale.border = Object.assign({}, C.defaults.scale.border, { color: W.garis });
    C.defaults.elements.bar.borderRadius = 4;
    C.defaults.elements.line.borderWidth = 2;
    C.defaults.elements.point.radius = 3;
    C.defaults.elements.point.hoverRadius = 5;
  }

  /** Buat grafik pada <canvas id>. Mengembalikan null bila kanvas tidak ada di halaman. */
  function grafik(id, konfig) {
    const kanvas = typeof id === 'string' ? document.getElementById(id) : id;
    if (!kanvas || !window.Chart) return null;
    return new window.Chart(kanvas, konfig);
  }

  /** Sumbu angka dengan judul dan format Indonesia. */
  function sumbu(judul, opsi) {
    const o = opsi || {};
    return Object.assign({
      title: { display: Boolean(judul), text: judul, color: W.redup },
      ticks: { callback: (v) => fmt(v, o.desimal === undefined ? undefined : o.desimal) },
      beginAtZero: o.dariNol !== false,
    }, o.lain || {});
  }

  /** Dataset garis untuk satu pelaku (metode atau baseline) dengan gaya yang konsisten. */
  function setGaris(kunci, label, data, lain) {
    const g = GAYA[kunci] || { warna: W.redup, putus: [], titik: 'circle' };
    return Object.assign({
      label: label, data: data,
      borderColor: g.warna, backgroundColor: g.warna,
      borderDash: g.putus, pointStyle: g.titik, pointRadius: 4, pointHoverRadius: 6,
      tension: 0, spanGaps: true,
    }, lain || {});
  }

  /**
   * Plugin Chart.js kecil: tulis nilai di ujung tiap batang.
   * Pakai: plugins: [Dasbor.labelBatang], options.plugins.labelBatang = { format: (nilai) => '...' }
   */
  const labelBatang = {
    id: 'labelBatang',
    afterDatasetsDraw(chart, args, opsi) {
      if (!opsi || typeof opsi.format !== 'function') return;
      const ctx = chart.ctx;
      const mendatar = chart.options.indexAxis === 'y';
      ctx.save();
      ctx.font = '600 12px "Source Sans 3", "Segoe UI", Arial, sans-serif';
      ctx.fillStyle = W.tinta;
      chart.data.datasets.forEach((ds, i) => {
        const meta = chart.getDatasetMeta(i);
        if (meta.hidden || meta.type !== 'bar' || ds.tanpaLabel) return;
        meta.data.forEach((batang, j) => {
          const mentah = ds.data[j];
          if (mentah === null || mentah === undefined) return;
          const teks = opsi.format(Array.isArray(mentah) ? mentah[1] : mentah, ds, j);
          if (!teks) return;
          if (mendatar) {
            ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
            ctx.fillText(teks, batang.x + 6, batang.y);
          } else {
            ctx.textAlign = 'center'; ctx.textBaseline = 'bottom';
            ctx.fillText(teks, batang.x, batang.y - 4);
          }
        });
      });
      ctx.restore();
    },
  };

  window.Dasbor = { W, GAYA, NAMA, bacaData, ada, fmt, persen, meter, durasi, lintang, bujur, lintangLengkap, bujurLengkap, el, grafik, sumbu, setGaris, labelBatang };
})();
