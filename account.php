<?php require 'config.php';need();
$s=$pdo->prepare("SELECT * FROM orders WHERE user_id=? ORDER BY id ASC");$s->execute([user()['id']]);
$riwayat=[];$no=0;foreach($s as $o){$o['no']=++$no;$riwayat[]=$o;}$riwayat=array_reverse($riwayat);

/* item tiap pesanan (thumbnail, nama, jumlah, harga) — satu query anti N+1 */
$items=[];
if($riwayat){
 $ids=array_values(array_unique(array_map(fn($o)=>(int)$o['id'],$riwayat)));
 $in=implode(',',$ids);
 foreach($pdo->query("SELECT oi.order_id,oi.product_id,oi.qty,oi.price,oi.custom,p.name,p.image
   FROM order_items oi LEFT JOIN products p ON p.id=oi.product_id
   WHERE oi.order_id IN($in) ORDER BY oi.id") as $it)$items[(int)$it['order_id']][]=$it;
}

shop_head('Akun');?>
<style>.shop .wrap>h2{color:var(--pink-d)}
@media(max-width:760px){.shop .wrap>h2{font-size:22px}}</style>
<div class=co-title style="display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap">
 <h2>Riwayat Pesanan</h2>
 <span class="co-note" style="margin:0;display:flex;align-items:center;gap:8px"><?=avatar_html(user(),'',26)?><span>Halo, <b><?=e(user()['name'])?></b> · <a class=alink href="<?=B?>/profile.php">Kelola Profil</a></span></span>
</div>

<?php $wait=array_filter($riwayat,fn($o)=>(int)$o['paid']===0&&$o['status']!=='dibatalkan'); if($wait){?>
<div class="paytop wait" style="margin-bottom:16px">
 <div class=pt-l><span class=pt-i>⏳</span><div>
  <span class=pt-t>Anda punya <?=count($wait)?> pesanan menunggu pembayaran</span>
  <span class=pt-s>Selesaikan pembayaran agar pesanan segera diproses.</span></div></div>
 <a class="btn" href="<?=B?>/pay.php?id=<?=reset($wait)['id']?>" style="margin:0">Bayar Sekarang →</a>
</div>
<?php }?>

<?php
/* notifikasi status pesanan aktif (terbaru) */
$aktif=null;
foreach($riwayat as $ox){if((int)$ox['paid']===1&&in_array($ox['status'],['diproses','dikirim'],true)){$aktif=$ox;break;}}
/* pengingat ulasan: produk dari pesanan selesai yang belum diulas */
$rem=[];
$rm=$pdo->prepare("SELECT DISTINCT p.id,p.name FROM order_items oi JOIN orders o ON o.id=oi.order_id JOIN products p ON p.id=oi.product_id
  WHERE o.user_id=? AND o.status='selesai' AND NOT EXISTS(SELECT 1 FROM reviews r WHERE r.product_id=oi.product_id AND r.user_id=o.user_id)
  ORDER BY o.id DESC LIMIT 3");
$rm->execute([(int)user()['id']]);$rem=$rm->fetchAll();
?>
<?php if($aktif){?>
<div class="paytop wait" style="margin-bottom:16px">
 <div class=pt-l><span class=pt-i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:20px;height:20px;color:var(--pink-d)"><path d="M2.5 6.5h11v10h-11z"/><path d="M13.5 10h3.6l3.4 3.4v3.1h-7z"/><circle cx="7" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/></svg></span><div>
  <span class=pt-t>Pesanan #<?=$aktif['id']?> <?=($aktif['status']==='dikirim'?'sedang dikirim':'sedang kami proses')?></span>
  <span class=pt-s><?=($aktif['status']==='dikirim'?'Kurir dalam perjalanan ke alamat Anda.':'Tim kami sedang merangkai pesanan Anda.')?> Estimasi tiba <?=e(co_shipping()[$aktif['shipping_method']]['eta']??'—')?> setelah dikirim.</span></div></div>
 <a class="btn" href="<?=B?>/track.php?id=<?=$aktif['id']?>" style="margin:0">Lacak Pesanan →</a>
</div>
<?php }?>
<?php if($rem){?>
<div class="paytop wait" style="margin-bottom:16px;background:#fdf3f8;border-color:#f6cfe0">
 <div class=pt-l><span class=pt-i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:20px;height:20px;color:var(--pink-d)"><path d="M12 4.6l2.2 4.4 4.9.7-3.5 3.4.8 4.9-4.4-2.3-4.4 2.3.8-4.9-3.5-3.4 4.9-.7z"/></svg></span><div>
  <span class=pt-t>Beri ulasan untuk <?=count($rem)?> produk dari pesanan yang selesai</span>
  <span class=pt-s>Pengalaman Anda membantu pembeli lain: <?=e(implode(', ',array_column($rem,'name')))?>.</span></div></div>
 <a class="btn" href="<?=B?>/product.php?id=<?=$rem[0]['id']?>#ulasan" style="margin:0">Tulis Ulasan →</a>
</div>
<?php }?>

<?php if(!$riwayat){?>
<div class="co-sec empty"><span class=big><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:40px;height:40px;color:var(--pink-d)"><path d="M6 3.5h12v17l-2-1.4-2 1.4-2-1.4-2 1.4-2-1.4z"/><path d="M9 8.5h6M9 12.5h6"/></svg></span><b>Belum ada pesanan</b><p>Pesanan yang Anda buat akan tampil di sini beserta status pembayaran dan pengirimannya.</p><a class="btn" href="<?=B?>/index.php#katalog">Mulai Belanja</a></div>
<?php }else{?>
<div class=olist>
<?php foreach($riwayat as $o){
 $ps=(string)$o['payment_status'];if((int)$o['paid']===1)$ps='berhasil';if($o['status']==='dibatalkan')$ps='dibatalkan';
 $waitPay=(int)$o['paid']===0&&$o['status']!=='dibatalkan';
 $its=$items[(int)$o['id']]??[];$nitem=array_sum(array_map(fn($i)=>(int)$i['qty'],$its));
 $date=date('d M Y, H:i',strtotime($o['created']));?>
<article class=ocard>
 <div class=oc-head>
  <div class=oc-id><b>Pesanan #<?=e($o['id'])?></b><span><?=$date?></span></div>
  <div class=oc-tags><?=co_pay_pill($ps)?><span class="tag <?=e($o['status'])?>"><?=str_replace('_',' ',e($o['status']))?></span></div>
 </div>
 <div class=oc-items>
  <?php if(!$its){?><div class=oc-item><div class=oc-in><b>Detail produk tidak tersedia</b><span>Pesanan ini dibuat sebelum sistem rincian produk.</span></div></div>
  <?php }else foreach($its as $it){$nm=$it['name']??'Produk';?>
  <div class=oc-item>
   <a class=oc-thumb href="<?=B?>/product.php?id=<?=intval($it['product_id'])?>"><?=img($it['image'],$nm)?></a>
   <div class=oc-in>
    <b title="<?=e($nm)?>"><?=e($nm)?></b>
    <span><?=intval($it['qty'])?> × <?=rp($it['price'])?><?php if($it['custom'])echo ' · '.e(mb_strimwidth($it['custom'],0,70,'…'));?></span>
   </div>
   <span class=oc-qty><?=intval($it['qty'])?> barang</span>
  </div>
  <?php }?>
 </div>
 <div class=oc-foot>
  <div class=oc-meta>
   <div><span class=lb>Total Pembayaran</span><span class=big><?=rp($o['total'])?></span></div>
   <div><span class=lb>Subtotal Produk</span><span class=vl><?php $st=0;foreach($its as $i2)$st+=$i2['qty']*$i2['price'];echo rp($st)?></span></div>
   <div><span class=lb>Ongkos Kirim</span><span class=vl><?=((int)$o['shipping_cost']>0?rp($o['shipping_cost']):'Gratis')?><?=(!empty($o['ship_km'])?' · '.co_km_fmt($o['ship_km']).' km':'')?></span></div>
   <?php if((int)$o['discount']>0)echo "<div><span class=lb>Diskon Voucher</span><span class=vl style='color:var(--grn)'>- ".rp($o['discount'])."</span></div>";?>
   <div><span class=lb>Metode Pembayaran</span><span class=vl><?=e($o['payment_method']?:'Belum dipilih')?></span></div>
   <div><span class=lb>Jumlah Produk</span><span class=vl><?=($nitem?:count($its))?> barang</span></div>
  </div>
  <div class=rowacts>
   <a class="btn alt" href="<?=B?>/track.php?id=<?=$o['id']?>">Lihat Detail</a>
   <?php if($waitPay)echo "<a class='btn' href='".B."/pay.php?id={$o['id']}'>Bayar Sekarang</a>";?>
   <?php if((int)$o['paid']===1)echo "<a class='btn alt' href='".B."/retur.php?id={$o['id']}'>Ajukan Retur</a>";?>
  </div>
 </div>
</article>
<?php }?>
</div>
<?php }shop_foot();
