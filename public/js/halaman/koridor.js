/* Halaman Koridor: penjelajah bertab (peta, kualitas data, kelas AIS, Navstatus/SMI) dan grafik meteo. */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D.bacaData();
  if (!data || !data.koridor) return;
  const W = D.W;
  const kunci = Object.keys(data.koridor);
  const K = data.koridor;
  const warnaKoridor = (k) => W[k] || K[k].warna || W.redup;
  const singkat = (k) => K[k].nama.replace('Selat ', '');

  // Grafik dalam panel tab dibuat saat panel pertama kali tampil (ukurannya baru diketahui saat itu).
  const pembangun = {};
  const sudah = new Set();
  function bangun(idPanel) {
    if (sudah.has(idPanel) || !pembangun[idPanel]) return;
    sudah.add(idPanel);
    pembangun[idPanel]();
  }
  document.addEventListener('tab:tampil', (e) => {
    bangun(e.target.id);
    if (e.target.id === 'panel-peta' && petaKoridor) setTimeout(() => petaKoridor.peta.invalidateSize(), 0);
  });

  // ------------------------------------------------------------------ 1. peta dan kepadatan
  let petaKoridor = null;
  let lapisJejak = null;
  const wadahPeta = document.getElementById('peta-koridor');
  function gambarPeta(k) {
    if (!wadahPeta || !D.peta) return;
    if (petaKoridor) { petaKoridor.peta.remove(); petaKoridor = null; }
    petaKoridor = D.peta.buat(wadahPeta, { kunci: k, koridor: K[k] });
    lapisJejak = window.L.layerGroup().addTo(petaKoridor.peta);
    (K[k].jejak || []).forEach((j) => {
      window.L.polyline(D.peta.keLatLng(j), { color: warnaKoridor(k), weight: 1.2, opacity: 0.28, interactive: false }).addTo(lapisJejak);
    });
    lapisJejak.eachLayer((l) => l.bringToBack && l.bringToBack());
    petaKoridor.anotasi.eachLayer((l) => l.bringToFront && l.bringToFront());
  }
  pembangun['panel-peta'] = () => gambarPeta(kunci[0]);
  D.pilihan('[data-peta-koridor]', (k) => {
    document.querySelectorAll('[data-blok-peta]').forEach((b) => { b.hidden = b.dataset.blokPeta !== k; });
    gambarPeta(k);
  });

  // ------------------------------------------------------------------ batang bertumpuk 100% (mendatar)
  function komposisi(id, kategori, ambil, satuan) {
    const total = kunci.map((k) => kategori.reduce((s, c) => s + (Number(ambil(k, c.kunci)) || 0), 0));
    return D.grafik(id, {
      type: 'bar',
      data: {
        labels: kunci.map((k) => K[k].nama),
        datasets: kategori.map((c) => ({
          label: c.label, backgroundColor: c.warna, maxBarThickness: 30, borderRadius: 0,
          data: kunci.map((k, i) => (total[i] ? (Number(ambil(k, c.kunci)) || 0) / total[i] * 100 : 0)),
          mentah: kunci.map((k) => ambil(k, c.kunci)),
        })),
      },
      options: {
        indexAxis: 'y',
        scales: {
          x: Object.assign(D.sumbu('Persen'), { stacked: true, max: 100 }),
          y: { stacked: true, grid: { display: false } },
        },
        plugins: {
          tooltip: {
            callbacks: {
              label: (b) => b.dataset.label + ': ' + D.persen(b.parsed.x, 2)
                + (satuan ? ' (' + D.fmt(b.dataset.mentah[b.dataIndex]) + ' ' + satuan + ')' : ''),
            },
          },
        },
      },
    });
  }

  // ------------------------------------------------------------------ 2. kualitas data
  pembangun['panel-kualitas'] = () => {
    const variabel = [['heading', 'Heading'], ['COG', 'COG'], ['SOG', 'SOG'], ['utc', 'Detik UTC'], ['Navstatus', 'Navstatus'], ['rot', 'ROT'], ['smi', 'SMI']];
    D.grafik('grafik-hilang', {
      type: 'bar',
      data: {
        labels: variabel.map((v) => v[1]),
        datasets: kunci.map((k) => ({
          label: K[k].nama, backgroundColor: warnaKoridor(k), maxBarThickness: 24, borderRadius: 6,
          data: variabel.map((v) => (K[k].hilang_persen || {})[v[0]]),
        })),
      },
      plugins: [D.labelBatang],
      options: {
        layout: { padding: { top: 20 } },
        scales: { x: { grid: { display: false } }, y: D.sumbu('Titik kosong (%)') },
        plugins: {
          labelBatang: { format: (v) => (v >= 1 ? D.fmt(v, 1) + '%' : '') },
          tooltip: { callbacks: { label: (b) => b.dataset.label + ': ' + D.persen(b.parsed.y, 2) } },
        },
      },
    });
    komposisi('grafik-cog', [
      { kunci: 'sah', label: 'Antara 0 dan 360', warna: '#1f4e79' },
      { kunci: 'nol', label: 'COG 0', warna: '#e9a23b' },
      { kunci: 'tiga_enam_puluh', label: 'COG 360', warna: '#94a3b8' },
      { kunci: 'lebih_360', label: 'Di atas 360', warna: '#cbd5e1' },
    ], (k, c) => (K[k].cog_komposisi_persen || {})[c]);
  };

  // ------------------------------------------------------------------ 3. kelas AIS
  pembangun['panel-kelas'] = () => {
    const kelas = [
      { kunci: 'A', label: 'Kelas A', warna: '#1f4e79' },
      { kunci: 'B', label: 'Kelas B', warna: '#d9822b' },
      { kunci: 'A dan B', label: 'Tercatat A dan B', warna: '#0284c7' },
      { kunci: 'Tidak diketahui', label: 'Tidak diketahui', warna: '#cbd5e1' },
    ];
    komposisi('grafik-kelas', kelas, (k, c) => (K[k].kelas_kapal || {})[c], 'kapal');
    komposisi('grafik-kelas-titik', kelas.filter((c) => c.kunci !== 'A dan B'), (k, c) => (K[k].kelas_titik || {})[c], 'titik');
  };

  // ------------------------------------------------------------------ 4. Navstatus dan SMI
  pembangun['panel-navstatus'] = () => {
    const kelompok = data.kelompok_navstatus || {};
    const WARNA_KELOMPOK = { 'Bergerak': W.fda_bfpca, 'Olah gerak terbatas': '#b8860b', 'Diam': '#b33f40', 'Cadangan/tak terdefinisi': '#64748b' };
    const kelompokDari = (kode) => Object.keys(kelompok).find((g) => (kelompok[g] || []).includes(Number(kode)));
    // kode yang muncul di salah satu koridor, diurutkan per kelompok lalu rerata proporsi
    const semuaKode = Array.from(new Set(kunci.flatMap((k) => Object.keys(K[k].navstatus_persen || {}))))
      .filter((c) => kunci.some((k) => ((K[k].navstatus_persen || {})[c] || 0) >= 0.005));
    const urutKelompok = Object.keys(kelompok);
    const rerata = (c) => kunci.reduce((s, k) => s + ((K[k].navstatus_persen || {})[c] || 0), 0) / kunci.length;
    semuaKode.sort((a, b) => urutKelompok.indexOf(kelompokDari(a)) - urutKelompok.indexOf(kelompokDari(b)) || rerata(b) - rerata(a));
    const nama = data.nama_navstatus || {};
    D.grafik('grafik-navstatus', {
      type: 'bar',
      data: {
        labels: semuaKode.map((c) => (nama[c] || '?') + ' (' + c + ')'),
        datasets: kunci.map((k) => ({
          label: K[k].nama, backgroundColor: warnaKoridor(k), maxBarThickness: 12, borderRadius: 4,
          data: semuaKode.map((c) => (K[k].navstatus_persen || {})[c] || 0),
        })),
      },
      options: {
        indexAxis: 'y',
        scales: {
          x: D.sumbu('Proporsi titik Kelas A (%)', { desimal: 0 }),
          y: {
            grid: { display: false },
            ticks: { color: (ctx) => WARNA_KELOMPOK[kelompokDari(semuaKode[ctx.index])] || W.redup, font: { size: 12 } },
          },
        },
        plugins: {
          tooltip: {
            callbacks: {
              title: (b) => b[0].label + ', kelompok ' + (kelompokDari(semuaKode[b[0].dataIndex]) || '').toLowerCase(),
              label: (b) => b.dataset.label + ': ' + D.persen(b.parsed.x, 2),
            },
          },
        },
      },
    });

    const namaSmi = data.nama_smi || {};
    komposisi('grafik-smi', [0, 1, 2, 3].map((c, i) => ({
      kunci: String(c), label: (namaSmi[c] || '') + ' (' + c + ')', warna: ['#cbd5e1', W.fda_bfpca, '#b33f40', '#475569'][i],
    })), (k, c) => (K[k].smi_persen || {})[c]);

    komposisi('grafik-rot', [
      { kunci: 'kiri_terukur', label: 'Kiri, terukur', warna: '#3d3f8f' },
      { kunci: 'kiri_>5deg_30s', label: 'Kiri, di atas 5° per 30 detik', warna: '#9597cf' },
      { kunci: 'tidak_berbelok', label: 'Tidak berbelok', warna: '#e2e8f0' },
      { kunci: 'kanan_>5deg_30s', label: 'Kanan, di atas 5° per 30 detik', warna: '#d9b36c' },
      { kunci: 'kanan_terukur', label: 'Kanan, terukur', warna: '#9a6700' },
    ], (k, c) => (K[k].rot_persen_tersedia || {})[c]);
  };

  // panel yang sudah terlihat saat halaman dibuka
  document.querySelectorAll('[role="tabpanel"]').forEach((p) => { if (!p.hidden) bangun(p.id); });

  // ------------------------------------------------------------------ SOG menurut arah relatif terhadap faktor meteo
  const ARAH = [
    { kunci: 'searah', label: 'Searah', warna: '#3d3f8f', putus: [], titik: 'circle' },
    { kunci: 'menyamping', label: 'Menyamping', warna: '#94a3b8', putus: [6, 4], titik: 'rect' },
    { kunci: 'berlawanan', label: 'Berlawanan', warna: '#9a6700', putus: [2, 3], titik: 'triangle' },
  ];
  const pilihan = { koridor: kunci[0], faktor: 'arus' };
  let grafikMeteo = null;

  function gambarMeteo() {
    const m = ((K[pilihan.koridor] || {}).meteo_sog || {})[pilihan.faktor];
    if (!m) return;
    const desimal = m.satuan === 'm' ? 2 : 1;
    const labels = m.kelas.map((c) => D.fmt(c[0], desimal) + '-' + D.fmt(c[1], desimal));
    const datasets = ARAH.map((a) => ({
      label: a.label, data: m[a.kunci], borderColor: a.warna, backgroundColor: a.warna,
      borderDash: a.putus, pointStyle: a.titik, pointRadius: 5, pointHoverRadius: 7, tension: 0,
    }));
    const judulX = m.label + ' (' + m.satuan + '), enam kelas kuantil, ' + singkat(pilihan.koridor);
    if (grafikMeteo) {
      grafikMeteo.data.labels = labels;
      grafikMeteo.data.datasets = datasets;
      grafikMeteo.options.scales.x.title.text = judulX;
      grafikMeteo.update();
      return;
    }
    grafikMeteo = D.grafik('grafik-meteo', {
      type: 'line',
      data: { labels, datasets },
      options: {
        interaction: { mode: 'index', intersect: false },
        scales: {
          x: { title: { display: true, text: judulX, color: W.redup }, grid: { display: false } },
          y: D.sumbu('Median SOG kapal bergerak (knot)', { desimal: 0 }),
        },
        plugins: {
          tooltip: { callbacks: { label: (b) => b.dataset.label + ': ' + D.fmt(b.parsed.y, 1) + ' knot' } },
        },
      },
    });
  }

  function pasangSakelar(atribut, nama) {
    document.querySelectorAll('[' + atribut + ']').forEach((tombol) => {
      tombol.addEventListener('click', () => {
        pilihan[nama] = tombol.getAttribute(atribut);
        document.querySelectorAll('[' + atribut + ']').forEach((t) => t.setAttribute('aria-pressed', String(t === tombol)));
        gambarMeteo();
      });
    });
  }
  pasangSakelar('data-meteo-koridor', 'koridor');
  pasangSakelar('data-meteo-faktor', 'faktor');
  gambarMeteo();
})();
