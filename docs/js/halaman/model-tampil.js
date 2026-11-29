/* Halaman rincian model: riwayat loss pelatihan tiap klaster. */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D.bacaData();
  if (!data || !Array.isArray(data.klaster)) return;
  const adaLoss = data.klaster.filter((k) => Array.isArray(k.loss) && k.loss.length);
  if (!adaLoss.length) return;

  const PALET = ['#1f4e79', '#d9822b', '#1b7f6e', '#c0392b', '#6a4c93', '#8a6d1d', '#2a7fb8', '#b5477d',
    '#4f772d', '#7a5c58', '#00838f', '#9c6644', '#5d6d7e', '#ad1457', '#33691e', '#4527a0'];
  const panjang = Math.max(...adaLoss.map((k) => k.loss.length));

  D.grafik('grafik-loss', {
    type: 'line',
    data: {
      labels: Array.from({ length: panjang }, (_, i) => i + 1),
      datasets: adaLoss.map((k, i) => ({
        label: 'Klaster ' + k.id, data: k.loss,
        borderColor: PALET[i % PALET.length], backgroundColor: PALET[i % PALET.length],
        borderWidth: 1.6, tension: 0,
        // titik hanya di epoch yang dipilih (epoch terbaik pada data validasi)
        pointRadius: k.loss.map((_, j) => (j + 1 === k.epoch ? 5 : 0)), pointHoverRadius: 5,
      })),
    },
    options: {
      interaction: { mode: 'nearest', intersect: false },
      scales: {
        x: { title: { display: true, text: 'Epoch' }, ticks: { maxTicksLimit: 11 }, grid: { display: false } },
        y: { type: 'logarithmic', title: { display: true, text: 'Loss pelatihan (skala logaritmik)' } },
      },
      plugins: {
        tooltip: {
          callbacks: {
            title: (b) => 'Epoch ' + b[0].label,
            label: (b) => b.dataset.label + ': ' + Number(b.parsed.y).toExponential(3),
          },
        },
      },
    },
  });
})();
