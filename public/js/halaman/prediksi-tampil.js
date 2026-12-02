/*
 * Halaman hasil prediksi: memuat berkas hasil (JSON) lalu menggambar peta, grafik galat,
 * dan tabel per lintasan. Padanan plot_berpasangan() dan plot_satu_sekuens() di notebook.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const info = D.bacaData();
  const wadahPeta = document.getElementById('peta-prediksi');
  if (!info || !wadahPeta || !D.peta || !window.L) return;
  const L = window.L;
  const W = D.W;
  const G = D.GAYA;
  const PELAKU = info.pelaku || [];
  const nama = (p) => (info.nama || {})[p] || p;
  const CARA = { kolom: 'dari data', manual: 'ditetapkan', otomatis: 'otomatis', bawaan: 'bawaan', 'satu-satunya': 'tunggal' };
  const $ = (id) => document.getElementById(id);

  const keadaan = { lintasan: 0, jendela: 0, mode: 'satu', cv: false };
  let hasil = null;
  let grafikJendela = null;
  let grafikKurva = null;

  const { peta } = D.peta.buat(wadahPeta, { kunci: info.koridor, koridor: info.peta });
  const lapis = L.layerGroup().addTo(peta);

  fetch(info.url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
    .then((r) => (r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status))))
    .then(mulai)
    .catch((galat) => { $('keterangan-jendela').textContent = 'Hasil prediksi tidak bisa dimuat (' + galat.message + ').'; });

  // ------------------------------------------------------------------ awal

  function mulai(data) {
    hasil = data;
    tampilPeringatan(data.peringatan || []);
    gambarKurva('semua');
    isiPilihanLintasan();
    isiTabelLintasan();
    pasangKendali();
    const awal = hasil.lintasan.findIndex((l) => l.jendela.length);
    pilihLintasan(awal >= 0 ? awal : 0);
  }

  function tampilPeringatan(daftar) {
    const kotak = $('peringatan');
    if (!daftar.length) return;
    kotak.hidden = false;
    kotak.className = 'pesan pesan-awas';
    kotak.append(D.el('strong', { text: daftar.length === 1 ? 'Catatan dari layanan inferensi' : daftar.length + ' catatan dari layanan inferensi' }));
    kotak.append(D.el('ul', {}, daftar.map((teks) => D.el('li', { text: teks }))));
  }

  /** Detik -> teks menit ("10 menit", "1,5 menit"); interval model kini 1 menit. */
  const menit = (detik) => D.fmt(detik / 60, Number.isInteger(detik / 60) ? 0 : 1) + ' menit';
  const keMenit = (detik) => menit(Number(detik) || 0);
  const angkaMenit = (detik) => D.fmt(detik / 60, Number.isInteger(detik / 60) ? 0 : 1);

  // ------------------------------------------------------------------ grafik galat menurut horizon

  function gambarKurva(strata) {
    const kurva = (hasil.ringkas || {}).kurva;
    if (!kurva || !$('grafik-kurva')) return;
    const semua = PELAKU.concat(['cv', 'diam']).filter((p) => Array.isArray((kurva[strata] || {})[p]));
    const datasets = semua.map((p) => D.setGaris(p, nama(p), kurva[strata][p]));
    const labels = (kurva.menit || kurva.detik.map((d) => d / 60)).map((m) => D.fmt(m, Number.isInteger(m) ? 0 : 1));
    if (grafikKurva) {
      grafikKurva.data.datasets = datasets;
      grafikKurva.update();
      return;
    }
    grafikKurva = D.grafik('grafik-kurva', {
      type: 'line',
      data: { labels, datasets },
      options: {
        scales: {
          x: { title: { display: true, text: 'Menit ke depan' }, grid: { display: false } },
          y: D.sumbu('Galat rata-rata (km)', { desimal: 2 }),
        },
        plugins: {
          legend: { display: false },   // legenda HTML di bawah grafik agar nama metode lengkap bisa membungkus
          tooltip: {
            callbacks: {
              title: (b) => 'Menit ke-' + b[0].label,
              label: (b) => b.dataset.label + ': ' + D.fmt(b.parsed.y, 4) + ' km',
            },
          },
        },
      },
    });
  }

  // ------------------------------------------------------------------ pilihan dan tabel lintasan

  function isiPilihanLintasan() {
    const select = $('pilih-lintasan');
    hasil.lintasan.forEach((l, i) => {
      select.append(D.el('option', { value: String(i), text: l.id + ' (' + D.fmt(l.n_jendela) + ' jendela)' }));
    });
    select.addEventListener('change', () => pilihLintasan(Number(select.value)));
  }

  function isiTabelLintasan() {
    const badan = document.querySelector('#tabel-lintasan tbody');
    if (!badan) return;
    hasil.lintasan.forEach((l, i) => {
      const sel = [
        D.el('th', { text: l.id + (l.diinterpolasi ? ' (diinterpolasi)' : '') }),
        D.el('td', { class: 'angka', text: D.fmt(l.n_titik) }),
        D.el('td', { class: 'angka', text: D.fmt(l.n_jendela) }),
        D.el('td', { class: 'angka', text: D.fmt(l.n_bergerak) }),
      ];
      PELAKU.forEach((p) => {
        const k = (l.klaster || {})[p];
        sel.push(D.el('td', { text: k ? k.id + ' (' + (CARA[k.cara] || k.cara) + ')' : '-' }));
      });
      PELAKU.concat(['cv']).forEach((p) => {
        sel.push(D.el('td', { class: 'angka', text: D.fmt(((l.metrik || {}).semua || {})[p], 4) }));
      });
      const baris = D.el('tr', { 'data-pilih': String(i), tabindex: '0' }, sel);
      const pilih = () => { pilihLintasan(i); wadahPeta.scrollIntoView({ block: 'center' }); };
      baris.addEventListener('click', pilih);
      baris.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pilih(); } });
      badan.append(baris);
    });
  }

  // ------------------------------------------------------------------ kendali

  function pasangKendali() {
    document.querySelectorAll('[data-mode]').forEach((tombol) => {
      tombol.addEventListener('click', () => { if (!tombol.disabled) { keadaan.mode = tombol.dataset.mode; segarkan(true); } });
    });
    $('jendela').addEventListener('input', (e) => { keadaan.jendela = Number(e.target.value); segarkan(true); });
    $('jendela-mundur').addEventListener('click', () => geser(-1));
    $('jendela-maju').addEventListener('click', () => geser(1));
    $('tampil-cv').addEventListener('change', (e) => { keadaan.cv = e.target.checked; segarkan(false); });
    document.querySelectorAll('[data-kurva-strata]').forEach((tombol) => {
      tombol.addEventListener('click', () => {
        document.querySelectorAll('[data-kurva-strata]').forEach((t) => t.setAttribute('aria-pressed', String(t === tombol)));
        gambarKurva(tombol.dataset.kurvaStrata);
      });
    });
  }

  function geser(arah) {
    const l = hasil.lintasan[keadaan.lintasan];
    keadaan.jendela = Math.max(0, Math.min(l.jendela.length - 1, keadaan.jendela + arah));
    segarkan(true);
  }

  function pilihLintasan(i) {
    keadaan.lintasan = i;
    keadaan.jendela = 0;
    const l = hasil.lintasan[i];
    if (keadaan.mode !== 'prakiraan' && !l.jendela.length) keadaan.mode = l.prakiraan ? 'prakiraan' : 'semua';
    if (keadaan.mode === 'prakiraan' && !l.prakiraan) keadaan.mode = 'satu';
    $('pilih-lintasan').value = String(i);
    document.querySelectorAll('#tabel-lintasan tr[data-pilih]').forEach((b) => b.classList.toggle('dipilih', Number(b.dataset.pilih) === i));
    gambarGrafikJendela();
    segarkan(true);
  }

  // ------------------------------------------------------------------ grafik ADE per jendela

  function gambarGrafikJendela() {
    if (!$('grafik-jendela')) return;
    const l = hasil.lintasan[keadaan.lintasan];
    const rata = (a) => (Array.isArray(a) && a.length ? a.reduce((s, v) => s + v, 0) / a.length : null);
    const labels = l.jendela.map((j) => j.waktu.slice(11, 19));
    const datasets = PELAKU.concat(['cv']).map((p) => D.setGaris(p, nama(p), l.jendela.map((j) => rata((j.galat_km || {})[p])), {
      pointRadius: l.jendela.length > 80 ? 0 : 3, borderWidth: p === 'cv' ? 1.4 : 2,
    }));
    if (grafikJendela) {
      grafikJendela.data.labels = labels;
      grafikJendela.data.datasets = datasets;
      grafikJendela.update();
      return;
    }
    grafikJendela = D.grafik('grafik-jendela', {
      type: 'line',
      data: { labels, datasets },
      options: {
        interaction: { mode: 'index', intersect: false },
        onClick: (e, butir) => {
          if (!butir.length) return;
          keadaan.jendela = butir[0].index;
          keadaan.mode = 'satu';
          segarkan(true);
        },
        scales: {
          x: { title: { display: true, text: 'Waktu titik awal prediksi (Coordinated Universal Time)' }, ticks: { maxTicksLimit: 10 }, grid: { display: false } },
          y: D.sumbu('Average Displacement Error jendela (km)', { desimal: 2 }),
        },
        plugins: {
          legend: { display: false },   // legenda HTML di bawah grafik agar nama metode lengkap bisa membungkus
          tooltip: { callbacks: { label: (b) => b.dataset.label + ': ' + D.fmt(b.parsed.y, 4) + ' km' } },
        },
      },
    });
  }

  // ------------------------------------------------------------------ peta

  function garis(titik, kunci, lain) {
    const g = G[kunci] || { warna: W.redup, putus: [] };
    return L.polyline(D.peta.keLatLng(titik), Object.assign({
      color: g.warna, weight: 3, opacity: 0.95, interactive: false,
      dashArray: g.putus.length ? g.putus.join(' ') : null,
    }, lain || {}));
  }

  function titikTitik(titik, kunci, teks, radius) {
    const g = G[kunci] || { warna: W.redup };
    return D.peta.keLatLng(titik).map((ll, i) => L.circleMarker(ll, {
      radius: radius || 4, color: '#fff', weight: 1, fillColor: g.warna, fillOpacity: 1,
    }).bindTooltip(teks(i)));
  }

  function gambarJendela(l, j, prakiraan) {
    const batas = [];
    const langkah = hasil.kerangka.interval_s;
    L.polyline(D.peta.keLatLng(l.jalur), { color: W.konteks, weight: 1.2, opacity: 0.45, interactive: false }).addTo(lapis);

    garis(j.konteks, 'konteks', { weight: 4 }).addTo(lapis);
    titikTitik(j.konteks, 'konteks', (i) => 'Riwayat, ' + keMenit((j.konteks.length - 1 - i) * langkah) + ' sebelum prediksi', 3.5)
      .forEach((m) => m.addTo(lapis));
    batas.push(...D.peta.keLatLng(j.konteks));
    const asal = j.konteks[j.konteks.length - 1];

    if (j.asli) {
      garis([asal].concat(j.asli), 'asli').addTo(lapis);
      titikTitik(j.asli, 'asli', (i) => 'Posisi aktual, menit ke-' + angkaMenit((i + 1) * langkah)).forEach((m) => m.addTo(lapis));
      batas.push(...D.peta.keLatLng(j.asli));
    }
    const digambar = PELAKU.slice();
    if (keadaan.cv || prakiraan) digambar.push('cv');
    digambar.forEach((p) => {
      const pred = (j.prediksi || {})[p];
      if (!pred) return;
      garis([asal].concat(pred), p, p === 'cv' ? { weight: 2 } : {}).addTo(lapis);
      titikTitik(pred, p, (i) => {
        const g = j.galat_km && j.galat_km[p] ? ', galat ' + D.meter(j.galat_km[p][i]) : '';
        return nama(p) + ', menit ke-' + angkaMenit((i + 1) * langkah) + g;
      }, p === 'cv' ? 3 : 4).forEach((m) => m.addTo(lapis));
      batas.push(...D.peta.keLatLng(pred));
    });
    L.circleMarker([asal[1], asal[0]], { radius: 7, color: W.tinta, weight: 2, fill: false, interactive: false }).addTo(lapis);
    return batas;
  }

  function gambarSemua(l) {
    L.polyline(D.peta.keLatLng(l.jalur), { color: G.asli.warna, weight: 2.5, opacity: 0.9, interactive: false }).addTo(lapis);
    const digambar = PELAKU.slice();
    if (keadaan.cv) digambar.push('cv');
    l.jendela.forEach((j) => {
      const asal = j.konteks[j.konteks.length - 1];
      digambar.forEach((p) => {
        const pred = (j.prediksi || {})[p];
        if (pred) garis([asal].concat(pred), p, { weight: 1.6, opacity: 0.85, dashArray: null }).addTo(lapis);
      });
    });
    return D.peta.keLatLng(l.jalur);
  }

  function segarkan(sesuaikanTampilan) {
    if (!hasil) return;
    const l = hasil.lintasan[keadaan.lintasan];
    const n = l.jendela.length;
    lapis.clearLayers();

    document.querySelectorAll('[data-mode]').forEach((t) => {
      t.disabled = (t.dataset.mode === 'prakiraan' && !l.prakiraan) || (t.dataset.mode !== 'prakiraan' && !n);
      t.setAttribute('aria-pressed', String(t.dataset.mode === keadaan.mode));
    });
    const pakaiGeser = keadaan.mode === 'satu' && n > 0;
    $('geser-jendela').hidden = !pakaiGeser;
    const geserEl = $('jendela');
    geserEl.max = String(Math.max(0, n - 1));
    geserEl.value = String(keadaan.jendela);

    let batas = [];
    let keterangan = '';
    const tabel = $('galat-jendela');
    tabel.replaceChildren();
    $('wadah-galat-jendela').hidden = true;

    if (keadaan.mode === 'satu' && n) {
      const j = l.jendela[keadaan.jendela];
      batas = gambarJendela(l, j, false);
      keterangan = 'Jendela ' + D.fmt(keadaan.jendela + 1) + ' dari ' + D.fmt(n) + '. Prediksi dimulai ' + j.waktu.replace('T', ' ').replace('Z', ' Coordinated Universal Time')
        + '. Kapal berpindah ' + D.fmt(j.pindah_m) + ' m dalam ' + keMenit(hasil.kerangka.horizon_s) + ' (' + (j.bergerak ? 'bergerak' : 'diam')
        + ', ambang ' + D.fmt(hasil.kerangka.ambang_gerak_m) + ' m).';
      PELAKU.concat(['cv', 'diam']).forEach((p) => {
        const g = (j.galat_km || {})[p];
        if (!g) return;
        const kunci = D.el('span', { class: 'kunci w-' + p, text: nama(p) });
        tabel.append(D.el('tr', {}, [
          D.el('th', {}, kunci),
          D.el('td', { class: 'angka', text: D.fmt(g.reduce((s, v) => s + v, 0) / g.length * 1000) }),
          D.el('td', { class: 'angka', text: D.fmt(g[g.length - 1] * 1000) }),
        ]));
      });
      $('wadah-galat-jendela').hidden = false;
    } else if (keadaan.mode === 'prakiraan' && l.prakiraan) {
      batas = gambarJendela(l, l.prakiraan, true);
      keterangan = 'Prakiraan ' + keMenit(hasil.kerangka.horizon_s) + ' setelah titik terakhir lintasan ('
        + l.prakiraan.waktu.replace('T', ' ').replace('Z', ' Coordinated Universal Time') + '). Belum ada posisi aktual untuk pembanding.';
    } else {
      batas = gambarSemua(l);
      keterangan = D.fmt(n) + ' jendela digambar sekaligus. Garis navy adalah lintasan aktual dan garis berwarna adalah prediksi '
        + keMenit(hasil.kerangka.horizon_s) + ' dari tiap titik awal.';
    }
    const k = PELAKU.map((p) => { const c = (l.klaster || {})[p]; return c ? nama(p) + ' klaster ' + c.id : null; }).filter(Boolean).join(', ');
    $('keterangan-jendela').textContent = keterangan + (k ? ' Model: ' + k + '.' : '');

    if (grafikJendela && keadaan.mode === 'satu') {
      // tandai jendela terpilih pada grafik
      grafikJendela.setActiveElements(grafikJendela.data.datasets.map((_, i) => ({ datasetIndex: i, index: keadaan.jendela })));
      grafikJendela.update();
    }
    if (sesuaikanTampilan && batas.length) {
      peta.fitBounds(L.latLngBounds(batas).pad(0.25), { maxZoom: 17 });
    }
  }
})();
