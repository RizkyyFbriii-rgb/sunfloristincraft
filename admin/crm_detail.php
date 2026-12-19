<?php require '../config.php';need(true);
/* =========================================================
   DETAIL PELANGGAN (CRM)
   ---------------------------------------------------------
   Ringkasan loyalitas, kontak, produk favorit, riwayat
   pesanan valid, retur & catatan admin privat.
   ========================================================= */
$id=(int)($_GET['id']??0);
$st=$pdo->prepare("SELECT * FROM users WHERE id=? AND role='customer'");$st->execute([$id]);$c=$st->fetch();
if(!$c){flash('Pelanggan tidak ditemukan.','err');header('Location: crm.php');exit;}

/* pesanan: tampilkan semua, tapi hitung hanya yang valid untuk angka keuangan */
$st=$pdo->prepare("SELECT o.* FROM orders o WHERE o.user_id=? ORDER BY o.id DESC");$st->execute([$id]);$orders=$st->fetchAll();

$sv=$pdo->prepare("SELECT COUNT(*) c,COALESCE(SUM(total),0) t,COALESCE(AVG(total),0) a FROM orders o WHERE o.user_id=? AND ".sales_cond());
$sv->execute([$id]);$s=$sv->fetch();
$st2=$pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id=?");$st2->execute([$id]);$nAll=(int)$st2->fetchColumn();
$st3=$pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id=? AND status='dibatalkan'");$st3->execute([$id]);$nBatal=(int)$st3->fetchColumn();

$st4=$pdo->prepare("SELECT COUNT(*) c,COALESCE(SUM(r.qty),0) q FROM returns r WHERE r.user_id=?");$st4->execute([$id]);$ret=$st4->fetch();
$st5=$pdo->prepare("SELECT COUNT(*) FROM returns r WHERE r.user_id=? AND r.status='disetujui'");$st5->execute([$id]);$retOk=(int)$st5->fetchColumn();

$st6=$pdo->prepare("SELECT p.name,SUM(i.qty) q FROM order_items i JOIN orders o ON o.id=i.order_id JOIN products p ON p.id=i.product_id WHERE o.user_id=? AND ".sales_cond('o')." GROUP BY p.id,p.name ORDER BY q DESC LIMIT 6");
$st6->execute([$id]);$fav=$st6->fetchall();

$st7=$pdo->prepare("SELECT voucher_code,COALESCE(SUM(discount),0) d,COUNT(*) c FROM orders o WHERE o.user_id=? AND o.voucher_code IS NOT NULL AND o.voucher_code<>'' AND ".sales_cond('o')." GROUP BY voucher_code");
$st7->execute([$id]);$vchs=$st7->fetchAll();

$st8=$pdo->prepare("SELECT r.*,p.name pn FROM reviews r JOIN products p ON p.id=r.product_id WHERE r.user_id=? ORDER BY r.id DESC LIMIT 10");
$st8->execute([$id]);$revs=$st8->fetchAll();

$st9=$pdo->prepare("SELECT MIN(created) f, MAX(created) l FROM orders WHERE user_id=? AND paid=1");$st9->execute([$id]);$span=$st9->fetch();

$lastPay=$s['c']?(float)$s['t']:0;
$avg=$s['c']?(float)$s['a']:0;

adm_head('CRM Pelanggan','crm');?>
<div class=pagehead>
 <div>
  <p style="margin:0 0 6px"><a class=csub href="<?=B?>/admin/crm.php">← Kembali ke CRM</a></p>
  <h2><?=e($c['name'])?></h2>
  <p><?=e($c['email'])?><?=($c['phone']?' · '.e($c['phone']):'')?> · bergabung <b><?=e(date('d M Y',strtotime($c['created'])))?></b>
   <?php if((float)$s['t']>=1000000)echo ' <span class="tag selesai">VIP</span>';?></p>
 </div>
 <div class=pageacts>
  <a class="btn line" href="<?=B?>/admin/orders.php?q=<?=rawurlencode($c['email'])?>">Lihat Pesanan</a>
  <button class="btn line" type=button onclick=window.print()>🖨 Cetak</button>
 </div>
</div>

<div class="stats">
 <div class="st rose"><div><span>Pesanan Valid</span><b><?=number_format((int)$s['c'],0,',','.')?></b><small class=stsub>dari <?=number_format($nAll,0,',','.')?> total<?=($nBatal?' · '.number_format($nBatal,0,',','.').' dibatalkan':'')?></small></div></div>
 <div class="st green"><div><span>Total Belanja Valid</span><b><?=rp($s['t'])?></b><small class=stsub>terbayar &amp; tidak dibatalkan</small></div></div>
 <div class="st yellow"><div><span>Rata-rata Pesanan</span><b><?=rp($avg)?></b><small class=stsub><?=number_format((int)$s['c'],0,',','.')?> transaksi</small></div></div>
 <div class="st pink"><div><span>Pengajuan Retur</span><b><?=number_format((int)$ret['c'],0,',','.')?></b><small class=stsub><?=number_format($retOk,0,',','.')?> disetujui · <?=number_format((int)$ret['q'],0,',','.')?> unit</small></div></div>
</div>

<div class="grid2 split48">
 <div class=card>
  <div class=cardh><h3>Informasi Kontak</h3></div>
  <div class=tablewrap><table class=adtable>
   <tr><td style="width:170px">Nama</td><td><b><?=e($c['name'])?></b></td></tr>
   <tr><td>Email</td><td><?=e($c['email'])?></td></tr>
   <tr><td>Telepon</td><td><?=e($c['phone'])?:'-'?></td></tr>
   <tr><td>Bergabung</td><td><?=e(date('d M Y H:i',strtotime($c['created'])))?></td></tr>
   <tr><td>Periode belanja</td><td><?=($span['f']?e(date('d M Y',strtotime($span['f']))).' – '.e(date('d M Y',strtotime($span['l']))):'<span class=csub>belum ada</span>')?></td></tr>
   <tr><td>Voucher terpakai</td><td><?php if(!$vchs)echo '<span class=csub>—</span>';else foreach($vchs as$v)echo '<span class="tag diproses" style="margin:2px 4px 2px 0">'.e($v['voucher_code']).' · '.rp($v['d']).'</span>';?></td></tr>
  </table></div>
  <form method=post class=adform style="margin-top:12px">
   <input type=hidden name=a value=note><input type=hidden name=id value=<?=$id ?>>
   <label class=flabel>Catatan admin (privat)<textarea name=note rows=3 placeholder="mis. Pelanggan suka mawar putih, kirim sore..."><?=e($c['notes']??'')?></textarea>
    <small class=flaphelp>Hanya terlihat oleh admin — tidak ditampilkan ke pelanggan.</small></label>
   <button class="btn alt">Simpan Catatan</button>
  </form>
  <p class=adnote>🔒 Informasi pelanggan adalah data privat dan hanya digunakan untuk keperluan pelayanan pesanan.</p>
 </div>

 <div class=card>
  <div class=cardh><h3>Produk Favorit</h3><span class=csub>transaksi valid</span></div>
  <?php if(!$fav)echo "<p class=adempty>Belum ada pembelian.</p>";else{?>
  <div class=tablewrap><table class=adtable>
   <?php foreach($fav as$f){$q=(int)$f['q'];?>
   <tr><td><b><?=e($f['name'])?></b></td><td class=num>×<?=number_format($q,0,',','.')?></td></tr>
   <?php }?>
  </table></div>
  <p class=adnote>Berbasis jumlah unit terjual dari pesanan yang <b>sudah dibayar &amp; tidak dibatalkan</b>.</p>
  <?php }?>

  <div class=cardh style="margin-top:16px"><h3>Ulasan Diberikan</h3></div>
  <?php if(!$revs)echo "<p class=adempty>Belum menulis ulasan.</p>";else{?>
  <ul class=notiflist>
   <?php foreach($revs as$r){?>
   <li><span class=nico>⭐</span><div><b><?=e($r['pn'])?> — <?=(int)$r['rating']?> ★</b>
    <p><?=e($r['comment']?:'(tanpa komentar)')?><?=((int)$r['hidden']?' <span class="tag dibatalkan">tersembunyi</span>':'')?></p>
    <small class=csub><?=e(date('d M Y',strtotime($r['created'])))?></small></div></li>
   <?php }?>
  </ul>
  <?php }?>
 </div>
</div>

<div class="card cardtable">
 <div class=cardh><h3>Riwayat Pesanan</h3><span class=csub><?=number_format($nAll,0,',','.')?> pesanan · <?=number_format((int)$s['c'],0,',','.')?> valid</span></div>
 <?php if(!$orders)echo "<p class=adempty>Pelanggan ini belum pernah memesan.</p>";else{?>
 <div class=tablewrap><table class="adtable striped">
  <tr><th class=num>#<th>Tanggal<th class=num>Total<th>Pembayaran<th>Pengiriman<th>Status<th>Aksi</tr>
  <?php $no=0;foreach($orders as$o){$no++;$valid=(int)$o['paid']===1&&$o['payment_status']==='berhasil'&&$o['status']!=='dibatalkan';?>
  <tr>
   <td class=num><a class=olink href="order_detail.php?id=<?=e($o['id'])?>">#<?=e($o['id'])?></a>
    <?=($valid?'':'<br><span class="tag dibatalkan">tak dihitung</span>')?></td>
   <td class=nowrap><small><?=e(date('d M Y H:i',strtotime($o['created'])))?></small></td>
   <td class=num><b><?=rp($o['total'])?></b></td>
   <td class=nowrap><small><?=e($o['payment_method'])?><?=((int)$o['paid']?' ✔':'')?></small></td>
   <td class=nowrap><small><?=e($o['shipping_method'])?></small></td>
   <td><span class="tag <?=e($o['status'])?>"><?=str_replace('_',' ',e($o['status']))?></span></td>
   <td class=nowrap><a class="mini line" href="order_detail.php?id=<?=e($o['id'])?>">Detail</a></td>
  </tr><?php }?>
 </table></div>
 <p class=adnote>Tag <b>tak dihitung</b> berarti pesanan belum dibayar/dibatalkan — tidak masuk ke angka belanja pelanggan maupun laporan keuangan.</p>
 <?php }?>
</div>
<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
