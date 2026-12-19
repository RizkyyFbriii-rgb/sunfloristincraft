<?php require 'config.php';
$o=$pdo->prepare("SELECT * FROM users WHERE role='admin' ORDER BY id LIMIT 1");$o->execute();$o=$o->fetch();
$nm=$o['name']??'Pemilik Toko';
shop_head('Tentang Kami');?><script>document.documentElement.className+=' js'</script>
<style>.banner.babout{background:linear-gradient(180deg,rgba(0,0,0,.38),rgba(0,0,0,.55)),url(assets/banner-tentang.jpg) center 58%/cover no-repeat;color:#fff;justify-content:center}
.banner.babout:before{display:none}
.banner.babout h1{color:#fff;font-size:clamp(32px,6vw,60px);margin:26px 0 8px;text-shadow:0 12px 34px rgba(0,0,0,.65)}
.banner.babout p{color:#f2f6fa;text-shadow:0 6px 20px rgba(0,0,0,.55);max-width:760px;margin:0 auto}
.mapbox{margin-top:2px}
.mapfr{display:block;width:100%;height:420px;min-height:320px;max-height:420px;border:0;border-radius:18px;background:#f1f2f8;box-shadow:0 8px 22px #4b2fa814}
.mapacts{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px;margin-top:16px}
.mapinfo{min-width:0;flex:1 1 260px}
.maplab{display:block;margin:0 0 5px;font-size:12px;font-weight:800;letter-spacing:.09em;text-transform:uppercase;color:var(--pink-d)}
.mapaddr{margin:0;color:#5a5a6e;font-size:15px;line-height:1.65}
.mapbtns{display:flex;flex-wrap:wrap;gap:10px}
.mapbtns .btn{display:inline-flex;align-items:center;gap:8px;white-space:nowrap;text-decoration:none}
.mapbtns .btn svg{width:16px;height:16px;flex:0 0 16px;display:block}
@media(max-width:640px){.mapfr{height:260px;min-height:260px}.mapacts{flex-direction:column;align-items:stretch}.mapbtns{width:100%}.mapbtns .btn{flex:1;justify-content:center}}
</style>
<section class="banner babout rv"><h1>Tentang Sunfloristincraft</h1><p>Sunfloristincraft adalah toko bunga dan buket handcrafted sejak 2021. Setiap rangkaian kami susun dengan tangan untuk ulang tahun, pernikahan, wisuda, dan momen berharga lainnya — dikirim segar langsung dari toko ke pintu Anda.</p></section>
<div class="sec rv"><h2>Identitas Toko</h2></div>
<div class="card rv"><table>
<tr><th style="width:220px">Nama Toko<td>Sunfloristincraft</td></tr>
<tr><th>Nama Pemilik<td><?=e($nm)?></td></tr>
<tr><th>Terdaftar sejak<td>2021</td></tr>
<tr><th>Badan usaha<td>Usaha Mikro Kecil Menengah (UMKM)</td></tr>
<tr><th>Alamat Toko<td><?=shop_pin('fpin')?> <span style="margin-left:4px"><?=e(shop_addr())?></span></td></tr>
<tr><th>Telepon / WhatsApp<td><a href="https://wa.me/6285221604934" target="_blank" rel="noopener">0852 2160 4934</a></td></tr>
<tr><th>Email<td><a href="mailto:sunfloristincraft@gmail.com">sunfloristincraft@gmail.com</a></td></tr>
<tr><th>Instagram<td><a href="https://instagram.com/sunfloristincraft" target="_blank" rel="noopener">@sunfloristincraft</a></td></tr>
</table></div>

<div class="sec rv"><h2>Lokasi Toko</h2></div>
<div class="card rv">
<div class="mapbox">
<iframe class="mapfr" src="https://www.google.com/maps?q=-6.3550218,106.8471288&z=17&output=embed" title="Lokasi Toko Sunfloristincraft" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
</div>
<div class="mapacts">
<div class="mapinfo">
<span class="maplab">Alamat Toko</span>
<p class="mapaddr"><?=e(shop_addr())?></p>
</div>
<div class="mapbtns">
<a class="btn" href="https://www.google.com/maps/search/?api=1&query=-6.3550218,106.8471288" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>Buka di Google Maps</a>
<a class="btn line" href="https://www.google.com/maps/dir/?api=1&destination=-6.3550218,106.8471288" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg>Lihat Rute</a>
</div>
</div>
</div>

<div class="sec rv"><h2>Kebijakan Toko</h2></div>
<div class="grid2 rvg">
<div class=card><h3>Pembayaran</h3><p>Pesanan wajib dibayar maksimal 1×24 jam setelah dibuat. Pesanan yang belum dibayar otomatis dibatalkan. Pembayaran dilakukan melalui transfer bank atau e-wallet yang tercantum pada halaman akun.</p></div>
<div class=card><h3>Pengiriman</h3><p>Pengiriman dilakukan setelah pembayaran dikonfirmasi. Estimasi kirim 1 hari untuk dalam kota dan 2–3 hari untuk luar kota. Ongkos kirim dihitung otomatis saat checkout.</p></div>
<div class=card><h3>Pengembalian &amp; Keluhan</h3><p>Keluhan kerusakan atau kesalahan produk dapat diajukan maksimal 1×24 jam setelah barang diterima, disertai foto produk. Pengembalian dana atau penggantian produk dilakukan setelah verifikasi.</p></div>
<div class=card><h3>Pesanan Khusus</h3><p>Untuk pesanan custom (ukuran, warna) pemesanan minimal H-2. Perubahan atau pembatalan pesanan khusus hanya dapat dilakukan sebelum proses produksi dimulai.</p></div>
</div>

<?=testi_section($pdo)?>
<script src="<?=B?>/assets/reveal.js"></script>
<?php shop_foot(); ?>