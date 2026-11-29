/*
 * Kanvas peta halaman Prediksi: lintasan uji riil dengan prediksi MDS-DTW, FDA-BFPCA, dan kecepatan
 * tetap untuk tiap horizon (model 1, 3, 5, 10 menit dari konteks yang sama), pemutar horizon, dan
 * laci telemetri galat. Data contoh dimuat per koridor dari /prediksi/contoh/{koridor}.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D && D.bacaData();
  const wadah = document.getElementById('peta-kanvas');
  if (!data || !wadah || !D.peta || !window.L) return;
  const L = window.L;
  const W = D.W;
  const $ = (id) => document.getElementById(id);
  const HORIZON = data.horizon || [];
  const label = (h) => (Number.isInteger(Number(h)) ? String(Number(h)) : String(h).replace('.', ',')) + ' menit';
  const GAYA = {
    asli: { color: W.asli, weight: 3.5, opacity: 0.95 },
    mds_dtw: { color: W.mds_dtw, weight: 3, dashArray: '9 6' },
    fda_bfpca: { color: W.fda_bfpca, weight: 3, dashArray: '2 6' },
    cv: { color: W.cv, weight: 2, dashArray: '10 4 2 4', opacity: 0.85 },
  };

  const keadaan = {
    koridor: data.koridor_awal, lintasan: 0, jendela: 0, hIdx: HORIZON.length - 1,
    lapis: { asli: true, mds_dtw: true, fda_bfpca: true, cv: false }, putar: null,
  };
  const cache = {};
  let peta = null;
  let lapis = null;
  let contoh = null;

  // ------------------------------------------------------------------ galat
  function jarakM(a, b) {
    const R = 6371000;
    const rad = Math.PI / 180;
    const p1 = a[1] * rad; const p2 = b[1] * rad;
    const dp = p2 - p1; const dl = (b[0] - a[0]) * rad;
    const h = Math.sin(dp / 2) ** 2 + Math.cos(p1) * Math.cos(p2) * Math.sin(dl / 2) ** 2;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
  }
  function galat(pred, asli, n) {
    if (!pred || !asli) return null;
    const g = [];
    for (let i = 0; i < n && i < pred.length && i < asli.length; i++) g.push(jarakM(pred[i], asli[i]));
    if (!g.length) return null;
    return { ade: g.reduce((s, v) => s + v, 0) / g.length, fde: g[g.length - 1] };
  }
  const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  /** "2026-08-08T13:54:00Z" -> "8 Agustus 2026, 13.54 UTC" */
  const waktuID = (iso) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso || '');
    return m ? Number(m[3]) + ' ' + BULAN[Number(m[2]) - 1] + ' ' + m[1] + ', ' + m[4] + '.' + m[5] + ' UTC' : (iso || '');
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

  function arahkan(j) {
    const lebar = wadah.clientWidth;
    const sempit = lebar < 980;
    const panel = $('panel-kendali');
    const opsi = sempit
      ? { paddingTopLeft: [24, panel && !panel.classList.contains('terlipat') ? panel.offsetHeight + 24 : 90], paddingBottomRight: [24, 170] }
      : { paddingTopLeft: [(panel ? panel.offsetWidth : 320) + 48, 40], paddingBottomRight: [lacaTerbuka() ? 360 : 70, 120] };
    peta.fitBounds(batasJendela(j), Object.assign({ maxZoom: 16 }, opsi));
  }
  const lacaTerbuka = () => { const l = $('laci-telemetri'); return l && !l.classList.contains('terlipat'); };

  function gambar(sesuaikan) {
    if (!contoh || !peta) return;
    lapis.clearLayers();
    const l = contoh.lintasan[keadaan.lintasan];
    if (!l) return;
    const j = l.jendela[keadaan.jendela];
    const h = HORIZON[keadaan.hIdx];
    const n = Number(h);
    const warnaKoridor = (data.koridor[keadaan.koridor] || {}).warna || W.tinta;

    L.polyline(D.peta.keLatLng(l.jalur), { color: warnaKoridor, weight: 1.5, opacity: 0.35, interactive: false }).addTo(lapis);
    L.polyline(D.peta.keLatLng(j.konteks), { color: W.konteks, weight: 4.5, opacity: 0.95, interactive: false })
      .bindTooltip('Konteks enam menit terakhir').addTo(lapis);
    const asal = j.konteks[j.konteks.length - 1];

    if (keadaan.lapis.asli) {
      const asli = j.asli.slice(0, n);
      L.polyline(D.peta.keLatLng([asal].concat(asli)), GAYA.asli).addTo(lapis);
      asli.forEach((p, i) => L.circleMarker([p[1], p[0]], { radius: i === asli.length - 1 ? 5.5 : 3, color: '#fff', weight: 1.5, fillColor: W.asli, fillOpacity: 1 })
        .bindTooltip('Posisi aktual, menit ke-' + (i + 1)).addTo(lapis));
    }
    ['cv', 'mds_dtw', 'fda_bfpca'].forEach((p) => {
      if (!keadaan.lapis[p]) return;
      const pred = prediksiDari(j, p, h);
      if (!pred || !pred.length) return;
      const nama = p === 'cv' ? 'Kecepatan tetap' : data.metode[p];
      L.polyline(D.peta.keLatLng([asal].concat(pred)), Object.assign({ lineCap: 'round', interactive: false }, GAYA[p])).addTo(lapis);
      const ujung = pred[pred.length - 1];
      const g = galat(pred, j.asli, n);
      L.circleMarker([ujung[1], ujung[0]], { radius: 6, color: GAYA[p].color, weight: 2.5, fillColor: '#fff', fillOpacity: 1 })
        .bindTooltip(nama + ', menit ke-' + pred.length + (g ? ', galat ' + D.fmt(g.fde, 0) + ' m' : '')).addTo(lapis);
    });
    L.circleMarker([asal[1], asal[0]], { radius: 7, color: '#fff', weight: 2.5, fillColor: W.tinta, fillOpacity: 1 })
      .bindTooltip('Titik awal prediksi, ' + waktuID(j.waktu)).addTo(lapis);

    if (sesuaikan) arahkan(j);
    telemetri(l, j, h);
  }

  // ------------------------------------------------------------------ telemetri
  function telemetri(l, j, h) {
    const n = Number(h);
    $('tel-horizon').textContent = label(h);
    $('tel-ket').replaceChildren('Lintasan ', D.el('span', { class: 'num', text: l.id }),
      ', jendela ' + (keadaan.jendela + 1) + ' dari ' + l.jendela.length + ' (' + (j.bergerak ? 'kapal bergerak' : 'kapal nyaris diam') + ').');
    ['mds_dtw', 'fda_bfpca', 'cv'].forEach((p) => {
      const g = galat(prediksiDari(j, p, h), j.asli, n);
      document.querySelector('[data-tel-ade="' + p + '"]').textContent = g ? D.fmt(g.ade, 0) : '-';
      document.querySelector('[data-tel-fde="' + p + '"]').textContent = g ? D.fmt(g.fde, 0) + ' m' : '-';
      const semua = l.jendela.map((x) => galat(prediksiDari(x, p, h), x.asli, n)).filter(Boolean);
      document.querySelector('[data-tel-rerata="' + p + '"]').textContent = semua.length
        ? D.fmt(semua.reduce((s, x) => s + x.ade, 0) / semua.length, 0) + ' m' : '-';
    });
    $('tel-klaster').textContent = (l.klaster || {}).mds_dtw + ' / ' + (l.klaster || {}).fda_bfpca;
    $('tel-pindah').textContent = D.fmt(j.pindah_m, 0) + ' m';
    $('tel-n').textContent = D.fmt(l.jendela.length);
    $('kanvas-jendela').textContent = 'Jendela ' + (keadaan.jendela + 1) + ' dari ' + l.jendela.length + ', ' + waktuID(j.waktu);
  }

  // ------------------------------------------------------------------ kendali
  function isiLintasan() {
    const select = $('kanvas-lintasan');
    select.replaceChildren(...contoh.lintasan.map((l, i) => {
      const bergerak = l.jendela.filter((j) => j.bergerak).length;
      return D.el('option', { value: String(i), text: l.id + ' (' + l.jendela.length + ' jendela, ' + bergerak + ' bergerak)' });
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
      $('kanvas-jendela').textContent = 'Contoh belum tersedia untuk koridor ini.';
      return;
    }
    keadaan.lintasan = 0;
    isiLintasan();
    pilihLintasan(0);
  }

  const geser = $('kanvas-horizon');
  const keluaran = $('kanvas-horizon-nilai');
  function setH(i, sesuaikan) {
    keadaan.hIdx = Math.max(0, Math.min(HORIZON.length - 1, i));
    geser.value = String(keadaan.hIdx);
    const lbl = label(HORIZON[keadaan.hIdx]);
    keluaran.textContent = lbl;
    geser.setAttribute('aria-valuetext', lbl);
    document.querySelectorAll('[data-skala]').forEach((s) => s.classList.toggle('aktif', Number(s.dataset.skala) === keadaan.hIdx));
    gambar(sesuaikan);
  }
  geser.addEventListener('input', () => { hentikan(); setH(Number(geser.value), false); });

  const tombolPutar = document.querySelector('[data-putar]');
  function hentikan() {
    if (keadaan.putar) clearInterval(keadaan.putar);
    keadaan.putar = null;
    if (tombolPutar) { tombolPutar.textContent = '▶'; tombolPutar.setAttribute('aria-label', 'Putar proyeksi'); }
  }
  function putar() {
    if (keadaan.putar) { hentikan(); return; }
    tombolPutar.textContent = '❚❚';
    tombolPutar.setAttribute('aria-label', 'Jeda proyeksi');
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

  // laci telemetri dan panel kendali yang bisa dilipat
  const tombolLaci = document.querySelector('[data-laci-tombol]');
  if (tombolLaci) {
    tombolLaci.addEventListener('click', () => {
      const laci = $('laci-telemetri');
      const buka = laci.classList.toggle('terlipat') === false;
      tombolLaci.setAttribute('aria-expanded', String(buka));
      tombolLaci.setAttribute('aria-label', buka ? 'Lipat telemetri' : 'Buka telemetri');
      tombolLaci.firstElementChild.textContent = buka ? '›' : '‹';
    });
  }
  const tombolLipat = document.querySelector('[data-lipat-kendali]');
  if (tombolLipat) {
    tombolLipat.addEventListener('click', () => {
      const panel = $('panel-kendali');
      const lipat = panel.classList.toggle('terlipat');
      tombolLipat.setAttribute('aria-expanded', String(!lipat));
      tombolLipat.textContent = lipat ? 'Buka' : 'Lipat';
    });
  }
  // di layar sempit, laci telemetri mulai terlipat agar peta terlihat
  if (window.matchMedia('(max-width: 980px)').matches) {
    if (tombolLaci) tombolLaci.click();
    if (tombolLipat) tombolLipat.click();        // panel kendali juga mulai terlipat agar peta terlihat
  }

  setH(keadaan.hIdx, false);
  muatKoridor(keadaan.koridor);
  let tunda = null;
  window.addEventListener('resize', () => { clearTimeout(tunda); tunda = setTimeout(() => peta && peta.invalidateSize(), 150); });
})();
