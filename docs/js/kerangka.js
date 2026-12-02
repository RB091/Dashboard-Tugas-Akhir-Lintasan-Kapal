/*
 * Kerangka aplikasi: navigasi pil dengan indikator bergeser, menu Pengelola,
 * komponen tab yang bisa diakses keyboard, dan grup tombol pil (aria-pressed).
 * Dimuat di semua halaman setelah inti.js.
 */
(function () {
  'use strict';
  document.documentElement.classList.remove('no-js');
  const kurangiGerak = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // ------------------------------------------------------------------ indikator pil bergeser
  /** Pasang indikator yang bergeser di bawah elemen aktif suatu grup pil. */
  function indikatorBergeser(wadah, indikator, ambilAktif, pilihSemua) {
    if (!wadah || !indikator) return null;
    function ke(el, tanpaAnimasi) {
      if (!el) { indikator.classList.remove('siap'); return; }
      indikator.classList.toggle('tanpa-animasi', Boolean(tanpaAnimasi) || kurangiGerak);
      indikator.style.width = el.offsetWidth + 'px';
      indikator.style.transform = 'translateX(' + el.offsetLeft + 'px)';
      indikator.classList.add('siap');
    }
    const kembali = () => ke(ambilAktif());
    pilihSemua().forEach((el) => {
      el.addEventListener('mouseenter', () => ke(el));
      el.addEventListener('focus', () => ke(el));
      el.addEventListener('mouseleave', kembali);
      el.addEventListener('blur', kembali);
    });
    window.addEventListener('resize', () => ke(ambilAktif(), true));
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => ke(ambilAktif(), true));
    ke(ambilAktif(), true);
    return { ke, segarkan: kembali };
  }

  const nav = document.querySelector('[data-pil-nav]');
  if (nav) {
    nav.classList.add('terpasang');
    const tautan = () => Array.from(nav.querySelectorAll('a'));
    const aktif = () => nav.querySelector('a[aria-current="page"]');
    indikatorBergeser(nav.querySelector('ul'), nav.querySelector('[data-pil-indikator]'),
      () => (aktif() ? aktif().parentElement : null), () => tautan().map((a) => a.parentElement));
    // pastikan pil aktif terlihat di layar sempit (navigasi bisa digulir mendatar)
    const a = aktif();
    if (a && a.scrollIntoView) a.parentElement.scrollIntoView({ block: 'nearest', inline: 'center' });
  }

  // ------------------------------------------------------------------ tooltip keterangan (x-info)
  /** Tooltip ikon i: muncul saat hover atau fokus, diketuk di layar sentuh, ditutup dengan Escape. */
  const semuaInfo = Array.from(document.querySelectorAll('.info'));
  function aturPosisiInfo(w) {
    const isi = w.querySelector('.info-isi');
    isi.style.setProperty('--geser', '0px');
    const r = isi.getBoundingClientRect();
    const tepi = 12;
    const geser = r.left < tepi ? tepi - r.left : (r.right > window.innerWidth - tepi ? window.innerWidth - tepi - r.right : 0);
    isi.style.setProperty('--geser', geser + 'px');
  }
  function tutupInfo(kecuali) {
    semuaInfo.forEach((w) => {
      if (w === kecuali) return;
      w.classList.remove('terbuka');
      w.querySelector('.info-tombol').setAttribute('aria-expanded', 'false');
    });
  }
  semuaInfo.forEach((w) => {
    const tombol = w.querySelector('.info-tombol');
    w.addEventListener('mouseenter', () => aturPosisiInfo(w));
    tombol.addEventListener('focus', () => aturPosisiInfo(w));
    tombol.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const buka = !w.classList.contains('terbuka');
      tutupInfo(w);
      w.classList.toggle('terbuka', buka);
      tombol.setAttribute('aria-expanded', String(buka));
      if (buka) aturPosisiInfo(w);
    });
  });
  if (semuaInfo.length) {
    document.addEventListener('click', (e) => { if (!e.target.closest('.info')) tutupInfo(); });
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      const aktif = document.activeElement;
      tutupInfo();
      if (aktif && aktif.classList.contains('info-tombol')) aktif.blur();
    });
  }

  // ------------------------------------------------------------------ menu Pengelola
  const menu = document.querySelector('[data-menu-pengelola]');
  if (menu) {
    document.addEventListener('click', (e) => { if (menu.open && !menu.contains(e.target)) menu.open = false; });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); }
    });
  }

  // ------------------------------------------------------------------ tab (role=tablist)
  /**
   * <div role="tablist" data-tab="nama"> <button role="tab" aria-controls="panel-x"> ... </div>
   * Panel yang tampil memicu event 'tab:tampil' (untuk grafik/peta yang perlu diukur ulang).
   * Tab terpilih diingat di hash URL (#tab-<id panel>) agar bisa dibagikan.
   */
  document.querySelectorAll('[role="tablist"][data-tab]').forEach((daftar) => {
    const tab = Array.from(daftar.querySelectorAll('[role="tab"]'));
    const garis = document.createElement('span');
    garis.className = 'tab-garis';
    garis.setAttribute('aria-hidden', 'true');
    daftar.append(garis);
    const geserGaris = (t, tanpa) => {
      garis.style.transition = tanpa || kurangiGerak ? 'none' : '';
      garis.style.width = t.offsetWidth + 'px';
      garis.style.transform = 'translateX(' + t.offsetLeft + 'px)';
    };

    function pilih(t, fokus, catat) {
      tab.forEach((x) => {
        const ya = x === t;
        x.setAttribute('aria-selected', String(ya));
        x.tabIndex = ya ? 0 : -1;
        const panel = document.getElementById(x.getAttribute('aria-controls'));
        if (panel) {
          panel.hidden = !ya;
          if (ya) panel.dispatchEvent(new CustomEvent('tab:tampil', { bubbles: true }));
        }
      });
      if (fokus) t.focus();
      geserGaris(t);
      if (catat && history.replaceState) {
        history.replaceState(null, '', '#tab-' + t.getAttribute('aria-controls'));
      }
    }

    tab.forEach((t, i) => {
      t.addEventListener('click', () => pilih(t, false, true));
      t.addEventListener('keydown', (e) => {
        const ke = { ArrowRight: i + 1, ArrowLeft: i - 1, Home: 0, End: tab.length - 1 }[e.key];
        if (ke === undefined) return;
        e.preventDefault();
        pilih(tab[(ke + tab.length) % tab.length], true, true);
      });
    });
    const dariHash = tab.find((t) => location.hash === '#tab-' + t.getAttribute('aria-controls'));
    const awal = dariHash || tab.find((t) => t.getAttribute('aria-selected') === 'true') || tab[0];
    pilih(awal);
    geserGaris(awal, true);
    window.addEventListener('resize', () => geserGaris(tab.find((t) => t.getAttribute('aria-selected') === 'true'), true));
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => geserGaris(tab.find((t) => t.getAttribute('aria-selected') === 'true'), true));
  });

  // ------------------------------------------------------------------ grup tombol pil
  /**
   * Dasbor.pilihan(selector, callback): tombol-tombol [aria-pressed] dalam satu grup;
   * klik memindahkan aria-pressed dan memanggil callback(nilai, tombol).
   * Nilai dibaca dari data-nilai.
   */
  function pilihan(selector, callback) {
    const tombol = Array.from(document.querySelectorAll(selector));
    tombol.forEach((t) => t.addEventListener('click', () => {
      if (t.disabled) return;
      tombol.forEach((x) => x.setAttribute('aria-pressed', String(x === t)));
      callback(t.dataset.nilai, t);
    }));
    const aktif = tombol.find((t) => t.getAttribute('aria-pressed') === 'true') || tombol[0];
    return { tombol, aktif: aktif ? aktif.dataset.nilai : null, set: (nilai) => {
      const t = tombol.find((x) => x.dataset.nilai === String(nilai));
      if (t) t.click();
    } };
  }

  if (window.Dasbor) {
    window.Dasbor.pilihan = pilihan;
    window.Dasbor.indikatorBergeser = indikatorBergeser;
    window.Dasbor.kurangiGerak = kurangiGerak;
  }
})();
