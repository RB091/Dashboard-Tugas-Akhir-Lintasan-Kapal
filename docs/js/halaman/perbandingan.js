/*
 * Halaman Perbandingan metode: metodologi, hasil pengelompokan (ukuran kelompok, batas anggota minimum,
 * variansi komponen, peta per kelompok), lalu hasil prediksi yang tersinkron dengan pemilih horizon global
 * (sebaran galat per lintasan, sebar berpasangan, galat tiap menit, galat menurut horizon) dan pemilihan konfigurasi.
 *
 * Nama metode ditulis lengkap. Karena panjang, legenda grafik dibuat sebagai HTML (bisa membungkus baris)
 * dan label sumbu serta tooltip dipecah menjadi beberapa baris.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D.bacaData();
  if (!data) return;
  const W = D.W;
  const METODE = Object.keys(data.metode || {});
  const nama = (m) => data.metode[m] || D.NAMA[m] || m;
  const E = data.embedding || {};
  const U = data.uji || {};
  const KV = data.kurva || {};
  const P = data.pasangan || {};
  const HORIZON = data.horizon || [];
  const ADE = D.NAMA.ADE_km;
  const menitDari = (label) => parseFloat(String(label).replace(',', '.'));
  const keadaan = { h: data.utama || HORIZON[HORIZON.length - 1] };
  const perLintasan = (h) => ((P.per_lintasan || {})[h] || (h === data.utama ? P.per_lintasan_10_menit : null) || [])
    .filter((r) => D.ada(r.ADE_mds) && D.ada(r.ADE_fda));

  // ------------------------------------------------------------------ teks panjang
  /** Pecah teks menjadi beberapa baris berpanjang maksimum (untuk label sumbu, tick, dan tooltip kanvas). */
  function pecah(teks, maks) {
    const batas = maks || 34;
    const baris = [];
    let kini = '';
    String(teks).split(' ').forEach((kata) => {
      if (kini && (kini + ' ' + kata).length > batas) { baris.push(kini); kini = kata; } else { kini = kini ? kini + ' ' + kata : kata; }
    });
    if (kini) baris.push(kini);
    return baris;
  }
  const labelCv = (m) => 'Kecepatan tetap pada jendela uji ' + nama(m);
  /** Nama kandidat notebook ('asgd', 'adam + 6 layer') dengan nama optimizer lengkap. */
  function labelKandidat(n) {
    const s = String(n);
    const opt = s.startsWith('asgd') ? 'Averaged Stochastic Gradient Descent' : s.startsWith('adam') ? 'Adaptive Moment Estimation' : s;
    const lapis = s.match(/\+\s*(\d+)\s*layer/);
    return lapis ? opt + ', ' + lapis[1] + ' lapisan' : opt;
  }

  // ------------------------------------------------------------------ legenda HTML
  const SVGNS = 'http://www.w3.org/2000/svg';
  function svgEl(tag, atribut) {
    const e = document.createElementNS(SVGNS, tag);
    Object.entries(atribut).forEach(([k, v]) => e.setAttribute(k, v));
    return e;
  }
  const pertama = (v) => (Array.isArray(v) ? v[0] : v);
  /** Contoh tanda legenda: garis (dengan pola putus) dan bentuk titik yang sama dengan grafik. */
  function contohTanda(ds, jenisGrafik) {
    const jenis = ds.type || jenisGrafik;
    const warna = pertama(ds.borderColor) || pertama(ds.backgroundColor) || W.redup;
    const isi = pertama(ds.pointBackgroundColor) || pertama(ds.backgroundColor) || warna;
    const svg = svgEl('svg', { viewBox: '0 0 30 14', width: '30', height: '14', 'aria-hidden': 'true', focusable: 'false' });
    if (jenis === 'bar') {
      svg.append(svgEl('rect', { x: '8', y: '1', width: '14', height: '12', rx: '2', fill: pertama(ds.backgroundColor) || warna }));
      return svg;
    }
    const adaGaris = jenis !== 'scatter' || ds.showLine;
    if (adaGaris) {
      svg.append(svgEl('line', { x1: '1', y1: '7', x2: '29', y2: '7', stroke: warna, 'stroke-width': String(Math.min(ds.borderWidth || 2, 2.5)),
        'stroke-dasharray': (ds.borderDash || []).join(' ') || 'none' }));
    }
    const r = pertama(ds.pointRadius);
    const gaya = ds.pointStyle || 'circle';
    if ((r === undefined || r > 0) && gaya !== 'line') {
      const atr = { fill: isi, stroke: warna, 'stroke-width': '1.4' };
      if (gaya === 'rect') svg.append(svgEl('rect', Object.assign({ x: '11', y: '3', width: '8', height: '8' }, atr)));
      else if (gaya === 'triangle') svg.append(svgEl('polygon', Object.assign({ points: '15,2 20,11.5 10,11.5' }, atr)));
      else if (gaya === 'rectRot') svg.append(svgEl('polygon', Object.assign({ points: '15,2 20,7 15,12 10,7' }, atr)));
      else svg.append(svgEl('circle', Object.assign({ cx: '15', cy: '7', r: '4' }, atr)));
    }
    return svg;
  }
  /** Isi wadah [data-legenda="<id kanvas>"] dari dataset grafik (dataset bertanda tanpaLegenda dilewati). */
  function pasangLegenda(chart) {
    if (!chart) return;
    const wadah = document.querySelector('[data-legenda="' + chart.canvas.id + '"]');
    if (!wadah) return;
    wadah.replaceChildren();
    chart.data.datasets.forEach((ds) => {
      if (ds.tanpaLegenda || !ds.label) return;
      const butir = D.el('span', { class: 'legenda-butir' });
      butir.append(contohTanda(ds, chart.config.type), D.el('span', { text: ds.label }));
      wadah.append(butir);
    });
  }
  const tanpaLegendaKanvas = { legend: { display: false } };

  // ------------------------------------------------------------------ plugin: sorot horizon terpilih
  const sorotX = {
    id: 'sorotX',
    beforeDatasetsDraw(chart, args, opsi) {
      if (!opsi || opsi.x === undefined || opsi.x === null) return;
      const x = chart.scales.x.getPixelForValue(opsi.x);
      const { top, bottom } = chart.chartArea;
      const ctx = chart.ctx;
      ctx.save();
      ctx.fillStyle = 'rgba(3, 105, 161, 0.08)';
      ctx.fillRect(x - 16, top, 32, bottom - top);
      ctx.restore();
    },
  };

  // ------------------------------------------------------------------ sebaran galat per lintasan (strip plot)
  const geser = (i) => (((i * 0.618033988749895) % 1) - 0.5) * 0.5;      // jitter deterministik
  const median = (a) => {
    const s = a.slice().sort((x, y) => x - y);
    const t = Math.floor(s.length / 2);
    return s.length ? (s.length % 2 ? s[t] : (s[t - 1] + s[t]) / 2) : null;
  };
  function datasetSebaran(h) {
    const per = perLintasan(h);
    const sets = [];
    const pasangan = [['fda_bfpca', 'ADE_fda', 0], ['mds_dtw', 'ADE_mds', 1]];
    pasangan.forEach(([m, kolom, x]) => {
      sets.push({
        type: 'scatter', label: nama(m), data: per.map((r, i) => ({ x: x + geser(i), y: r[kolom], id: r.id })),
        backgroundColor: W[m], borderColor: '#fff', borderWidth: 1, pointRadius: 5, pointHoverRadius: 7,
        pointStyle: m === 'mds_dtw' ? 'rect' : 'triangle',
      });
    });
    pasangan.forEach(([, kolom, x]) => {
      const md = median(per.map((r) => r[kolom]));
      if (md !== null) {
        sets.push({ type: 'line', label: 'Median', data: [{ x: x - 0.32, y: md }, { x: x + 0.32, y: md }],
          borderColor: W.tinta, borderWidth: 2.5, pointRadius: 0, pointHoverRadius: 0, tanpaTooltip: true, tanpaLegenda: x === 1 });
      }
    });
    [['fda_bfpca', [6, 4]], ['mds_dtw', [2, 4]]].forEach(([m, putus]) => {
      const cv = ((((U[m] || {})[h] || {}).metrik || {}).bergerak || {}).cv;
      if (cv && D.ada(cv.ADE_km)) {
        sets.push({ type: 'line', label: labelCv(m), data: [{ x: -0.55, y: cv.ADE_km }, { x: 1.55, y: cv.ADE_km }],
          borderColor: W.cv, borderDash: putus, borderWidth: 1.5, pointRadius: 0, pointHoverRadius: 0, tanpaTooltip: true });
      }
    });
    return sets;
  }
  let grafikSebaran = null;
  function gambarSebaran() {
    const sets = datasetSebaran(keadaan.h);
    if (grafikSebaran) { grafikSebaran.data.datasets = sets; grafikSebaran.update(); pasangLegenda(grafikSebaran); return; }
    grafikSebaran = D.grafik('grafik-sebaran', {
      type: 'scatter',
      data: { datasets: sets },
      options: {
        layout: { padding: { top: 8, left: 4 } },
        scales: {
          x: { type: 'linear', min: -0.6, max: 1.6, grid: { display: false },
            afterBuildTicks: (s) => { s.ticks = [{ value: 0 }, { value: 1 }]; },
            ticks: {
              autoSkip: false, maxRotation: 0,
              // panjang baris label mengikuti lebar grafik agar dua label kategori tidak bertumpuk di layar sempit
              callback: function (v) {
                const maks = this.chart.width < 560 ? 13 : 30;
                return v === 0 ? pecah(nama('fda_bfpca'), maks) : v === 1 ? pecah(nama('mds_dtw'), maks) : '';
              },
            } },
          y: D.sumbu(pecah(ADE + ' per lintasan (km)', 40), { desimal: 2 }),
        },
        plugins: Object.assign({}, tanpaLegendaKanvas, {
          tooltip: {
            filter: (b) => !b.dataset.tanpaTooltip,
            callbacks: {
              title: (b) => 'Lintasan ' + (b[0].raw.id || ''),
              label: (b) => pecah(b.dataset.label, 36).concat([ADE + ' ' + D.fmt(b.parsed.y, 3) + ' km']),
            },
          },
        }),
      },
    });
    pasangLegenda(grafikSebaran);
  }

  // ------------------------------------------------------------------ sebar berpasangan
  let grafikSebar = null;
  function gambarSebar() {
    const per = perLintasan(keadaan.h);
    const maks = per.length ? Math.max(...per.map((r) => Math.max(r.ADE_mds, r.ADE_fda))) * 1.08 : 1;
    const fdaBaik = per.filter((r) => r.ADE_fda < r.ADE_mds);
    const mdsBaik = per.filter((r) => r.ADE_fda >= r.ADE_mds);
    const titik = (baris) => baris.map((r) => ({ x: r.ADE_mds, y: r.ADE_fda, id: r.id }));
    const sets = [
      { label: nama('fda_bfpca') + ' lebih akurat (' + fdaBaik.length + ' lintasan)', data: titik(fdaBaik),
        backgroundColor: W.fda_bfpca, borderColor: W.fda_bfpca, pointStyle: 'triangle', pointRadius: 6, pointHoverRadius: 8 },
      { label: nama('mds_dtw') + ' lebih akurat (' + mdsBaik.length + ' lintasan)', data: titik(mdsBaik),
        backgroundColor: W.mds_dtw, borderColor: W.mds_dtw, pointStyle: 'rect', pointRadius: 6, pointHoverRadius: 8 },
      { type: 'line', label: 'Galat sama', data: [{ x: 0, y: 0 }, { x: maks, y: maks }],
        borderColor: W.redup, borderWidth: 1.2, borderDash: [5, 4], pointRadius: 0, pointHoverRadius: 0, pointStyle: 'line' },
    ];
    if (grafikSebar) {
      grafikSebar.data.datasets = sets;
      ['x', 'y'].forEach((s) => { grafikSebar.options.scales[s].max = maks; });
      grafikSebar.update();
      pasangLegenda(grafikSebar);
      return;
    }
    grafikSebar = D.grafik('grafik-sebar', {
      type: 'scatter',
      data: { datasets: sets },
      options: {
        scales: {
          x: Object.assign(D.sumbu(pecah(ADE + ', ' + nama('mds_dtw') + ' (km)', 56), { desimal: 2 }), { min: 0, max: maks }),
          y: Object.assign(D.sumbu(pecah(ADE + ', ' + nama('fda_bfpca') + ' (km)', 44), { desimal: 2 }), { min: 0, max: maks }),
        },
        plugins: Object.assign({}, tanpaLegendaKanvas, {
          tooltip: {
            filter: (b) => b.datasetIndex < 2,
            callbacks: {
              title: (b) => 'Lintasan ' + b[0].raw.id,
              label: (b) => pecah(nama('mds_dtw'), 36).concat([D.fmt(b.raw.x, 4) + ' km'], pecah(nama('fda_bfpca'), 36), [D.fmt(b.raw.y, 4) + ' km']),
            },
          },
        }),
      },
    });
    pasangLegenda(grafikSebar);
  }

  // ------------------------------------------------------------------ galat tiap menit, horizon terpilih
  let grafikKurva = null;
  function gambarKurva() {
    const ada = METODE.filter((m) => ((KV[m] || {})[keadaan.h] || {}).model);
    if (!ada.length) return;
    const acuan = KV[ada[0]][keadaan.h];
    const menit = acuan.menit || acuan.model.map((_, i) => (i + 1) * (data.interval_s || 60) / 60);
    const sets = ada.map((m) => D.setGaris(m, nama(m), KV[m][keadaan.h].model));
    ada.forEach((m, i) => {
      const k = KV[m][keadaan.h];
      if (Array.isArray(k.cv)) {
        sets.push(D.setGaris('cv', labelCv(m), k.cv, {
          borderWidth: 1.3, pointRadius: 2.5, pointBackgroundColor: i ? '#fff' : W.cv,
        }));
      }
    });
    const labels = menit.map((v) => D.fmt(v, Number.isInteger(v) ? 0 : 1));
    if (grafikKurva) { grafikKurva.data.labels = labels; grafikKurva.data.datasets = sets; grafikKurva.update(); pasangLegenda(grafikKurva); return; }
    grafikKurva = D.grafik('grafik-kurva', {
      type: 'line',
      data: { labels, datasets: sets },
      options: {
        interaction: { mode: 'index', intersect: false },
        scales: { x: { title: { display: true, text: 'Menit ke depan' }, grid: { display: false } }, y: D.sumbu('Galat rata-rata (km)', { desimal: 2 }) },
        plugins: Object.assign({}, tanpaLegendaKanvas, {
          tooltip: { callbacks: { title: (b) => 'Menit ke-' + b[0].label, label: (b) => pecah(b.dataset.label + ': ' + D.fmt(b.parsed.y, 4) + ' km', 44) } },
        }),
      },
    });
    pasangLegenda(grafikKurva);
  }

  // ------------------------------------------------------------------ galat uji menurut horizon (semua horizon)
  function datasetHorizon(metrik) {
    const titik = (m, pelaku) => HORIZON.map((h) => {
      const u = (U[m] || {})[h];
      const v = u && (((u.metrik || {}).bergerak || {})[pelaku] || {})[metrik];
      return D.ada(v) ? { x: D.ada(u.menit) ? u.menit : menitDari(h), y: v } : null;
    }).filter(Boolean);
    const sets = METODE.filter((m) => titik(m, 'model').length).map((m) => D.setGaris(m, nama(m), titik(m, 'model')));
    METODE.forEach((m, i) => {
      const cv = titik(m, 'cv');
      if (cv.length) sets.push(D.setGaris('cv', labelCv(m), cv, { borderWidth: 1.3, pointRadius: 2.5, pointBackgroundColor: i ? '#fff' : W.cv }));
    });
    return sets;
  }
  const LABEL_METRIK = { ADE_km: D.NAMA.ADE_km, FDE_km: D.NAMA.FDE_km, MDE_km: D.NAMA.MDE_km };
  let grafikHorizon = null;
  const awalHorizon = datasetHorizon('ADE_km');
  if (awalHorizon.length) {
    const sumbuX = HORIZON.map(menitDari).filter((v) => !Number.isNaN(v));
    grafikHorizon = D.grafik('grafik-horizon', {
      type: 'line',
      data: { datasets: awalHorizon },
      plugins: [sorotX],
      options: {
        layout: { padding: { left: 4, top: 8 } },
        interaction: { mode: 'nearest', axis: 'x', intersect: false },
        scales: {
          x: {
            type: 'linear', min: 0, max: Math.max(...sumbuX) + 0.6, grid: { display: false },
            title: { display: true, text: 'Horizon (menit)' },
            afterBuildTicks: (sumbu) => { sumbu.ticks = sumbuX.map((v) => ({ value: v })); },
            ticks: { callback: (v) => D.fmt(v) },
          },
          y: D.sumbu(pecah(ADE + ' kapal bergerak (km)', 40), { desimal: 2 }),
        },
        plugins: Object.assign({}, tanpaLegendaKanvas, {
          sorotX: { x: menitDari(keadaan.h) },
          tooltip: { callbacks: { title: (b) => 'Horizon ' + D.fmt(b[0].parsed.x) + ' menit', label: (b) => pecah(b.dataset.label + ': ' + D.fmt(b.parsed.y, 4) + ' km', 44) } },
        }),
      },
    });
    pasangLegenda(grafikHorizon);
    document.querySelectorAll('[data-horizon-metrik]').forEach((t) => { t.dataset.nilai = t.dataset.horizonMetrik; });
    D.pilihan('[data-horizon-metrik]', (metrik) => {
      grafikHorizon.data.datasets = datasetHorizon(metrik);
      grafikHorizon.options.scales.y.title.text = pecah(LABEL_METRIK[metrik] + ' kapal bergerak (km)', 40);
      grafikHorizon.update();
      pasangLegenda(grafikHorizon);
    });
  }

  // ------------------------------------------------------------------ sinkronisasi horizon
  function setHorizon(h) {
    keadaan.h = h;
    document.querySelectorAll('[data-h-blok]').forEach((el) => el.classList.toggle('aktif', el.dataset.hBlok === h));
    document.querySelectorAll('[data-h-baris]').forEach((el) => el.classList.toggle('baris-sorot', el.dataset.hBaris === h));
    const ket = document.getElementById('keterangan-horizon');
    if (ket) ket.textContent = 'Grafik dan tabel prediksi di bawah mengikuti horizon ' + h + '.';
    if (grafikHorizon) { grafikHorizon.options.plugins.sorotX.x = menitDari(h); grafikHorizon.update(); }
    gambarSebaran();
    gambarSebar();
    gambarKurva();
  }
  D.pilihan('[data-horizon]', setHorizon);
  setHorizon(keadaan.h);

  // ------------------------------------------------------------------ ukuran kelompok
  const porsi = {};
  METODE.forEach((m) => {
    const k = (E[m] || {}).klaster || [];
    const total = k.reduce((s, r) => s + (r.total || 0), 0) || 1;
    porsi[m] = k.map((r) => ({ cluster: r.cluster, total: r.total, persen: r.total / total * 100 })).sort((a, b) => b.persen - a.persen);
  });
  const terbanyak = Math.max(0, ...METODE.map((m) => porsi[m].length));
  if (terbanyak) {
    pasangLegenda(D.grafik('grafik-klaster', {
      type: 'bar',
      data: {
        labels: Array.from({ length: terbanyak }, (_, i) => String(i + 1)),
        datasets: METODE.map((m) => ({
          label: nama(m), backgroundColor: W[m], maxBarThickness: 16,
          data: Array.from({ length: terbanyak }, (_, i) => (porsi[m][i] ? porsi[m][i].persen : null)),
        })),
      },
      options: {
        scales: {
          x: { title: { display: true, text: 'Urutan kelompok (terbesar ke terkecil)' }, grid: { display: false } },
          y: D.sumbu('Porsi lintasan (%)'),
        },
        plugins: Object.assign({}, tanpaLegendaKanvas, {
          tooltip: {
            callbacks: {
              title: (b) => 'Kelompok terbesar ke-' + b[0].label,
              label: (b) => {
                const r = porsi[METODE[b.datasetIndex]][b.dataIndex];
                return r ? pecah(b.dataset.label, 36).concat([D.persen(r.persen, 1) + ', ' + D.fmt(r.total) + ' lintasan, kelompok ' + r.cluster]) : '';
              },
            },
          },
        }),
      },
    }));
  }

  // ------------------------------------------------------------------ batas anggota minimum
  function garisMinAnggota(id, kolom, judulY, desimal) {
    const datasets = METODE.filter((m) => ((E[m] || {}).evaluasi_min_anggota || []).length).map((m) => {
      const ev = E[m].evaluasi_min_anggota;
      const dipakai = E[m].min_anggota;
      return D.setGaris(m, nama(m), ev.map((r) => ({ x: r.min_anggota, y: r[kolom] })), {
        pointRadius: ev.map((r) => (r.min_anggota === dipakai ? 8 : 3.5)),
        pointHoverRadius: ev.map((r) => (r.min_anggota === dipakai ? 9 : 6)),
      });
    });
    if (!datasets.length) return;
    pasangLegenda(D.grafik(id, {
      type: 'line',
      data: { datasets },
      options: {
        scales: {
          x: { type: 'linear', title: { display: true, text: 'Batas anggota minimum (lintasan)' }, ticks: { stepSize: 10 } },
          y: D.sumbu(judulY, { desimal: desimal, dariNol: desimal === 0 }),
        },
        plugins: Object.assign({}, tanpaLegendaKanvas, {
          tooltip: {
            callbacks: {
              title: (b) => 'Batas ' + b[0].parsed.x + ' lintasan',
              label: (b) => pecah(b.dataset.label + ': ' + D.fmt(b.parsed.y, desimal), 44),
            },
          },
        }),
      },
    }));
  }
  garisMinAnggota('grafik-min-anggota', 'n_klaster', 'Jumlah kelompok akhir', 0);
  garisMinAnggota('grafik-silhouette', 'silhouette', 'Silhouette', 2);

  // ------------------------------------------------------------------ variansi komponen fungsional
  const variansi = (E.fda_bfpca || {}).variansi_persen;
  if (Array.isArray(variansi) && variansi.length) {
    D.grafik('grafik-variansi', {
      type: 'bar',
      data: {
        labels: variansi.map((_, i) => 'Komponen ' + (i + 1)),
        datasets: [{ label: nama('fda_bfpca'), data: variansi, maxBarThickness: 40,
          backgroundColor: variansi.map((_, i) => (i < 2 ? W.fda_bfpca : '#a7dcd5')) }],
      },
      plugins: [D.labelBatang],
      options: {
        layout: { padding: { top: 18 } },
        scales: { x: { grid: { display: false } }, y: D.sumbu('Variansi (%)') },
        plugins: {
          legend: { display: false },
          labelBatang: { format: (v) => D.persen(v, 1) },
          tooltip: { callbacks: { label: (b) => D.persen(b.parsed.y, 2) + ' variansi' } },
        },
      },
    });
  }

  // ------------------------------------------------------------------ kandidat konfigurasi (horizon tuning)
  const K = data.kandidat || {};
  const namaKandidat = [];
  METODE.forEach((m) => (K[m] || []).forEach((p) => { if (!namaKandidat.includes(p.nama)) namaKandidat.push(p.nama); }));
  if (namaKandidat.length) {
    pasangLegenda(D.grafik('grafik-kandidat', {
      type: 'bar',
      data: {
        labels: namaKandidat.map(labelKandidat),
        datasets: METODE.map((m) => ({
          label: nama(m), backgroundColor: W[m], maxBarThickness: 28,
          data: namaKandidat.map((n) => { const p = (K[m] || []).find((x) => x.nama === n); return p ? p.ADE_val_bergerak : null; }),
        })),
      },
      plugins: [D.labelBatang],
      options: {
        layout: { padding: { top: 18 } },
        scales: {
          x: { grid: { display: false }, ticks: { autoSkip: false, maxRotation: 0,
            callback: function (v, i) { return pecah(labelKandidat(namaKandidat[i]), this.chart.width < 560 ? 11 : 22); } } },
          y: { type: 'logarithmic', title: { display: true, text: pecah(ADE + ' validasi kapal bergerak (km), skala logaritmik', 40) },
            ticks: { callback: (v) => ([0.01, 0.1, 1, 10].includes(v) ? D.fmt(v, v < 1 ? 2 : 0) : '') } },
        },
        plugins: Object.assign({}, tanpaLegendaKanvas, {
          labelBatang: { format: (v) => D.fmt(v, window.innerWidth < 560 ? 2 : (v < 1 ? 3 : 2)) },   // layar sempit: angka lebih ringkas agar label batang tidak bertabrakan
          tooltip: {
            callbacks: {
              title: (b) => labelKandidat(namaKandidat[b[0].dataIndex]),
              label: (b) => pecah(b.dataset.label, 36).concat([D.fmt(b.parsed.y, 4) + ' km'
                + (data.terpilih && data.terpilih[METODE[b.datasetIndex]] === namaKandidat[b.dataIndex] ? ' (dipilih)' : '')]),
            },
          },
        }),
      },
    }));
  }

  // ------------------------------------------------------------------ peta lintasan per kelompok
  const LK = data.lintasan_klaster;
  const wadahPeta = document.getElementById('peta-klaster');
  if (LK && wadahPeta && D.peta) {
    // Palet kelompok sengaja menghindari biru laut dan teal (warna kedua pendekatan) serta merah status risiko.
    const PALET = ['#6a4ce2', '#e0702e', '#c2417c', '#2f855a', '#b7791f', '#0b2545', '#8b5e34', '#9c7fe0',
      '#5b8c2a', '#d98cb3', '#7b8698', '#a0522d', '#4c51bf', '#c79a2f', '#6b4f7a', '#3d6b5a'];
    const { peta } = D.peta.buat(wadahPeta, { kunci: data.kunci, koridor: data.peta });
    const lapis = window.L.layerGroup().addTo(peta);
    const legenda = document.getElementById('legenda-klaster');

    function gambar(m) {
      lapis.clearLayers();
      legenda.replaceChildren();
      const daftar = LK[m] || [];
      const klaster = [...new Set(daftar.map((l) => l.cluster))].sort((a, b) => a - b);
      const warna = (c) => PALET[klaster.indexOf(c) % PALET.length];
      daftar.forEach((l) => {
        window.L.polyline(D.peta.keLatLng(l.jalur), { color: warna(l.cluster), weight: 1.4, opacity: 0.7 })
          .bindTooltip('Kelompok ' + l.cluster + (l.id ? ', lintasan ' + l.id : ''), { sticky: true }).addTo(lapis);
      });
      klaster.forEach((c) => {
        const butir = D.el('span', { class: 'kunci kunci-garis', text: 'Kelompok ' + c + ' (' + daftar.filter((l) => l.cluster === c).length + ')' });
        butir.style.setProperty('--w', warna(c));
        legenda.append(butir);
      });
    }
    document.querySelectorAll('[data-klaster-metode]').forEach((t) => { t.dataset.nilai = t.dataset.klasterMetode; });
    D.pilihan('[data-klaster-metode]', (m) => gambar(m));
    gambar(METODE.find((m) => (LK[m] || []).length) || METODE[0]);
  }
})();
