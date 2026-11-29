/*
 * Halaman Perbandingan metode: panggung perbandingan yang tersinkron dengan pemilih horizon global
 * (KPI, sebaran galat per lintasan, rasio menang/kalah, sebar berpasangan, galat tiap menit, tabel),
 * ditambah grafik embedding, klaster, dan pemilihan konfigurasi.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D.bacaData();
  if (!data) return;
  const W = D.W;
  const METODE = Object.keys(data.metode || {});
  const nama = (m) => data.metode[m] || m;
  const E = data.embedding || {};
  const U = data.uji || {};
  const KV = data.kurva || {};
  const P = data.pasangan || {};
  const HORIZON = data.horizon || [];
  const menitDari = (label) => parseFloat(String(label).replace(',', '.'));
  const keadaan = { h: data.utama || HORIZON[HORIZON.length - 1] };
  const perLintasan = (h) => ((P.per_lintasan || {})[h] || (h === data.utama ? P.per_lintasan_10_menit : null) || [])
    .filter((r) => D.ada(r.ADE_mds) && D.ada(r.ADE_fda));

  // ------------------------------------------------------------------ plugin: sorot horizon terpilih
  const sorotX = {
    id: 'sorotX',
    beforeDatasetsDraw(chart, args, opsi) {
      if (!opsi || opsi.x === undefined || opsi.x === null) return;
      const x = chart.scales.x.getPixelForValue(opsi.x);
      const { top, bottom } = chart.chartArea;
      const ctx = chart.ctx;
      ctx.save();
      ctx.fillStyle = 'rgba(194, 24, 91, 0.08)';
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
    [['fda_bfpca', 'ADE_fda', 0], ['mds_dtw', 'ADE_mds', 1]].forEach(([m, kolom, x]) => {
      sets.push({
        type: 'scatter', label: nama(m), data: per.map((r, i) => ({ x: x + geser(i), y: r[kolom], id: r.id })),
        backgroundColor: W[m], borderColor: '#fff', borderWidth: 1, pointRadius: 5, pointHoverRadius: 7,
        pointStyle: m === 'mds_dtw' ? 'rect' : 'triangle',
      });
      const md = median(per.map((r) => r[kolom]));
      if (md !== null) {
        sets.push({ type: 'line', label: 'Median ' + nama(m), data: [{ x: x - 0.32, y: md }, { x: x + 0.32, y: md }],
          borderColor: W.tinta, borderWidth: 2.5, pointRadius: 0, pointHoverRadius: 0, tanpaTooltip: true });
      }
    });
    [['fda_bfpca', 'Kecepatan tetap (jendela FDA-BFPCA)', [6, 4]], ['mds_dtw', 'Kecepatan tetap (jendela MDS-DTW)', [2, 4]]].forEach(([m, lbl, putus]) => {
      const cv = ((((U[m] || {})[h] || {}).metrik || {}).bergerak || {}).cv;
      if (cv && D.ada(cv.ADE_km)) {
        sets.push({ type: 'line', label: lbl, data: [{ x: -0.55, y: cv.ADE_km }, { x: 1.55, y: cv.ADE_km }],
          borderColor: W.cv, borderDash: putus, borderWidth: 1.5, pointRadius: 0, pointHoverRadius: 0, tanpaTooltip: true });
      }
    });
    return sets;
  }
  let grafikSebaran = null;
  function gambarSebaran() {
    const sets = datasetSebaran(keadaan.h);
    if (grafikSebaran) { grafikSebaran.data.datasets = sets; grafikSebaran.update(); return; }
    grafikSebaran = D.grafik('grafik-sebaran', {
      type: 'scatter',
      data: { datasets: sets },
      options: {
        layout: { padding: { top: 8, left: 4 } },
        scales: {
          x: { type: 'linear', min: -0.6, max: 1.6, grid: { display: false },
            afterBuildTicks: (s) => { s.ticks = [{ value: 0 }, { value: 1 }]; },
            ticks: { callback: (v) => (v === 0 ? nama('fda_bfpca') : v === 1 ? nama('mds_dtw') : ''), font: { weight: '600' } } },
          y: D.sumbu('ADE per lintasan, kapal bergerak (km)', { desimal: 2 }),
        },
        plugins: {
          legend: { labels: { filter: (b) => !String(b.text).startsWith('Median') } },
          tooltip: {
            filter: (b) => !b.dataset.tanpaTooltip,
            callbacks: { title: (b) => 'Lintasan ' + (b[0].raw.id || ''), label: (b) => b.dataset.label + ': ' + D.fmt(b.parsed.y, 3) + ' km' },
          },
        },
      },
    });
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
      { label: 'FDA-BFPCA lebih akurat (' + fdaBaik.length + ')', data: titik(fdaBaik),
        backgroundColor: W.fda_bfpca, borderColor: W.fda_bfpca, pointStyle: 'triangle', pointRadius: 6, pointHoverRadius: 8 },
      { label: 'MDS-DTW lebih akurat (' + mdsBaik.length + ')', data: titik(mdsBaik),
        backgroundColor: W.mds_dtw, borderColor: W.mds_dtw, pointStyle: 'rect', pointRadius: 6, pointHoverRadius: 8 },
      { type: 'line', label: 'Galat sama', data: [{ x: 0, y: 0 }, { x: maks, y: maks }],
        borderColor: W.redup, borderWidth: 1.2, borderDash: [5, 4], pointRadius: 0, pointHoverRadius: 0, pointStyle: 'line' },
    ];
    if (grafikSebar) {
      grafikSebar.data.datasets = sets;
      ['x', 'y'].forEach((s) => { grafikSebar.options.scales[s].max = maks; });
      grafikSebar.update();
      return;
    }
    grafikSebar = D.grafik('grafik-sebar', {
      type: 'scatter',
      data: { datasets: sets },
      options: {
        scales: {
          x: Object.assign(D.sumbu('ADE MDS-DTW (km)', { desimal: 2 }), { min: 0, max: maks }),
          y: Object.assign(D.sumbu('ADE FDA-BFPCA (km)', { desimal: 2 }), { min: 0, max: maks }),
        },
        plugins: {
          tooltip: {
            filter: (b) => b.datasetIndex < 2,
            callbacks: {
              title: (b) => 'Lintasan ' + b[0].raw.id,
              label: (b) => ['MDS-DTW: ' + D.fmt(b.raw.x, 4) + ' km', 'FDA-BFPCA: ' + D.fmt(b.raw.y, 4) + ' km'],
            },
          },
        },
      },
    });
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
        sets.push(D.setGaris('cv', 'Kecepatan tetap (jendela ' + nama(m) + ')', k.cv, {
          borderWidth: 1.3, pointRadius: 2.5, pointBackgroundColor: i ? '#fff' : W.cv,
        }));
      }
    });
    const labels = menit.map((v) => D.fmt(v, Number.isInteger(v) ? 0 : 1));
    if (grafikKurva) { grafikKurva.data.labels = labels; grafikKurva.data.datasets = sets; grafikKurva.update(); return; }
    grafikKurva = D.grafik('grafik-kurva', {
      type: 'line',
      data: { labels, datasets: sets },
      options: {
        interaction: { mode: 'index', intersect: false },
        scales: { x: { title: { display: true, text: 'Menit ke depan' }, grid: { display: false } }, y: D.sumbu('Galat rata-rata (km)', { desimal: 2 }) },
        plugins: {
          tooltip: { callbacks: { title: (b) => 'Menit ke-' + b[0].label, label: (b) => b.dataset.label + ': ' + D.fmt(b.parsed.y, 4) + ' km' } },
        },
      },
    });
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
      if (cv.length) sets.push(D.setGaris('cv', 'Kecepatan tetap (jendela ' + nama(m) + ')', cv, { borderWidth: 1.3, pointRadius: 2.5, pointBackgroundColor: i ? '#fff' : W.cv }));
    });
    return sets;
  }
  const LABEL_METRIK = { ADE_km: 'ADE', FDE_km: 'FDE', MDE_km: 'MDE' };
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
          y: D.sumbu('ADE kapal bergerak (km)', { desimal: 2 }),
        },
        plugins: {
          sorotX: { x: menitDari(keadaan.h) },
          tooltip: { callbacks: { title: (b) => 'Horizon ' + D.fmt(b[0].parsed.x) + ' menit', label: (b) => b.dataset.label + ': ' + D.fmt(b.parsed.y, 4) + ' km' } },
        },
      },
    });
    document.querySelectorAll('[data-horizon-metrik]').forEach((t) => { t.dataset.nilai = t.dataset.horizonMetrik; });
    D.pilihan('[data-horizon-metrik]', (metrik) => {
      grafikHorizon.data.datasets = datasetHorizon(metrik);
      grafikHorizon.options.scales.y.title.text = LABEL_METRIK[metrik] + ' kapal bergerak (km)';
      grafikHorizon.update();
    });
  }

  // ------------------------------------------------------------------ sinkronisasi horizon
  function setHorizon(h) {
    keadaan.h = h;
    document.querySelectorAll('[data-h-blok]').forEach((el) => el.classList.toggle('aktif', el.dataset.hBlok === h));
    document.querySelectorAll('[data-h-baris]').forEach((el) => el.classList.toggle('baris-sorot', el.dataset.hBaris === h));
    const ket = document.getElementById('keterangan-horizon');
    if (ket) ket.textContent = 'Semua visual di bawah mengikuti horizon terpilih (' + h + ').';
    if (grafikHorizon) { grafikHorizon.options.plugins.sorotX.x = menitDari(h); grafikHorizon.update(); }
    gambarSebaran();
    gambarSebar();
    gambarKurva();
  }
  D.pilihan('[data-horizon]', setHorizon);
  setHorizon(keadaan.h);

  // ------------------------------------------------------------------ ukuran klaster
  const porsi = {};
  METODE.forEach((m) => {
    const k = (E[m] || {}).klaster || [];
    const total = k.reduce((s, r) => s + (r.total || 0), 0) || 1;
    porsi[m] = k.map((r) => ({ cluster: r.cluster, total: r.total, persen: r.total / total * 100 })).sort((a, b) => b.persen - a.persen);
  });
  const terbanyak = Math.max(0, ...METODE.map((m) => porsi[m].length));
  if (terbanyak) {
    D.grafik('grafik-klaster', {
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
          x: { title: { display: true, text: 'Urutan klaster (terbesar ke terkecil)' }, grid: { display: false } },
          y: D.sumbu('Porsi lintasan (%)'),
        },
        plugins: {
          tooltip: {
            callbacks: {
              title: (b) => 'Klaster terbesar ke-' + b[0].label,
              label: (b) => {
                const r = porsi[METODE[b.datasetIndex]][b.dataIndex];
                return r ? b.dataset.label + ': ' + D.persen(r.persen, 1) + ' (' + D.fmt(r.total) + ' lintasan, klaster ' + r.cluster + ')' : '';
              },
            },
          },
        },
      },
    });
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
    D.grafik(id, {
      type: 'line',
      data: { datasets },
      options: {
        scales: {
          x: { type: 'linear', title: { display: true, text: 'Batas anggota minimum (lintasan)' }, ticks: { stepSize: 10 } },
          y: D.sumbu(judulY, { desimal: desimal, dariNol: desimal === 0 }),
        },
        plugins: {
          tooltip: {
            callbacks: {
              title: (b) => 'Batas ' + b[0].parsed.x + ' lintasan',
              label: (b) => b.dataset.label + ': ' + D.fmt(b.parsed.y, desimal),
            },
          },
        },
      },
    });
  }
  garisMinAnggota('grafik-min-anggota', 'n_klaster', 'Jumlah klaster akhir', 0);
  garisMinAnggota('grafik-silhouette', 'silhouette', 'Silhouette', 2);

  // ------------------------------------------------------------------ variansi komponen fungsional
  const variansi = (E.fda_bfpca || {}).variansi_persen;
  if (Array.isArray(variansi) && variansi.length) {
    D.grafik('grafik-variansi', {
      type: 'bar',
      data: {
        labels: variansi.map((_, i) => 'Komponen ' + (i + 1)),
        datasets: [{ label: nama('fda_bfpca'), data: variansi, maxBarThickness: 40,
          backgroundColor: variansi.map((_, i) => (i < 2 ? W.fda_bfpca : '#a9cfc7')) }],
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
  // Label terbaca, sama dengan Angka::konfigurasi(): "adam + 6 layer" menjadi "Adam, 6 lapisan".
  const labelKonfigurasi = (n) => String(n).split(/\s*\+\s*/).map((b) => {
    let c;
    if ((c = b.match(/^(\d+)\s*layers?$/i))) return c[1] + ' lapisan';
    if ((c = b.match(/^(\d+)\s*strides?$/i)) || (c = b.match(/^strides?\s*(\d+)$/i))) return 'stride ' + c[1];
    if (/^adam$/i.test(b)) return 'Adam';
    if (/^asgd$/i.test(b)) return 'ASGD';
    return b;
  }).join(', ');
  if (namaKandidat.length) {
    D.grafik('grafik-kandidat', {
      type: 'bar',
      data: {
        labels: namaKandidat.map(labelKonfigurasi),
        datasets: METODE.map((m) => ({
          label: nama(m), backgroundColor: W[m], maxBarThickness: 28,
          data: namaKandidat.map((n) => { const p = (K[m] || []).find((x) => x.nama === n); return p ? p.ADE_val_bergerak : null; }),
        })),
      },
      plugins: [D.labelBatang],
      options: {
        layout: { padding: { top: 18 } },
        scales: {
          x: { grid: { display: false } },
          y: { type: 'logarithmic', title: { display: true, text: 'ADE validasi kapal bergerak (km), skala logaritmik' },
            ticks: { callback: (v) => ([0.01, 0.1, 1, 10].includes(v) ? D.fmt(v, v < 1 ? 2 : 0) : '') } },
        },
        plugins: {
          labelBatang: { format: (v) => D.fmt(v, v < 1 ? 3 : 2) },
          tooltip: {
            callbacks: {
              label: (b) => b.dataset.label + ': ' + D.fmt(b.parsed.y, 4) + ' km'
                + (data.terpilih && data.terpilih[METODE[b.datasetIndex]] === namaKandidat[b.dataIndex] ? ' (dipilih)' : ''),
            },
          },
        },
      },
    });
  }

  // ------------------------------------------------------------------ peta lintasan per klaster
  const LK = data.lintasan_klaster;
  const wadahPeta = document.getElementById('peta-klaster');
  if (LK && wadahPeta && D.peta) {
    const PALET = ['#1f4e79', '#d9822b', '#1b7f6e', '#c0392b', '#6a4c93', '#8a6d1d', '#2a7fb8', '#b5477d',
      '#4f772d', '#7a5c58', '#00838f', '#9c6644', '#5d6d7e', '#ad1457', '#33691e', '#4527a0'];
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
        window.L.polyline(D.peta.keLatLng(l.jalur), { color: warna(l.cluster), weight: 1.3, opacity: 0.6 })
          .bindTooltip('Klaster ' + l.cluster + (l.id ? ', lintasan ' + l.id : ''), { sticky: true }).addTo(lapis);
      });
      klaster.forEach((c) => {
        const butir = D.el('span', { class: 'kunci kunci-garis', text: 'Klaster ' + c + ' (' + daftar.filter((l) => l.cluster === c).length + ')' });
        butir.style.setProperty('--w', warna(c));
        legenda.append(butir);
      });
    }
    document.querySelectorAll('[data-klaster-metode]').forEach((t) => { t.dataset.nilai = t.dataset.klasterMetode; });
    D.pilihan('[data-klaster-metode]', (m) => gambar(m));
    gambar(METODE.find((m) => (LK[m] || []).length) || METODE[0]);
  }
})();
