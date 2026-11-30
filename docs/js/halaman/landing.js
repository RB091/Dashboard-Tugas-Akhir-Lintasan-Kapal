/*
 * Beranda bertema laut: kartu perbandingan dengan peta lintasan uji riil dan proyeksi MSIFE di atas
 * peta dasar Esri (koridor dan horizon bisa diatur), kotak ADE kedua pendekatan, kurva mini ADE menurut horizon,
 * navbar kaca yang berubah terang setelah hero, serta alur riset (scrollytelling) yang berganti
 * adegan mengikuti gulir atau klik tahap.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D && D.bacaData();
  if (!data) return;
  const label = (h) => (Number.isInteger(Number(h)) ? String(Number(h)) : String(h).replace('.', ',')) + ' menit';
  const kunciH = (h) => String(Number(h));
  const NS = 'http://www.w3.org/2000/svg';

  // Peta dasar kartu utama: Esri World Dark Gray Base (geografi aktual, tanpa label ramai). Esri Ocean
  // tidak dipakai karena di Selat Sunda dan Selat Madura datanya hanya sampai zoom 10, sedangkan peta
  // ini berada di sekitar zoom 12 ("Map data not yet available"). Warna navy berasal dari filter CSS
  // .peta-dasar-esri di laut.css, jadi bentuk dan posisi garis pantai tidak berubah.
  const PETA_DASAR = {
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}',
    atribusi: 'Powered by <a href="https://www.esri.com/" rel="noopener">Esri</a> | Esri, HERE, Garmin, &copy; OpenStreetMap contributors, and the GIS user community',
    zoomAsli: 16,
  };
  // Warna peta gelap di kartu utama (sama dengan swatch legenda di Blade).
  const PETA = {
    laut: '#0e2440', darat: '#17345a', tepi: '#2a4e78',
    jejak: '#7da7c9', riil: '#e0f2fe', kapal: '#22d3ee',
    metode: { mds_dtw: { warna: '#38bdf8', putus: '9 7' }, fda_bfpca: { warna: '#5eead4', putus: '2 7' } },
  };
  // Warna kurva mini di panel terang: biru maritim (MDS-DTW) dan sea teal (FDA-BFPCA).
  const KURVA = { mds: '#1f4e79', fda: '#0f766e' };

  const keadaan = { koridor: Object.keys(data.koridor)[0], h: data.horizon[data.horizon.length - 1] };

  // ------------------------------------------------------------------ kotak ADE dan kurva mini
  function ambilAde(k, h) { return ((data.koridor[k] || {}).ade || {})[kunciH(h)] || {}; }

  function perbaruiMetrik() {
    const ade = ambilAde(keadaan.koridor, keadaan.h);
    const isi = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = D.ada(v) ? D.fmt(v, 3) : '-'; };
    isi('hero-ade-mds', ade.mds);
    isi('hero-ade-fda', ade.fda);
    const fdaUnggul = D.ada(ade.mds) && D.ada(ade.fda) && ade.fda < ade.mds;
    const mdsUnggul = D.ada(ade.mds) && D.ada(ade.fda) && ade.mds < ade.fda;
    document.querySelectorAll('[data-hero-metrik]').forEach((el) => {
      el.classList.toggle('unggul', el.dataset.heroMetrik === 'fda' ? fdaUnggul : mdsUnggul);
    });
    const ket = document.getElementById('hero-ade');
    if (ket) {
      ket.replaceChildren();
      if (D.ada(ade.mds) && D.ada(ade.fda)) {
        ket.append('ADE kapal bergerak pada uji berpasangan ' + label(keadaan.h) + ' di ' + data.koridor[keadaan.koridor].nama + '. Galat ',
          D.el('strong', { text: fdaUnggul ? data.metode.fda_bfpca : data.metode.mds_dtw }), ' lebih rendah.');
      } else {
        ket.textContent = 'Uji berpasangan ' + label(keadaan.h) + ' belum tersedia untuk koridor ini.';
      }
    }
    gambarKurva();
  }

  function gambarKurva() {
    const svg = document.getElementById('hero-kurva');
    if (!svg) return;
    // lebar viewBox = lebar piksel agar teks sumbu tetap 10 px di layar mana pun
    const W = Math.max(240, Math.round(svg.getBoundingClientRect().width || 320)), H = 128, kiri = 34, kanan = 12, atas = 10, bawah = 22;
    svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
    const deret = data.horizon.map((h) => Object.assign({ h: Number(h) }, ambilAde(keadaan.koridor, h)));
    const nilai = deret.flatMap((d) => [d.mds, d.fda]).filter(D.ada);
    svg.replaceChildren();
    if (!nilai.length) return;
    const maksY = Math.max(0.1, Math.ceil(Math.max(...nilai) * 10) / 10);   // sumbu bulat: 0,1 / 0,2 / 0,4 ...
    const maksX = Math.max(...deret.map((d) => d.h));
    const x = (h) => kiri + (h / maksX) * (W - kiri - kanan);
    const y = (v) => H - bawah - (v / maksY) * (H - atas - bawah);
    const el = (tag, at) => { const e = document.createElementNS(NS, tag); Object.entries(at).forEach(([k, v]) => e.setAttribute(k, v)); return e; };

    [0, maksY / 2, maksY].forEach((v) => {
      svg.append(el('line', { x1: kiri, x2: W - kanan, y1: y(v), y2: y(v), stroke: '#e2edf5' }));
      const t = el('text', { x: kiri - 6, y: y(v) + 3.5, 'text-anchor': 'end' });
      t.textContent = D.fmt(v, 2);
      svg.append(t);
    });
    deret.forEach((d) => {
      const t = el('text', { x: x(d.h), y: H - 6, 'text-anchor': 'middle' });
      t.textContent = D.fmt(d.h, 0);
      svg.append(t);
    });
    // penanda horizon terpilih
    const hx = x(Number(keadaan.h));
    svg.append(el('line', { x1: hx, x2: hx, y1: atas, y2: H - bawah, stroke: '#bae6fd', 'stroke-dasharray': '3 3' }));

    [['fda', KURVA.fda], ['mds', KURVA.mds]].forEach(([m, warna]) => {
      const titik = deret.filter((d) => D.ada(d[m]));
      if (!titik.length) return;
      const garis = titik.map((d) => x(d.h).toFixed(1) + ',' + y(d[m]).toFixed(1)).join(' ');
      if (m === 'fda') {
        const bidang = x(titik[0].h).toFixed(1) + ',' + y(0) + ' ' + garis + ' ' + x(titik[titik.length - 1].h).toFixed(1) + ',' + y(0);
        svg.append(el('polygon', { points: bidang, fill: warna, 'fill-opacity': 0.08 }));
      }
      svg.append(el('polyline', { points: garis, fill: 'none', stroke: warna, 'stroke-width': 2, 'stroke-linejoin': 'round' }));
      titik.forEach((d) => {
        const pilih = d.h === Number(keadaan.h);
        const c = el('circle', { cx: x(d.h), cy: y(d[m]), r: pilih ? 4 : 2.6, fill: pilih ? warna : '#fff', stroke: warna, 'stroke-width': 1.6 });
        const judul = el('title', {});
        judul.textContent = data.metode[m === 'mds' ? 'mds_dtw' : 'fda_bfpca'] + ', ' + label(d.h) + ': ' + D.fmt(d[m], 3) + ' km';
        c.append(judul);
        svg.append(c);
      });
    });
  }

  // ------------------------------------------------------------------ peta di kartu utama
  const wadah = document.getElementById('peta-hero');
  const L = window.L;
  let gambarProyeksi = () => {};
  if (wadah && L) {
    const peta = L.map(wadah, {
      zoomControl: false, dragging: false, scrollWheelZoom: false, doubleClickZoom: false, boxZoom: false,
      keyboard: false, touchZoom: false, attributionControl: true, zoomSnap: 0.1, inertia: false, preferCanvas: false,
    });
    peta.attributionControl.setPrefix(false);

    // Peta dasar daring. Tile hanya dimuat untuk area yang terlihat; tidak ada tile tambahan saat animasi
    // zoom (updateWhenZooming: false) dan penyangga tile di luar layar dibuat minimum (keepBuffer: 1).
    const petaDasar = L.tileLayer(PETA_DASAR.url, {
      attribution: PETA_DASAR.atribusi, maxNativeZoom: PETA_DASAR.zoomAsli, maxZoom: 18,
      className: 'peta-dasar-esri', updateWhenZooming: false, keepBuffer: 1,
    }).addTo(peta);

    // Cadangan luring: garis pantai Natural Earth (public/geo) bila tile Esri gagal dimuat atau perangkat
    // sedang luring. Overlay lintasan berupa vektor, jadi tetap tampil selama atau tanpa peta dasar.
    const dasar = (document.querySelector('meta[name="dasar-aset"]') || {}).content || '';
    const darat = L.geoJSON(null, {
      interactive: false, attribution: 'Garis pantai Natural Earth',
      style: { fillColor: PETA.darat, fillOpacity: 1, color: PETA.tepi, weight: 1 },
    });
    let tileMuat = 0, tileGagal = 0, cadanganAktif = false;
    function aktifkanCadangan() {
      if (cadanganAktif) return;
      cadanganAktif = true;
      wadah.dataset.petaDasar = 'cadangan';
      darat.addTo(peta);
      Object.keys(data.koridor).forEach((k) => {
        fetch(dasar + '/geo/darat_' + k + '.geojson').then((r) => (r.ok ? r.json() : null))
          .then((g) => { if (g) { darat.addData(g); darat.bringToBack(); } }).catch(() => {});
      });
    }
    petaDasar.on('tileload', () => { tileMuat++; });
    petaDasar.on('tileerror', () => { tileGagal++; if (!tileMuat && tileGagal >= 2) aktifkanCadangan(); });
    if (navigator.onLine === false) aktifkanCadangan();
    setTimeout(() => { if (!tileMuat) aktifkanCadangan(); }, 8000);

    const lapisKoridor = L.layerGroup().addTo(peta);
    const lapisProyeksi = L.layerGroup().addTo(peta);

    function batasKoridor(k) {
      const K = data.koridor[k];
      const titik = [];
      // fokus pada konteks dan masa depan kapal contoh, agar proyeksi beberapa kilometer tetap terlihat
      (K.kapal || []).forEach((s) => titik.push(...D.peta.keLatLng(s.konteks), ...D.peta.keLatLng(s.asli)));
      const b = K.peta && K.peta.bbox;
      if (!titik.length && b) titik.push([b.lat_min, b.lon_min], [b.lat_max, b.lon_max]);
      return titik.length ? L.latLngBounds(titik) : null;
    }

    function arahkan(animasi) {
      const batas = batasKoridor(keadaan.koridor);
      if (!batas) { peta.setView([-6.5, 109], 7); return; }
      const legendaMelayang = wadah.clientWidth > 600;
      const opsi = { paddingTopLeft: [36, 70], paddingBottomRight: [36, legendaMelayang ? 84 : 28] };
      if (animasi && !D.kurangiGerak) peta.flyToBounds(batas, Object.assign({ duration: 1.1 }, opsi));
      else peta.fitBounds(batas, opsi);
    }

    function gambarJejak(garis, tunda) {
      const el = garis.getElement && garis.getElement();
      if (!el || D.kurangiGerak || !el.getTotalLength) return;
      const panjang = Math.ceil(el.getTotalLength());
      el.style.setProperty('--panjang', panjang);
      el.style.animationDelay = (tunda || 0) + 'ms';
      el.classList.add('jejak-gambar');
    }

    function gambarKoridor() {
      lapisKoridor.clearLayers();
      const K = data.koridor[keadaan.koridor];
      (K.jejak || []).forEach((j) => {
        L.polyline(D.peta.keLatLng(j), { color: PETA.jejak, weight: 1, opacity: 0.22, interactive: false }).addTo(lapisKoridor);
      });
      (K.kapal || []).forEach((s, i) => {
        const jalur = L.polyline(D.peta.keLatLng(s.jalur), { color: PETA.riil, weight: 2, opacity: 0.45, interactive: false, lineCap: 'round' }).addTo(lapisKoridor);
        gambarJejak(jalur, i * 260);
        L.polyline(D.peta.keLatLng(s.konteks), { color: PETA.riil, weight: 4, opacity: 1, interactive: false, lineCap: 'round' }).addTo(lapisKoridor);
      });
      gambarProyeksi();
    }

    gambarProyeksi = function () {
      lapisProyeksi.clearLayers();
      const K = data.koridor[keadaan.koridor];
      const lbl = label(keadaan.h);
      const n = Number(keadaan.h);
      (K.kapal || []).forEach((s) => {
        const asal = s.konteks[s.konteks.length - 1];
        const asli = (s.asli || []).slice(0, n);
        L.polyline(D.peta.keLatLng([asal].concat(asli)), { color: PETA.riil, weight: 1.6, opacity: 0.6, interactive: false }).addTo(lapisProyeksi);
        Object.entries(PETA.metode).forEach(([m, gaya]) => {
          const pred = ((s.prediksi || {})[m] || {})[lbl];
          if (!pred) return;
          L.polyline(D.peta.keLatLng([asal].concat(pred)), {
            color: gaya.warna, weight: 3, opacity: 0.95, dashArray: gaya.putus, lineCap: 'round', interactive: false,
            className: D.kurangiGerak ? '' : 'proyeksi-alir',
          }).addTo(lapisProyeksi);
          const ujung = pred[pred.length - 1];
          L.circleMarker([ujung[1], ujung[0]], { radius: 3.5, color: gaya.warna, weight: 2, fillColor: PETA.laut, fillOpacity: 1, interactive: false }).addTo(lapisProyeksi);
        });
        L.circleMarker([asal[1], asal[0]], { radius: 7, color: PETA.kapal, weight: 2, fill: false, interactive: false, className: D.kurangiGerak ? '' : 'kapal-denyut' }).addTo(lapisProyeksi);
        L.circleMarker([asal[1], asal[0]], { radius: 5.5, color: '#fff', weight: 2, fillColor: PETA.kapal, fillOpacity: 1, interactive: false }).addTo(lapisProyeksi).bringToFront();
      });
    };

    D.pilihan('[data-hero-koridor]', (k) => { keadaan.koridor = k; gambarKoridor(); arahkan(true); perbaruiMetrik(); });
    arahkan(false);
    gambarKoridor();
    let tunda = null;
    window.addEventListener('resize', () => { clearTimeout(tunda); tunda = setTimeout(() => { peta.invalidateSize(); arahkan(false); }, 150); });
  } else {
    D.pilihan('[data-hero-koridor]', (k) => { keadaan.koridor = k; perbaruiMetrik(); });
  }

  // ------------------------------------------------------------------ slider horizon
  const geser = document.getElementById('hero-horizon');
  const keluaranH = document.getElementById('hero-horizon-nilai');
  function setH() {
    keadaan.h = data.horizon[Number(geser.value)];
    keluaranH.textContent = label(keadaan.h);
    geser.setAttribute('aria-valuetext', label(keadaan.h));
    const maks = Number(geser.max) || 1;
    geser.style.setProperty('--isi', (Number(geser.value) / maks) * 100 + '%');
    document.querySelectorAll('[data-skala]').forEach((s) => s.classList.toggle('aktif', s.dataset.skala === geser.value));
    gambarProyeksi();
    perbaruiMetrik();
  }
  if (geser) { geser.addEventListener('input', setH); setH(); } else { perbaruiMetrik(); }
  let tundaKurva = null;
  window.addEventListener('resize', () => { clearTimeout(tundaKurva); tundaKurva = setTimeout(gambarKurva, 150); });

  // ------------------------------------------------------------------ navbar kaca: gelap di atas hero, terang sesudahnya
  const atas = document.querySelector('.atas');
  const hero = document.querySelector('[data-hero-latar]');
  if (atas && hero && 'IntersectionObserver' in window) {
    const tinggiNav = () => Math.round(atas.getBoundingClientRect().bottom);
    let pengamatNav = null;
    const pasang = () => {
      if (pengamatNav) pengamatNav.disconnect();
      pengamatNav = new IntersectionObserver(([e]) => atas.classList.toggle('atas-terang', !e.isIntersecting),
        { rootMargin: '-' + tinggiNav() + 'px 0px 0px 0px', threshold: 0 });
      pengamatNav.observe(hero);
    };
    pasang();
    let tundaNav = null;
    window.addEventListener('resize', () => { clearTimeout(tundaNav); tundaNav = setTimeout(pasang, 200); });
  }

  // ------------------------------------------------------------------ alur riset (scrollytelling dan klik tahap)
  const alur = document.querySelector('[data-alur]');
  if (alur) {
    const babak = Array.from(alur.querySelectorAll('[data-babak]'));
    const adegan = Array.from(alur.querySelectorAll('[data-adegan]'));
    const tab = Array.from(alur.querySelectorAll('.laut-panggung-tab [data-babak-ke]'));
    const noKepala = alur.querySelector('[data-panggung-no]');
    const judulKepala = alur.querySelector('[data-panggung-judul]');

    function aktifkan(no) {
      babak.forEach((b) => b.classList.toggle('aktif', b.dataset.babak === no));
      adegan.forEach((a) => {
        const ya = a.dataset.adegan === no;
        a.classList.toggle('aktif', ya);
        a.setAttribute('aria-hidden', String(!ya));
        if (ya && judulKepala) {
          const cap = a.querySelector('figcaption');
          judulKepala.textContent = cap ? cap.textContent.trim() : '';
        }
      });
      tab.forEach((t) => t.setAttribute('aria-pressed', String(t.dataset.babakKe === no)));
      if (noKepala) noKepala.textContent = no.padStart(2, '0');
    }

    // Layar sempit: panel adegan menempel di atas, jadi garis pemicu dipindah ke bawah panel.
    const sempit = window.matchMedia('(max-width: 980px)');

    function lompat(no) {
      aktifkan(no);
      const target = babak.find((b) => b.dataset.babak === no);
      if (target) target.scrollIntoView({ behavior: D.kurangiGerak ? 'auto' : 'smooth', block: sempit.matches ? 'end' : 'center' });
    }

    alur.querySelectorAll('[data-babak-ke]').forEach((t) => t.addEventListener('click', (e) => { e.stopPropagation(); lompat(t.dataset.babakKe); }));
    babak.forEach((b) => b.addEventListener('click', () => lompat(b.dataset.babak)));

    if ('IntersectionObserver' in window) {
      let pengamat = null;
      const pasangAlur = () => {
        if (pengamat) pengamat.disconnect();
        pengamat = new IntersectionObserver((entri) => {
          entri.filter((e) => e.isIntersecting).forEach((e) => aktifkan(e.target.dataset.babak));
        }, { rootMargin: sempit.matches ? '-74% 0px -18% 0px' : '-45% 0px -45% 0px', threshold: 0 });
        babak.forEach((b) => pengamat.observe(b));
      };
      pasangAlur();
      if (sempit.addEventListener) sempit.addEventListener('change', pasangAlur);
    }
    aktifkan('1');
  }
})();
