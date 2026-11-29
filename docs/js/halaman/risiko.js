/*
 * Panel Risiko Tabrakan: adegan dua kapal (SVG), simulasi pergerakan, informasi CPA, grafik jarak
 * antarkapal, dan filter koridor serta metode. Semua posisi, DCPA, dan TCPA berasal dari ekspor
 * notebook (skenario_cpa). Skrip ini hanya menggambar dan menginterpolasi posisi untuk animasi.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D && D.bacaData();
  if (!data) return;

  const NS = 'http://www.w3.org/2000/svg';
  const AMBANG = Number(data.ambang_m) || 500;
  const WARNA = { A: '#35d0df', B: '#f4a45d', cpa: '#f4b65e', grid: '#34516a', teks: '#a7c2d5', latar: '#0b2034' };
  const PUTUS = { mds_dtw: '6 4', fda_bfpca: '1.5 4' };
  const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];
  const $ = (id) => document.getElementById(id);

  const keadaan = {
    koridor: Object.keys(data.koridor)[0],
    metode: Object.keys(data.metode)[0],
    indeks: 0, t: 0, putar: false, bingkai: null,
  };

  const el = (tag, atribut, induk) => {
    const e = document.createElementNS(NS, tag);
    Object.entries(atribut || {}).forEach(([k, v]) => e.setAttribute(k, v));
    if (induk) induk.append(e);
    return e;
  };
  const teks = (induk, x, y, isi, atribut) => {
    const t = el('text', Object.assign({ x, y }, atribut || {}), induk);
    t.textContent = isi;
    return t;
  };
  const waktuID = (iso) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso || '');
    return m ? Number(m[3]) + ' ' + BULAN[Number(m[2]) - 1] + ' ' + m[1] + ', ' + m[4] + '.' + m[5] + ' UTC' : (iso || '');
  };
  const meter = (v) => (D.ada(v) ? D.fmt(v, 0) + ' m' : '-');
  const menit = (s) => (D.ada(s) ? D.fmt(s / 60, 1) + ' menit' : '-');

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

  // ------------------------------------------------------------------ adegan dua kapal
  function gambarAdegan() {
    const svg = $('adegan-cpa');
    const kosong = $('adegan-cpa-kosong');
    const s = skenario();
    svg.replaceChildren();
    svg.hidden = !s;
    kosong.hidden = Boolean(s);
    if (!s) return;

    const W = 640, H = 400, PAD = 46;
    const pred = s.prediksi[keadaan.metode] || {};
    // batas memakai lintasan masa depan (asli dan kedua prediksi) agar interaksi kedua kapal terlihat jelas
    // dan skala tidak berubah saat metode diganti; riwayat boleh terpotong di tepi adegan
    const semua = [].concat(s.asli.A, s.asli.B, ...Object.values(s.prediksi).flatMap((p) => [p.A, p.B]));
    const xs = semua.map((p) => p[0]), ys = semua.map((p) => p[1]);
    const mx = (Math.min(...xs) + Math.max(...xs)) / 2, my = (Math.min(...ys) + Math.max(...ys)) / 2;
    const rentang = Math.max(Math.max(...xs) - Math.min(...xs), Math.max(...ys) - Math.min(...ys), 200);
    const skala = Math.min((W - 2 * PAD) / Math.max(Math.max(...xs) - Math.min(...xs), 1), (H - 2 * PAD) / Math.max(Math.max(...ys) - Math.min(...ys), 1), (W - 2 * PAD) / 200);
    const px = (p) => [W / 2 + (p[0] - mx) * skala, H / 2 - (p[1] - my) * skala];
    const garis = (p) => p.map((q) => px(q).map((v) => v.toFixed(1)).join(',')).join(' ');

    el('rect', { width: W, height: H, fill: WARNA.latar }, svg);
    // grid nautika tipis dengan langkah meter yang bulat
    const langkah = [50, 100, 200, 250, 500, 1000, 2000, 5000].find((l) => l >= rentang / 6) || 5000;
    const g = el('g', { stroke: WARNA.grid, 'stroke-width': 0.6 }, svg);
    for (let x = Math.floor((mx - W / 2 / skala) / langkah) * langkah; x <= mx + W / 2 / skala; x += langkah) {
      const sx = px([x, 0])[0];
      el('line', { x1: sx, y1: 0, x2: sx, y2: H }, g);
    }
    for (let y = Math.floor((my - H / 2 / skala) / langkah) * langkah; y <= my + H / 2 / skala; y += langkah) {
      const sy = px([0, y])[1];
      el('line', { x1: 0, y1: sy, x2: W, y2: sy }, g);
    }

    ['A', 'B'].forEach((k) => {
      const w = WARNA[k];
      if (s.riwayat[k] && s.riwayat[k].length > 1) {
        el('polyline', { points: garis(s.riwayat[k]), fill: 'none', stroke: w, 'stroke-width': 1.4, opacity: 0.4 }, svg);
      }
      el('polyline', { points: garis(s.asli[k]), fill: 'none', stroke: w, 'stroke-width': 1.2, opacity: 0.45 }, svg);
      if (pred[k]) {
        el('polyline', { points: garis(pred[k]), fill: 'none', stroke: w, 'stroke-width': 2, 'stroke-dasharray': PUTUS[keadaan.metode], 'stroke-linecap': 'round' }, svg);
        const u = px(pred[k][pred[k].length - 1]);
        el('circle', { cx: u[0], cy: u[1], r: 3, fill: WARNA.latar, stroke: w, 'stroke-width': 1.5 }, svg);
      }
    });

    // titik CPA asli (lingkaran kecil putih) dan prediksi (lingkaran putus-putus dan garis DCPA)
    const cAsli = s.cpa.asli, cPred = s.cpa[keadaan.metode];
    if (cAsli) {
      const a = posisi(s.asli.A, cAsli.tcpa_s), b = posisi(s.asli.B, cAsli.tcpa_s);
      const m = px([(a[0] + b[0]) / 2, (a[1] + b[1]) / 2]);
      el('circle', { cx: m[0], cy: m[1], r: 4.5, fill: 'none', stroke: '#fff', 'stroke-width': 1.2, opacity: 0.8 }, svg);
      teks(svg, m[0] + 8, m[1] + 14, 'CPA aktual', { fill: '#e2edf5', 'font-size': 10 });
    }
    if (cPred && pred.A && pred.B) {
      const a = posisi(pred.A, cPred.tcpa_s), b = posisi(pred.B, cPred.tcpa_s);
      const pa = px(a), pb = px(b), m = px([(a[0] + b[0]) / 2, (a[1] + b[1]) / 2]);
      el('line', { x1: pa[0], y1: pa[1], x2: pb[0], y2: pb[1], stroke: WARNA.cpa, 'stroke-width': 1.5 }, svg);
      el('circle', { cx: m[0], cy: m[1], r: Math.max((cPred.dcpa_m * skala) / 2 + 8, 16), fill: 'none', stroke: WARNA.cpa, 'stroke-dasharray': '3 3', opacity: 0.9 }, svg);
      el('circle', { cx: m[0], cy: m[1], r: 3.5, fill: '#fff' }, svg);
      teks(svg, m[0] + 10, m[1] - 12, 'CPA', { fill: '#f7c477', 'font-size': 11, 'font-weight': 600 });
    }

    // kapal pada waktu simulasi: ikon kapal, penanda haluan, dan posisi asli (lingkaran berongga)
    const lapisKapal = el('g', { id: 'lapis-kapal' }, svg);
    teks(svg, 14, 22, 'Waktu acuan ' + waktuID(s.waktu_acuan), { fill: WARNA.teks, 'font-size': 11 });
    teks(svg, 14, H - 14, 'Grid ' + D.fmt(langkah, 0) + ' m. Lintasan prediksi relatif terhadap waktu acuan.', { fill: WARNA.teks, 'font-size': 10 });
    gambarAdegan.lapis = { lapisKapal, px, pred, s };
    gambarKapal();
  }

  function gambarKapal() {
    const L = gambarAdegan.lapis;
    if (!L || !L.s) return;
    const { lapisKapal, px, pred, s } = L;
    lapisKapal.replaceChildren();
    ['A', 'B'].forEach((k) => {
      const jalur = pred[k] || s.asli[k];
      const p = posisi(jalur, keadaan.t);
      const q = posisi(jalur, Math.min(keadaan.t + 20, (jalur.length - 1) * dt()));
      const asli = posisi(s.asli[k], keadaan.t);
      const [x, y] = px(p);
      const pa = px(asli);
      el('circle', { cx: pa[0], cy: pa[1], r: 5, fill: 'none', stroke: WARNA[k], 'stroke-width': 1.2, opacity: 0.9 }, lapisKapal);
      // penanda haluan AIS di depan kapal, searah gerak prediksi
      let sudut = 0;
      if (q && (q[0] !== p[0] || q[1] !== p[1])) sudut = Math.atan2(-(q[1] - p[1]), q[0] - p[0]) * 180 / Math.PI;
      const haluan = el('g', { transform: 'translate(' + x.toFixed(1) + ' ' + y.toFixed(1) + ') rotate(' + sudut.toFixed(1) + ')' }, lapisKapal);
      el('path', { d: 'M17 -5 L30 0 L17 5 L20 0 Z', fill: WARNA[k] }, haluan);
      const ikon = el('use', { href: '#ikon-kapal', x: (x - 13).toFixed(1), y: (y - 14).toFixed(1), width: 26, height: 26, fill: WARNA[k] }, lapisKapal);
      ikon.style.setProperty('--kapal-detail', WARNA.latar);
      // label di sisi berlawanan agar tidak bertumpuk saat kedua kapal berdekatan
      const [lx, ly, rata] = k === 'A' ? [x - 16, y + 26, 'end'] : [x + 16, y - 16, 'start'];
      teks(lapisKapal, lx, ly, 'Kapal ' + k, { fill: k === 'A' ? '#6ee5ed' : '#ffc38b', 'font-size': 10.5, 'font-weight': 600, 'text-anchor': rata });
    });
    const dPred = jarak(posisi(pred.A, keadaan.t), posisi(pred.B, keadaan.t));
    const dAsli = jarak(posisi(s.asli.A, keadaan.t), posisi(s.asli.B, keadaan.t));
    $('cpa-jarak-kini').textContent = meter(dPred) + ' (aktual ' + meter(dAsli) + ')';
    gambarGrafik.kursor && gambarGrafik.kursor();
  }

  // ------------------------------------------------------------------ informasi CPA dan status risiko
  function isiInfo() {
    const s = skenario();
    const nama = data.metode[keadaan.metode];
    $('cpa-dcpa-label').textContent = 'DCPA prediksi ' + nama;
    $('cpa-tcpa-label').textContent = 'TCPA prediksi ' + nama;
    $('legenda-prediksi').textContent = 'Prediksi ' + nama;
    $('legenda-prediksi').className = 'kunci ' + (keadaan.metode === 'fda_bfpca' ? 'kunci-titik' : 'kunci-putus');
    $('status-pred-ket').textContent = 'menurut prediksi ' + nama;
    if (!s) {
      ['cpa-dcpa-asli', 'cpa-dcpa-pred', 'cpa-tcpa-asli', 'cpa-tcpa-pred', 'cpa-galat', 'cpa-jarak-kini', 'status-asli', 'status-pred']
        .forEach((id) => { $(id).textContent = '-'; $(id).className = ''; });
      $('risiko-kapal').textContent = 'Skenario pasangan kapal belum tersedia untuk koridor ini.';
      return;
    }
    const a = s.cpa.asli, p = s.cpa[keadaan.metode] || {};
    $('cpa-dcpa-asli').textContent = meter(a.dcpa_m);
    $('cpa-dcpa-pred').textContent = meter(p.dcpa_m);
    // CPA di ujung horizon: kapal masih saling mendekat pada menit terakhir (di_ujung dari cpa_lintasan)
    const ujung = (c) => (c && c.di_ujung ? ', ujung horizon' : '');
    $('cpa-tcpa-asli').textContent = menit(a.tcpa_s) + ujung(a);
    $('cpa-tcpa-pred').textContent = menit(p.tcpa_s) + ujung(p);
    $('cpa-galat').textContent = (D.ada(p.dcpa_m) ? D.fmt(Math.abs(p.dcpa_m - a.dcpa_m), 1) + ' m' : '-') + ', '
      + (D.ada(p.tcpa_s) ? D.fmt(Math.abs(p.tcpa_s - a.tcpa_s), 0) + ' detik' : '-');
    const status = (id, dcpa) => {
      const ya = D.ada(dcpa) && dcpa < AMBANG;
      $(id).textContent = ya ? 'Berisiko' : 'Tidak berisiko';
      $(id).className = ya ? 'teks-risiko' : 'teks-aman';
    };
    status('status-asli', a.dcpa_m);
    status('status-pred', p.dcpa_m);
    const kl = (s.klaster || {})[keadaan.metode] || [];
    $('risiko-kapal').replaceChildren(
      'Kapal A ', D.el('span', { class: 'num', text: s.kapal_a }), kl[0] !== undefined ? ' (klaster ' + kl[0] + ')' : '',
      ' dan Kapal B ', D.el('span', { class: 'num', text: s.kapal_b }), kl[1] !== undefined ? ' (klaster ' + kl[1] + ')' : '',
      '. Jarak awal ' + meter(s.jarak_awal_m) + '.',
    );
  }

  // ------------------------------------------------------------------ grafik jarak antarkapal
  function gambarGrafik() {
    const svg = $('grafik-jarak');
    const s = skenario();
    svg.replaceChildren();
    gambarGrafik.kursor = null;
    if (!s) return;
    const W = 960, H = 260, kiri = 64, kanan = 20, atas = 16, bawah = 36;
    const deret = [
      { kunci: 'asli', d: kurvaJarak(s.asli.A, s.asli.B), warna: D.W.tinta, putus: '', cpa: s.cpa.asli },
      ...Object.keys(data.metode).map((m) => ({
        kunci: m, d: kurvaJarak((s.prediksi[m] || {}).A, (s.prediksi[m] || {}).B),
        warna: D.W[m], putus: m === 'fda_bfpca' ? '2 3' : '7 4', cpa: s.cpa[m],
      })),
    ];
    const tMaks = Math.max(...deret.flatMap((r) => r.d.map((p) => p[0])), dt());
    const dMaks = Math.max(...deret.flatMap((r) => r.d.map((p) => p[1])), AMBANG * 1.15);
    const langkahY = [100, 200, 250, 500, 1000, 2000].find((l) => dMaks / l <= 5) || 2000;
    const yMaks = Math.ceil(dMaks / langkahY) * langkahY;
    const x = (t) => kiri + (t / tMaks) * (W - kiri - kanan);
    const y = (v) => H - bawah - (v / yMaks) * (H - atas - bawah);

    for (let v = 0; v <= yMaks + 1e-6; v += langkahY) {
      el('line', { x1: kiri, x2: W - kanan, y1: y(v), y2: y(v), stroke: D.W.garisHalus || '#e2edf5' }, svg);
      teks(svg, kiri - 8, y(v) + 4, D.fmt(v, 0) + (v + langkahY > yMaks + 1e-6 ? ' m' : ''), { 'text-anchor': 'end', class: 'sumbu-grafik' });
    }
    for (let m = 0; m <= tMaks / 60 + 1e-6; m += 1) {
      teks(svg, x(m * 60), H - bawah + 18, D.fmt(m, 0), { 'text-anchor': 'middle', class: 'sumbu-grafik' });
    }
    teks(svg, W - kanan, H - 4, 'menit setelah waktu acuan', { 'text-anchor': 'end', class: 'sumbu-grafik' });
    el('line', { x1: kiri, x2: W - kanan, y1: y(AMBANG), y2: y(AMBANG), stroke: D.W.galat || '#b3261e', 'stroke-dasharray': '5 4', 'stroke-width': 1.2 }, svg);
    teks(svg, W - kanan - 4, y(AMBANG) - 6, 'ambang ' + D.fmt(AMBANG, 0) + ' m', { 'text-anchor': 'end', class: 'sumbu-grafik', fill: '#b3261e' });

    deret.forEach((r) => {
      if (!r.d.length) return;
      const terpilih = r.kunci === 'asli' || r.kunci === keadaan.metode;
      el('polyline', {
        points: r.d.map((p) => x(p[0]).toFixed(1) + ',' + y(p[1]).toFixed(1)).join(' '), fill: 'none', stroke: r.warna,
        'stroke-width': terpilih ? 2.4 : 1.4, 'stroke-dasharray': r.putus, opacity: terpilih ? 1 : 0.5, 'stroke-linecap': 'round',
      }, svg);
      if (r.cpa && D.ada(r.cpa.tcpa_s)) {
        const c = el('circle', { cx: x(r.cpa.tcpa_s), cy: y(r.cpa.dcpa_m), r: terpilih ? 4.5 : 3, fill: r.kunci === 'asli' ? r.warna : '#fff', stroke: r.warna, 'stroke-width': 1.8, opacity: terpilih ? 1 : 0.6 }, svg);
        const judul = el('title', {}, c);
        judul.textContent = (r.kunci === 'asli' ? 'Aktual' : data.metode[r.kunci]) + ': DCPA ' + meter(r.cpa.dcpa_m) + ', TCPA ' + menit(r.cpa.tcpa_s);
      }
    });
    const kursor = el('line', { x1: x(0), x2: x(0), y1: atas, y2: H - bawah, stroke: D.W.aksen || '#0284c7', 'stroke-width': 1.2 }, svg);
    gambarGrafik.kursor = () => {
      const kx = x(Math.min(keadaan.t, tMaks));
      kursor.setAttribute('x1', kx); kursor.setAttribute('x2', kx);
    };
    gambarGrafik.kursor();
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
      value: String(i), text: (i + 1) + '. ' + waktuID(s.waktu_acuan) + (s.dari_notebook ? ', skenario utama' : ''),
    })));
    pilih.disabled = !daftar.length;
    keadaan.indeks = 0;
  }
  function segarkan() {
    document.querySelectorAll('[data-risiko-blok]').forEach((b) => { b.hidden = b.dataset.risikoBlok !== keadaan.koridor + '-' + keadaan.metode; });
    document.querySelectorAll('[data-risiko-koridor-blok]').forEach((b) => { b.hidden = b.dataset.risikoKoridorBlok !== keadaan.koridor; });
    $('risiko-keterangan').textContent = data.koridor[keadaan.koridor].nama + ', prediksi ' + data.metode[keadaan.metode] + '.';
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
