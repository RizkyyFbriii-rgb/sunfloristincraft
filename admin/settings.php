<?php require '../config.php';need(true);
/* =========================================================
   PENGATURAN TOKO
   ---------------------------------------------------------
   Semua nilai tersimpan di store_settings (kunci -> nilai)
   dan langsung dipakai halaman pelanggan: nama/logo toko,
   kontak, footer, metode pembayaran, jasa kirim, ongkir,
   ambang stok menipis, dsb.
   ========================================================= */
if($_SERVER['REQUEST_METHOD']==='POST'){
 $a=(string)($_POST['a']??'');
 $back='settings.php?tab='.rawurlencode((string)($_POST['tab']??'umum'));

 if($a==='save'){
  $tab=(string)($_POST['tab']??'umum');
  $keys=(string)($_POST['keys']??'');
  foreach(explode(',',$keys)as$k){
   $k=trim($k);if($k==='')continue;
   if(isset($_POST["k_$k"]))st_set($k,(string)$_POST["k_$k"]);
  }
  /* saklar on/off (checkbox) — yang tidak dicentang = mati */
  $sw=(string)($_POST['switches']??'');
  foreach(explode(',',$sw)as$k){$k=trim($k);if($k==='')continue;st_set($k,isset($_POST["s_$k"])?'1':'0');}

  /* unggah logo */
  $f=$_FILES['logo']??null;
  if($f&&isset($f['error'])&&$f['error']!==UPLOAD_ERR_NO_FILE){
   $ext=strtolower(pathinfo($f['name']??'',PATHINFO_EXTENSION));
   if($f['error']!==UPLOAD_ERR_OK||$f['size']>2*1024*1024)flash('Unggah gagal: logo maksimal 2 MB.','err');
   elseif(!in_array($ext,['jpg','jpeg','png','webp','svg']))flash('Format logo harus JPG, PNG, WEBP, atau SVG.','err');
   else{
    $dir=dirname(__DIR__).'/uploads';if(!is_dir($dir))@mkdir($dir,0777,true);
    $name='logo_'.time().'.'.$ext;
    if(move_uploaded_file($f['tmp_name'],$dir.'/'.$name)){st_set('store_logo',$name);flash('Logo toko diperbarui.');}
    else flash('Gagal menyimpan logo.','err');
   }
  }else flash('Pengaturan tersimpan.');
  header("Location: $back");exit;
 }

 if($a==='logo_del'){st_del('store_logo');flash('Logo dikembalikan ke bawaan.');header("Location: $back");exit;}

 if($a==='reset'){
  $tab=(string)($_POST['tab']??'umum');
  $keys=(string)($_POST['keys']??'');
  foreach(explode(',',$keys)as$k){$k=trim($k);if($k!=='')st_del($k);}
  flash('Pengaturan pada tab ini dikembalikan ke bawaan.');
  header("Location: settings.php?tab=".rawurlencode($tab));exit;
 }
 header("Location: $back");exit;
}

$tab=in_array($_GET['tab']??'',['umum','bayar','kirim','tampilan'],true)?$_GET['tab']:'umum';
$banks=co_banks();$wallets=co_wallets();$methods=co_methods();$ships=co_shipping();$shipc=ship_cfg();

/* nilai form */
$g=function($k,$d=''){return st_get($k,$d);};

adm_head('Pengaturan Toko','settings');?>
<div class=pagehead>
 <div><h2>Pengaturan Toko</h2><p>Perubahan langsung berlaku di halaman pelanggan — tanpa menyentuh kode.</p></div>
</div>

<div class="ptabs">
 <?php foreach([['umum','Umum & Kontak'],['bayar','Metode Pembayaran'],['kirim','Pengiriman & Ongkir'],['tampilan','Tampilan & Stok']]as$t):?>
  <a class="<?=($tab===$t[0]?'on':'')?>" href="?tab=<?=$t[0]?>"><?=$t[1]?></a>
 <?php endforeach;?>
</div>

<?php if($tab==='umum'){?>
<form method=post enctype=multipart/form-data class="card adform">
 <input type=hidden name=a value=save><input type=hidden name=tab value=umum>
 <input type=hidden name=keys value="store_name,store_tagline,store_address,store_city,store_wa,store_email,store_instagram,store_hours,store_lat,store_lng">
 <div class=cardh><h3>Identitas &amp; Kontak</h3></div>
 <div class="formrow">
  <label class=flabel>Nama toko<input name=k_store_name value="<?=e($g('store_name','Sunfloristincraft'))?>" required></label>
  <label class=flabel>Tagline<input name=k_store_tagline value="<?=e($g('store_tagline','Artistry in Bloom'))?>"></label>
  <label class=flabel>WhatsApp<input name=k_store_wa value="<?=e($g('store_wa','085221604934'))?>" placeholder="085221604934">
   <small class=flaphelp>Format: 08xx / 62xx — dipakai tombol WhatsApp.</small></label>
  <label class=flabel>Email<input name=k_store_email type=email value="<?=e($g('store_email','sunfloristincraft@gmail.com'))?>"></label>
  <label class=flabel>Instagram<input name=k_store_instagram value="<?=e($g('store_instagram','sunfloristincraft'))?>" placeholder="tanpa @"></label>
  <label class=flabel>Jam operasional<input name=k_store_hours value="<?=e($g('store_hours','Senin–Sabtu 08.00–17.00'))?>"></label>
 </div>
 <label class=flabel>Alamat toko<textarea name=k_store_address rows=2><?=e($g('store_address','Jl. Komjen. Pol. M. Jasin No.13, Tugu, Kec. Cimanggis, Kota Depok, Jawa Barat 16451'))?></textarea>
  <small class=flaphelp>Alamat ini juga dipakai sebagai titik awal hitungan jarak ongkir kurir toko.</small></label>
 <div class="formrow">
  <label class=flabel>Latitude koordinat<input name=k_store_lat value="<?=e($g('store_lat','-6.3550218'))?>"></label>
  <label class=flabel>Longitude koordinat<input name=k_store_lng value="<?=e($g('store_lng','106.8471288'))?>"></label>
 </div>

 <div class=cardh style="margin-top:18px"><h3>Logo Toko</h3></div>
 <div class="thumbprev">
  <img src="<?=e(st_logo_url())?>" alt="Logo toko">
  <span>Logo saat ini<br><small>Pilih file baru untuk mengganti (JPG/PNG/WEBP/SVG, maks 2 MB).</small></span>
 </div>
 <label class=flabel>Unggah logo baru<input type=file name=logo accept="image/jpeg,image/png,image/webp,image/svg+xml"></label>
 <div class="frow">
  <button class=btn>Simpan Pengaturan</button>
  <button class="btn line" name=a value=logo_del type=submit onclick="return confirm('Kembalikan ke logo bawaan?')">Kembalikan Logo Bawaan</button>
 </div>
 <div class="frow" style="margin-top:6px">
  <span></span>
  <button class="btn line" name=a value=reset type=submit onclick="return confirm('Kembalikan semua pengaturan tab ini ke bawaan?')" formnovalidate>Reset Tab Umum</button>
 </div>
 <input type=hidden name=keys value="store_name,store_tagline,store_address,store_wa,store_email,store_instagram,store_hours,store_lat,store_lng">
</form>
<?php }?>

<?php if($tab==='bayar'){?>
<form method=post class="card adform">
 <input type=hidden name=a value=save><input type=hidden name=tab value=bayar>
 <?php
 $sk=[];foreach($methods as$m)$sk[]='pay_'.$m['code'].'_on';
 foreach($banks as$k=>$v)$sk[]="bank_{$k}_on";
 foreach($wallets as$k=>$v)$sk[]="wallet_{$k}_on";
 $kv=[];foreach($banks as$k=>$v)$kv[]="bank_{$k}_acct";
 foreach($wallets as$k=>$v){$kv[]="wallet_{$k}_num";$kv[]="wallet_{$k}_acct";}
 echo '<input type=hidden name=keys value="'.e(implode(',',$kv)).'">';
 echo '<input type=hidden name=switches value="'.e(implode(',',$sk)).'">';
 ?>
 <div class=cardh><h3>Metode Pembayaran yang Ditawarkan</h3></div>
 <p class=adnote>Metode yang dicentang akan muncul di halaman checkout pelanggan. Nomor rekening/e-wallet di bawah juga yang tampil pada instruksi pembayaran.</p>

 <div class="formrow">
  <?php foreach($methods as$m):?>
  <label class="flabel" style="background:#fbf8f4;border:1px solid #efe6dc;border-radius:13px;padding:12px 14px">
   <span style="display:flex;align-items:center;gap:9px">
    <input type=checkbox name="s_pay_<?=$m['code']?>_on" <?=($m['on']?'checked':'')?>> <b style="font-size:13.5px"><?=$m['icon']?> <?=e($m['label'])?></b></span>
   <small class=flaphelp><?=e($m['desc'])?></small></label>
  <?php endforeach;?>
 </div>

 <div class=cardh style="margin-top:18px"><h3>Rekening Bank</h3></div>
 <div class="formrow">
  <?php foreach($banks as$k=>$v):?>
  <div style="background:#fbf8f4;border:1px solid #efe6dc;border-radius:13px;padding:12px 14px">
   <label class=flabel style="margin-top:0"><span style="display:flex;align-items:center;gap:9px">
    <input type=checkbox name="s_bank_<?=$k?>_on" <?=($v['on']?'checked':'')?>> <b style="font-size:13.5px"><?=$v['label']?></b></span></label>
   <label class=flabel style="margin-top:8px">Atas nama / no. rekening<input name="k_bank_<?=$k?>_acct" value="<?=e($v['acct'])?>"></label>
  </div>
  <?php endforeach;?>
 </div>

 <div class=cardh style="margin-top:18px"><h3>E-Wallet</h3></div>
 <div class="formrow">
  <?php foreach($wallets as$k=>$v):?>
  <div style="background:#fbf8f4;border:1px solid #efe6dc;border-radius:13px;padding:12px 14px">
   <label class=flabel style="margin-top:0"><span style="display:flex;align-items:center;gap:9px">
    <input type=checkbox name="s_wallet_<?=$k?>_on" <?=($v['on']?'checked':'')?>> <b style="font-size:13.5px"><?=$v['label']?></b></span></label>
   <label class=flabel style="margin-top:8px">Nomor<input name="k_wallet_<?=$k?>_num" value="<?=e($v['num'])?>"></label>
   <label class=flabel>Atas nama<input name="k_wallet_<?=$k?>_acct" value="<?=e($v['acct'])?>"></label>
  </div>
  <?php endforeach;?>
 </div>

 <div class="frow"><span></span><button class=btn>Simpan Metode Pembayaran</button></div>
</form>
<?php }?>

<?php if($tab==='kirim'){?>
<form method=post class="card adform">
 <input type=hidden name=a value=save><input type=hidden name=tab value=kirim>
 <input type=hidden name=keys value="ship_base_fee,ship_per_km,ship_jne_fee">
 <input type=hidden name="switches" value="ship_kurir_on,ship_jne_on,ship_ambil_on">
 <div class=cardh><h3>Jasa Pengiriman</h3></div>
 <p class=adnote>Tarif kurir toko dihitung otomatis dari jarak rute mengemudi (OSRM) ke alamat pelanggan: kelipatan 0,5 km terdekat ke atas (min. <?=e($shipc['base_km'])?> km) × tarif per km. Alamat toko &amp; koordinatnya diatur pada tab <b>Umum</b>.</p>
 <div class="formrow">
  <label class=flabel>Jasa pengiriman aktif
   <span style="display:flex;gap:16px;flex-wrap:wrap;margin-top:8px">
    <label style="font-weight:600;font-size:13px"><input type=checkbox name="s_ship_kurir_on" <?=($ships['Kurir Toko']['on']?'checked':'')?>> Kurir Toko</label>
    <label style="font-weight:600;font-size:13px"><input type=checkbox name="s_ship_jne_on" <?=($ships['JNE']['on']?'checked':'')?>> JNE</label>
    <label style="font-weight:600;font-size:13px"><input type=checkbox name="s_ship_ambil_on" <?=($ships['Ambil di Toko']['on']?'checked':'')?>> Ambil di Toko</label>
   </span></label>
 </div>
 <div class="formrow">
  <label class=flabel>Ongkir minimum (Rp)<?=e($shipc['base_km'])?> km pertama<input name=k_ship_base_fee type=number min=0 value="<?=e($g('ship_base_fee',(string)$shipc['base_fee']))?>">
   <small class=flaphelp>Bawaan: <?=rp($shipc['base_fee'])?></small></label>
  <label class=flabel>Tarif per km (Rp)<input name=k_ship_per_km type=number min=0 value="<?=e($g('ship_per_km',(string)$shipc['per_km']))?>">
   <small class=flaphelp>Bawaan: <?=rp($shipc['per_km'])?> / km</small></label>
  <label class=flabel>Ongkir JNE tetap (Rp)<input name=k_ship_jne_fee type=number min=0 value="<?=e($g('ship_jne_fee',(string)$ships['JNE']['fee']))?>">
   <small class=flaphelp>Berlaku ke seluruh Indonesia.</small></label>
 </div>
 <div class="frow"><span></span><button class=btn>Simpan Pengiriman</button></div>
</form>
<?php }?>

<?php if($tab==='tampilan'){?>
<form method=post class="card adform">
 <input type=hidden name=a value=save><input type=hidden name=tab value=tampilan>
 <input type=hidden name=keys value="low_stock_threshold">
 <input type=hidden name="switches" value="reviews_enabled,vouchers_enabled">
 <div class=cardh><h3>Tampilan &amp; Perilaku Toko</h3></div>
 <div class="formrow">
  <label class=flabel>Ambang stok menipis<input name=k_low_stock_threshold type=number min=0 value="<?=e($g('low_stock_threshold','5'))?>">
   <small class=flaphelp>Produk dengan stok ≤ angka ini muncul di peringatan dashboard &amp; notifikasi admin.</small></label>
 </div>
 <div class="formrow">
  <label class="flabel" style="background:#fbf8f4;border:1px solid #efe6dc;border-radius:13px;padding:12px 14px">
   <span style="display:flex;align-items:center;gap:9px"><input type=checkbox name="s_reviews_enabled" <?=st_on('reviews_enabled',true)?'checked':''?>> <b style="font-size:13.5px">Ulasan produk aktif</b></span>
   <small class=flaphelp>Pelanggan dapat menulis ulasan &amp; rating setelah membeli.</small></label>
  <label class="flabel" style="background:#fbf8f4;border:1px solid #efe6dc;border-radius:13px;padding:12px 14px">
   <span style="display:flex;align-items:center;gap:9px"><input type=checkbox name="s_vouchers_enabled" <?=st_on('vouchers_enabled',true)?'checked':''?>> <b style="font-size:13.5px">Voucher / promo aktif</b></span>
   <small class=flaphelp>Bila dimatikan, pelanggan tidak dapat memasukkan kode voucher.</small></label>
 </div>
 <div class="frow"><span></span><button class=btn>Simpan Tampilan</button></div>
</form>
<?php }?>

<p class=adnote>🔒 Pengaturan disimpan sekali dan dipakai bersama oleh halaman admin &amp; halaman pelanggan sehingga tampilan selalu konsisten.</p>

<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
