/* Halaman Ringkasan: pemilih koridor (KPI, temuan, grafik), galat menurut horizon, waktu embedding, peta kecil. */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D.bacaData();
  if (!data) return;
  const W = D.W;
  const koridor = Object.entries(data.koridor || {});
  const singkat = (n) => n.replace('Selat ', '');

  // ------------------------------------------------------------------ galat menurut horizon
  const datasets = [];
  koridor.forEach(([kunci, k], urut) => {
    const kedua = urut > 0;      // koridor kedua: titik berongga agar bisa dibedakan tanpa warna
    ['mds_dtw', 'fda_bfpca'].forEach((m) => {
      const baris = ((k.horizon || {})[m] || []).filter((h) => D.ada(h.menit) && D.ada(h.ADE_km));
      if (!baris.length) return;
      datasets.push(D.setGaris(m, data.metode[m] + ' (' + singkat(k.nama) + ')', baris.map((h) => ({ x: h.menit, y: h.ADE_km, ci: h.ci95 })), {
        koridor: kunci, borderWidth: kedua ? 1.75 : 2.5, pointRadius: 4.5, pointHoverRadius: 7,
        pointBackgroundColor: kedua ? '#fff' : W[m], pointBorderWidth: 2,
      }));
    });
    const acuan = ((k.horizon || {}).fda_bfpca || []).filter((h) => D.ada(h.menit) && D.ada(h.cv_ADE_km));
    if (acuan.length) {
      datasets.push(D.setGaris('cv', 'Kecepatan tetap (' + singkat(k.nama) + ')', acuan.map((h) => ({ x: h.menit, y: h.cv_ADE_km })), {
        koridor: kunci, borderWidth: 1.5, pointRadius: 3, pointBackgroundColor: kedua ? '#fff' : W.cv,
      }));
    }
  });

  let grafik = null;
  if (datasets.length) {
    const menit = Array.from(new Set(datasets.flatMap((d) => d.data.map((t) => t.x)))).sort((x, y) => x - y);
    grafik = D.grafik('grafik-horizon', {
      type: 'line',
      data: { datasets },
      options: {
        layout: { padding: { left: 4, right: 8, top: 8 } },
        interaction: { mode: 'nearest', axis: 'x', intersect: false },
        scales: {
          x: {
            type: 'linear', min: 0, max: Math.max(...menit) + 0.5, grid: { display: false },
            title: { display: true, text: 'Horizon prediksi (menit)', color: W.redup, padding: { top: 8 } },
            afterBuildTicks: (sumbu) => { sumbu.ticks = menit.map((v) => ({ value: v })); },
            ticks: { callback: (v) => D.fmt(v) },
          },
          y: D.sumbu('ADE kapal bergerak (km)', { desimal: 2, lain: { title: { display: true, text: 'ADE kapal bergerak (km)', color: W.redup, padding: { bottom: 8 } } } }),
        },
        plugins: {
          legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 16 } },
          tooltip: {
            itemSort: (a, b) => b.parsed.y - a.parsed.y,
            callbacks: {
              title: (b) => 'Horizon ' + D.fmt(b[0].parsed.x) + ' menit',
              label: (b) => b.dataset.label + ': ' + D.fmt(b.parsed.y, 3) + ' km'
                + (b.raw && Array.isArray(b.raw.ci) ? ' (CI 95% ' + D.fmt(b.raw.ci[0], 3) + ' s.d. ' + D.fmt(b.raw.ci[1], 3) + ')' : ''),
            },
          },
        },
      },
    });
  }

  // ------------------------------------------------------------------ pemilih koridor
  function tampilkan(nilai) {
    document.querySelectorAll('[data-koridor-blok]').forEach((blok) => {
      blok.hidden = !(nilai === 'dua' || blok.dataset.koridorBlok === nilai);
    });
    if (grafik) {
      grafik.data.datasets.forEach((ds, i) => {
        grafik.setDatasetVisibility(i, nilai === 'dua' || ds.koridor === nilai);
      });
      grafik.update();
    }
  }
  const pilih = D.pilihan('[data-tampil-koridor]', tampilkan);
  if (pilih.aktif) tampilkan(pilih.aktif);

  // ------------------------------------------------------------------ waktu embedding (log)
  const adaWaktu = koridor.filter(([, k]) => D.ada(k.waktu.mds_dtw) && D.ada(k.waktu.fda_bfpca));
  if (adaWaktu.length) {
    D.grafik('grafik-waktu', {
      type: 'bar',
      data: {
        labels: adaWaktu.map(([, k]) => k.nama),
        datasets: ['mds_dtw', 'fda_bfpca'].map((m) => ({
          label: data.metode[m], data: adaWaktu.map(([, k]) => k.waktu[m]), backgroundColor: W[m], maxBarThickness: 20, borderRadius: 6,
        })),
      },
      plugins: [D.labelBatang],
      options: {
        indexAxis: 'y',
        layout: { padding: { right: 78 } },
        scales: {
          x: {
            type: 'logarithmic', min: 1,
            title: { display: true, text: 'Waktu komputasi', color: W.redup },
            afterBuildTicks: (sumbu) => { sumbu.ticks = [1, 10, 60, 600, 3600].map((v) => ({ value: v })); },
            ticks: { callback: (v) => ({ 1: '1 dtk', 10: '10 dtk', 60: '1 mnt', 600: '10 mnt', 3600: '1 jam' }[v] || '') },
          },
          y: { grid: { display: false } },
        },
        plugins: {
          labelBatang: { format: (v) => D.durasi(v) },
          tooltip: { callbacks: { label: (butir) => butir.dataset.label + ': ' + D.durasi(butir.parsed.x) } },
        },
      },
    });
  }

  // ------------------------------------------------------------------ peta kecil tiap koridor
  if (D.peta) {
    document.querySelectorAll('[data-peta-kecil]').forEach((wadah) => {
      const kunci = wadah.dataset.petaKecil;
      const k = data.koridor[kunci];
      if (k && k.peta) D.peta.buat(wadah, { kunci: kunci, koridor: k.peta, interaktif: false });
    });
  }
})();
