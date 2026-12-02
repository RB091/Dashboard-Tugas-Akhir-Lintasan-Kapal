/*
 * Ruang kerja halaman Prediksi: lintasan uji bersama dengan prediksi kedua pendekatan dan acuan kecepatan
 * tetap untuk tiap horizon (model 1, 3, 5, 10 menit dari riwayat enam menit yang sama), grafik galat tiap
 * menit, dan karakteristik prediksi. Data contoh dimuat per koridor dari /prediksi/contoh/{koridor}.
 *
 * Galat dihitung di sini dengan jarak haversine dari koordinat prediksi dan posisi aktual yang sudah
 * diekspor notebook, sama seperti Average Displacement Error dan Final Displacement Error di notebook.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D && D.bacaData();
  const wadah = document.getElementById('peta-kanvas');
  if (!data || !wadah || !D.peta || !window.L) return;
  const L = window.L;
  const W = D.W;
  const N = D.NAMA || {};
  const $ = (id) => document.getElementById(id);
  const HORIZON = data.horizon || [];
  const label = (h) => (Number.isInteger(Number(h)) ? String(Number(h)) : String(h).replace('.', ',')) + ' menit';
  const namaPelaku = (p) => (p === 'cv' ? 'Kecepatan tetap' : (data.metode || {})[p] || N[p] || p);

  // Gaya garis sama dengan legenda dan grafik: aktual garis penuh navy, metode putus biru dan titik teal, acuan putus abu.
  const GAYA = {
    asli: { color: W.asli, weight: 3.5, opacity: 0.95 },
    mds_dtw: { color: W.mds_dtw, weight: 3, dashArray: '9 6' },
    fda_bfpca: { color: W.fda_bfpca, weight: 3.2, dashArray: '1 6', lineCap: 'round' },
    cv: { color: W.cv, weight: 2.2, dashArray: '10 4 2 4', opacity: 0.9 },
  };
  const PELAKU = ['mds_dtw', 'fda_bfpca', 'cv'];

  const keadaan = {
    koridor: data.koridor_awal, lintasan: 0, jendela: 0, hIdx: HORIZON.length - 1,
    lapis: { asli: true, mds_dtw: true, fda_bfpca: true, cv: false }, putar: null,
  };
  document.querySelectorAll('[data-lapis]').forEach((c) => { keadaan.lapis[c.dataset.lapis] = c.checked; });
  const cache = {};
  let peta = null;
  let lapis = null;
  let contoh = null;
  let grafik = null;

  // ------------------------------------------------------------------ galat
  function jarakM(a, b) {
    const R = 6371000;
    const rad = Math.PI / 180;
    const p1 = a[1] * rad; const p2 = b[1] * rad;
    const dp = p2 - p1; const dl = (b[0] - a[0]) * rad;
    const h = Math.sin(dp / 2) ** 2 + Math.cos(p1) * Math.cos(p2) * Math.sin(dl / 2) ** 2;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
  }
  /** Galat tiap menit (meter) antara prediksi dan posisi aktual sampai n menit. */
  function galatMenit(pred, asli, n) {
    if (!pred || !asli) return [];
    const g = [];
    for (let i = 0; i < n && i < pred.length && i < asli.length; i++) g.push(jarakM(pred[i], asli[i]));
    return g;
  }
  function galat(pred, asli, n) {
    const g = galatMenit(pred, asli, n);
    if (!g.length) return null;
    return { ade: g.reduce((s, v) => s + v, 0) / g.length, fde: g[g.length - 1] };
  }
  const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  /** "2026-08-08T13:54:00Z" -> "8 Agustus 2026, 13.54 Coordinated Universal Time" */
  const waktuID = (iso) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso || '');
    return m ? Number(m[3]) + ' ' + BULAN[Number(m[2]) - 1] + ' ' + m[1] + ', ' + m[4] + '.' + m[5] + ' Coordinated Universal Time' : (iso || '');
  };
  const waktuSingkat = (iso) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso || '');
    return m ? Number(m[3]) + ' ' + BULAN[Number(m[2]) - 1].slice(0, 3) + ', ' + m[4] + '.' + m[5] : (iso || '');
  };
  const prediksiDari = (j, p, h) => (p === 'cv' ? (j.cv || []).slice(0, Number(h)) : ((j.prediksi || {})[p] || {})[label(h)]);

  // ------------------------------------------------------------------ peta
  function buatPeta() {
    if (peta) { peta.remove(); peta = null; }
    const k = data.koridor[keadaan.koridor] || {};
    const hasil = D.peta.buat(wadah, { kunci: keadaan.koridor, koridor: k.peta || {} });
    peta = hasil.peta;
    lapis = L.layerGroup().addTo(peta);
  }

  function batasJendela(j) {
    const titik = [].concat(j.konteks, j.asli, j.cv || []);
    Object.values(j.prediksi || {}).forEach((per) => Object.values(per).forEach((p) => titik.push(...p)));
    return L.latLngBounds(D.peta.keLatLng(titik));
  }

  function gambar(sesuaikan) {
    if (!contoh || !peta) return;
    lapis.clearLayers();
    const l = contoh.lintasan[keadaan.lintasan];
    if (!l) return;
    const j = l.jendela[keadaan.jendela];
    const h = HORIZON[keadaan.hIdx];
    const n = Number(h);
    const warnaKoridor = (data.koridor[keadaan.koridor] || {}).warna || W.tinta;

    L.polyline(D.peta.keLatLng(l.jalur), { color: warnaKoridor, weight: 1.5, opacity: 0.45, interactive: false }).addTo(lapis);
    L.polyline(D.peta.keLatLng(j.konteks), { color: W.konteks, weight: 4.5, opacity: 0.95 })
      .bindTooltip('Riwayat enam menit sebelum titik awal').addTo(lapis);
    const asal = j.konteks[j.konteks.length - 1];

    if (keadaan.lapis.asli) {
      const asli = j.asli.slice(0, n);
      L.polyline(D.peta.keLatLng([asal].concat(asli)), Object.assign({ interactive: false }, GAYA.asli)).addTo(lapis);
      asli.forEach((p, i) => L.circleMarker([p[1], p[0]], { radius: i === asli.length - 1 ? 5.5 : 3.5, color: '#fff', weight: 1.5, fillColor: W.asli, fillOpacity: 1 })
        .bindTooltip('Posisi aktual, menit ke-' + (i + 1)).addTo(lapis));
    }
    PELAKU.forEach((p) => {
      if (!keadaan.lapis[p]) return;
      const pred = prediksiDari(j, p, h);
      if (!pred || !pred.length) return;
      const g = galatMenit(pred, j.asli, n);
      L.polyline(D.peta.keLatLng([asal].concat(pred)), Object.assign({ lineCap: 'round', interactive: false }, GAYA[p])).addTo(lapis);
      pred.forEach((q, i) => {
        const ujung = i === pred.length - 1;
        L.circleMarker([q[1], q[0]], {
          radius: ujung ? 6 : 3, color: GAYA[p].color, weight: ujung ? 2.5 : 1.5, fillColor: '#fff', fillOpacity: 1,
        }).bindTooltip(namaPelaku(p) + ', menit ke-' + (i + 1) + (g[i] !== undefined ? ', galat ' + D.fmt(g[i], 0) + ' m' : '')).addTo(lapis);
      });
    });
    L.circleMarker([asal[1], asal[0]], { radius: 7, color: '#fff', weight: 2.5, fillColor: W.tinta, fillOpacity: 1 })
      .bindTooltip('Titik awal prediksi, ' + waktuID(j.waktu)).addTo(lapis);

    if (sesuaikan) peta.fitBounds(batasJendela(j), { maxZoom: 16, padding: [36, 36] });
    telemetri(l, j, h);
    gambarGrafik(j, h);
  }

  // ------------------------------------------------------------------ galat, grafik, dan karakteristik
  function telemetri(l, j, h) {
    const n = Number(h);
    $('tel-horizon').textContent = label(h);
    $('tel-ket').replaceChildren('Lintasan ', D.el('span', { class: 'num', text: l.id }),
      ', titik awal ' + (keadaan.jendela + 1) + ' dari ' + l.jendela.length + '.');
    PELAKU.forEach((p) => {
      const g = galat(prediksiDari(j, p, h), j.asli, n);
      document.querySelector('[data-tel-ade="' + p + '"]').textContent = g ? D.fmt(g.ade, 0) : '-';
      document.querySelector('[data-tel-fde="' + p + '"]').textContent = g ? D.fmt(g.fde, 0) + ' m' : '-';
      const semua = l.jendela.map((x) => galat(prediksiDari(x, p, h), x.asli, n)).filter(Boolean);
      document.querySelector('[data-tel-rerata="' + p + '"]').textContent = semua.length
        ? D.fmt(semua.reduce((s, x) => s + x.ade, 0) / semua.length, 0) + ' m' : '-';
      const baris = document.querySelector('[data-tel-baris="' + p + '"]');
      if (baris) baris.classList.toggle('redam', !keadaan.lapis[p]);
    });
    $('tel-waktu').textContent = waktuID(j.waktu);
    $('tel-kondisi').textContent = j.bergerak ? 'Bergerak' : 'Nyaris diam';
    $('tel-pindah').textContent = D.fmt(j.pindah_m, 0) + ' m';
    $('tel-klaster-mds').textContent = (l.klaster || {}).mds_dtw ?? '-';
    $('tel-klaster-fda').textContent = (l.klaster || {}).fda_bfpca ?? '-';
    $('tel-n').textContent = D.fmt(l.jendela.length);
    $('tel-titik').textContent = D.ada(l.n_titik) ? D.fmt(l.n_titik) : '-';
    $('kanvas-jendela').textContent = (keadaan.jendela + 1) + ' dari ' + l.jendela.length + ', ' + waktuSingkat(j.waktu);
  }

  function gambarGrafik(j, h) {
    const n = Number(h);
    const menit = Array.from({ length: n }, (_, i) => i + 1);
    const set = PELAKU.map((p) => D.setGaris(p, namaPelaku(p), galatMenit(prediksiDari(j, p, h), j.asli, n), {
      hidden: !keadaan.lapis[p], pointRadius: n > 5 ? 3 : 4, borderWidth: p === 'cv' ? 1.8 : 2.2,
    }));
    if (grafik) {
      grafik.data.labels = menit;
      grafik.data.datasets = set;
      grafik.update('none');
      return;
    }
    grafik = D.grafik('grafik-galat-menit', {
      type: 'line',
      data: { labels: menit, datasets: set },
      options: {
        interaction: { mode: 'index', intersect: false },
        layout: { padding: { top: 4, right: 6 } },
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              title: (b) => 'Menit ke-' + b[0].label,
              label: (c) => ' ' + c.dataset.label + ': ' + D.fmt(c.parsed.y, 0) + ' m',
            },
          },
        },
        scales: {
          x: { title: { display: true, text: 'Menit setelah titik awal' }, grid: { display: false } },
          y: D.sumbu('Galat (m)', { desimal: 0 }),
        },
      },
    });
  }

  // ------------------------------------------------------------------ kendali
  function isiLintasan() {
    const select = $('kanvas-lintasan');
    select.replaceChildren(...contoh.lintasan.map((l, i) => {
      const bergerak = l.jendela.filter((j) => j.bergerak).length;
      return D.el('option', { value: String(i), text: l.id + ' (' + l.jendela.length + ' titik awal, ' + bergerak + ' bergerak)' });
    }));
    select.value = String(keadaan.lintasan);
  }
  function pilihLintasan(i) {
    keadaan.lintasan = i;
    const l = contoh.lintasan[i];
    const bergerak = l.jendela.findIndex((j) => j.bergerak);
    keadaan.jendela = bergerak >= 0 ? bergerak : 0;
    gambar(true);
  }

  async function muatKoridor(k) {
    keadaan.koridor = k;
    hentikan();
    if (!cache[k]) {
      try {
        const r = await fetch(data.url_contoh.replace('__koridor__', k), { headers: { Accept: 'application/json' } });
        cache[k] = r.ok ? await r.json() : null;
      } catch (galatMuat) { cache[k] = null; }
    }
    contoh = cache[k];
    buatPeta();
    if (!contoh || !(contoh.lintasan || []).length) {
      $('kanvas-jendela').textContent = 'Contoh belum tersedia untuk wilayah ini.';
      return;
    }
    keadaan.lintasan = 0;
    isiLintasan();
    pilihLintasan(0);
  }

  const tombolH = Array.from(document.querySelectorAll('[data-kanvas-h]'));
  function setH(i, sesuaikan) {
    keadaan.hIdx = Math.max(0, Math.min(HORIZON.length - 1, i));
    tombolH.forEach((t) => t.setAttribute('aria-pressed', String(Number(t.dataset.nilai) === keadaan.hIdx)));
    gambar(sesuaikan);
  }
  tombolH.forEach((t) => t.addEventListener('click', () => { hentikan(); setH(Number(t.dataset.nilai), false); }));

  const tombolPutar = document.querySelector('[data-putar]');
  const IKON_PUTAR = '<svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true"><path d="M4 2.5 L13 8 L4 13.5 Z" fill="currentColor"/></svg>';
  const IKON_JEDA = '<svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true"><path d="M4 2.5h3v11H4zM9 2.5h3v11H9z" fill="currentColor"/></svg>';
  function setTombolPutar(main) {
    if (!tombolPutar) return;
    tombolPutar.innerHTML = (main ? IKON_JEDA : IKON_PUTAR) + '<span>' + (main ? 'Jeda' : 'Putar') + '</span>';
    tombolPutar.setAttribute('aria-label', main ? 'Jeda pemutaran horizon' : 'Putar semua horizon berurutan');
  }
  function hentikan() {
    if (keadaan.putar) clearInterval(keadaan.putar);
    keadaan.putar = null;
    setTombolPutar(false);
  }
  function putar() {
    if (keadaan.putar) { hentikan(); return; }
    setTombolPutar(true);
    if (keadaan.hIdx >= HORIZON.length - 1) setH(0, false);
    keadaan.putar = setInterval(() => {
      if (keadaan.hIdx >= HORIZON.length - 1) { hentikan(); return; }
      setH(keadaan.hIdx + 1, false);
    }, D.kurangiGerak ? 2000 : 1200);
  }
  if (tombolPutar) tombolPutar.addEventListener('click', putar);

  $('kanvas-lintasan').addEventListener('change', (e) => { hentikan(); pilihLintasan(Number(e.target.value)); });
  document.querySelectorAll('[data-jendela]').forEach((t) => t.addEventListener('click', () => {
    if (!contoh) return;
    const l = contoh.lintasan[keadaan.lintasan];
    keadaan.jendela = (keadaan.jendela + Number(t.dataset.jendela) + l.jendela.length) % l.jendela.length;
    gambar(true);
  }));
  document.querySelectorAll('[data-lapis]').forEach((c) => c.addEventListener('change', () => {
    keadaan.lapis[c.dataset.lapis] = c.checked;
    gambar(false);
  }));
  D.pilihan('[data-kanvas-koridor]', (k) => muatKoridor(k));

  setH(keadaan.hIdx, false);
  muatKoridor(keadaan.koridor);
  let tunda = null;
  window.addEventListener('resize', () => { clearTimeout(tunda); tunda = setTimeout(() => peta && peta.invalidateSize(), 150); });
})();
