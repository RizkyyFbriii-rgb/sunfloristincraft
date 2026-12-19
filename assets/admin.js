/* ============================================================
   Sunfloristincraft — Navigasi admin mobile (Tahap 5)
   ------------------------------------------------------------
   Sidebar admin (.side) diubah menjadi DRAWER vertikal pada
   layar <=900px. Elemen berikut dibuat di sini — bukan di HTML:
     • tombol hamburger  (.adm-burger)  di dalam .topbar
     • tombol close      (.s_close)     di kepala drawer
     • overlay gelap     (.sbackdrop)   di belakang drawer
   Sehingga:
     • tidak ada perubahan logika PHP/HTML sama sekali
       (hanya tag <script> di akhir halaman admin);
     • bila JavaScript gagal dimuat, CSS menandai body dengan
       kelas .js — tanpa kelas itu sidebar tetap tampil sebagai
       panel vertikal biasa, semua 14 menu tetap terakses.
   Warna & identitas memakai palet floral admin (bukan ungu).
   ============================================================ */
(function () {
  'use strict';

  function init() {
    var body = document.body;
    if (!body || !body.classList.contains('adm')) return;   /* hanya halaman admin */
    if (document.querySelector('.adm-burger')) return;      /* idempoten */

    var side = document.querySelector('.side');
    var topbar = document.querySelector('.topbar');
    if (!side || !topbar) return;

    /* penanda JS aktif: CSS hanya mengaktifkan mode drawer bila kelas ini ada */
    body.classList.add('js');

    /* ---------- tombol hamburger (paling kiri di topbar) ---------- */
    var burger = document.createElement('button');
    burger.type = 'button';
    burger.className = 'adm-burger';
    burger.setAttribute('aria-label', 'Buka menu admin');
    burger.setAttribute('aria-expanded', 'false');
    burger.setAttribute('aria-controls', 'adm-drawer');
    burger.innerHTML = '<span></span><span></span><span></span>';
    topbar.insertBefore(burger, topbar.firstChild);
    if (!side.id) side.id = 'adm-drawer';

    /* ---------- tombol close di kepala drawer ---------- */
    var close = document.createElement('button');
    close.type = 'button';
    close.className = 's_close';
    close.setAttribute('aria-label', 'Tutup menu admin');
    close.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" ' +
      'stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true">' +
      '<path d="M6 6l12 12M18 6L6 18"/></svg>';
    side.insertBefore(close, side.firstChild);

    /* ---------- overlay gelap di belakang drawer ---------- */
    var back = document.createElement('div');
    back.className = 'sbackdrop';
    back.setAttribute('aria-hidden', 'true');
    body.appendChild(back);

    /* ---------- kontrol buka / tutup ---------- */
    function isOpen() { return body.classList.contains('navopen'); }
    function setOpen(open) {
      open = !!open;
      if (open === isOpen()) return;
      body.classList.toggle('navopen', open);
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
      burger.setAttribute('aria-label', open ? 'Tutup menu admin' : 'Buka menu admin');
      if (open) {
        /* fokus ke tombol close agar pengguna keyboard langsung bisa menutup */
        try { close.focus({ preventScroll: true }); } catch (e) { close.focus(); }
      } else {
        try { burger.focus({ preventScroll: true }); } catch (e) { /* abaikan */ }
      }
    }

    burger.addEventListener('click', function (e) {
      e.stopPropagation();                 /* jangan ikut tertutup oleh pelacak klik luar */
      setOpen(!isOpen());
    });
    close.addEventListener('click', function () { setOpen(false); });
    back.addEventListener('click', function () { setOpen(false); });

    /* memilih menu (termasuk Lihat Toko / Keluar) → drawer ikut tertutup */
    side.addEventListener('click', function (e) {
      var a = e.target && e.target.closest && e.target.closest('a[href]');
      if (a) setOpen(false);
    });

    /* klik di luar drawer & burger → tutup */
    document.addEventListener('click', function (e) {
      if (!isOpen()) return;
      var t = e.target;
      if (side.contains(t) || burger.contains(t)) return;
      setOpen(false);
    });

    /* Esc → tutup */
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' || e.key === 'Esc') setOpen(false);
    });

    /* melebar ke desktop → pastikan mode drawer dilepas */
    window.addEventListener('resize', function () {
      if (window.innerWidth > 900 && isOpen()) setOpen(false);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
