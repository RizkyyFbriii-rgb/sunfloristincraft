/* =========================================================
   Sunfloristincraft — Checkout / Pembayaran (vanilla JS)
   ========================================================= */
(function () {
  'use strict';

  /* ---------------- Toast ---------------- */
  function ensureHost() {
    var h = document.getElementById('toast');
    if (!h) { h = document.createElement('div'); h.id = 'toast'; document.body.appendChild(h); }
    return h;
  }
  function toast(msg, type) {
    type = type || 'ok';
    var ic = { ok: '✓', err: '✕', warn: '!' }[type] || '✓';
    var fl = document.querySelector('.flash');
    if (fl) fl.style.display = 'none';   /* notifikasi server tidak menumpuk dengan toast */
    var el = document.createElement('div');
    el.className = 'toast ' + type;
    el.innerHTML = '<i>' + ic + '</i><span></span>';
    el.querySelector('span').textContent = msg;
    ensureHost().appendChild(el);
    setTimeout(function () { el.classList.add('out'); setTimeout(function () { el.remove(); }, 320); }, 3400);
  }
  window.toast = toast;

  /* ---------------- Salin ---------------- */
  function copyText(text, label) {
    text = String(text == null ? '' : text).trim();
    if (!text) { toast('Tidak ada data untuk disalin.', 'warn'); return; }
    var done = function () { toast((label || 'Data') + ' disalin.'); };
    var fail = function () {
      try {
        var ta = document.createElement('textarea');
        ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        var ok = document.execCommand('copy'); ta.remove();
        ok ? done() : toast('Gagal menyalin, salin manual ya.', 'err');
      } catch (e) { toast('Gagal menyalin, salin manual ya.', 'err'); }
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done).catch(fail);
    } else fail();
  }
  window.copyText = copyText;

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) return;
    e.preventDefault();
    copyText(b.getAttribute('data-copy'), b.getAttribute('data-copy-label'));
    if (b.classList.contains('copybtn')) {
      var old = b.innerHTML;
      b.classList.add('ok'); b.innerHTML = '✓ Tersalin';
      setTimeout(function () { b.classList.remove('ok'); b.innerHTML = old; }, 1600);
    }
  });

  /* ---------------- Countdown ---------------- */
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function fmtCd(sec) {
    if (sec < 0) sec = 0;
    var h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60;
    if (h >= 24) { var d = Math.floor(h / 24); h = h % 24; return d + ' hari ' + pad(h) + ':' + pad(m) + ':' + pad(s); }
    return pad(h) + ':' + pad(m) + ':' + pad(s);
  }
  function parseLocal(v) {
    if (!v) return null;
    var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})$/.exec(String(v).trim());
    if (!m) { var t = Date.parse(v); return isNaN(t) ? null : t; }
    return new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +m[6]).getTime();
  }
  function tick() {
    var els = document.querySelectorAll('[data-cd]');
    for (var i = 0; i < els.length; i++) {
      var el = els[i], end = parseLocal(el.getAttribute('data-cd'));
      if (end === null) continue;
      var left = Math.floor((end - Date.now()) / 1000);
      if (left <= 0) {
        if (el.getAttribute('data-cd') === el.dataset.cdDone) continue;
        el.dataset.cdDone = el.getAttribute('data-cd');
        el.textContent = '00:00:00';
        var st = document.querySelector('[data-expired-note]');
        if (st) st.classList.remove('hidden');
        document.querySelectorAll('[data-when-expired]').forEach(function (n) { n.classList.remove('hidden'); });
        document.querySelectorAll('[data-while-valid]').forEach(function (n) { n.classList.add('hidden'); });
        toast('Batas waktu pembayaran habis.', 'warn');
        continue;
      }
      el.textContent = fmtCd(left);
    }
  }
  tick(); setInterval(tick, 1000);

  /* ---------------- Pilihan (radio card) ---------------- */
  function bindCard(name, cls) {
    document.addEventListener('change', function (e) {
      var r = e.target;
      if (!r || r.name !== name || r.type !== 'radio') return;
      var group = r.closest('[data-cards]') || document;
      /* bersihkan hanya kartu dari grup radio yang sama — name=bank (Transfer Bank)
         dan name=wallet (E-Wallet) sama-sama memakai class .bank, jadi tanpa filter
         ini memilih bank akan menghapus penanda terpilih pada e-wallet (dan sebaliknya) */
      group.querySelectorAll('.' + cls).forEach(function (c) {
        var inp = c.querySelector('input[type=radio]');
        if (inp && inp.name === name) c.classList.remove('sel');
      });
      var box = r.closest('.' + cls); if (box) box.classList.add('sel');
      var body = document.querySelector('.pm[data-pm="' + r.value + '"]');
      if (body) {
        document.querySelectorAll('.pm').forEach(function (p) { p.classList.toggle('sel', p === body); });
      }
    });
  }
  bindCard('addr_id', 'addr');
  bindCard('ship', 'ship');
  bindCard('paytype', 'pm');
  bindCard('bank', 'bank');
  /* kartu e-wallet di checkout.php memakai class .bank (bukan .ew — kelas itu
     tidak ada di markup mana pun), jadi selector disamakan dengan markup */
  bindCard('wallet', 'bank');

  function syncCards() {
    ['addr_id', 'ship', 'paytype', 'bank', 'wallet'].forEach(function (n) {
      var r = document.querySelector('input[name=' + n + ']:checked');
      if (!r) return;
      var c = r.closest('.addr,.ship,.pm,.bank');
      if (c) c.classList.add('sel');
      var body = document.querySelector('.pm[data-pm="' + r.value + '"]');
      if (n === 'paytype' && body) document.querySelectorAll('.pm').forEach(function (p) { p.classList.toggle('sel', p === body); });
    });
  }
  syncCards();

  /* ---------------- Toggle form alamat ---------------- */
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-toggle]');
    if (!t) return;
    e.preventDefault();
    var el = document.querySelector(t.getAttribute('data-toggle'));
    if (!el) return;
    var show = el.classList.contains('hidden');
    el.classList.toggle('hidden', !show);
    if (show) {
      var f = el.querySelector('input,textarea,select');
      if (f) setTimeout(function () { try { f.focus({ preventScroll: true }); } catch (err) { f.focus(); } }, 60);
      el.scrollIntoView({ block: 'nearest' });   /* hanya bila di luar layar, tanpa animasi */
    }
  });

  /* ---------------- Validasi form ---------------- */
  function showErr(input, msg) {
    input.classList.add('inp-bad');
    var ex = input.parentNode.querySelector('.err-msg');
    if (!ex) { ex = document.createElement('span'); ex.className = 'err-msg'; input.parentNode.appendChild(ex); }
    ex.textContent = msg;
  }
  function clearErr(form) {
    form.querySelectorAll('.inp-bad').forEach(function (n) { n.classList.remove('inp-bad'); });
    form.querySelectorAll('.err-msg').forEach(function (n) { n.remove(); });
  }
  function radiosChecked(form, name) { return !!form.querySelector('input[name=' + name + ']:checked'); }

  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.matches('[data-check]')) {
      clearErr(f);
      /* format: kelompok dipisah ';' → kind:key:message[:syarat] */
      var raw = f.getAttribute('data-check').split(';').map(function (s) { return s.trim(); }).filter(Boolean);
      for (var i = 0; i < raw.length; i++) {
        var p = raw[i].split(':'), kind = p[0], key = p[1], msg = p[2], cond = p[3] || '';
        if (!kind) break;
        if (cond && cond.indexOf('=') > 0) {
          var cp = cond.split('='), cr = document.querySelector('input[name=' + cp[0] + ']:checked');
          if (!cr || cr.value !== cp[1]) continue;
        }
        if (kind === 'radio' && !radiosChecked(f, key)) {
          toast(msg, 'err');
          var map = { addr_id: 'addr', ship: 'ship', bank: 'bank', wallet: 'bank', paytype: 'pm' };
          var box = f.querySelector('.' + (map[key] || 'pm'));
          if (box) box.scrollIntoView({ block: 'nearest' });
          return e.preventDefault();
        }
        if (kind === 'chk') {
          var ck = f.querySelector('[name=' + key + ']');
          if (!ck || !ck.checked) { toast(msg, 'err'); if (ck) ck.scrollIntoView({ block: 'nearest' }); return e.preventDefault(); }
        }
        if (kind === 'req') {
          var el = f.querySelector('[name=' + key + ']');
          if (!el) continue;
          if (!String(el.value).trim()) {
            showErr(el, msg); el.scrollIntoView({ block: 'nearest' });
            if (el.focus) { try { el.focus({ preventScroll: true }); } catch (err) { el.focus(); } }
            return e.preventDefault();
          }
        }
      }
      return; /* lolos validasi, lanjut ke handler berikutnya */
    }
  }, true);

  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.matches('[data-loading]')) {
      if (e.defaultPrevented) return;                 /* validasi gagal: jangan tombol loading */
      if (f.dataset.submitting) { e.preventDefault(); return; }
      var btns = f.querySelectorAll('button[type=submit]');
      var btn = e.submitter || btns[btns.length - 1];
      if (btn && !btn.hasAttribute('data-confirm')) {
        f.dataset.submitting = '1';
        btn.dataset.old = btn.innerHTML;
        try { btn.style.minWidth = btn.offsetWidth + 'px'; } catch (err) {}   /* lebar dikunci: baris bawah tak bergeser */
        btn.classList.add('loading');
        btn.innerHTML = '<span class="spin"></span>Memproses...';
        setTimeout(function () {
          delete f.dataset.submitting;
          if (btn.isConnected && btn.dataset.old) { btn.classList.remove('loading'); btn.innerHTML = btn.dataset.old; btn.style.minWidth = ''; }
        }, 8000);
      }
    }
  }, true);


  /* ---------------- Status pembayaran ---------------- */
  var checkBtn = document.getElementById('btn-check');
  if (checkBtn) {
    checkBtn.addEventListener('click', function () {
      var id = checkBtn.getAttribute('data-id');
      checkBtn.disabled = true;
      var old = checkBtn.innerHTML;
      try { checkBtn.style.minWidth = checkBtn.offsetWidth + 'px'; } catch (err) {}
      checkBtn.innerHTML = '<span class="spin"></span>Memeriksa...';
      fetch('api.php?a=status&id=' + encodeURIComponent(id), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d.ok) {
            toast(d.text, d.ok_state ? 'ok' : 'warn');
            if (d.reload) setTimeout(function () { location.reload(); }, 700);
            else if (d.changed) setTimeout(function () { location.reload(); }, 900);
          } else toast(d.msg || 'Gagal memeriksa status.', 'err');
        })
        .catch(function () { toast('Gagal terhubung ke server.', 'err'); })
        .finally(function () { checkBtn.disabled = false; checkBtn.innerHTML = old; checkBtn.style.minWidth = ''; });
    });
  }

  /* ---------------- Modal ---------------- */
  window.openModal = function (o) {
    close();
    var bg = document.createElement('div');
    bg.className = 'mbg'; bg.id = 'mbg';
    var acts = (o.actions || []).map(function (a, i) {
      return '<button class="btn ' + (a.cls || '') + '" data-i="' + i + '">' + a.label + '</button>';
    }).join('');
    bg.innerHTML = '<div class="mbox"><div class="mi">' + (o.icon || '🌸') + '</div><h4></h4><p></p><div class="macts">' + acts + '</div></div>';
    bg.querySelector('h4').textContent = o.title || '';
    bg.querySelector('p').innerHTML = o.text || '';
    document.body.appendChild(bg);
    document.body.style.overflow = 'hidden';
    bg.addEventListener('click', function (e) {
      if (e.target === bg) return close();
      var b = e.target.closest('[data-i]');
      if (!b) return;
      var a = o.actions[+b.getAttribute('data-i')];
      if (a.onClick) { if (a.onClick() === false) return; }
      if (a.href) location.href = a.href;
      if (a.submit) document.querySelector(a.submit).submit();
      close();
    });
    function close() {
      var m = document.getElementById('mbg');
      if (m) m.remove();
      document.body.style.overflow = '';
    }
    window.closeModal = close;
    return close;
  };
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') window.closeModal && window.closeModal(); });

  /* ---------------- Konfirmasi aksi ---------------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-confirm]');
    if (!b) return;
    e.preventDefault();
    var f = b.getAttribute('data-form');
    window.openModal({
      icon: b.getAttribute('data-icon') || '⚠️',
      title: b.getAttribute('data-confirm'),
      text: b.getAttribute('data-text') || 'Tindakan ini tidak bisa dibatalkan.',
      actions: [
        { label: 'Ya, lanjutkan', cls: b.getAttribute('data-cls') || '', onClick: function () {
          var el = f ? document.querySelector(f) : (b.form || null);
          if (!el) { if (b.href) location.href = b.href; return; }
          if (el.requestSubmit) el.requestSubmit(b); else el.submit();
        } },
        { label: 'Batal', cls: 'line' }
      ]
    });
  });

  /* ---------------- E-wallet: simulasi redirect ---------------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ewallet-open]');
    if (!b) return;
    e.preventDefault();
    var name = b.getAttribute('data-ewallet-open');
    window.openModal({
      icon: '📱',
      title: 'Simulasi ke ' + name,
      text: 'Perangkat ini tidak memiliki aplikasi <b>' + name + '</b> yang terpasang (lingkungan demo).<br>Buka aplikasi <b>' + name + '</b>, pilih <b>Kirim / Bayar</b>, masukkan nominal pada halaman pembayaran, lalu selesaikan pembayaran.',
      actions: [
        { label: 'Saya sudah bayar', onClick: function () { var f = document.querySelector('#f-pay'); if (f) f.submit(); } },
        { label: 'Nanti dulu', cls: 'line' }
      ]
    });
  });

  /* ---------------- QR fallback ---------------- */
  document.querySelectorAll('[data-qr]').forEach(function (img) {
    img.addEventListener('error', function () {
      var fb = document.createElement('div');
      fb.className = 'qrfallback';
      fb.innerHTML = '<div style="position:absolute;text-align:center;padding:16px;color:#2b2350;font-size:12px;line-height:1.6"><b>QR tidak dapat dimuat</b><br>Gunakan nomor referensi di bawah.</div>';
      fb.style.position = 'relative';
      fb.style.background = 'repeating-linear-gradient(45deg,#2b2350 0 6px,#fff 6px 12px)';
      fb.style.backgroundSize = 'auto';
      img.replaceWith(fb);
    });
  });

  /* ---------------- Keranjang: qty & subtotal live ---------------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.qtybox button');
    if (!b) return;
    var box = b.closest('.qtybox'), inp = box.querySelector('input');
    var v = parseInt(inp.value, 10) || 1;
    v += (b.getAttribute('data-act') === 'dec' ? -1 : 1);
    if (v < 1) v = 1; if (v > 999) v = 999;
    inp.value = v;
    inp.dispatchEvent(new Event('change', { bubbles: true }));
  });
  document.addEventListener('input', function (e) {
    if (!e.target.matches('.qtybox input')) return;
    var v = parseInt(e.target.value, 10);
    var price = parseInt(e.target.getAttribute('data-price') || '0', 10);
    var row = e.target.closest('.cl-item');
    if (row && price) { var s = row.querySelector('.cl-sub'); if (s) s.textContent = 'Rp ' + (price * (v || 0)).toLocaleString('id-ID'); }
    recalcCart();
  });
  function recalcCart() {
    var tot = 0, cnt = 0;
    document.querySelectorAll('.qtybox input[data-price]').forEach(function (i) {
      var q = parseInt(i.value, 10) || 0, p = parseInt(i.getAttribute('data-price'), 10) || 0;
      tot += q * p; cnt += q;
    });
    var el = document.getElementById('sum-sub');
    if (el) el.textContent = 'Rp ' + tot.toLocaleString('id-ID');
    var el2 = document.getElementById('sum-disc');
    if (el2) {
      var min = parseInt(el2.getAttribute('data-min') || '0', 10);
      var code = el2.getAttribute('data-code');
      var d = 0;
      if (code) {
        var typ = el2.getAttribute('data-type'), val = parseInt(el2.getAttribute('data-val') || '0', 10), mx = parseInt(el2.getAttribute('data-max') || '0', 10);
        if (tot >= min) { d = typ === 'percent' ? Math.floor(tot * val / 100) : val; if (mx > 0) d = Math.min(d, mx); d = Math.min(d, tot); }
      }
      el2.textContent = d ? '- Rp ' + d.toLocaleString('id-ID') : 'Rp 0';
      var tg = document.getElementById('sum-total');
      if (tg) {
        var sh = parseInt(tg.getAttribute('data-ship') || '0', 10) || 0;   /* ongkir ikut dihitung */
        tg.textContent = 'Rp ' + (tot + sh - d).toLocaleString('id-ID');
      }
      var warn = document.getElementById('sum-vwarn');
      if (warn) warn.classList.toggle('hidden', !(code && tot < min));
      var cntEl = document.getElementById('sum-count');
      if (cntEl) cntEl.textContent = cnt + ' barang';
    }
  }
  recalcCart();

  /* ---------------- Keranjang: simpan jumlah otomatis (tanpa tombol Simpan) ---------------- */
  var qTimer = null, qSeq = 0;
  function syncBadge(n) {
    var a = document.querySelector('.top .acts a.circ[href*="cart.php"]');
    if (!a) return;
    var b = a.querySelector('.badge');
    if (n > 0) {
      if (!b) { b = document.createElement('i'); b.className = 'badge'; a.appendChild(b); }
      b.textContent = n;
    } else if (b) b.remove();
  }
  function applySync(d) {
    if (!d || !d.ok) return;
    setTxt('#sum-sub', d.sub);
    setTxt('#sum-disc', d.disc);
    if (d.ship) setTxt('#sum-ship', d.ship);
    var tg0 = document.getElementById('sum-total');
    if (tg0 && d.ship_fee != null) tg0.setAttribute('data-ship', String(d.ship_fee));
    setTxt('#sum-total', d.total);
    setTxt('#sum-count', d.count + ' barang');
    var w = document.getElementById('sum-vwarn');
    if (w) w.classList.toggle('hidden', !d.vwarn);
    syncBadge(parseInt(d.count, 10) || 0);
  }
  function syncQty() {
    if (qTimer) { clearTimeout(qTimer); qTimer = null; }
    var inputs = document.querySelectorAll('.qtybox input[data-price]');
    if (!inputs.length) return;
    var fd = new FormData();
    fd.append('act', 'sync');
    var seq = ++qSeq;
    inputs.forEach(function (i) {
      var v = parseInt(i.value, 10); if (isNaN(v) || v < 1) v = 1; if (v > 999) v = 999;
      fd.append(i.name, v);
    });
    fetch('cart.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) { if (seq === qSeq) applySync(d); })   /* respon basi diabaikan */
      .catch(function () { /* offline: nilai lokal tetap tampil */ });
  }
  function scheduleSync() { if (qTimer) clearTimeout(qTimer); qTimer = setTimeout(syncQty, 350); }
  document.addEventListener('change', function (e) {
    if (!e.target.matches || !e.target.matches('.qtybox input')) return;
    var v = parseInt(e.target.value, 10);
    if (isNaN(v) || v < 1) v = 1; if (v > 999) v = 999;
    if (String(v) !== e.target.value) { e.target.value = v; e.target.dispatchEvent(new Event('input', { bubbles: true })); }
    scheduleSync();
  });
  document.addEventListener('input', function (e) {
    if (e.target.matches && e.target.matches('.qtybox input')) scheduleSync();
  });
  document.addEventListener('keydown', function (e) {
    if (e.target && e.target.matches && e.target.matches('.qtybox input') && e.key === 'Enter') e.preventDefault();
  });

  /* ---------------- Checkout: kartu alamat & ringkasan live ---------------- */
  document.addEventListener('click', function (e) {
    var c = e.target.closest('.addr');
    if (!c) return;
    if (e.target.closest('a,button,input,label')) return;
    var r = c.querySelector('input[type=radio]');
    if (r && !r.checked) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); }
  });

  function setTxt(sel, v) { var el = document.querySelector(sel); if (el) el.textContent = v || ''; }
  function rpId(n) { return 'Rp ' + (Number(n) || 0).toLocaleString('id-ID'); }
  function updCheckout() {
    var a = document.querySelector('input[name=addr_id]:checked');
    if (a) {
      setTxt('#rc-name', a.getAttribute('data-r'));
      setTxt('#rc-phone', '☎ ' + a.getAttribute('data-p'));
      setTxt('#rc-addr', a.getAttribute('data-a'));
    }
    /* Langkah 2 (metode pembayaran) & langkah 3 (konfirmasi) tidak lagi menampilkan
       kartu jasa pengiriman — ringkasan dari server sudah memuat ongkir final.
       Tanpa guard ini, #co-sum-ship tertimpa "Belum dipilih" dan total kehilangan ongkir. */
    if (!document.querySelector('input[name=ship]')) return;
    var s = document.querySelector('input[name=ship]:checked');
    var fee = s ? (parseInt(s.getAttribute('data-fee'), 10) || 0) : 0;
    var se = document.getElementById('co-sum-ship');
    if (se) se.textContent = s ? (fee ? rpId(fee) : 'Gratis') : 'Belum dipilih';
    var te = document.getElementById('co-sum-total');
    if (te) {
      if (s) {
        var sub = parseInt(te.getAttribute('data-sub') || '0', 10), disc = parseInt(te.getAttribute('data-disc') || '0', 10);
        te.textContent = rpId(sub + fee - disc);
      } else te.textContent = rpId(parseInt(te.getAttribute('data-sub') || '0', 10) - parseInt(te.getAttribute('data-disc') || '0', 10));
    }
  }

  /* ---------------- Kurir Toko: jarak & ongkir dihitung otomatis ----------------
     Begitu alamat / jasa pengiriman dipilih di langkah 1, kutipan jarak
     (toko → alamat) diminta ke server dan angka pastinya langsung tampil —
     tidak ada lagi tarif "mulai"/estimasi yang belum pasti. */
  var sqSeq = 0;
  function shipInfoPaint(d, name) {
    var box = document.getElementById('shipinfo-box'); if (!box) return;
    box.innerHTML = '';
    var el = document.createElement('div');
    el.className = d.okq ? 'shipinfo' : 'shipinfo warn';
    var ic = document.createElement('span'); ic.className = 'si-i'; ic.textContent = d.okq ? '📍' : '!';
    var body = document.createElement('div');
    var b = document.createElement('b'), sp = document.createElement('span');
    if (d.okq) {
      b.textContent = 'Jarak pengiriman: ' + d.km_fmt + ' km';
      sp.textContent = 'Ongkir ' + name + ' ' + rpId(d.fee) + ' · rute mengemudi dari lokasi toko ke alamat terpilih.';
    } else {
      b.textContent = 'Jarak belum dapat dihitung';
      sp.textContent = d.msg || '';
    }
    body.appendChild(b); body.appendChild(sp);
    el.appendChild(ic); el.appendChild(body);
    box.appendChild(el);
  }
  function refreshShipQuote() {
    if (!document.querySelector('input[name=ship]')) return;              /* langkah 2/3 */
    var s = document.querySelector('input[name=ship]:checked');
    if (!s || s.getAttribute('data-dist') !== '1') { updCheckout(); return; }  /* tarif tetap */
    var a = document.querySelector('input[name=addr_id]:checked');
    if (!a) { updCheckout(); return; }                                    /* alamat belum dipilih */
    var seq = ++sqSeq;
    var card = s.closest('.ship'), feeEl = card ? card.querySelector('.fee') : null;
    var feeOld = feeEl ? feeEl.textContent : '';
    if (feeEl) feeEl.textContent = 'Menghitung…';
    var se = document.getElementById('co-sum-ship');
    if (se) se.textContent = 'Menghitung…';
    fetch('api.php?a=shipquote&addr=' + encodeURIComponent(a.value) + '&ship=' + encodeURIComponent(s.value), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (seq !== sqSeq) return;                                        /* respons basi diabaikan */
        if (!d || !d.ok) {                                                /* gagal: kembalikan tampilan server */
          if (feeEl) feeEl.textContent = feeOld;
          updCheckout();
          return;
        }
        s.setAttribute('data-fee', String(parseInt(d.fee, 10) || 0));
        if (feeEl) feeEl.textContent = (parseInt(d.fee, 10) || 0) ? rpId(d.fee) : 'Gratis';
        shipInfoPaint(d, s.value);
        updCheckout();
      })
      .catch(function () {
        if (seq !== sqSeq) return;
        if (feeEl) feeEl.textContent = feeOld;
        updCheckout();
      });
  }
  document.addEventListener('change', function (e) {
    if (e.target && (e.target.name === 'addr_id' || e.target.name === 'ship')) refreshShipQuote();
  });
  updCheckout();

  /* ---------------- Stabilitas posisi scroll ----------------
     Halaman ini dirender ulang setiap submit (PRG), sehingga posisi scroll
     kembali ke atas. Posisi disimpan sebelum halaman berpindah, lalu
     dipulihkan tanpa animasi oleh skrip kecil di shop_foot(). Kunci bersifat
     sekali-pakai dan kedaluwarsa 30 detik agar navigasi normal tetap mulai
     dari atas. */
  function storeScroll(k) {
    try { sessionStorage.setItem('sfScroll:' + k, JSON.stringify({ y: window.scrollY || 0, t: Date.now() })); } catch (err) {}
  }
  function curScrollKey() {
    return /checkout\.php$/.test(location.pathname) ? 'checkout' : location.pathname + location.search;
  }
  document.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return;               /* validasi gagal: tidak ada pindah halaman */
    storeScroll(curScrollKey());
  }, true);
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || a.target === '_blank' || a.hasAttribute('download')) return;
    var u; try { u = new URL(a.href, location.href); } catch (err) { return; }
    if (/checkout\.php$/.test(u.pathname)) storeScroll('checkout');   /* cart → checkout & antar tahap */
  }, true);

  /* ---------------- Menu hamburger (mobile) ----------------
     Pada layar ≤800px CSS merapikan header jadi SATU baris (logo + ikon +
     tombol hamburger) dan mengubah <nav> menjadi panel tarik-turun. Elemen
     tombol .mburger dibuat di sini — bukan di HTML — sehingga:
       • tidak ada perubahan PHP/HTML sama sekali;
       • bila JavaScript gagal dimuat, <nav> tetap tampil seperti semula
         (tidak ada menu yang hilang). */
  (function () {
    var head = document.querySelector('.top');
    if (!head) return;
    var nav = head.querySelector('nav');
    if (!nav || head.querySelector('.mburger')) return;

    var burger = document.createElement('button');
    burger.type = 'button';
    burger.className = 'mburger';
    burger.setAttribute('aria-label', 'Buka menu navigasi');
    burger.setAttribute('aria-expanded', 'false');
    burger.innerHTML = '<span></span><span></span><span></span>';
    head.appendChild(burger);

    function setOpen(open) {
      head.classList.toggle('open', !!open);
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
      burger.setAttribute('aria-label', open ? 'Tutup menu navigasi' : 'Buka menu navigasi');
    }
    function isOpen() { return head.classList.contains('open'); }

    burger.addEventListener('click', function (e) {
      e.stopPropagation();          /* jangan sampai ikut tertutup oleh pelacak klik luar */
      setOpen(!isOpen());
    });
    /* memilih salah satu menu → panel ikut tertutup */
    nav.addEventListener('click', function (e) {
      if (e.target && e.target.closest && e.target.closest('a')) setOpen(false);
    });
    /* klik di luar header → tutup (halaman tidak tertutup menu secara permanen) */
    document.addEventListener('click', function (e) {
      if (!head.contains(e.target)) setOpen(false);
    });
    /* tombol Esc → tutup; kembali ke lebar desktop → pastikan tertutup */
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' || e.key === 'Esc') setOpen(false);
    });
    window.addEventListener('resize', function () {
      if (window.innerWidth > 800 && isOpen()) setOpen(false);
    });
  })();
})();
