/* Formulir prediksi baru: saring model menurut koridor dan horizon, tampilkan sumber data yang dipilih. */
(function () {
  'use strict';
  const form = document.getElementById('form-prediksi');
  if (!form) return;

  const koridor = () => (form.querySelector('input[name="koridor"]:checked') || {}).value;
  const daftarSelect = () => Array.from(form.querySelectorAll('[data-pilih-model]'));
  const horizonOpsi = (opsi) => (opsi && opsi.value ? opsi.dataset.horizon || '' : '');

  /**
   * Sembunyikan model koridor lain, dan model yang horizonnya berbeda dari model yang sudah
   * dipilih di daftar lain: dua pendekatan hanya sebanding bila horizonnya sama.
   */
  function saringModel(pilihOtomatis, dariSelect) {
    const k = koridor();
    const selects = daftarSelect();
    const terisi = (s) => s.value && s.selectedOptions[0] && s.selectedOptions[0].dataset.koridor === k;

    selects.forEach((select) => {
      // Horizon acuan: select yang baru diubah pengguna, atau select lain yang sudah terisi
      // (dihitung ulang per select, jadi pilihan otomatis di select pertama ikut menyaring select kedua).
      const acuanSelect = dariSelect && dariSelect !== select && terisi(dariSelect)
        ? dariSelect : selects.find((s) => s !== select && s !== dariSelect && terisi(s));
      const acuan = acuanSelect ? horizonOpsi(acuanSelect.selectedOptions[0]) : '';
      const pakaiAcuan = Boolean(acuan) && select !== dariSelect;
      let bawaan = null;
      let pertama = null;
      Array.from(select.options).forEach((opsi) => {
        if (!opsi.value) return;
        const cocok = opsi.dataset.koridor === k && (!pakaiAcuan || !opsi.dataset.horizon || opsi.dataset.horizon === acuan);
        opsi.hidden = !cocok;
        opsi.disabled = !cocok;
        if (cocok && !pertama) pertama = opsi;
        if (cocok && opsi.dataset.aktif === '1') bawaan = opsi;
      });
      const terpilih = select.selectedOptions[0];
      if (terpilih && terpilih.value && terpilih.disabled) select.value = '';
      if (pilihOtomatis && !select.value && (bawaan || pertama)) select.value = (bawaan || pertama).value;
    });
    tampilkanHorizon();
  }

  function tampilkanHorizon() {
    const info = form.querySelector('[data-info-horizon]');
    if (!info) return;
    const nilai = daftarSelect().map((s) => horizonOpsi(s.selectedOptions[0])).filter(Boolean);
    const unik = Array.from(new Set(nilai));
    info.hidden = unik.length === 0;
    info.textContent = unik.length === 1
      ? 'Horizon prediksi: ' + unik[0] + ' langkah (menit) sekaligus.'
      : 'Horizon kedua model berbeda (' + unik.join(' dan ') + ' langkah). Pilih model dengan horizon yang sama.';
  }

  function tampilkanSumber() {
    const sumber = (form.querySelector('input[name="sumber"]:checked') || {}).value;
    form.querySelectorAll('[data-sumber]').forEach((blok) => {
      const aktif = blok.dataset.sumber === sumber;
      blok.hidden = !aktif;
      blok.querySelectorAll('input, select').forEach((isian) => { isian.disabled = !aktif; });
    });
    const berkas = form.querySelector('#berkas');
    if (berkas) berkas.required = sumber === 'unggah';
  }

  /** Dahulukan berkas server yang namanya memuat koridor terpilih (mis. contoh_..._lintasan_sunda.csv). */
  function pilihBerkasServer() {
    const select = form.querySelector('#berkas_server');
    const k = koridor();
    if (!select || !k) return;
    const opsi = Array.from(select.options);
    const cocok = opsi.find((o) => o.value.includes('lintasan_' + k)) || opsi.find((o) => o.value.includes(k));
    if (cocok) select.value = cocok.value;
  }

  form.querySelectorAll('input[name="koridor"]').forEach((r) => r.addEventListener('change', () => {
    daftarSelect().forEach((s) => { s.value = ''; });
    saringModel(true);
    pilihBerkasServer();
  }));
  daftarSelect().forEach((s) => s.addEventListener('change', () => saringModel(false, s)));
  form.querySelectorAll('input[name="sumber"]').forEach((r) => r.addEventListener('change', tampilkanSumber));

  // Saat halaman dibuka: pilih model bawaan hanya bila belum ada pilihan dari isian sebelumnya.
  const sudahAdaPilihan = daftarSelect().some((s) => s.value);
  saringModel(!sudahAdaPilihan);
  if (!sudahAdaPilihan) pilihBerkasServer();
  tampilkanSumber();
})();
