/*
 * Halaman Koridor: satu pemilih koridor (Selat Sunda, Selat Madura, atau keduanya) menggerakkan peta,
 * blok teks, kolom tabel, grafik bertab (kelas transponder, karakteristik kapal, kualitas data),
 * dan grafik faktor lingkungan.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D.bacaData();
  if (!data || !data.koridor) return;
  const W = D.W;
  const L = window.L;
  const semuaKunci = Object.keys(data.koridor);
  const K = data.koridor;
  const warnaKoridor = (k) => W[k] || K[k].warna || W.redup;

  let pilihan = semuaKunci[0];
  const kunciTampil = () => (pilihan === 'dua' ? semuaKunci : [pilihan]);

  // ------------------------------------------------------------------ 1. peta lintasan
  let petaKoridor = null;
  const wadahPeta = document.getElementById('peta-koridor');

  function gabungBatas(daftar) {
    const b = daftar.map((k) => K[k].bbox).filter(Boolean);
    if (!b.length) return null;
    return {
      lat_min: Math.min(...b.map((x) => x.lat_min)), lat_max: Math.max(...b.map((x) => x.lat_max)),
      lon_min: Math.min(...b.map((x) => x.lon_min)), lon_max: Math.max(...b.map((x) => x.lon_max)),
    };
  }

  function gambarPeta() {
    if (!wadahPeta || !D.peta || !L) return;
    if (petaKoridor) { petaKoridor.peta.remove(); petaKoridor = null; }
    const daftar = kunciTampil();
    if (daftar.length === 1) {
      petaKoridor = D.peta.buat(wadahPeta, { kunci: daftar[0], koridor: K[daftar[0]] });
    } else {
      // kedua koridor: peta mencakup gabungan batas, batas dan pelabuhan tiap koridor digambar terpisah
      petaKoridor = D.peta.buat(wadahPeta, { kunci: daftar[0], koridor: { bbox: gabungBatas(daftar) }, batas: false });
      const dasar = (document.querySelector('meta[name="dasar-aset"]') || {}).content || '';
      daftar.slice(1).forEach((k) => {
        fetch(dasar + '/geo/darat_' + k + '.geojson').then((r) => (r.ok ? r.json() : null)).then((g) => {
          if (!g || !petaKoridor) return;
          L.geoJSON(g, { interactive: false, style: { fillColor: W.darat, fillOpacity: 1, color: W.tepiDarat, weight: 1 } }).addTo(petaKoridor.luring);
        }).catch(() => {});
      });
      daftar.forEach((k) => {
        const b = K[k].bbox;
        if (b) {
          L.rectangle([[b.lat_min, b.lon_min], [b.lat_max, b.lon_max]], { color: W.aksen, weight: 1.5, dashArray: '6 4', fill: false, interactive: false })
            .addTo(petaKoridor.anotasi);
        }
        (K[k].pelabuhan || []).forEach((p) => {
          L.circleMarker([p.lat, p.lon], { radius: 4, color: W.aksen, weight: 2, fillColor: '#fff', fillOpacity: 1, interactive: false }).addTo(petaKoridor.anotasi);
          D.peta.label([p.lat, p.lon], p.nama, 'label-pelabuhan', [-8, 5]).addTo(petaKoridor.anotasi);
        });
      });
    }
    const lapisJejak = L.layerGroup().addTo(petaKoridor.peta);
    daftar.forEach((k) => {
      (K[k].jejak || []).forEach((j) => {
        L.polyline(D.peta.keLatLng(j), { color: warnaKoridor(k), weight: 1.2, opacity: 0.35, interactive: false }).addTo(lapisJejak);
      });
    });
    if (petaKoridor.kendali) petaKoridor.kendali.addOverlay(lapisJejak, 'Cuplikan lintasan kapal');
    lapisJejak.eachLayer((l) => l.bringToBack && l.bringToBack());
    petaKoridor.anotasi.eachLayer((l) => l.bringToFront && l.bringToFront());
  }

  // ------------------------------------------------------------------ grafik bertab (dibuat saat tab tampil, dibuat ulang saat koridor berganti)
  const pembangun = {};      // idPanel -> fungsi yang mengembalikan daftar grafik
  const grafikPanel = {};    // idPanel -> daftar grafik yang sudah dibuat
  function bangun(idPanel) {
    if (!pembangun[idPanel]) return;
    (grafikPanel[idPanel] || []).forEach((g) => g && g.destroy());
    grafikPanel[idPanel] = pembangun[idPanel](kunciTampil()).filter(Boolean);
  }
  const panelTampil = (id) => { const p = document.getElementById(id); return p && !p.hidden; };
  document.addEventListener('tab:tampil', (e) => { if (!grafikPanel[e.target.id]) bangun(e.target.id); });

  /** Batang bertumpuk 100% mendatar: satu baris per koridor terpilih. */
  function komposisi(id, kategori, ambil, satuan, daftar) {
    const total = daftar.map((k) => kategori.reduce((s, c) => s + (Number(ambil(k, c.kunci)) || 0), 0));
    return D.grafik(id, {
      type: 'bar',
      data: {
        labels: daftar.map((k) => K[k].nama),
        datasets: kategori.map((c) => ({
          label: c.label, backgroundColor: c.warna, borderColor: '#fff', borderWidth: { right: 2 }, borderSkipped: false,
          maxBarThickness: 30, borderRadius: 0,
          data: daftar.map((k, i) => (total[i] ? (Number(ambil(k, c.kunci)) || 0) / total[i] * 100 : 0)),
          mentah: daftar.map((k) => ambil(k, c.kunci)),
        })),
      },
      options: {
        indexAxis: 'y',
        scales: {
          x: Object.assign(D.sumbu('Persen'), { stacked: true, max: 100 }),
          y: { stacked: true, grid: { display: false } },
        },
        plugins: {
          legend: { labels: { usePointStyle: true, pointStyle: 'rect' } },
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

  // kategori bertingkat satu keluarga warna (biru keabuan), tidak memakai warna koridor, metode, atau status risiko
  const BERTINGKAT = ['#0f2740', '#5f7d99', '#9fb3c8', '#d5dde6'];

  // ------------------------------------------------------------------ tab 1. kelas transponder
  pembangun['panel-kelas'] = (daftar) => {
    const kelas = [
      { kunci: 'A', label: 'Kelas A', warna: BERTINGKAT[0] },
      { kunci: 'B', label: 'Kelas B', warna: BERTINGKAT[2] },
      { kunci: 'A dan B', label: 'Tercatat Kelas A dan Kelas B', warna: W.aksen },
      { kunci: 'Tidak diketahui', label: 'Tidak diketahui', warna: BERTINGKAT[3] },
    ];
    return [
      komposisi('grafik-kelas', kelas, (k, c) => (K[k].kelas_kapal || {})[c], 'kapal', daftar),
      komposisi('grafik-kelas-titik', kelas.filter((c) => c.kunci !== 'A dan B'), (k, c) => (K[k].kelas_titik || {})[c], 'titik', daftar),
    ];
  };

  // ------------------------------------------------------------------ tab 2. karakteristik kapal
  // nama kode status navigasi yang berupa singkatan ditulis lengkap
  const NAMA_LENGKAP_STATUS = {
    14: 'Automatic Identification System Search and Rescue Transmitter, Man Overboard, Emergency Position Indicating Radio Beacon',
  };
  pembangun['panel-kapal'] = (daftar) => {
    const kelompok = data.kelompok_navstatus || {};
    const NAMA_KELOMPOK = { 'Cadangan/tak terdefinisi': 'cadangan atau tidak terdefinisi' };
    const kelompokDari = (kode) => Object.keys(kelompok).find((g) => (kelompok[g] || []).includes(Number(kode)));
    const semuaKode = Array.from(new Set(daftar.flatMap((k) => Object.keys(K[k].navstatus_persen || {}))))
      .filter((c) => daftar.some((k) => ((K[k].navstatus_persen || {})[c] || 0) >= 0.005));
    const urutKelompok = Object.keys(kelompok);
    const rerata = (c) => daftar.reduce((s, k) => s + ((K[k].navstatus_persen || {})[c] || 0), 0) / daftar.length;
    semuaKode.sort((a, b) => urutKelompok.indexOf(kelompokDari(a)) - urutKelompok.indexOf(kelompokDari(b)) || rerata(b) - rerata(a));
    const nama = Object.assign({}, data.nama_navstatus || {}, NAMA_LENGKAP_STATUS);
    const grafikStatus = D.grafik('grafik-navstatus', {
      type: 'bar',
      data: {
        labels: semuaKode.map((c) => (nama[c] || '?') + ' (' + c + ')'),
        datasets: daftar.map((k) => ({
          label: K[k].nama, backgroundColor: warnaKoridor(k), maxBarThickness: 12, borderRadius: 4,
          data: semuaKode.map((c) => (K[k].navstatus_persen || {})[c] || 0),
        })),
      },
      options: {
        indexAxis: 'y',
        scales: {
          x: D.sumbu('Proporsi titik Kelas A (%)', { desimal: 0 }),
          y: { grid: { display: false }, ticks: { color: W.tinta, font: { size: 12 } } },
        },
        plugins: {
          legend: { display: daftar.length > 1 },
          tooltip: {
            callbacks: {
              title: (b) => {
                const g = kelompokDari(semuaKode[b[0].dataIndex]) || '';
                return b[0].label + ', kelompok ' + (NAMA_KELOMPOK[g] || g.toLowerCase());
              },
              label: (b) => b.dataset.label + ': ' + D.persen(b.parsed.x, 2),
            },
          },
        },
      },
    });

    const namaSmi = data.nama_smi || {};
    const grafikSmi = komposisi('grafik-smi', [0, 1, 2, 3].map((c) => ({
      kunci: String(c), label: (namaSmi[c] || '') + ' (kode ' + c + ')',
      warna: [BERTINGKAT[3], BERTINGKAT[2], BERTINGKAT[0], '#a9b4c2'][c],
    })), (k, c) => (K[k].smi_persen || {})[c], null, daftar);

    // arah belok: kiri dan kanan sebagai dua sisi dengan titik tengah netral
    const grafikRot = komposisi('grafik-rot', [
      { kunci: 'kiri_terukur', label: 'Kiri, terukur', warna: '#1f4f7a' },
      { kunci: 'kiri_>5deg_30s', label: 'Kiri, di atas 5° per 30 detik', warna: '#8fb0cc' },
      { kunci: 'tidak_berbelok', label: 'Tidak berbelok', warna: '#e6eaef' },
      { kunci: 'kanan_>5deg_30s', label: 'Kanan, di atas 5° per 30 detik', warna: '#e6b79c' },
      { kunci: 'kanan_terukur', label: 'Kanan, terukur', warna: '#a5532f' },
    ], (k, c) => (K[k].rot_persen_tersedia || {})[c], null, daftar);
    return [grafikStatus, grafikSmi, grafikRot];
  };

  // ------------------------------------------------------------------ tab 3. kualitas dan kelengkapan data
  pembangun['panel-kualitas'] = (daftar) => {
    const variabel = [
      ['heading', 'Heading'], ['COG', 'Course Over Ground'], ['SOG', 'Speed Over Ground'], ['utc', 'Detik Coordinated Universal Time'],
      ['Navstatus', 'Navigation Status'], ['rot', 'Rate of Turn'], ['smi', 'Special Manoeuvre Indicator'],
    ];
    const grafikHilang = D.grafik('grafik-hilang', {
      type: 'bar',
      data: {
        labels: variabel.map((v) => v[1]),
        datasets: daftar.map((k) => ({
          label: K[k].nama, backgroundColor: warnaKoridor(k), maxBarThickness: 16, borderRadius: 4,
          data: variabel.map((v) => (K[k].hilang_persen || {})[v[0]]),
        })),
      },
      plugins: [D.labelBatang],
      options: {
        indexAxis: 'y',
        layout: { padding: { right: 44 } },
        scales: { x: D.sumbu('Titik kosong (%)'), y: { grid: { display: false } } },
        plugins: {
          legend: { display: daftar.length > 1 },
          labelBatang: { format: (v) => (v >= 1 ? D.fmt(v, 1) + '%' : '') },
          tooltip: { callbacks: { label: (b) => b.dataset.label + ': ' + D.persen(b.parsed.x, 2) } },
        },
      },
    });
    const grafikCog = komposisi('grafik-cog', [
      { kunci: 'sah', label: 'Antara 0° dan 360°', warna: BERTINGKAT[0] },
      { kunci: 'nol', label: 'Tepat 0°', warna: BERTINGKAT[1] },
      { kunci: 'tiga_enam_puluh', label: 'Tepat 360°', warna: BERTINGKAT[2] },
      { kunci: 'lebih_360', label: 'Di atas 360°', warna: BERTINGKAT[3] },
    ], (k, c) => (K[k].cog_komposisi_persen || {})[c], null, daftar);
    return [grafikHilang, grafikCog];
  };

  // ------------------------------------------------------------------ faktor lingkungan (satu grafik per koridor)
  const ARAH = [
    { kunci: 'searah', label: 'Searah', warna: '#0f2740', putus: [], titik: 'circle' },
    { kunci: 'menyamping', label: 'Menyamping', warna: '#8796a8', putus: [6, 4], titik: 'rect' },
    { kunci: 'berlawanan', label: 'Berlawanan', warna: '#b5603a', putus: [2, 3], titik: 'triangle' },
  ];
  let faktor = 'arus';
  const grafikMeteo = {};
  function gambarMeteo() {
    semuaKunci.forEach((k) => {
      const m = ((K[k] || {}).meteo_sog || {})[faktor];
      if (!m) return;
      const desimal = m.satuan === 'm' ? 2 : 1;
      const labels = m.kelas.map((c) => D.fmt(c[0], desimal) + ' sampai ' + D.fmt(c[1], desimal));
      const datasets = ARAH.map((a) => ({
        label: a.label, data: m[a.kunci], borderColor: a.warna, backgroundColor: a.warna,
        borderDash: a.putus, pointStyle: a.titik, pointRadius: 5, pointHoverRadius: 7, tension: 0,
      }));
      const judulX = m.label + ' (' + m.satuan + '), enam kelas kuantil';
      if (grafikMeteo[k]) {
        grafikMeteo[k].data.labels = labels;
        grafikMeteo[k].data.datasets = datasets;
        grafikMeteo[k].options.scales.x.title.text = judulX;
        grafikMeteo[k].update();
        return;
      }
      grafikMeteo[k] = D.grafik('grafik-meteo-' + k, {
        type: 'line',
        data: { labels, datasets },
        options: {
          interaction: { mode: 'index', intersect: false },
          scales: {
            x: { title: { display: true, text: judulX, color: W.redup }, grid: { display: false } },
            y: D.sumbu('Median Speed Over Ground kapal bergerak (knot)', { desimal: 0 }),
          },
          plugins: {
            // keterangan garis ditulis sebagai legenda HTML di atas grafik
            legend: { display: false },
            tooltip: { callbacks: { title: (b) => K[k].nama + ', ' + b[0].label + ' ' + m.satuan, label: (b) => b.dataset.label + ': ' + D.fmt(b.parsed.y, 1) + ' knot' } },
          },
        },
      });
    });
  }
  document.querySelectorAll('[data-meteo-faktor]').forEach((tombol) => {
    tombol.addEventListener('click', () => {
      faktor = tombol.getAttribute('data-meteo-faktor');
      document.querySelectorAll('[data-meteo-faktor]').forEach((t) => t.setAttribute('aria-pressed', String(t === tombol)));
      gambarMeteo();
    });
  });

  // ------------------------------------------------------------------ pemilih koridor
  function tampilkan(nilai) {
    pilihan = nilai;
    const tampak = (k) => nilai === 'dua' || k === nilai;
    document.querySelectorAll('[data-koridor-blok]').forEach((b) => { b.hidden = !tampak(b.dataset.koridorBlok); });
    document.querySelectorAll('[data-koridor-sel]').forEach((s) => { s.hidden = !tampak(s.dataset.koridorSel); });
    gambarPeta();
    // grafik di tab yang sedang tampil dibuat ulang sekarang, tab lain saat dibuka
    Object.keys(pembangun).forEach((id) => {
      if (panelTampil(id)) bangun(id);
      else if (grafikPanel[id]) { grafikPanel[id].forEach((g) => g && g.destroy()); delete grafikPanel[id]; }
    });
    Object.values(grafikMeteo).forEach((g) => g && g.resize());
  }
  const pilih = D.pilihan('[data-koridor-pilih]', tampilkan);
  gambarMeteo();
  tampilkan(pilih.aktif || semuaKunci[0]);
})();
