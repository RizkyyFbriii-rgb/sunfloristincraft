<?php require 'config.php';
$id=(int)($_GET['id']??0);
if(!user()){$_SESSION['next']=B."/success.php?id=$id";need();}
$s=$pdo->prepare("SELECT * FROM orders WHERE id=?");$s->execute([$id]);$o=$s->fetch();
if(!$o||((int)$o['user_id']!==(int)user()['id']&&user()['role']!='admin')){flash('Pesanan tidak ditemukan.','err');header('Location: account.php');exit;}
$it=$pdo->prepare("SELECT oi.qty,oi.price,oi.custom,p.name,p.image FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?");
$it->execute([$id]);$items=$it->fetchAll();
$pi=co_parse_pay($o['payment_method']);
$cod=$pi['type']==='cod';
$paid=(int)$o['paid']===1;
$ok=$paid||$cod;                     /* pembayaran berhasil / COD selesai */
$cancelled=$o['status']==='dibatalkan';
if($cancelled&&!$paid)flash('Pesanan ini dibatalkan.','err');

$paidAt=$o['paid_at']??null;if(!$paidAt)$paidAt=$o['created'];
$sub=0;foreach($items as $r)$sub+=$r['qty']*$r['price'];

$title=$cancelled?'Pesanan Dibatalkan':($ok?($cod?'Pesanan Berhasil Dibuat':'Pembayaran Berhasil'):'Menunggu Pembayaran');
$lead=$cancelled
 ? 'Pembayaran dan pengiriman pada pesanan ini dibatalkan. Stok produk telah kami kembalikan.'
 : ($ok
    ? ($cod
        ? 'Pesanan Anda sudah kami terima dan sedang disiapkan. Kurir akan menghubungi Anda untuk pembayaran tunai saat pesanan tiba.'
        : 'Terima kasih! Pembayaran Anda telah dikonfirmasi dan pesanan sedang kami siapkan untuk dikirim.')
    : 'Pesanan Anda sudah dibuat. Silakan selesaikan pembayaran agar pesanan segera diproses.');

shop_head('Pembayaran Berhasil');?>
<?=back_btn(B.'/index.php#katalog','Lanjut Belanja')?>
<div class=co-title><h2><?=e($title)?></h2></div>
<?=co_stepper(6,$id)?>

<div class="co-sec">
 <div class=succ>
  <div class="succ-ic" style="<?=($cancelled?'background:linear-gradient(145deg,#f08a8a,#d9534f);box-shadow:0 18px 40px #d9534f44':'')?>">
   <?php if($cancelled){?><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg><?php }else{?><svg viewBox="0 0 24 24"><path d="M4 12.5l5.2 5.2L20 7"/></svg><?php }?>
  </div>
  <div class=confetti><?=($cancelled?'':'<i></i><i></i><i></i><i></i><i></i>')?></div>
  <h2><?=e($title)?></h2>
  <p class=lead><?=e($lead)?></p>
  <span class=oid>Order ID #<?=e($o['id'])?></span>

  <div class=succ-grid style="margin-top:22px;text-align:left">
   <div class=sc><small>Waktu Transaksi</small><b><?=e($paidAt)?></b></div>
   <div class=sc><small>Metode Pembayaran</small><b><?=e($o['payment_method'])?></b></div>
   <div class=sc><small>Total Pembayaran</small><b class=pink><?=rp($o['total'])?></b></div>
   <div class=sc><small>Status Pembayaran</small><b><?=co_pay_pill($cancelled?'dibatalkan':(string)$o['payment_status'])?></b></div>
   <div class=sc><small>Status Pesanan</small><b><span class="tag <?=e($o['status'])?>"><?=str_replace('_',' ',e($o['status']))?></span></b></div>
   <div class=sc><small>Jasa Pengiriman</small><b><?=e($o['shipping_method'])?> · <?=($o['shipping_cost']?rp($o['shipping_cost']):'Gratis')?></b></div>
  </div>
 </div>
</div>

<div class=co-grid>
 <div class=co-main>
  <div class="co-sec">
   <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8h13l-1.1 12.5H6.6z"/><path d="M9 8V6.6a3 3 0 0 1 6 0V8"/></svg></i>Barang yang Dibeli</h3></div>
   <ul class=mini-list>
    <?php foreach($items as $r){?>
     <li><?=img($r['image'])?>
      <span class=mn><b><?=e($r['name'])?></b><span><?=rp($r['price'])?> × <?=$r['qty']?><?=($r['custom']?' · kustomisasi':'')?></span></span>
      <span class=mq><?=$r['qty']?> pcs</span><span class=mp><?=rp($r['qty']*$r['price'])?></span></li>
    <?php }?>
   </ul>
   <div class=kv style="border-top:1px dashed #f0e8ee;margin-top:8px"><span>Subtotal produk</span><span><?=rp($sub)?></span></div>
   <div class=kv><span>Ongkos kirim</span><span><?=($o['shipping_cost']?rp($o['shipping_cost']):'Gratis')?></span></div>
   <?php if((int)$o['discount']>0){?><div class="kv disc"><span>Diskon voucher <?=e($o['voucher_code'])?></span><span>- <?=rp($o['discount'])?></span></div><?php }?>
   <div class=tot><span>Total pembayaran</span><b><?=rp($o['total'])?></b></div>
  </div>

  <div class="co-sec">
   <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-5.7 7-11a7 7 0 1 0-14 0c0 5.3 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></i>Alamat Pengiriman</h3></div>
   <?=co_addr_card(co_order_addr($pdo,$o),['sel'=>1])?>
   <p class=co-note>Estimasi pengiriman <b><?=e(co_shipping()[$o['shipping_method']]['eta']??'—')?></b> sejak pesanan dikirim. Pantau statusnya melalui halaman pelacakan.</p>
  </div>

  <?php if($cancelled){?>
  <div class="co-sec"><div class="badbox" style="margin-top:0">Pesanan dibatalkan. Jika Anda pernah mentransfer, dana akan dikembalikan oleh tim kami.</div></div>
  <?php }?>

  <div class=succ-acts style="justify-content:flex-start">
   <a class="btn" href="<?=B?>/track.php?id=<?=$id?>">📦 Lihat Detail Pesanan</a>
   <?php if(!$ok&&!$cancelled){?><a class="btn" href="<?=B?>/pay.php?id=<?=$id?>">💳 Selesaikan Pembayaran</a><?php }?>
   <a class="btn line" href="<?=B?>/account.php">Riwayat Pesanan</a>
  </div>
 </div>

 <aside class=co-side>
  <div class=sum>
   <h3>Status Pesanan</h3>
   <ul class=track style="margin-top:6px">
    <?php
    $steps=[
      'menunggu_pembayaran'=>['Menunggu Pembayaran','Selesaikan pembayaran sesuai instruksi.'],
      'diproses'=>['Pesanan Dikonfirmasi','Pembayaran diterima, pesanan sedang dirangkai.'],
      'dikirim'=>['Pesanan Dikirim','Pesanan dalam perjalanan ke alamat Anda.'],
      'selesai'=>['Pesanan Selesai','Terima kasih sudah berbelanja.']];
    $keys=array_keys($steps);$cur=array_search($o['status'],$keys);$cur=$cur===false?0:$cur;
    foreach($keys as $i=>$k){$on=!$cancelled&&$i<=$cur;?>
     <li class="<?=$on?'on':'off'?>"><b><?=$steps[$k][0]?></b><span><?=$steps[$k][1]?></span></li>
    <?php }?>
   </ul>
   <?php if($cancelled)echo "<p class=warn>Pesanan dibatalkan, proses pengiriman tidak berlanjut.</p>";?>
   <div class=safety><span>🌸</span><div>Ada pertanyaan? Hubungi <b>0852 2160 4934</b> dan sebutkan Order ID <b>#<?=$id?></b>.</div></div>
  </div>
 </aside>
</div>
<?php shop_foot();?>
