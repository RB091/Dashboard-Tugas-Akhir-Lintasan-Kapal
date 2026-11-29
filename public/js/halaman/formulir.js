/* Perilaku formulir umum: konfirmasi sebelum menghapus dan cegah kirim ganda. */
(function () {
  'use strict';

  document.querySelectorAll('form[data-konfirmasi]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      if (!window.confirm(form.dataset.konfirmasi)) e.preventDefault();
    });
  });

  document.querySelectorAll('form[data-kirim-sekali]').forEach((form) => {
    form.addEventListener('submit', () => {
      const tombol = form.querySelector('button[type="submit"]');
      if (!tombol || tombol.disabled) return;
      // Ditunda satu putaran supaya nilai tombol tetap ikut terkirim.
      window.setTimeout(() => {
        tombol.disabled = true;
        tombol.textContent = form.dataset.teksProses || 'Memproses...';
      }, 0);
    });
  });
})();
