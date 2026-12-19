<?php require 'config.php';
$rows=co_cart_rows($pdo);$sub=co_cart_sub($rows);
$vcode=(string)($_SESSION['co']['voucher']??'');$vinfo=null;$disc=0;
if($vcode!==''){$r=co_find_voucher($pdo,$vcode);if(isset($r['v'])){$vinfo=$r['v'];$disc=co_discount($vinfo,$sub);}else unset($_SESSION['co']['voucher']);}

/* ---- ONGKIR: satu nilai yang sama dipakai di semua tahap (keranjang s/d sukses) ----
   Pakai kutipan yang tersimpan di session bila ada; kalau belum, hitung untuk alamat
   yang akan dipilih di checkout (default) lalu simpan agar nilainya tidak berubah. */
$ships=co_shipping();
$shipSel=(string)($_SESSION['co']['ship']??'');if(!isset($ships[$shipSel]))$shipSel='Kurir Toko';
$quote=null;
if(!empty($ships[$shipSel]['dist'])){
 $co=&$_SESSION['co'];if(!is_array($co))$co=[];
 $q=$co['ship_q']??null;$aid=(int)($co['addr_id']??0);
 if($q&&$aid&&(int)($q['addr_id']??0)===$aid)$quote=$q;
 else{
  $uid=(user()&&user()['role']==='customer')?(int)user()['id']:0;
  $addrs=$uid?co_addresses($pdo,$uid):[];$a=null;
  if($aid)foreach($addrs as $ax)if((int)$ax['id']===$aid)$a=$ax;
  if(!$a&&$addrs)$a=$addrs[0];
  if($a){
   $res=co_ship_quote($pdo,$a,$shipSel);
   $quote=['addr_id'=>(int)$a['id'],'mode'=>$res['mode'],'km'=>$res['km'],'fee'=>(int)$res['fee'],'ok'=>$res['ok'],'msg'=>$res['msg']];
   $co['ship_q']=$quote;
  }
 }
}
$shipFee=$quote?(int)$quote['fee']:(int)$ships[$shipSel]['fee'];   /* tanpa alamat: tarif mulai (min. 3 km) */
$shipTxt='Mulai '.rp($shipFee).' <small style="color:#a294ad;font-weight:500">(sesuai alamat)</small>';
$shipLbl='Ongkos kirim (estimasi)';
if(empty($ships[$shipSel]['dist'])){                 /* metode tarif tetap (JNE / ambil di toko) */
 $shipTxt=$shipFee>0?rp($shipFee):'Gratis';$shipLbl='Ongkos kirim';
}elseif($quote){
 $f=(int)$quote['fee'];
 $suffix=$quote['ok']?(!empty($quote['km'])?' <small style="color:#a294ad;font-weight:500">('.co_km_fmt($quote['km']).' km)</small>':'')
                     :' <small style="color:#c98a2b;font-weight:500">(tarif tetap)</small>';
 $shipTxt=($f>0?rp($f):'Gratis').$suffix;
 $shipLbl=$quote['ok']?'Ongkos kirim':'Ongkos kirim (tarif tetap)';
}

if($_SERVER['REQUEST_METHOD']=='POST'){
 /* Sinkronisasi jumlah otomatis (dipanggil JS tanpa reload) — selalu dari client
    dalam bentuk snapshot penuh q[id], di-clamp 1..999, hanya id yang sudah di keranjang. */
 if(($_POST['act']??'')==='sync'){
  header('Content-Type: application/json; charset=utf-8');
  $cart=$_SESSION['cart']??[];
  foreach(($_POST['q']??[]) as $id=>$q){
   $id=(int)$id;if($id<1||!isset($cart[$id]))continue;   /* id asing diabaikan */
   $q=(int)$q;if($q<1)$q=1;if($q>999)$q=999;             /* qty tak boleh < 1 */
   $cart[$id]=$q;
  }
  $_SESSION['cart']=$cart;
  $rows=co_cart_rows($pdo);$sub=co_cart_sub($rows);
  $vcode=(string)($_SESSION['co']['voucher']??'');$disc=0;$vinfo=null;
  if($vcode!==''){$r=co_find_voucher($pdo,$vcode);if(isset($r['v'])){$vinfo=$r['v'];$disc=co_discount($vinfo,$sub);}else unset($_SESSION['co']['voucher']);}
  echo json_encode(['ok'=>1,'sub'=>rp($sub),'disc'=>$disc?('- '.rp($disc)):rp(0),'total'=>rp($sub+$shipFee-$disc),
    'ship'=>strip_tags($shipTxt),'ship_fee'=>$shipFee,
    'count'=>array_sum($cart),'vwarn'=>($vinfo&&$sub<(int)$vinfo['min_spend'])?1:0],JSON_UNESCAPED_UNICODE);
  exit;
 }
 if(isset($_POST['del'])){$id=(int)$_POST['del'];unset($_SESSION['cart'][$id],$_SESSION['cart_custom'][$id]);flash('Produk dihapus dari keranjang.');header('Location: cart.php');exit;}
 if(isset($_POST['upd'])){$cart=$_SESSION['cart']??[];$n=0;
  foreach(($_POST['q']??[]) as $id=>$q){$id=(int)$id;if($id<1)continue;$q=(int)$q;if($q>0){$cart[$id]=$q;$n+=$q;}else{unset($cart[$id],$_SESSION['cart_custom'][$id]);}}
  $_SESSION['cart']=$cart;flash($n?'Keranjang diperbarui.':'Keranjang kosong.');header('Location: cart.php');exit;}
 if(isset($_POST['vact'])){
  if($_POST['vact']==='add'){
   $r=co_find_voucher($pdo,$_POST['voucher']??'');
   if(isset($r['err']))flash($r['err'],'err');
   else{$v=$r['v'];$_SESSION['co']['voucher']=$v['code'];
    flash(($sub<(int)$v['min_spend'])?"Voucher disimpan, tapi minimal belanja ".rp($v['min_spend'])." untuk memakainya.":"Voucher {$v['code']} diterapkan — potongan ".rp(co_discount($v,$sub)).".");}
  }else{unset($_SESSION['co']['voucher']);flash('Voucher dihapus.');}
  header('Location: cart.php');exit;}
}
shop_head('Keranjang');?>
<?=back_btn(B.'/index.php#katalog','Lanjut Belanja')?>
<div class=co-title><h2>Keranjang Belanja</h2><?php if($rows)echo "<span class=pm-tag>".count($rows)." produk</span>";?></div>
<?=co_stepper(1)?>
<?php if(!$rows){?>
<div class="co-sec empty">
 <span class=big><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:40px;height:40px;color:var(--pink-d)"><circle cx="9.5" cy="19.5" r="1.6"/><circle cx="17.5" cy="19.5" r="1.6"/><path d="M2.5 4.5h3l2.6 11h10.2l2-8H6.4"/></svg></span>
 <b>Keranjang belanja Anda masih kosong</b>
 <p>Pilih rangkaian bunga favoritmu di katalog, lalu tambahkan ke keranjang untuk mulai berbelanja.</p>
 <a class="btn" href="<?=B?>/index.php#katalog">Lihat Katalog</a>
</div>
<?php shop_foot();exit;}?>

<div class=co-grid>
 <div class=co-main>
  <form method=post data-loading>
  <div class="co-sec">
   <div class="co-h"><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8h13l-1.1 12.5H6.6z"/><path d="M9 8V6.6a3 3 0 0 1 6 0V8"/></svg></i>Produk dalam keranjang</h3><span class="co-note" style="margin:0"><b id=sum-count><?=count($rows)?> barang</b></span></div>
   <?php foreach($rows as $r){$cu=$r['custom']?>
   <div class=cl-item>
    <div class=cl-p>
     <?=img($r['image'])?>
     <div style=min-width:0>
      <b><?=e($r['name'])?></b>
      <?php if($cu)echo "<span class=var>".e($cu)."</span>";?>
      <span class=price style="display:block;color:#8a8099;font-size:12.5px;margin-top:3px"><?=rp($r['price'])?> / pcs</span>
      <?php if($r['over'])echo "<span class=cl-warn>Jumlah melebihi stok (tersisa {$r['stock']})</span>";?>
     </div>
    </div>
    <div class=cl-r>
     <div class=qtybox>
      <button type=button data-act=dec aria-label=Kurangi>-</button>
      <input type=number name="q[<?=$r['id']?>]" value="<?=$r['qty']?>" min=1 max=999 data-price="<?=$r['price']?>" aria-label="Jumlah <?=$r['id']?>">
      <button type=button data-act=inc aria-label=Tambah>+</button>
     </div>
     <span class=cl-sub><?=rp($r['subtotal'])?></span>
     <button type=submit name=del value="<?=$r['id']?>" class=cl-del data-confirm="Hapus produk?" data-text="<?=e($r['name'])?> akan dihapus dari keranjang." data-icon="🗑️" data-cls="danger">✕ Hapus</button>
    </div>
   </div>
   <?php }?>
  </div>
  </form>
 </div>

 <aside class=co-side>
  <div class=sum>
   <form method=post>
   <h3>Ringkasan Belanja</h3>
   <div class=kv><span>Subtotal produk</span><span id=sum-sub><?=rp($sub)?></span></div>
   <div class=kv><span id=sum-ship-lbl><?=$shipLbl?></span><span id=sum-ship><?=$shipTxt?></span></div>

   <?php if($vinfo){?>
   <div class="kv disc"><span>Voucher <b style="color:var(--grn)"><?=e($vinfo['code'])?></b></span><span id=sum-disc data-code="<?=e($vinfo['code'])?>" data-type="<?=e($vinfo['type'])?>" data-val="<?=(int)$vinfo['value']?>" data-min="<?=(int)$vinfo['min_spend']?>" data-max="<?=(int)$vinfo['max_disc']?>"><?=rp($disc)?></span></div>
   <div class=vchip><b><?=e($vinfo['code'])?></b><span style="font-size:12px;color:#5f5770"><?=((int)$vinfo['min_spend']>0)?'Min. belanja '.rp($vinfo['min_spend']):'Tanpa minimum'?></span>
    <button type=submit name=vact value=remove class=off title=Hapus voucher style=margin-left:auto>✕</button></div>
   <p id=sum-vwarn class="err-msg <?=($sub<(int)$vinfo['min_spend'])?'':'hidden'?>">Belanja minimal <?=rp($vinfo['min_spend'])?> untuk memakai voucher ini.</p>
   <?php }elseif(st_on('vouchers_enabled',true)){?>
   <div class=kv><span>Diskon voucher</span><span id=sum-disc data-code="" data-type="" data-val="0" data-min="0" data-max="0" style="color:#a294ad!important;font-weight:500!important">Rp 0</span></div>
   <div class=vrow>
    <input name=voucher placeholder="Kode voucher" value="" maxlength=40 autocomplete=off>
    <button type=submit name=vact value=add class="btn alt">Pakai</button>
   </div>
   <p class=vhint>Coba kode: <b>WELCOME10</b> atau <b>HEMAT20000</b></p>
   <?php }else{?>
   <div class=kv><span>Diskon voucher</span><span id=sum-disc data-code="" data-type="" data-val="0" data-min="0" data-max="0" style="color:#a294ad!important;font-weight:500!important">Rp 0</span></div>
   <p class=vhint>Promo/voucher sedang dinonaktifkan toko.</p>
   <?php }?>

   <div class=tot><span>Total sementara</span><b id=sum-total data-ship="<?=$shipFee?>"><?=rp($sub+$shipFee-$disc)?></b></div>
   <a class="btn" href="<?=B?>/checkout.php?step=1" id=btn-checkout>Lanjut ke Checkout →</a>
   <p class=mininote>Total sudah termasuk ongkir<?=$quote?' dihitung dari alamat pengiriman Anda':' (estimasi minimal — nilai pasti muncul setelah alamat dipilih)'?>. Nilai ongkir yang sama dipakai di semua langkah checkout hingga pesanan dibuat.</p>
   <div class=safety><div><b>Belanja aman.</b> Data Anda hanya digunakan untuk memproses pesanan ini.</div></div>
   </form>
  </div>
 </aside>
</div>
<?php shop_foot();?>
