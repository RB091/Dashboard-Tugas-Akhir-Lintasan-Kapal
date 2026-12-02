/*
 * Beranda: peta geografis interaktif (Leaflet) dan grafik hasil utama (Chart.js).
 *
 * Semua garis berasal dari koordinat Automatic Identification System di hasil_notebook.json:
 *   klaster : cuplikan lintasan per kelompok hasil pengelompokan tiap pendekatan
 *   uji     : lintasan uji bersama dan satu jendela kapal bergerak (riwayat, posisi aktual, prediksi)
 * Tidak ada posisi yang dibuat-buat; bila data kosong, peta menampilkan keterangan.
 */
(function () {
  'use strict';
  const D = window.Dasbor;
  const data = D && D.bacaData();
  if (!data) return;

  const kunciKoridor = Object.keys(data.koridor || {});
  const NAMA = Object.assign({}, D.NAMA, data.nama || {});

  // Palet kelompok: delapan warna dengan urutan tetap (tidak diulang); kelompok kesembilan dan seterusnya abu-abu.
  const PALET_KELOMPOK = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
  const ABU_KELOMPOK = '#9aa5b4';
  const warnaKelompok = (k) => (k >= 1 && k <= PALET_KELOMPOK.length ? PALET_KELOMPOK[k - 1] : ABU_KELOMPOK);
  const labelH = (h) => D.fmt(h) + ' menit';

  const keadaan = {
    wilayah: kunciKoridor[0],
    metodeKlaster: 'mds_dtw',
    horizon: (data.horizon || []).slice(-1)[0],
    lapis: { uji: true, klaster: true, mds_dtw: true, fda_bfpca: true },
  };

  // ------------------------------------------------------------------ peta
  function siapkanPeta() {
    const el = document.getElementById('peta-beranda');
    if (!el || !window.L || !D.peta) return null;
    const L = window.L;
    const ada = kunciKoridor.some((k) => (data.koridor[k].uji || []).length || (data.koridor[k].klaster.mds_dtw || []).length);
    if (!ada) {
      el.append(D.el('p', { class: 'peta-kosong', text: 'Koordinat lintasan belum tersedia di hasil notebook, sehingga peta tidak menampilkan lintasan.' }));
      return null;
    }

    const awal = data.koridor[keadaan.wilayah];
    const p = D.peta.buat(el, { kunci: keadaan.wilayah, koridor: awal.peta });

    // anotasi koridor lain (batas dan pelabuhan) serta garis pantai luringnya
    kunciKoridor.filter((k) => k !== keadaan.wilayah).forEach((k) => {
      const pk = data.koridor[k].peta || {};
      if (pk.bbox) {
        L.rectangle([[pk.bbox.lat_min, pk.bbox.lon_min], [pk.bbox.lat_max, pk.bbox.lon_max]],
          { color: D.W.aksen, weight: 1.5, dashArray: '6 4', fill: false, interactive: false }).addTo(p.anotasi);
      }
      (pk.pelabuhan || []).forEach((t) => {
        L.circleMarker([t.lat, t.lon], { radius: 4, color: D.W.aksen, weight: 2, fillColor: '#fff', fillOpacity: 1, interactive: false }).addTo(p.anotasi);
        D.peta.label([t.lat, t.lon], t.nama, 'label-pelabuhan', [-8, 5]).addTo(p.anotasi);
      });
      const dasar = (document.querySelector('meta[name="dasar-aset"]') || {}).content || '';
      fetch(dasar + '/geo/darat_' + k + '.geojson').then((r) => (r.ok ? r.json() : null)).then((g) => {
        if (g) L.geoJSON(g, { interactive: false, style: { fillColor: D.W.darat, fillOpacity: 1, color: D.W.tepiDarat, weight: 1 } }).addTo(p.luring);
      }).catch(() => {});
    });

    const grup = {
      klaster: L.layerGroup().addTo(p.peta),
      uji: L.layerGroup().addTo(p.peta),
      jendela: L.layerGroup().addTo(p.peta),
      mds_dtw: L.layerGroup().addTo(p.peta),
      fda_bfpca: L.layerGroup().addTo(p.peta),
    };
    return { L, p, grup };
  }

  const peta = siapkanPeta();

  function gambarKlaster() {
    if (!peta) return;
    const { L, grup } = peta;
    grup.klaster.clearLayers();
    kunciKoridor.forEach((k) => {
      (data.koridor[k].klaster[keadaan.metodeKlaster] || []).forEach((l) => {
        L.polyline(D.peta.keLatLng(l.j), { color: warnaKelompok(l.k), weight: 1.6, opacity: 0.6, interactive: true })
          .bindTooltip('Kelompok ' + l.k + ', ' + NAMA[keadaan.metodeKlaster], { sticky: true })
          .addTo(grup.klaster);
      });
    });
    gambarLegendaKelompok();
  }

  function gambarLegendaKelompok() {
    const wadah = document.getElementById('legenda-klaster');
    if (!wadah) return;
    wadah.replaceChildren();
    if (!keadaan.lapis.klaster) return;
    const kelompok = Array.from(new Set((data.koridor[keadaan.wilayah].klaster[keadaan.metodeKlaster] || []).map((l) => l.k))).sort((a, b) => a - b);
    if (!kelompok.length) return;
    wadah.append(D.el('span', { class: 'legenda-klaster-judul', text: 'Warna kelompok di ' + data.koridor[keadaan.wilayah].nama }));
    kelompok.filter((k) => k <= PALET_KELOMPOK.length).forEach((k) => {
      const s = D.el('span', { class: 'kunci', text: 'Kelompok ' + k });
      s.style.setProperty('--w', warnaKelompok(k));
      wadah.append(s);
    });
    const lain = kelompok.filter((k) => k > PALET_KELOMPOK.length);
    if (lain.length) {
      const s = D.el('span', { class: 'kunci', text: 'Kelompok ' + lain.join(', ') });
      s.style.setProperty('--w', ABU_KELOMPOK);
      wadah.append(s);
    }
  }

  function gambarUji() {
    if (!peta) return;
    const { L, grup } = peta;
    grup.uji.clearLayers();
    kunciKoridor.forEach((k) => {
      (data.koridor[k].uji || []).forEach((l) => {
        L.polyline(D.peta.keLatLng(l.jalur), { color: '#ffffff', weight: 5, opacity: 0.85, interactive: false }).addTo(grup.uji);
        L.polyline(D.peta.keLatLng(l.jalur), { color: D.W.asli, weight: 2.2, opacity: 0.9 })
          .bindTooltip('Lintasan uji ' + l.id, { sticky: true }).addTo(grup.uji);
      });
    });
  }

  /** Riwayat enam menit, posisi aktual, dan prediksi kedua pendekatan sampai horizon terpilih. */
  function gambarJendela() {
    if (!peta) return;
    const { L, grup } = peta;
    ['jendela', 'mds_dtw', 'fda_bfpca'].forEach((g) => grup[g].clearLayers());
    const n = Math.round(keadaan.horizon);
    const labelHorizon = labelH(keadaan.horizon);
    kunciKoridor.forEach((k) => {
      (data.koridor[k].uji || []).forEach((l) => {
        const j = l.jendela;
        if (!j || !(j.konteks || []).length) return;
        const titikAwal = j.konteks[j.konteks.length - 1];
        const aktual = [titikAwal].concat((j.asli || []).slice(0, n));
        L.polyline(D.peta.keLatLng(aktual), { color: '#ffffff', weight: 7, opacity: 0.9, interactive: false }).addTo(grup.jendela);
        L.polyline(D.peta.keLatLng(aktual), { color: D.W.asli, weight: 3.5 })
          .bindTooltip('Posisi aktual ' + labelHorizon + ', lintasan ' + l.id, { sticky: true }).addTo(grup.jendela);
        ['mds_dtw', 'fda_bfpca'].forEach((m) => {
          const pred = ((j.prediksi || {})[m] || {})[labelHorizon] || [];
          if (!pred.length) return;
          const g = D.GAYA[m];
          const garis = D.peta.keLatLng([titikAwal].concat(pred));
          L.polyline(garis, { color: '#ffffff', weight: 6.5, opacity: 0.9, interactive: false }).addTo(grup[m]);
          L.polyline(garis, { color: g.warna, weight: 3.25, dashArray: m === 'mds_dtw' ? '8 5' : '2 6', lineCap: 'round' })
            .bindTooltip('Prediksi ' + NAMA[m] + ', ' + labelHorizon, { sticky: true }).addTo(grup[m]);
          L.circleMarker(garis[garis.length - 1], { radius: 4, color: '#fff', weight: 1.5, fillColor: g.warna, fillOpacity: 1 })
            .bindTooltip('Posisi prediksi ' + labelHorizon + ', ' + NAMA[m]).addTo(grup[m]);
        });
        L.circleMarker(D.peta.keLatLng([titikAwal])[0], { radius: 5, color: D.W.asli, weight: 2, fillColor: '#fff', fillOpacity: 1 })
          .bindTooltip('Titik awal prediksi, ' + D.lintangLengkap(titikAwal[1], 2) + ', ' + D.bujurLengkap(titikAwal[0], 2))
          .addTo(grup.jendela);
      });
    });
  }

  function terapkanLapis() {
    if (!peta) return;
    const { p, grup } = peta;
    const tampil = (g, ya) => (ya ? p.peta.addLayer(g) : p.peta.removeLayer(g));
    tampil(grup.klaster, keadaan.lapis.klaster);
    tampil(grup.uji, keadaan.lapis.uji);
    tampil(grup.jendela, keadaan.lapis.uji);
    tampil(grup.mds_dtw, keadaan.lapis.mds_dtw);
    tampil(grup.fda_bfpca, keadaan.lapis.fda_bfpca);
    gambarLegendaKelompok();
  }

  function pilihWilayah(k, terbang) {
    keadaan.wilayah = k;
    document.querySelectorAll('[data-wilayah]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.wilayah === k)));
    document.querySelectorAll('[data-info-wilayah]').forEach((d) => { d.hidden = d.dataset.infoWilayah !== k; });
    gambarLegendaKelompok();
    const bb = (data.koridor[k].peta || {}).bbox;
    if (peta && bb) {
      const batas = window.L.latLngBounds([bb.lat_min, bb.lon_min], [bb.lat_max, bb.lon_max]).pad(0.06);
      if (terbang) peta.p.peta.flyToBounds(batas, { duration: 0.8 });
      else peta.p.peta.fitBounds(batas);
    }
  }

  if (peta) {
    gambarKlaster();
    gambarUji();
    gambarJendela();
  }

  document.querySelectorAll('[data-wilayah]').forEach((b) => b.addEventListener('click', () => pilihWilayah(b.dataset.wilayah, true)));
  document.querySelectorAll('[data-lapis]').forEach((c) => c.addEventListener('change', () => {
    keadaan.lapis[c.dataset.lapis] = c.checked;
    terapkanLapis();
  }));
  document.querySelectorAll('input[name="klaster-metode"]').forEach((r) => r.addEventListener('change', () => {
    if (!r.checked) return;
    keadaan.metodeKlaster = r.value;
    gambarKlaster();
  }));
  document.querySelectorAll('[data-horizon-peta]').forEach((b) => b.addEventListener('click', () => {
    keadaan.horizon = Number(b.dataset.horizonPeta);
    document.querySelectorAll('[data-horizon-peta]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    gambarJendela();
    terapkanLapis();
  }));

  // ------------------------------------------------------------------ grafik hasil utama
  kunciKoridor.forEach((k) => {
    const ade = data.koridor[k].ade || {};
    const h = data.horizon || [];
    const nilai = (m) => h.map((x) => {
      const v = (ade[String(x)] || {})[m];
      return D.ada(v) ? Number(v) : null;
    });
    D.grafik('grafik-hasil-' + k, {
      type: 'line',
      data: {
        labels: h.map(labelH),
        datasets: ['mds_dtw', 'fda_bfpca'].map((m) => D.setGaris(m, NAMA[m], nilai(m))),
      },
      options: {
        interaction: { mode: 'index', intersect: false },
        scales: {
          x: { grid: { display: false } },
          y: D.sumbu('', { desimal: 2 }),
        },
        plugins: {
          legend: { labels: { usePointStyle: true, pointStyleWidth: 18 } },
          tooltip: { callbacks: { label: (c) => ' ' + c.dataset.label + ': ' + D.fmt(c.parsed.y, 3) + ' km' } },
        },
      },
    });
  });
})();
