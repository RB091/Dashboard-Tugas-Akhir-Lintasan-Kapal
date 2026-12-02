/*
 * Halaman Ringkasan: pemilih koridor (blok dan kolom tabel per koridor), grafik galat menurut horizon
 * per koridor dengan skala sumbu yang sama, dan grafik waktu komputasi pengelompokan.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D.bacaData();
  if (!data) return;
  const W = D.W;
  const koridor = Object.entries(data.koridor || {});
  const NAMA = D.NAMA || {};
  const namaMetode = (m) => NAMA[m] || (data.metode || {})[m] || m;

  // ------------------------------------------------------------------ galat menurut horizon (satu grafik per koridor)
  const titikSeri = (k, m, kolom) => ((k.horizon || {})[m] || [])
    .filter((h) => D.ada(h.menit) && D.ada(h[kolom]))
    .map((h) => ({ x: h.menit, y: h[kolom], ci: kolom === 'ADE_km' ? h.ci95 : null }));

  // skala sumbu y yang sama untuk semua koridor agar tinggi garis bisa dibandingkan langsung
  const semuaNilai = koridor.flatMap(([, k]) => ['mds_dtw', 'fda_bfpca'].flatMap((m) => titikSeri(k, m, 'ADE_km').map((t) => t.y))
    .concat(titikSeri(k, 'fda_bfpca', 'cv_ADE_km').map((t) => t.y)));
  const maksY = semuaNilai.length ? Math.ceil(Math.max(...semuaNilai) * 20) / 20 : undefined;
  const grafikHorizon = {};

  koridor.forEach(([kunci, k]) => {
    const datasets = ['mds_dtw', 'fda_bfpca'].map((m) => D.setGaris(m, namaMetode(m), titikSeri(k, m, 'ADE_km'), {
      borderWidth: 2.25, pointRadius: 4.5, pointHoverRadius: 7, pointBorderWidth: 2,
    })).filter((d) => d.data.length);
    const acuan = titikSeri(k, 'fda_bfpca', 'cv_ADE_km');
    if (acuan.length) {
      datasets.push(D.setGaris('cv', 'Acuan kecepatan tetap', acuan, { borderWidth: 1.5, borderDash: [], pointRadius: 3 }));
    }
    if (!datasets.length) return;
    const menit = Array.from(new Set(datasets.flatMap((d) => d.data.map((t) => t.x)))).sort((x, y) => x - y);
    grafikHorizon[kunci] = D.grafik('grafik-horizon-' + kunci, {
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
          y: D.sumbu('Average Displacement Error (km)', {
            desimal: 2,
            lain: { max: maksY, title: { display: true, text: 'Average Displacement Error (km)', color: W.redup, padding: { bottom: 8 } } },
          }),
        },
        plugins: {
          // keterangan garis ditulis sebagai legenda HTML di atas grafik (nama metode lengkap)
          legend: { display: false },
          tooltip: {
            itemSort: (a, b) => b.parsed.y - a.parsed.y,
            callbacks: {
              title: (b) => k.nama + ', horizon ' + D.fmt(b[0].parsed.x) + ' menit',
              label: (b) => b.dataset.label + ': ' + D.fmt(b.parsed.y, 3) + ' km',
              afterLabel: (b) => (b.raw && Array.isArray(b.raw.ci)
                ? 'Selang kepercayaan 95%: ' + D.fmt(b.raw.ci[0], 3) + ' sampai ' + D.fmt(b.raw.ci[1], 3) + ' km' : ''),
            },
          },
        },
      },
    });
  });

  // ------------------------------------------------------------------ waktu komputasi pengelompokan (log)
  const adaWaktu = koridor.filter(([, k]) => D.ada(k.waktu.mds_dtw) && D.ada(k.waktu.fda_bfpca));
  const LABEL_WAKTU = { 1: '1 detik', 10: '10 detik', 60: '1 menit', 600: '10 menit', 3600: '1 jam' };
  let grafikWaktu = null;
  function gambarWaktu(nilai) {
    const pilih = adaWaktu.filter(([kunci]) => nilai === 'dua' || kunci === nilai);
    if (!pilih.length) return;
    const isi = {
      labels: pilih.map(([, k]) => k.nama),
      datasets: ['mds_dtw', 'fda_bfpca'].map((m) => ({
        label: namaMetode(m), data: pilih.map(([, k]) => k.waktu[m]), backgroundColor: W[m], maxBarThickness: 18, borderRadius: 4,
      })),
    };
    if (grafikWaktu) { grafikWaktu.data = isi; grafikWaktu.update(); return; }
    grafikWaktu = D.grafik('grafik-waktu', {
      type: 'bar',
      data: isi,
      plugins: [D.labelBatang],
      options: {
        indexAxis: 'y',
        layout: { padding: { right: 78 } },
        scales: {
          x: {
            type: 'logarithmic', min: 1,
            title: { display: true, text: 'Waktu komputasi', color: W.redup },
            afterBuildTicks: (sumbu) => { sumbu.ticks = [1, 10, 60, 600, 3600].map((v) => ({ value: v })); },
            ticks: { callback: (v) => LABEL_WAKTU[v] || '' },
          },
          y: { grid: { display: false } },
        },
        plugins: {
          legend: { display: false },
          labelBatang: { format: (v) => D.durasi(v) },
          tooltip: { callbacks: { label: (butir) => butir.dataset.label + ': ' + D.durasi(butir.parsed.x) } },
        },
      },
    });
  }

  // ------------------------------------------------------------------ pemilih koridor
  function tampilkan(nilai) {
    const tampak = (k) => nilai === 'dua' || k === nilai;
    document.querySelectorAll('[data-koridor-blok]').forEach((blok) => { blok.hidden = !tampak(blok.dataset.koridorBlok); });
    document.querySelectorAll('[data-koridor-sel]').forEach((sel) => { sel.hidden = !tampak(sel.dataset.koridorSel); });
    Object.values(grafikHorizon).forEach((g) => g && g.resize());
    gambarWaktu(nilai);
  }
  const pilih = D.pilihan('[data-tampil-koridor]', tampilkan);
  tampilkan(pilih.aktif || (koridor[0] || [])[0]);
})();
