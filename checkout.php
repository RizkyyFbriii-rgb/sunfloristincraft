<?php require 'config.php';
$step=(int)($_GET['step']??1);if($step<1||$step>3)$step=1;
if(!user()){$_SESSION['next']=B."/checkout.php?step=$step";need();}
$u=user();$uid=(int)$u['id'];
$co=&$_SESSION['co'];if(!is_array($co))$co=[];
$rows=co_cart_rows($pdo);$sub=co_cart_sub($rows);
$vcode=(string)($co['voucher']??'');$vinfo=null;$disc=0;
if($vcode!==''){$r=co_find_voucher($pdo,$vcode);if(isset($r['v'])){$vinfo=$r['v'];$disc=co_discount($vinfo,$sub);}else unset($co['voucher']);}
$addrs=co_addresses($pdo,$uid);$ships=co_shipping();
if(!isset($ships[$co['ship']??'']))$co['ship']='';

/* ---------------- simpan perubahan ---------------- */
if($_SERVER['REQUEST_METHOD']=='POST'){
 $act=(string)($_POST['act']??'next1');

 if($act==='save_addr'){
  $aid=(int)($_POST['id']??0);
  $v=co_addr_input($_POST);
  if($v['err']){flash($v['err'],'err');header('Location: checkout.php?step=1'.($aid?'&edit='.$aid:((isset($_POST['id'])&&!isset($_GET['add']))?'':'&add=1')));exit;}
  $new=co_addr_save($pdo,$uid,$aid,$v['d']);
  if(!$new){flash('Alamat tidak ditemukan.','err');header('Location: checkout.php?step=1');exit;}
  flash($aid?'Alamat berhasil diperbarui.':'Alamat berhasil ditambahkan.');
  $co['addr_id']=$new;header('Location: checkout.php?step=1');exit;
 }
 if($act==='del_addr'){
  co_addr_delete($pdo,$uid,(int)($_POST['id']??0));
  if((int)($co['addr_id']??0)===(int)($_POST['id']??0))unset($co['addr_id']);
  flash('Alamat dihapus.');header('Location: checkout.php?step=1');exit;
 }
 if($act==='next1'){
  $aid=(int)($_POST['addr_id']??0);$ship=(string)($_POST['ship']??'');
  $ok=$pdo->prepare("SELECT * FROM addresses WHERE id=? AND user_id=?");$ok->execute([$aid,$uid]);
  if(!($a=$ok->fetch())){flash('Pilih alamat pengiriman terlebih dahulu.','err');header('Location: checkout.php?step=1');exit;}
  if(!isset($ships[$ship])){flash('Pilih jasa pengiriman terlebih dahulu.','err');header('Location: checkout.php?step=1');exit;}
  $co['addr_id']=$aid;$co['ship']=$ship;
  /* hitung (ulang) jarak & ongkir di server untuk alamat terpilih */
  if(!empty($ships[$ship]['dist'])){
   $res=co_ship_quote($pdo,$a,$ship);
   $co['ship_q']=['addr_id'=>$aid,'mode'=>$res['mode'],'km'=>$res['km'],'fee'=>(int)$res['fee'],'ok'=>$res['ok'],'msg'=>$res['msg']];
  }else unset($co['ship_q']);
  flash('Alamat dan jasa pengiriman disimpan.');header('Location: checkout.php?step=2');exit;
 }
 if($act==='next2'){
  $t=(string)($_POST['paytype']??'');$bk=(string)($_POST['bank']??'');$wl=(string)($_POST['wallet']??'');
  if(!in_array($t,['bank','qris','ewallet','cod'],true)){flash('Pilih metode pembayaran terlebih dahulu.','err');header('Location: checkout.php?step=2');exit;}
  if($t==='bank'&&!isset(co_banks()[$bk])){flash('Pilih bank tujuan transfer.','err');header('Location: checkout.php?step=2');exit;}
  if($t==='ewallet'&&!isset(co_wallets()[$wl])){flash('Pilih e-wallet tujuan.','err');header('Location: checkout.php?step=2');exit;}
  $co['paytype']=$t;$co['bank']=$t==='bank'?$bk:'';$co['wallet']=$t==='ewallet'?$wl:'';
  flash('Metode pembayaran dipilih.');header('Location: checkout.php?step=3');exit;
 }
 if($act==='create'){
  /* persetujuan Syarat & Ketentuan dicek di sisi server — tidak hanya oleh JS */
  if(empty($_POST['agree'])){flash('Centang persetujuan Syarat & Ketentuan terlebih dahulu.','err');header('Location: checkout.php?step=3');exit;}
  if(!$rows){flash('Keranjang kosong.','err');header('Location: cart.php');exit;}
  $aid=(int)($co['addr_id']??0);$ship=(string)($co['ship']??'');$t=(string)($co['paytype']??'');
  $s=$pdo->prepare("SELECT * FROM addresses WHERE id=? AND user_id=?");$s->execute([$aid,$uid]);$a=$s->fetch();
  if(!$a){flash('Alamat pengiriman belum dipilih.','err');header('Location: checkout.php?step=1');exit;}
  if(!isset($ships[$ship])){flash('Jasa pengiriman belum dipilih.','err');header('Location: checkout.php?step=1');exit;}
  if(!in_array($t,['bank','qris','ewallet','cod'],true)){flash('Metode pembayaran belum dipilih.','err');header('Location: checkout.php?step=2');exit;}
  $bk=isset(co_banks()[$co['bank']??''])?$co['bank']:'BCA';
  $wl=isset(co_wallets()[$co['wallet']??''])?$co['wallet']:'GoPay';
  /* ongkir dihitung ulang di server sesuai alamat terpilih (anti-manipulasi form) */
  $quote=null;$km=null;
  if(!empty($ships[$ship]['dist'])){
   $res=co_ship_quote($pdo,$a,$ship);$fee=(int)$res['fee'];$km=$res['km'];
   $quote=['addr_id'=>$aid,'mode'=>$res['mode'],'km'=>$res['km'],'fee'=>$fee,'ok'=>$res['ok'],'msg'=>$res['msg']];
  }else $fee=co_ship_fee($ship);
  $total=$sub+$fee-$disc;$isCod=$t==='cod';
  try{
   foreach($rows as $r)if($r['over'])throw new Exception("Jumlah pesanan untuk <b>".e($r['name'])."</b> melebihi stok yang tersedia.");
   $pdo->beginTransaction();
   $pdo->prepare("INSERT INTO orders(user_id,total,shipping_cost,ship_km,payment_method,shipping_method,address,receiver,receiver_phone,address_id,discount,voucher_code,status,paid,payment_status,payment_deadline,processed_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
    ->execute([$uid,$total,$fee,$km,co_pay_label($t,$t==='bank'?$bk:$wl),$ship,co_addr_line($a),$a['recipient'],$a['phone'],$aid,$disc,$vcode,
      $isCod?'diproses':'menunggu_pembayaran',0,'menunggu_pembayaran',$isCod?null:date('Y-m-d H:i:s',time()+86400),$isCod?date('Y-m-d H:i:s'):null]);
   $oid=(int)$pdo->lastInsertId();
   foreach($rows as $r){
    $pdo->prepare("INSERT INTO order_items(order_id,product_id,qty,price,custom) VALUES(?,?,?,?,?)")->execute([$oid,$r['id'],$r['qty'],$r['price'],$r['custom']]);
    stock_change($r['id'],-((int)$r['qty']),'pesanan',"Pesanan #$oid",'order',$oid,'sistem'); /* stok keluar + jejak riwayat */
   }
   $ref=co_ref($t,$t==='bank'?$bk:$wl,$oid);
   if($ref)$pdo->prepare("UPDATE orders SET payment_ref=? WHERE id=?")->execute([$ref,$oid]);
   if($disc>0&&$vinfo)$pdo->prepare("UPDATE vouchers SET used=used+1 WHERE id=?")->execute([(int)$vinfo['id']]);
   $pdo->commit();
  }catch(Throwable $x){try{$pdo->rollBack();}catch(Throwable $e){}flash($x->getMessage(),'err');header('Location: checkout.php?step=3');exit;}
  unset($_SESSION['cart'],$_SESSION['cart_custom']);
  unset($co['addr_id'],$co['ship'],$co['paytype'],$co['bank'],$co['wallet']);
  /* beri tahu admin: pesanan baru masuk + pantau stok menipis */
  notify_add('pesanan',"Pesanan baru #$oid",rp($total).' · '.co_pay_label($t,$t==='bank'?$bk:$wl).' — '.co_order_status_text($isCod?'diproses':'menunggu_pembayaran'),B.'/admin/order_detail.php?id='.$oid,"order:$oid");
  lowstock_notify();
  flash("Pesanan #$oid berhasil dibuat. Silakan selesaikan pembayaran.");
  header('Location: pay.php?id='.$oid);exit;
 }
 header('Location: checkout.php?step='.$step);exit;
}

/* ---------------- guard antar tahap ---------------- */
if($step>=2){
 $okA=(int)($co['addr_id']??0)>0&&isset($ships[$co['ship']??'']);
 if(!$okA){flash('Lengkapi alamat dan jasa pengiriman terlebih dahulu.','err');header('Location: checkout.php?step=1');exit;}
}
if($step>=3){
 if(!in_array($co['paytype']??'',['bank','qris','ewallet','cod'],true)){flash('Pilih metode pembayaran terlebih dahulu.','err');header('Location: checkout.php?step=2');exit;}
}

/* ---------------- data tampilan ---------------- */
$shipSel=$co['ship']??'';
$addrSel=null;foreach($addrs as $ax)if((int)$ax['id']===(int)($co['addr_id']??0))$addrSel=$ax;
if(!$addrSel&&$addrs)$addrSel=$addrs[0];
/* kutipan jarak (server) untuk alamat terpilih — dipakai di step 1..3 */
$quote=null;
if($shipSel&&!empty($ships[$shipSel]['dist'])&&$addrSel){
 $q=$co['ship_q']??null;
 if(!$q||(int)($q['addr_id']??0)!==(int)$addrSel['id']){
  $res=co_ship_quote($pdo,$addrSel,$shipSel);
  $q=['addr_id'=>(int)$addrSel['id'],'mode'=>$res['mode'],'km'=>$res['km'],'fee'=>(int)$res['fee'],'ok'=>$res['ok'],'msg'=>$res['msg']];
  $co['ship_q']=$q;
 }
 $quote=$q;
}
$fee=$shipSel?co_ship_fee($shipSel,$quote):0;
$paytype=$co['paytype']??'';$bank=$co['bank']??'';$wallet=$co['wallet']??'';
$pt=in_array($paytype,['bank','qris','ewallet','cod'],true)?$paytype:'';
$editA=null;foreach($addrs as $ax)if((int)$ax['id']===(int)($_GET['edit']??0))$editA=$ax;
if(isset($_GET['add']))$editA=null;
$showAdd=isset($_GET['add'])||(!$addrs&&!$editA);
/* mode tambah alamat (?step=1&add=1): form menampilkan field alamat baru,
   jadi tombol submit harus memakai act=save_addr (bukan next1) agar data tersimpan */
$addAct=$step===1&&isset($_GET['add']);

/* tombol aksi utama */
$needAddr=!$addrs;
$noAddrAct=$step===1&&$needAddr;
$editAct=$step===1&&$editA;
$actDefault=($noAddrAct||$editAct||$addAct)?'save_addr':($step===1?'next1':($step===2?'next2':'create'));
if($step===1&&($noAddrAct||$editAct||$addAct))$check="req:recipient:Nama penerima wajib diisi.;req:phone:Nomor telepon wajib diisi (minimal 8 digit).;req:address:Alamat lengkap wajib diisi.";
elseif($step===1)$check="radio:addr_id:Pilih salah satu alamat pengiriman.;radio:ship:Pilih jasa pengiriman terlebih dahulu.";
elseif($step===2)$check="radio:paytype:Pilih metode pembayaran terlebih dahulu.;radio:bank:Pilih bank tujuan transfer.:paytype=bank;radio:wallet:Pilih e-wallet tujuan.:paytype=ewallet";
else $check="chk:agree:Centang persetujuan Syarat & Ketentuan.";

$alabel=$pt==='bank'?'Transfer '.($bank?:'BCA'):($pt==='ewallet'?'E-Wallet '.($wallet?:'GoPay'):($pt==='qris'?'QRIS':($pt==='cod'?'COD (Bayar di Tempat)':'—')));

/* teks ringkas di card Ringkasan Pesanan — dua baris pendek & lengkap
   (estimasi waktu, lalu jarak dari toko) agar tidak bertumpuk satu kalimat.
   Pakai .mininote (bukan .mini) — .mini adalah kelas TOMBOL mungil di style.css
   yang memaksa display:inline-flex, membuat paragraf ini berhamburan. */
$miniTxt=$shipSel
 ? "<p class=mininote>Estimasi tiba <b>".e($ships[$shipSel]['eta'])."</b> setelah pesanan dikirim."
   .(($quote&&$quote['ok'])?"<br>Jarak pengiriman <b>".co_km_fmt($quote['km'])." km</b> dari lokasi toko.":'')
   ."</p>"
 : '';

/* tombol kembali — standar: pojok kiri atas, sebelum judul halaman */
if($editAct||$noAddrAct){$backH=B.'/'.($addrs?'checkout.php?step=1':'cart.php');$backL=$addrs?'Batal':'Keranjang';}
elseif($step>1){$backH=B.'/checkout.php?step='.($step-1);$backL='Kembali';}
else{$backH=B.'/cart.php';$backL='Keranjang';}

shop_head('Checkout');?>
<?=back_btn($backH,$backL)?>
<?php /* $step (1..3) = halaman checkout, sedangkan stepper punya 6 tahap
        (Keranjang=1 … Selesai=6): checkout.php?step=1 = tahap ke-2 (Alamat).
        Dipakai bersama agar nomor langkah & penanda aktif selalu sama. */
$stepNo=$step+1;$stepTotal=6;?>
<div class=co-title><h2>Checkout</h2><span class="co-note" style="margin:0">Langkah <?=$stepNo?> dari <?=$stepTotal?></span></div>
<?=co_stepper($stepNo)?>
<?php if(!$rows){?>
<div class="co-sec empty"><span class=big><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:40px;height:40px;color:var(--pink-d)"><circle cx="9.5" cy="19.5" r="1.6"/><circle cx="17.5" cy="19.5" r="1.6"/><path d="M2.5 4.5h3l2.6 11h10.2l2-8H6.4"/></svg></span><b>Keranjang kosong</b><p>Tidak ada produk yang bisa di-checkout saat ini.</p><a class="btn" href="<?=B?>/index.php#katalog">Lihat Katalog</a></div>
<?php shop_foot();exit;}?>

<form method=post id=f-co data-loading data-check="<?=e($check)?>">
<input type=hidden name=act value="<?=$actDefault?>">
<input type=hidden name=id id=co-id value="<?=$editA?(int)$editA['id']:0?>">

<div class=co-grid>
 <div class=co-main>

<?php if($step===1){?>
 <div class="co-sec" id=sec-alamat>
  <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-5.7 7-11a7 7 0 1 0-14 0c0 5.3 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></i>Alamat Pengiriman</h3>
   <?php if(!$editA&&!$showAdd)echo "<a class=lnk href=\"".B."/checkout.php?step=1&add=1\">+ Tambah Alamat</a>"?></div>

  <?php if($editA){?>
   <div class=afm><h4>Ubah Alamat — <?=e($editA['label'])?></h4>
    <div class=two><label>Label alamat<input name=label value="<?=e($editA['label'])?>" placeholder="Rumah, Kantor..." maxlength=40></label>
     <label>Nomor telepon<input name=phone value="<?=e($editA['phone'])?>" placeholder="0812xxxxxxx" maxlength=30></label></div>
    <label>Nama penerima<input name=recipient value="<?=e($editA['recipient'])?>" maxlength=100></label>
    <label>Alamat lengkap<textarea name=address rows=3 maxlength=250><?=e($editA['address'])?></textarea></label>
    <div class=two><label>Kota / Kabupaten<input name=city value="<?=e($editA['city'])?>" maxlength=80 placeholder="Depok"></label>
     <label>Kode pos<input name=postal value="<?=e($editA['postal'])?>" maxlength=12 placeholder="16411"></label></div>
    <div class=afbtn><a class="btn line" href="<?=B?>/checkout.php?step=1" style="text-align:center">Batal Ubah</a></div>
   </div>
  <?php }?>

  <?php if($showAdd){?>
  <div id=afm class="afm">
   <h4><?=($editA?'Ubah alamat':'Tambah Alamat Baru')?></h4>
   <div class=two>
    <label>Label alamat<input name=label value="Rumah" placeholder="Rumah, Kantor, Kos..." maxlength=40></label>
    <label>Nomor telepon<input name=phone placeholder="0812xxxxxxx" maxlength=30 value="<?=e($u['phone']??'')?>"></label>
   </div>
   <label>Nama penerima<input name=recipient placeholder="Nama lengkap penerima" maxlength=100 value="<?=e($u['name'])?>"></label>
   <label>Alamat lengkap<textarea name=address rows=3 maxlength=250 placeholder="Nama jalan, nomor rumah, RT/RW, kelurahan"></textarea></label>
   <div class=two>
    <label>Kota / Kabupaten<input name=city maxlength=80 placeholder="Depok"></label>
    <label>Kode pos<input name=postal maxlength=12 placeholder="16411"></label>
   </div>
   <?php if($addrs)echo "<div class=afbtn><a class='btn line' href='".B."/checkout.php?step=1'>Batal</a></div>";?>
  </div>
  <?php }?>

  <?php if(!$addrs){?>
   <div class="empty"><span class=big><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:40px;height:40px;color:var(--pink-d)"><path d="M12 21s7-5.7 7-11a7 7 0 1 0-14 0c0 5.3 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></span><b>Belum ada alamat tersimpan</b>
    <p>Isi data penerima dan alamat lengkap di atas, lalu tekan <b>Simpan Alamat</b> untuk melanjutkan checkout.</p></div>
  <?php }else{?>
  <div data-cards>
  <?php foreach($addrs as $a){$sel=$addrSel&&((int)$a['id']===(int)$addrSel['id']);?>
   <div class="addr <?=($sel?'sel':'')?>">
    <input type=radio name=addr_id value="<?=$a['id']?>" <?=($sel?'checked':'')?> data-r="<?=e($a['recipient'])?>" data-p="<?=e($a['phone'])?>" data-a="<?=e(co_addr_mini($a))?>" aria-label="Pilih alamat <?=e($a['recipient'])?>">
    <div class=ab>
     <div class=anm><?=e($a['recipient'])?></div>
     <div class=aph><i class=ai>☎</i><span><?=e($a['phone'])?></span></div>
     <div class=asep></div>
     <div class=atl><i class=ai>📍</i><span><?=nl2br(e(co_addr_mini($a)))?></span></div>
     <div class=afoot>
      <span class=abadges>
       <span class=alab><?=e($a['label'])?></span>
       <?php if((int)$a['is_default'])echo "<span class=adef>Utama</span>"?>
      </span>
      <span class=aact>
       <a class="btn line" href="<?=B?>/checkout.php?step=1&edit=<?=$a['id']?>">Ubah</a>
       <button type=submit class="btn line dl" name=act value=del_addr data-confirm="Hapus alamat ini?" data-text="<?=e($a['recipient'].' — '.co_addr_mini($a))?>" data-icon="🗑️" data-cls="danger" onclick="document.getElementById('co-id').value=<?=$a['id']?>">Hapus</button>
      </span>
     </div>
    </div>
   </div>
  <?php }?>
  </div>
  <?php }?>
 </div>

 <div class="co-sec" id=sec-kirim>
  <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 6.5h11v10h-11z"/><path d="M13.5 10h3.6l3.4 3.4v3.1h-7z"/><circle cx="7" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/></svg></i>Jasa Pengiriman</h3></div>
  <div data-cards>
  <?php foreach($ships as $k=>$v){$sel=$shipSel===$k;$isDist=!empty($v['dist']);
   $base=(int)$v['fee'];
   if($isDist&&$quote)$ff=(int)$quote['fee'];else $ff=$base;
   $feeTxt=$ff?($isDist&&!$quote?'mulai '.rp($base):rp($ff)):'Gratis';?>
   <label class="ship <?=($sel?'sel':'')?>">
    <input type=radio name=ship value="<?=e($k)?>" <?=($sel?'checked':'')?> data-fee="<?=$ff?>" data-dist="<?=$isDist?1:0?>" data-eta="<?=e($v['eta'])?>">
    <span class=sb><b><?=e($k)?></b><span><?=e($v['desc'])?></span></span>
    <span class=eta><?=e($v['eta'])?></span>
    <span class=fee><?=$feeTxt?></span>
   </label>
  <?php }?>
  </div>

  <div id=shipinfo-box><?php if($shipSel&&!empty($ships[$shipSel]['dist'])&&$quote){
   if($quote['ok']){?>
    <div class=shipinfo><span class=si-i>📍</span><div><b>Jarak pengiriman: <?=co_km_fmt($quote['km'])?> km</b>
     <span>Ongkir <?=e($shipSel)?> <b><?=rp($quote['fee'])?></b> · rute mengemudi dari lokasi toko ke alamat terpilih.</span></div></div>
   <?php }else{?>
    <div class="shipinfo warn"><span class=si-i>!</span><div><b>Jarak belum dapat dihitung</b><span><?=e($quote['msg'])?></span></div></div>
   <?php }
  }?></div>
  <p class=co-note>Ongkir <b>Kurir Toko</b> dihitung otomatis mengikuti jarak rute jalan dari lokasi toko ke alamat terpilih: s/d 3 km Rp 6.000, lalu Rp 2.000 tiap 0,5 km berikutnya (dibulatkan ke atas) — contoh: 4,5 km = Rp 9.000. Nilai ongkir ini sama persis di semua langkah hingga pesanan dibuat.</p>
 </div>
<?php }?>

<?php if($step===2){?>
 <div class="co-sec">
  <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-5.7 7-11a7 7 0 1 0-14 0c0 5.3 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></i>Alamat Pengiriman</h3><a class=lnk href="<?=B?>/checkout.php?step=1">Ubah alamat</a></div>
  <?=co_addr_card($addrSel,['sel'=>1])?>
 </div>

 <div class="co-sec">
  <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="6" width="19" height="12" rx="2.2"/><circle cx="12" cy="12" r="2.8"/><path d="M6 9.5h.01M18 14.5h.01"/></svg></i>Metode Pembayaran</h3></div>
  <p class=sub>Pilih satu metode pembayaran. Detail pembayaran dibuat khusus untuk pesanan Anda pada langkah berikutnya.</p>
  <div data-cards>

   <div class="pm <?=($pt==='bank'?'sel':'')?>" data-pm=bank>
    <label class=pm-h><input type=radio name=paytype value=bank <?=($pt==='bank'?'checked':'')?>>
     <span class=pm-ic><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 10 12 4.5 20.5 10"/><path d="M5.5 10.5V18M9.7 10.5V18M14.3 10.5V18M18.5 10.5V18"/><path d="M3.5 20.5h17"/></svg></span>
     <span class=pb><b>Transfer Bank</b><span>BCA, BRI, BNI, Mandiri, BSI — Virtual Account</span></span>
     <span class="pm-tag">Instan</span></label>
    <div class=pm-body>
     <p class=lead>Nomor Virtual Account dibuat otomatis khusus untuk pesanan Anda setelah pesanan dibuat. Tinggal transfer tepat sampai digit terakhir.</p>
     <div class=bgrid>
      <?php foreach(co_banks() as $bk=>$bv):?>
       <label class="bank <?=($bank===$bk?'sel':'')?>"><input type=radio name=bank value="<?=e($bk)?>" <?=($bank===$bk?'checked':'')?>>
        <span class=bl style="background:<?=$bv['bg']?>"><?=e($bv['short'])?></span>
        <span class=bn><?=e($bv['label'])?><span class=bd>Virtual Account</span></span></label>
      <?php endforeach?>
     </div>
     <p class=lead style="margin-bottom:0">Belum punya rekening di bank tersebut? Pilih bank lain yang Anda miliki.</p>
    </div>
   </div>

   <div class="pm <?=($pt==='qris'?'sel':'')?>" data-pm=qris>
    <label class=pm-h><input type=radio name=paytype value=qris <?=($pt==='qris'?'checked':'')?>>
     <span class=pm-ic><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="1.2"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.2"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.2"/><path d="M13.5 13.5h3.2v3.2h-3.2zM20 13.5v3.2M13.5 20h3.2M20 20h.01"/></svg></span>
     <span class=pb><b>QRIS</b><span>Scan pakai aplikasi bank atau e-wallet apa saja</span></span>
     <span class="pm-tag">Satu QR</span></label>
    <div class=pm-body>
     <p class=lead style="margin-bottom:0">QRIS menampilkan QR pembayaran unik untuk pesanan Anda, lengkap dengan nominal dan batas waktu. Mendukung m-banking, GoPay, DANA, OVO, ShopeePay, dan lainnya.</p>
    </div>
   </div>

   <div class="pm <?=($pt==='ewallet'?'sel':'')?>" data-pm=ewallet>
    <label class=pm-h><input type=radio name=paytype value=ewallet <?=($pt==='ewallet'?'checked':'')?>>
     <span class=pm-ic><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5h10.2a1.3 1.3 0 0 1 1.3 1.3V7.5"/><rect x="4" y="7.5" width="16" height="12" rx="2.5"/><path d="M16 13.5h4"/><circle cx="16.4" cy="13.5" r="1" fill="currentColor" stroke="none"/></svg></span>
     <span class=pb><b>E-Wallet</b><span>GoPay, DANA, OVO, ShopeePay</span></span>
     <span class="pm-tag dim">Simulasi</span></label>
    <div class=pm-body>
     <p class=lead>Pilih e-wallet yang akan digunakan. Nomor tujuan dan instruksi lengkap tampil di halaman pembayaran.</p>
     <div class=bgrid>
      <?php foreach(co_wallets() as $wk=>$wv):?>
       <label class="bank <?=($wallet===$wk?'sel':'')?>"><input type=radio name=wallet value="<?=e($wk)?>" <?=($wallet===$wk?'checked':'')?>>
        <span class=bl style="background:<?=$wv['bg']?>"><?=e($wv['short'])?></span>
        <span class=bn><?=e($wv['label'])?><span class=bd>Transfer saldo</span></span></label>
      <?php endforeach?>
     </div>
    </div>
   </div>

   <div class="pm <?=($pt==='cod'?'sel':'')?>" data-pm=cod>
    <label class=pm-h><input type=radio name=paytype value=cod <?=($pt==='cod'?'checked':'')?>>
     <span class=pm-ic><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="6" width="19" height="12" rx="2.2"/><circle cx="12" cy="12" r="2.8"/><path d="M6 9.5h.01M18 14.5h.01"/></svg></span>
     <span class=pb><b>Bayar di Tempat (COD)</b><span>Siapkan uang pas saat kurir tiba</span></span>
     <span class="pm-tag dim">Tunai</span></label>
    <div class=pm-body>
     <p class=lead style="margin-bottom:0">Pesanan langsung diproses dan dibayar tunai kurir saat diterima. Mohon siapkan nominal tepat karena kurir mungkin tidak menyediakan kembalian.</p>
    </div>
   </div>

  </div>
 </div>
<?php }?>

<?php if($step===3){?>
 <div class="co-sec">
  <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-5.7 7-11a7 7 0 1 0-14 0c0 5.3 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></i>Alamat Pengiriman</h3><a class=lnk href="<?=B?>/checkout.php?step=1">Ubah</a></div>
  <?=co_addr_card($addrSel,['sel'=>1])?>
 </div>

 <div class="co-sec">
  <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 6.5h11v10h-11z"/><path d="M13.5 10h3.6l3.4 3.4v3.1h-7z"/><circle cx="7" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/></svg></i>Pengiriman & Pembayaran</h3><a class=lnk href="<?=B?>/checkout.php?step=1">Ubah pengiriman</a></div>
  <div class=kv><span>Jasa pengiriman</span><span><?=e($shipSel)?> (<?=$fee?rp($fee):'Gratis'?>)</span></div>
  <?php if($quote&&$quote['ok'])echo "<div class=kv><span>Jarak pengiriman</span><span>".co_km_fmt($quote['km'])." km</span></div>";?>
  <div class=kv><span>Estimasi tiba</span><span><?=e($ships[$shipSel]['eta']??'—')?></span></div>
  <div class=kv><span>Metode pembayaran</span><span><?=e($alabel)?></span></div>
  <div class=co-h style="margin:14px 0 0"><span class="co-note" style="margin:0">Masih bisa diubah sebelum pesanan dibuat.</span><a class=lnk href="<?=B?>/checkout.php?step=2">Ubah metode bayar</a></div>
 </div>

 <div class="co-sec">
  <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8h13l-1.1 12.5H6.6z"/><path d="M9 8V6.6a3 3 0 0 1 6 0V8"/></svg></i>Produk yang dipesan</h3></div>
  <ul class=mini-list>
   <?php foreach($rows as $r){?>
    <li><?=img($r['image'])?>
     <span class=mn><b><?=e($r['name'])?></b><span><?=rp($r['price'])?> × <?=$r['qty']?><?=($r['custom']?' · ada kustomisasi':'')?></span></span>
     <span class=mq><?=$r['qty']?> pcs</span><span class=mp><?=rp($r['subtotal'])?></span></li>
   <?php }?>
  </ul>
  <?php if($vinfo)echo "<div class=okbox>Voucher <b>".e($vinfo['code'])."</b> dipakai — potongan ".rp($disc)." · <a href='".B."/cart.php'>ubah di keranjang</a></div>";?>
 </div>

 <div class="co-sec">
  <label class=frow style="justify-content:flex-start;align-items:flex-start;gap:10px;margin-top:0">
   <input type=checkbox name=agree value=1 style="margin-top:3px">
   <span style="font-size:13px;color:#5f5770;line-height:1.7">Saya menyetujui <b>Syarat & Ketentuan</b> Sunfloristincraft dan memastikan alamat serta detail pesanan sudah benar.</span>
  </label>
 </div>
<?php }?>

 </div>

 <aside class=co-side>
  <div class=sum>
   <h3>Ringkasan Pesanan</h3>
   <div class=kv><span>Produk</span><span><?=count($rows)?> item</span></div>
   <div class=kv><span>Subtotal</span><span><?=rp($sub)?></span></div>
   <div class=kv><span>Ongkos kirim</span><span id=co-sum-ship><?=($shipSel?($fee?rp($fee):'Gratis'):'Belum dipilih')?></span></div>
   <?php if($vinfo){?>
   <div class="kv disc"><span>Voucher <?=e($vinfo['code'])?></span><span><?=rp($disc)?></span></div>
   <?php }else{?>
   <div class="kv mut"><span>Voucher</span><span><a href="<?=B?>/cart.php" style="font-size:12.5px">+ Pakai voucher</a></span></div>
   <?php }?>
   <div class=tot><span>Total pembayaran</span><b id=co-sum-total data-sub="<?=$sub?>" data-disc="<?=$disc?>"><?=rp($sub+$fee-$disc)?></b></div>
    <?=$shipSel?$miniTxt:'<p class=mininote>Pilih jasa pengiriman untuk melihat total akhir.</p>'?>
   <div class=safety><div><b>Checkout aman.</b> Tidak ada pembayaran yang diproses sebelum Anda menekan tombol bayar.</div></div>
  </div>
 </aside>
</div>

<div class=acts-bar>
 <?php if($editAct){?>
  <button class="btn" type=submit>💾 Simpan Perubahan Alamat</button>
 <?php }elseif($noAddrAct||$addAct){?>
  <button class="btn" type=submit>💾 Simpan Alamat & Lanjut</button>
 <?php }elseif($step<3){?>
  <button class="btn" type=submit><?=$step===1?'Lanjut ke Metode Pembayaran →':'Lanjut ke Konfirmasi Pesanan →'?></button>
 <?php }else{?>
  <button class="btn" type=submit>Buat Pesanan & Bayar</button>
 <?php }?>
</div>

</form>
<?php shop_foot();?>
