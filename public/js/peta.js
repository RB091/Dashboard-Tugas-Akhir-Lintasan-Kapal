/*
 * Peta Leaflet geografis untuk semua panel.
 *
 * Peta dasar bawaan adalah Esri World Ocean Base (geografi dan batimetri asli), dengan pilihan
 * OpenStreetMap. Garis pantai Natural Earth 10m (public/geo) tetap tersedia sebagai cadangan luring.
 * Atribusi penyedia ubin selalu tampil sesuai ketentuan lisensinya.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  if (!D || !window.L) return;
  const L = window.L;
  const W = D.W;

  const NAMA_ESRI = 'Esri World Ocean Base';
  const LAPIS_DARING = {
    [NAMA_ESRI]: {
      url: 'https://server.arcgisonline.com/ArcGIS/rest/services/Ocean/World_Ocean_Base/MapServer/tile/{z}/{y}/{x}',
      // ubin asli Esri di perairan Indonesia hanya tersedia sampai zoom 10; di atasnya ubin zoom 10 diperbesar
      opsi: { maxNativeZoom: 10, maxZoom: 18, attribution: 'Tiles &copy; Esri, GEBCO, NOAA, National Geographic, Garmin, HERE, Geonames.org' },
    },
    OpenStreetMap: {
      url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
      opsi: { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">kontributor OpenStreetMap</a>' },
    },
  };

  const NAMA_LURING = 'Garis pantai Natural Earth (luring)';
  const KUNCI_PILIHAN = 'dasbor-peta-dasar-v2';
  function bacaPilihan() { try { return window.localStorage.getItem(KUNCI_PILIHAN); } catch (galat) { return null; } }
  function simpanPilihan(nama) { try { window.localStorage.setItem(KUNCI_PILIHAN, nama); } catch (galat) { /* mode privat */ } }

  function label(latlng, teks, kelas, jangkar) {
    return L.marker(latlng, {
      interactive: false, keyboard: false,
      icon: L.divIcon({ className: 'label-peta ' + kelas, html: '<span></span>', iconSize: [0, 0], iconAnchor: jangkar || [0, 0] }),
    }).on('add', function (e) { e.target.getElement().firstChild.textContent = teks; });
  }

  /** Garis lintang-bujur dengan label derajat-menit (LS/BT), seperti sumbu peta di notebook. */
  function graticule(peta) {
    const grup = L.layerGroup().addTo(peta);
    function gambar() {
      grup.clearLayers();
      const b = peta.getBounds();
      const z = peta.getZoom();
      const menit = z >= 16.5 ? 0.25 : z >= 15.5 ? 0.5 : z >= 14 ? 1 : z >= 13 ? 2 : z >= 11 ? 5 : z >= 10 ? 10 : z >= 8 ? 30 : 60;
      const dm = menit < 1 ? 2 : 0;
      const langkah = menit / 60;
      const gaya = { color: '#6f8b9e', weight: 0.6, opacity: 0.65, interactive: false };
      for (let i = Math.ceil(b.getSouth() / langkah); i <= Math.floor(b.getNorth() / langkah); i++) {
        const lat = i * langkah;
        L.polyline([[lat, b.getWest()], [lat, b.getEast()]], gaya).addTo(grup);
        label([lat, b.getWest()], D.lintang(lat, dm), 'label-grid', [-6, 12]).addTo(grup);
      }
      for (let i = Math.ceil(b.getWest() / langkah); i <= Math.floor(b.getEast() / langkah); i++) {
        const lon = i * langkah;
        L.polyline([[b.getSouth(), lon], [b.getNorth(), lon]], gaya).addTo(grup);
        label([b.getNorth(), lon], D.bujur(lon, dm), 'label-grid', [-4, -6]).addTo(grup);
      }
    }
    peta.on('moveend', gambar);
    gambar();
    return grup;
  }

  /**
   * Buat peta untuk satu koridor.
   *   opsi.kunci      : 'sunda' | 'madura' (menentukan berkas garis pantai)
   *   opsi.koridor    : data koridor (bbox, garis_potong, pelabuhan, label_darat, label_laut)
   *   opsi.interaktif : false untuk peta kecil tanpa geser/zoom
   *   opsi.batas      : false agar kotak batas koridor tidak digambar
   */
  function buat(elemen, opsi) {
    const o = opsi || {};
    const k = o.koridor || {};
    const interaktif = o.interaktif !== false;
    const peta = L.map(elemen, {
      zoomControl: false, dragging: interaktif, scrollWheelZoom: false, doubleClickZoom: interaktif,
      boxZoom: interaktif, keyboard: interaktif, touchZoom: interaktif, attributionControl: true,
      zoomSnap: 0.25, minZoom: 7, maxZoom: 18, preferCanvas: true,
    });
    peta.attributionControl.setPrefix(false);
    if (interaktif) {
      // zoom dengan roda tetikus baru aktif setelah peta diklik, supaya gulir halaman tidak tersangkut
      peta.on('focus', () => peta.scrollWheelZoom.enable());
      peta.on('blur', () => peta.scrollWheelZoom.disable());
    }

    const luring = L.layerGroup().addTo(peta);
    const darat = L.geoJSON(null, {
      interactive: false,
      style: { fillColor: W.darat, fillOpacity: 1, color: W.tepiDarat, weight: 1 },
      attribution: 'Garis pantai: Natural Earth',
    }).addTo(luring);
    if (o.kunci) {
      const dasar = (document.querySelector('meta[name="dasar-aset"]') || {}).content || '';
      fetch(dasar + '/geo/darat_' + o.kunci + '.geojson')
        .then((r) => (r.ok ? r.json() : null))
        .then((g) => { if (g) { darat.addData(g); darat.bringToBack(); } })
        .catch(() => {});
    }

    const anotasi = L.layerGroup().addTo(peta);
    let batas = null;
    if (k.bbox) {
      batas = L.latLngBounds([k.bbox.lat_min, k.bbox.lon_min], [k.bbox.lat_max, k.bbox.lon_max]);
      if (o.batas !== false) {
        L.rectangle(batas, { color: W.aksen, weight: 1.5, dashArray: '6 4', fill: false, interactive: false }).addTo(anotasi);
      }
    }
    if (Array.isArray(k.garis_potong) && k.garis_potong.length === 2) {
      L.polyline(k.garis_potong.map((p) => [p[1], p[0]]), { color: W.aksen, weight: 2, interactive: interaktif })
        .bindTooltip('Garis potong: data di timur laut garis ini tidak dipakai').addTo(anotasi);
    }
    (k.label_darat || []).forEach((t) => label([t.lat, t.lon], t.nama, 'label-darat', [0, 0]).addTo(anotasi));
    (k.label_laut || []).forEach((t) => label([t.lat, t.lon], t.nama, 'label-laut', [0, 0]).addTo(anotasi));
    (k.pelabuhan || []).forEach((p) => {
      L.circleMarker([p.lat, p.lon], { radius: 4, color: W.aksen, weight: 2, fillColor: '#fff', fillOpacity: 1, interactive: false }).addTo(anotasi);
      label([p.lat, p.lon], p.nama, 'label-pelabuhan', [-8, 5]).addTo(anotasi);
    });

    if (batas) peta.fitBounds(batas.pad(interaktif ? 0.06 : 0.12));
    else peta.setView([-6.5, 109], 7);

    graticule(peta);
    if (interaktif) {
      L.control.zoom({ position: 'bottomright', zoomInTitle: 'Perbesar', zoomOutTitle: 'Perkecil' }).addTo(peta);
      L.control.scale({ imperial: false, maxWidth: 140, position: 'bottomright' }).addTo(peta);
      const dasar = {};
      Object.entries(LAPIS_DARING).forEach(([nama, l]) => { dasar[nama] = L.tileLayer(l.url, l.opsi); });
      // Bawaan: Esri sampai zoom 11 (ubin asli hanya sampai zoom 10), lalu OpenStreetMap agar tetap tajam saat diperbesar.
      dasar[NAMA_ESRI] = L.layerGroup([
        L.tileLayer(LAPIS_DARING[NAMA_ESRI].url, Object.assign({}, LAPIS_DARING[NAMA_ESRI].opsi, { maxZoom: 11 })),
        L.tileLayer(LAPIS_DARING.OpenStreetMap.url, Object.assign({}, LAPIS_DARING.OpenStreetMap.opsi, { minZoom: 12 })),
      ]);
      dasar[NAMA_LURING] = luring;
      const kendali = L.control.layers(dasar, {}, { collapsed: true }).addTo(peta);

      // Bawaan: peta geografis Esri. Pilihan lain diingat di browser ini untuk semua peta.
      const tersimpan = bacaPilihan();
      const pilihan = tersimpan && dasar[tersimpan] ? tersimpan : NAMA_ESRI;
      if (pilihan !== NAMA_LURING) {
        peta.removeLayer(luring);
        dasar[pilihan].addTo(peta);
      }
      peta.on('baselayerchange', (e) => simpanPilihan(e.name));
      if (o.koordinat !== false) koordinat(peta);
      return { peta, anotasi, luring, batas, kendali };
    }
    return { peta, anotasi, luring, batas, kendali: null };
  }

  /** Pembacaan koordinat kursor (lintang dan bujur, derajat dan menit) di pojok kiri bawah peta. */
  function koordinat(peta) {
    const Kendali = L.Control.extend({
      options: { position: 'bottomleft' },
      onAdd() {
        const el = L.DomUtil.create('div', 'koordinat-peta');
        el.setAttribute('aria-live', 'off');
        el.textContent = 'Arahkan kursor ke peta untuk melihat koordinat';
        peta.on('mousemove', (e) => { el.textContent = D.lintangLengkap(e.latlng.lat, 2) + ', ' + D.bujurLengkap(e.latlng.lng, 2); });
        peta.on('mouseout', () => { el.textContent = 'Arahkan kursor ke peta untuk melihat koordinat'; });
        return el;
      },
    });
    return new Kendali().addTo(peta);
  }

  /** [[lon, lat], ...] -> [[lat, lon], ...] untuk Leaflet. */
  const keLatLng = (titik) => (titik || []).filter((p) => p && p[0] !== null && p[1] !== null).map((p) => [p[1], p[0]]);

  D.peta = { buat, label, keLatLng, koordinat };
})();
