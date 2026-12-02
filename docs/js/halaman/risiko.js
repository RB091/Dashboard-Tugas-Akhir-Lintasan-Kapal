/*
 * Panel Risiko Tabrakan: peta Leaflet pasangan kapal, simulasi pergerakan, informasi titik pendekatan
 * terdekat (Closest Point of Approach), grafik jarak antarkapal, serta filter koridor dan pendekatan.
 *
 * Semua posisi, Distance to Closest Point of Approach, dan Time to Closest Point of Approach berasal dari
 * ekspor notebook (skenario_cpa). Skrip ini hanya menempatkan posisi di peta dan menginterpolasinya untuk animasi.
 *
 * Georeferensi: koordinat skenario adalah meter relatif terhadap titik tengah kedua kapal pada proyeksi
 * ke_meter notebook (equirectangular, R 6371000 m). Urutan sumber titik tengah:
 *   1. field pusat_lonlat (ekspor terbaru), tepat;
 *   2. field lokasi = koordinat mentah Kapal A pada titik pertama jendela, yang juga merupakan titik riwayat A
 *      terakhir bila letaknya segaris pada ruas menit pertama lintasan aktual A (uji silang dua skenario: selisih < 1 m);
 *   3. bila titik itu tidak ada di riwayat, lokasi disamakan dengan ruas menit pertama pada f = 0,75 (perkiraan).
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D && D.bacaData();
  if (!data || !window.L) return;
  const L = window.L;

  const R_BUMI = 6371000;
  const AMBANG = Number(data.ambang_m) || 500;
  const akar = getComputedStyle(document.documentElement);
  const css = (n, cadangan) => akar.getPropertyValue(n).trim() || cadangan;
  const WARNA = { A: css('--kapal-a', '#6a4ce2'), B: css('--kapal-b', '#e0702e'), cpa: css('--cpa', '#c62828'), asli: css('--asli', '#0f2740') };
  const PUTUS = { mds_dtw: '8 5', fda_bfpca: '2 5' };
  const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
  const $ = (id) => document.getElementById(id);
  const nama = (m) => (D.NAMA && D.NAMA[m]) || data.metode[m] || m;

  const keadaan = {
    koridor: Object.keys(data.koridor)[0],
    metode: Object.keys(data.metode)[0],
    indeks: 0, t: 0, putar: false, bingkai: null,
  };

  const waktuID = (iso) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso || '');
    return m ? Number(m[3]) + ' ' + BULAN[Number(m[2]) - 1] + ' ' + m[1] + ', pukul ' + m[4] + '.' + m[5] + ' Coordinated Universal Time' : (iso || '-');
  };
  const meter = (v) => (D.ada(v) ? D.fmt(v, 0) + ' m' : '-');
  const menit = (s) => (D.ada(s) ? D.fmt(s / 60, 1) + ' menit' : '-');
  const mmsi = (id) => String(id || '').split('_')[0] || '-';

  function skenario() {
    const k = data.koridor[keadaan.koridor] || {};
    return (k.skenario || [])[keadaan.indeks] || null;
  }
  function dt() { return Number((data.koridor[keadaan.koridor] || {}).dt_s) || 60; }

  /** Posisi pada waktu t (detik) dari deret titik per dt, interpolasi linear (seperti posisi_saat notebook). */
  function posisi(p, t) {
    if (!p || !p.length) return null;
    const u = Math.max(0, t) / dt();
    const k = Math.min(Math.floor(u), p.length - 2);
    if (k < 0) return p[0];
    const f = Math.min(u - k, 1);
    return [p[k][0] * (1 - f) + p[k + 1][0] * f, p[k][1] * (1 - f) + p[k + 1][1] * f];
  }
  const jarak = (a, b) => (a && b ? Math.hypot(a[0] - b[0], a[1] - b[1]) : null);

  /** Kurva jarak A dan B (seperti kurva_jarak notebook): 20 sampel per selang dt. */
  function kurvaJarak(pa, pb) {
    if (!pa || !pb) return [];
    const keluar = [];
    const n = Math.min(pa.length, pb.length) - 1;
    for (let k = 0; k < n; k++) {
      for (let j = 0; j < 20; j++) {
        const t = (k + j / 20) * dt();
        keluar.push([t, jarak(posisi(pa, t), posisi(pb, t))]);
      }
    }
    keluar.push([n * dt(), jarak(pa[n], pb[n])]);
    return keluar;
  }

  // ------------------------------------------------------------------ georeferensi skenario
  /** Mengembalikan { keLatLng(p meter) -> [lat, lon], dasar, galatMaks_m } untuk satu skenario. */
  function georeferensi(s) {
    if (Array.isArray(s.pusat_lonlat) && s.pusat_lonlat.length === 2) {
      const [lon0, lat0] = s.pusat_lonlat.map(Number);
      return {
        dasar: 'tepat',
        keLatLng: (p) => [lat0 + (p[1] / R_BUMI) * 180 / Math.PI, lon0 + (p[0] / (R_BUMI * Math.cos(lat0 * Math.PI / 180))) * 180 / Math.PI],
      };
    }
    const a0 = s.asli.A[0], a1 = s.asli.A[1] || s.asli.A[0];
    const v = [a1[0] - a0[0], a1[1] - a0[1]];
    const panjang = Math.hypot(v[0], v[1]);
    let jangkar = null;
    const riwayat = (s.riwayat && s.riwayat.A) || [];
    for (let i = riwayat.length - 1; i >= 0 && panjang > 0; i--) {
      const w = [riwayat[i][0] - a0[0], riwayat[i][1] - a0[1]];
      const f = (w[0] * v[0] + w[1] * v[1]) / (panjang * panjang);
      const tegak = Math.abs(w[0] * v[1] - w[1] * v[0]) / panjang;
      if (f >= -0.02 && f <= 1.02 && tegak < 3) { jangkar = riwayat[i]; break; }
    }
    const dasar = jangkar ? 'riwayat' : 'perkiraan';
    if (!jangkar) jangkar = [a0[0] + 0.75 * v[0], a0[1] + 0.75 * v[1]];
    const [lonA, latA] = (s.lokasi || [0, 0]).map(Number);
    const kos = Math.cos(latA * Math.PI / 180);
    return {
      dasar,
      galatMaks_m: dasar === 'perkiraan' ? 0.25 * panjang : 0,
      keLatLng: (p) => [
        latA + ((p[1] - jangkar[1]) / R_BUMI) * 180 / Math.PI,
        lonA + ((p[0] - jangkar[0]) / (R_BUMI * kos)) * 180 / Math.PI,
      ],
    };
  }

  // ------------------------------------------------------------------ peta
  const elPeta = $('peta-risiko');
  const peta = { obj: null, kendali: null, lapis: null, kapal: {}, geo: null, koridor: null };

  function buatPeta() {
    if (peta.koridor === keadaan.koridor && peta.obj) return;
    if (peta.obj) { peta.obj.remove(); peta.obj = null; }
    if (!D.peta) return;
    const k = data.koridor[keadaan.koridor] || {};
    const p = D.peta.buat(elPeta, { kunci: keadaan.koridor, koridor: k.peta || {} });
    peta.obj = p.peta;
    peta.kendali = p.kendali;
    peta.koridor = keadaan.koridor;
    peta.lapis = {
      riwayat: L.layerGroup().addTo(p.peta),
      aktual: L.layerGroup().addTo(p.peta),
      prediksi: L.layerGroup().addTo(p.peta),
      cpa: L.layerGroup().addTo(p.peta),
      kapal: L.layerGroup().addTo(p.peta),
    };
    if (p.kendali) {
      p.kendali.addOverlay(peta.lapis.riwayat, 'Riwayat sebelum waktu acuan');
      p.kendali.addOverlay(peta.lapis.aktual, 'Lintasan aktual');
      p.kendali.addOverlay(peta.lapis.prediksi, 'Lintasan prediksi');
      p.kendali.addOverlay(peta.lapis.cpa, 'Closest Point of Approach');
      p.kendali.addOverlay(peta.lapis.kapal, 'Posisi kapal saat simulasi');
    }
  }

  function ikonKapal(kode) {
    return L.divIcon({
      className: 'penanda-kapal-ais',
      html: '<span class="penanda-kapal-ais-isi" style="--k:' + WARNA[kode] + '"><svg viewBox="0 0 20 20" width="26" height="26" aria-hidden="true">'
        + '<path d="M3 3.5L18 10L3 16.5L7 10L3 3.5Z"/></svg><b>Kapal ' + kode + '</b></span>',
      iconSize: [26, 26], iconAnchor: [13, 13],
    });
  }

  function gambarAdegan() {
    const s = skenario();
    $('peta-risiko-kosong').hidden = Boolean(s);
    elPeta.hidden = !s;
    if (!s) { peta.geo = null; return; }
    buatPeta();
    if (!peta.obj) return;
    Object.values(peta.lapis).forEach((g) => g.clearLayers());
    peta.kapal = {};

    const geo = georeferensi(s);
    peta.geo = geo;
    const ll = (deret) => (deret || []).map(geo.keLatLng);
    const pred = s.prediksi[keadaan.metode] || {};

    ['A', 'B'].forEach((k) => {
      const w = WARNA[k];
      if (s.riwayat && s.riwayat[k] && s.riwayat[k].length > 1) {
        L.polyline(ll(s.riwayat[k]), { color: w, weight: 2, opacity: 0.45, interactive: false }).addTo(peta.lapis.riwayat);
      }
      L.polyline(ll(s.asli[k]), { color: w, weight: 3, opacity: 0.9 })
        .bindTooltip('Kapal ' + k + ', lintasan aktual ' + menit(dt() * (s.asli[k].length - 1)), { sticky: true })
        .addTo(peta.lapis.aktual);
      if (pred[k]) {
        L.polyline(ll(pred[k]), { color: w, weight: 3, dashArray: PUTUS[keadaan.metode], lineCap: 'round', opacity: 1 })
          .bindTooltip('Kapal ' + k + ', prediksi ' + nama(keadaan.metode), { sticky: true })
          .addTo(peta.lapis.prediksi);
        const ujung = geo.keLatLng(pred[k][pred[k].length - 1]);
        L.circleMarker(ujung, { radius: 4, color: w, weight: 2, fillColor: '#fff', fillOpacity: 1, interactive: false }).addTo(peta.lapis.prediksi);
      }
    });

    // titik pendekatan terdekat aktual (lingkaran berongga) dan prediksi (titik merah dengan ruas jarak terdekat)
    const cAsli = s.cpa.asli, cPred = s.cpa[keadaan.metode];
    if (cAsli && D.ada(cAsli.tcpa_s)) {
      const a = posisi(s.asli.A, cAsli.tcpa_s), b = posisi(s.asli.B, cAsli.tcpa_s);
      L.polyline([geo.keLatLng(a), geo.keLatLng(b)], { color: WARNA.asli, weight: 1.5, dashArray: '3 4', interactive: false }).addTo(peta.lapis.cpa);
      L.circleMarker(geo.keLatLng([(a[0] + b[0]) / 2, (a[1] + b[1]) / 2]), { radius: 7, color: WARNA.asli, weight: 2, fill: false })
        .bindTooltip('Closest Point of Approach aktual: jarak ' + meter(cAsli.dcpa_m) + ' pada menit ' + D.fmt(cAsli.tcpa_s / 60, 1))
        .addTo(peta.lapis.cpa);
    }
    if (cPred && D.ada(cPred.tcpa_s) && pred.A && pred.B) {
      const a = posisi(pred.A, cPred.tcpa_s), b = posisi(pred.B, cPred.tcpa_s);
      L.polyline([geo.keLatLng(a), geo.keLatLng(b)], { color: WARNA.cpa, weight: 2, interactive: false }).addTo(peta.lapis.cpa);
      L.circleMarker(geo.keLatLng([(a[0] + b[0]) / 2, (a[1] + b[1]) / 2]), { radius: 6, color: '#fff', weight: 2, fillColor: WARNA.cpa, fillOpacity: 1 })
        .bindTooltip('Closest Point of Approach prediksi: jarak ' + meter(cPred.dcpa_m) + ' pada menit ' + D.fmt(cPred.tcpa_s / 60, 1))
        .addTo(peta.lapis.cpa);
    }

    ['A', 'B'].forEach((k) => {
      const hampa = L.circleMarker([0, 0], { radius: 7, color: WARNA[k], weight: 2, fill: false, interactive: false }).addTo(peta.lapis.kapal);
      const penanda = L.marker([0, 0], { icon: ikonKapal(k), keyboard: false, title: 'Kapal ' + k + ', posisi menurut prediksi', zIndexOffset: 500 }).addTo(peta.lapis.kapal);
      peta.kapal[k] = { hampa, penanda };
    });

    // batas tampilan: lintasan masa depan (aktual dan kedua prediksi) agar interaksi kedua kapal terlihat jelas
    const semua = [].concat(s.asli.A, s.asli.B, ...Object.values(s.prediksi).flatMap((p) => [p.A || [], p.B || []])).map(geo.keLatLng);
    peta.obj.fitBounds(L.latLngBounds(semua).pad(0.18), { maxZoom: 14 });   // cukup lebar agar garis pantai terdekat ikut tampil

    const dasar = {
      tepat: 'Penempatan peta memakai koordinat titik tengah kedua kapal dari ekspor notebook.',
      riwayat: 'Penempatan peta memakai koordinat Automatic Identification System Kapal A pada awal jendela prediksi.',
      perkiraan: 'Penempatan peta diperkirakan dari koordinat Kapal A pada menit pertama, dengan pergeseran paling jauh sekitar '
        + D.fmt(geo.galatMaks_m || 0, 0) + ' m. Jarak antarkapal tidak terpengaruh.',
    };
    $('risiko-dasar-peta').textContent = dasar[geo.dasar];
    gambarKapal();
  }

  function gambarKapal() {
    const s = skenario();
    if (!s || !peta.geo || !peta.kapal.A) return;
    const pred = s.prediksi[keadaan.metode] || {};
    ['A', 'B'].forEach((k) => {
      const jalur = pred[k] || s.asli[k];
      const p = posisi(jalur, keadaan.t);
      const q = posisi(jalur, Math.min(keadaan.t + 20, (jalur.length - 1) * dt()));
      const asli = posisi(s.asli[k], keadaan.t);
      peta.kapal[k].hampa.setLatLng(peta.geo.keLatLng(asli));
      peta.kapal[k].penanda.setLatLng(peta.geo.keLatLng(p));
      // panah menunjuk arah gerak prediksi; sumbu x lokal ke timur, y ke utara
      let sudut = 0;
      if (q && (q[0] !== p[0] || q[1] !== p[1])) sudut = -Math.atan2(q[1] - p[1], q[0] - p[0]) * 180 / Math.PI;
      const svg = peta.kapal[k].penanda.getElement() && peta.kapal[k].penanda.getElement().querySelector('svg');
      if (svg) svg.style.transform = 'rotate(' + sudut.toFixed(1) + 'deg)';
    });
    const dPred = jarak(posisi(pred.A, keadaan.t), posisi(pred.B, keadaan.t));
    const dAsli = jarak(posisi(s.asli.A, keadaan.t), posisi(s.asli.B, keadaan.t));
    $('cpa-jarak-kini').textContent = 'prediksi ' + meter(dPred) + ', aktual ' + meter(dAsli);
    if (gambarGrafik.kursor) gambarGrafik.kursor();
  }

  // ------------------------------------------------------------------ informasi pasangan kapal dan status risiko
  function isiInfo() {
    const s = skenario();
    const n = nama(keadaan.metode);
    $('legenda-prediksi').textContent = 'Prediksi ' + n;
    $('legenda-prediksi').className = 'kunci ' + (keadaan.metode === 'fda_bfpca' ? 'kunci-titik' : 'kunci-putus');
    $('status-pred-ket').textContent = 'menurut prediksi ' + n;
    const kosong = ['kapal-a-mmsi', 'kapal-b-mmsi', 'kapal-klaster', 'kapal-waktu', 'kapal-jarak-awal', 'kapal-lokasi',
      'cpa-dcpa-asli', 'cpa-dcpa-pred', 'cpa-tcpa-asli', 'cpa-tcpa-pred', 'cpa-galat', 'cpa-jarak-kini', 'status-asli', 'status-pred'];
    if (!s) {
      kosong.forEach((id) => { $(id).textContent = '-'; $(id).className = ''; });
      return;
    }
    $('kapal-a-mmsi').textContent = mmsi(s.kapal_a);
    $('kapal-b-mmsi').textContent = mmsi(s.kapal_b);
    $('kapal-a-mmsi').title = 'Identitas lintasan ' + s.kapal_a;
    $('kapal-b-mmsi').title = 'Identitas lintasan ' + s.kapal_b;
    const kl = (s.klaster || {})[keadaan.metode] || [];
    $('kapal-klaster').textContent = kl.length === 2 ? kl[0] + ' dan ' + kl[1] : '-';
    $('kapal-waktu').textContent = waktuID(s.waktu_acuan);
    $('kapal-horizon').textContent = data.horizon || '-';
    $('kapal-jarak-awal').textContent = meter(s.jarak_awal_m);
    if (peta.geo) {
      const t = peta.geo.keLatLng([0, 0]);
      $('kapal-lokasi').textContent = D.lintangLengkap(t[0], 2) + ', ' + D.bujurLengkap(t[1], 2);
    }

    const a = s.cpa.asli, p = s.cpa[keadaan.metode] || {};
    $('cpa-dcpa-asli').textContent = meter(a.dcpa_m);
    $('cpa-dcpa-pred').textContent = meter(p.dcpa_m);
    // titik terdekat di ujung horizon: kapal masih saling mendekat pada menit terakhir (di_ujung dari cpa_lintasan)
    const ujung = (c) => (c && c.di_ujung ? ', di ujung horizon' : '');
    $('cpa-tcpa-asli').textContent = menit(a.tcpa_s) + ujung(a);
    $('cpa-tcpa-pred').textContent = menit(p.tcpa_s) + ujung(p);
    $('cpa-galat').textContent = (D.ada(p.dcpa_m) ? D.fmt(Math.abs(p.dcpa_m - a.dcpa_m), 1) + ' m' : '-') + ' dan '
      + (D.ada(p.tcpa_s) ? D.fmt(Math.abs(p.tcpa_s - a.tcpa_s), 0) + ' detik' : '-');
    const status = (id, dcpa) => {
      const ya = D.ada(dcpa) && dcpa < AMBANG;
      $(id).textContent = ya ? 'Berisiko' : 'Tidak berisiko';
      $(id).className = 'status-label ' + (ya ? 'teks-risiko' : 'teks-aman');
    };
    status('status-asli', a.dcpa_m);
    status('status-pred', p.dcpa_m);
  }

  // ------------------------------------------------------------------ grafik jarak antarkapal
  const NS = 'http://www.w3.org/2000/svg';
  const elSvg = (tag, atribut, induk) => {
    const e = document.createElementNS(NS, tag);
    Object.entries(atribut || {}).forEach(([k, v]) => e.setAttribute(k, v));
    if (induk) induk.append(e);
    return e;
  };
  const teksSvg = (induk, x, y, isi, atribut) => {
    const t = elSvg('text', Object.assign({ x, y }, atribut || {}), induk);
    t.textContent = isi;
    return t;
  };

  function gambarGrafik() {
    const svg = $('grafik-jarak');
    const s = skenario();
    svg.replaceChildren();
    gambarGrafik.kursor = null;
    gambarGrafik.deret = null;
    $('grafik-jarak-baca').textContent = '';
    if (!s) return;
    const W = 960, H = 260, kiri = 64, kanan = 20, atas = 16, bawah = 36;
    const deret = [
      { kunci: 'asli', label: 'Lintasan aktual', d: kurvaJarak(s.asli.A, s.asli.B), warna: WARNA.asli, putus: '', cpa: s.cpa.asli },
      ...Object.keys(data.metode).map((m) => ({
        kunci: m, label: 'Prediksi ' + nama(m), d: kurvaJarak((s.prediksi[m] || {}).A, (s.prediksi[m] || {}).B),
        warna: D.W[m], putus: m === 'fda_bfpca' ? '2 4' : '8 5', cpa: s.cpa[m],
      })),
    ];
    const tMaks = Math.max(...deret.flatMap((r) => r.d.map((p) => p[0])), dt());
    const dMaks = Math.max(...deret.flatMap((r) => r.d.map((p) => p[1])), AMBANG * 1.15);
    const langkahY = [100, 200, 250, 500, 1000, 2000].find((l) => dMaks / l <= 5) || 2000;
    const yMaks = Math.ceil(dMaks / langkahY) * langkahY;
    const x = (t) => kiri + (t / tMaks) * (W - kiri - kanan);
    const y = (v) => H - bawah - (v / yMaks) * (H - atas - bawah);

    for (let v = 0; v <= yMaks + 1e-6; v += langkahY) {
      elSvg('line', { x1: kiri, x2: W - kanan, y1: y(v), y2: y(v), stroke: D.W.garisHalus || '#edf1f5' }, svg);
      teksSvg(svg, kiri - 8, y(v) + 4, D.fmt(v, 0) + (v + langkahY > yMaks + 1e-6 ? ' m' : ''), { 'text-anchor': 'end', class: 'sumbu-grafik' });
    }
    for (let m = 0; m <= tMaks / 60 + 1e-6; m += 1) {
      teksSvg(svg, x(m * 60), H - bawah + 18, D.fmt(m, 0), { 'text-anchor': 'middle', class: 'sumbu-grafik' });
    }
    teksSvg(svg, W - kanan, H - 4, 'menit setelah waktu acuan', { 'text-anchor': 'end', class: 'sumbu-grafik' });
    const merah = css('--galat', '#c62828');
    elSvg('line', { x1: kiri, x2: W - kanan, y1: y(AMBANG), y2: y(AMBANG), stroke: merah, 'stroke-dasharray': '5 4', 'stroke-width': 1.2 }, svg);
    teksSvg(svg, W - kanan - 4, y(AMBANG) - 6, 'ambang risiko ' + D.fmt(AMBANG, 0) + ' m', { 'text-anchor': 'end', class: 'sumbu-grafik', fill: merah });

    deret.forEach((r) => {
      if (!r.d.length) return;
      const terpilih = r.kunci === 'asli' || r.kunci === keadaan.metode;
      elSvg('polyline', {
        points: r.d.map((p) => x(p[0]).toFixed(1) + ',' + y(p[1]).toFixed(1)).join(' '), fill: 'none', stroke: r.warna,
        'stroke-width': terpilih ? 2.4 : 1.4, 'stroke-dasharray': r.putus, opacity: terpilih ? 1 : 0.45, 'stroke-linecap': 'round',
      }, svg);
      if (r.cpa && D.ada(r.cpa.tcpa_s)) {
        const c = elSvg('circle', { cx: x(r.cpa.tcpa_s), cy: y(r.cpa.dcpa_m), r: terpilih ? 5 : 3.5, fill: r.kunci === 'asli' ? r.warna : '#fff', stroke: r.warna, 'stroke-width': 2, opacity: terpilih ? 1 : 0.6 }, svg);
        const judul = elSvg('title', {}, c);
        judul.textContent = r.label + ': Distance to Closest Point of Approach ' + meter(r.cpa.dcpa_m)
          + ', Time to Closest Point of Approach ' + menit(r.cpa.tcpa_s);
      }
    });
    const kursor = elSvg('line', { x1: x(0), x2: x(0), y1: atas, y2: H - bawah, stroke: D.W.aksen || '#0369a1', 'stroke-width': 1.2 }, svg);
    gambarGrafik.deret = deret;
    gambarGrafik.kursor = () => {
      const t = Math.min(keadaan.t, tMaks);
      const kx = x(t);
      kursor.setAttribute('x1', kx); kursor.setAttribute('x2', kx);
      const nilai = deret.filter((r) => r.d.length).map((r) => {
        const i = Math.min(Math.round((t / tMaks) * (r.d.length - 1)), r.d.length - 1);
        return r.label + ' ' + meter(r.d[i][1]);
      });
      // satu baris per deret agar mudah dipindai, tanpa titik dua
      $('grafik-jarak-baca').replaceChildren(
        D.el('span', { class: 'risiko-baca-waktu', text: 'Jarak pada menit ' + D.fmt(t / 60, 1) }),
        ...nilai.map((n) => D.el('span', { text: n })),
      );
    };
    gambarGrafik.kursor();

    // arahkan kursor atau sentuh grafik untuk menggeser waktu simulasi
    const geserDariPenunjuk = (e) => {
      const kotak = svg.getBoundingClientRect();
      const px = ((e.clientX - kotak.left) / kotak.width) * W;
      const t = ((px - kiri) / (W - kiri - kanan)) * tMaks;
      if (t < 0 || t > tMaks) return;
      hentikan();
      setT(t);
    };
    svg.onpointermove = geserDariPenunjuk;
    svg.onpointerdown = geserDariPenunjuk;
  }

  // ------------------------------------------------------------------ simulasi
  const geser = $('risiko-waktu');
  const tombolPutar = $('risiko-putar');
  function setT(t) {
    const s = skenario();
    const maks = s ? (s.asli.A.length - 1) * dt() : 600;
    geser.max = String(maks);
    keadaan.t = Math.max(0, Math.min(t, maks));
    geser.value = String(Math.round(keadaan.t));
    geser.setAttribute('aria-valuetext', D.fmt(keadaan.t, 0) + ' detik');
    $('risiko-waktu-teks').textContent = D.fmt(keadaan.t / 60, 1) + ' menit';
    gambarKapal();
  }
  function hentikan() {
    keadaan.putar = false;
    cancelAnimationFrame(keadaan.bingkai);
    tombolPutar.setAttribute('aria-label', 'Putar simulasi');
    tombolPutar.querySelector('path').setAttribute('d', 'M4 2.5 L13 8 L4 13.5 Z');
  }
  function putar() {
    if (Number(geser.value) >= Number(geser.max)) setT(0);
    keadaan.putar = true;
    tombolPutar.setAttribute('aria-label', 'Jeda simulasi');
    tombolPutar.querySelector('path').setAttribute('d', 'M4 2.5 H7 V13.5 H4 Z M9 2.5 H12 V13.5 H9 Z');
    let lalu = null;
    const langkah = (kini) => {
      if (!keadaan.putar) return;
      if (lalu !== null) setT(keadaan.t + ((kini - lalu) / 1000) * 50);   // 50 detik simulasi per detik
      lalu = kini;
      if (keadaan.t >= Number(geser.max)) { hentikan(); return; }
      keadaan.bingkai = requestAnimationFrame(langkah);
    };
    keadaan.bingkai = requestAnimationFrame(langkah);
  }
  tombolPutar.addEventListener('click', () => (keadaan.putar ? hentikan() : putar()));
  geser.addEventListener('input', () => { hentikan(); setT(Number(geser.value)); });

  // ------------------------------------------------------------------ filter dan pilihan skenario
  const pilih = $('risiko-skenario');
  function isiPilihan() {
    const daftar = (data.koridor[keadaan.koridor] || {}).skenario || [];
    pilih.replaceChildren(...daftar.map((s, i) => D.el('option', {
      value: String(i), text: 'Skenario ' + (i + 1) + ', ' + waktuID(s.waktu_acuan).replace(' Coordinated Universal Time', '') + (s.dari_notebook ? ', pilihan notebook' : ''),
    })));
    pilih.disabled = !daftar.length;
    keadaan.indeks = 0;
  }
  function segarkan() {
    document.querySelectorAll('[data-risiko-blok]').forEach((b) => { b.hidden = b.dataset.risikoBlok !== keadaan.koridor + '-' + keadaan.metode; });
    document.querySelectorAll('[data-risiko-koridor-blok]').forEach((b) => { b.hidden = b.dataset.risikoKoridorBlok !== keadaan.koridor; });
    $('risiko-keterangan').textContent = 'Menampilkan ' + data.koridor[keadaan.koridor].nama + ' dengan prediksi ' + nama(keadaan.metode) + '.';
    hentikan();
    gambarAdegan();
    gambarGrafik();
    isiInfo();
    setT(0);
  }
  pilih.addEventListener('change', () => { keadaan.indeks = Number(pilih.value) || 0; segarkan(); });
  D.pilihan('[data-risiko-koridor]', (k) => { keadaan.koridor = k; isiPilihan(); segarkan(); });
  D.pilihan('[data-risiko-metode]', (m) => { keadaan.metode = m; segarkan(); });

  isiPilihan();
  segarkan();
})();
