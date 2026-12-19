<?php require '../config.php';need(true);
/* =========================================================
   DETAIL PESANAN — item, pembayaran, alamat, timeline status
   ========================================================= */
$id=(int)($_GET['id']??$_POST['id']??0);
$o=$id?$pdo->query("SELECT o.*,u.name un,u.email ue,u.phone up FROM orders o JOIN users u ON u.id=o.user_id WHERE o.id=$id")->fetch():null;
if(!$o){flash('Pesanan tidak ditemukan.','err');header('Location: orders.php');exit;}

if($_SERVER['REQUEST_METHOD']==='POST'){
 $a=(string)($_POST['a']??'');
 if($a==='resi'){
  $resi=preg_replace('/[^A-Za-z0-9\-\. ]/','',(string)($_POST['resi']??''));$resi=mb_substr(trim($resi),0,60);
  $cr=preg_replace('/[^A-Za-z0-9 \-\.&]/','',(string)($_POST['courier']??''));$cr=mb_substr(trim($cr),0,60);
  $pdo->prepare("UPDATE orders SET resi=?,courier=? WHERE id=?")->execute([$resi,$cr,$id]);
  ord_log($id,$o['status'],$resi?"Resi $resi ($cr) dicatat":"Resi dikosongkan",'admin');
  flash($resi?'Nomor resi disimpan.':'Nomor resi dikosongkan.');
 }elseif($a==='pay'){
  $pdo->prepare("UPDATE orders SET paid=1,status=IF(status IN ('menunggu_pembayaran'),'diproses',status),payment_status='berhasil',paid_at=NOW(),processed_at=COALESCE(processed_at,NOW()) WHERE id=? AND paid=0")->execute([$id]);
  ord_log($id,'dibayar','Pembayaran diterima & dikonfirmasi admin','admin');
  notify_add('bayar',"Pembayaran pesanan #$id diterima",rp($o['total']),B.'/admin/order_detail.php?id='.$id,"pay:$id");
  flash('Pembayaran dikonfirmasi.');
 }elseif($a==='status'){
  $st=(string)($_POST['status']??'');
  $allowed=['menunggu_pembayaran','diproses','dikirim','selesai','dibatalkan'];
  if(!in_array($st,$allowed,true))flash('Status tidak dikenal.','err');
  elseif($st==='dibatalkan'&&$o['status']!=='dibatalkan'){
   $pdo->prepare("UPDATE products p JOIN order_items i ON i.product_id=p.id SET p.stock=p.stock+i.qty WHERE i.order_id=?")->execute([$id]);
   $it=$pdo->prepare("SELECT product_id,qty FROM order_items WHERE order_id=?");$it->execute([$id]);
   foreach($it->fetchAll()as$r)
    $pdo->prepare("INSERT INTO stock_movements(product_id,delta,stock_after,type,note,ref_type,ref_id,created_by) VALUES(?,?,(SELECT stock FROM products WHERE id=?),?,?,?,?,?)")
      ->execute([(int)$r['product_id'],(int)$r['qty'],(int)$r['product_id'],'batal',"Pesanan #$id dibatalkan — stok dikembalikan",'order',$id,user()['name']??'admin']);
   co_order_set_status($pdo,$id,'dibatalkan','admin');
   flash('Pesanan dibatalkan & stok dikembalikan.');
  }else{co_order_set_status($pdo,$id,$st,'admin');flash('Status pesanan diperbarui.');}
 }elseif($a==='note'){
  $n=mb_substr(trim((string)($_POST['note']??'')),0,500);
  ord_log($id,$o['status'],$n!==''?$n:null,'admin');
  flash('Catatan ditambahkan ke timeline.');
 }
 header("Location: order_detail.php?id=$id");exit;
}

$items=$pdo->prepare("SELECT i.*,p.name,p.image,p.cost FROM order_items i JOIN products p ON p.id=i.product_id WHERE i.order_id=? ORDER BY i.id");
$items->execute([$id]);$items=$items->fetchAll();
$hist=ord_history($id);
$subtotal=0;
foreach($items as$i)$subtotal+=(int)$i['qty']*(int)$i['price'];
$refund=$pdo->prepare("SELECT r.*,p.name FROM returns r JOIN products p ON p.id=r.product_id WHERE r.order_id=? ORDER BY r.id DESC");
$refund->execute([$id]);$returns=$refund->fetchAll();

$stLabel=['menunggu_pembayaran'=>'Menunggu Pembayaran','diproses'=>'Diproses','dikirim'=>'Dikirim','selesai'=>'Selesai','dibatalkan'=>'Dibatalkan'];
adm_head("Pesanan #$id",'orders');?>
<div class=pagehead>
 <div>
  <h2>Pesanan #<?=number_format($id,0,',','.')?></h2>
  <p>Dibuat <b><?=e(date('d M Y, H:i',strtotime($o['created'])))?></b>
   · <span class='tag <?=e($o['status'])?>'><?=str_replace('_',' ',e($o['status']))?></span>
   · <span class="tag <?=($o['paid']?'selesai':($o['payment_status']==='gagal'?'dibatalkan':'diproses'))?>"><?=($o['paid']?'LUNAS':co_pay_status_text($o['payment_status']))?></span>
  </p>
 </div>
 <div class=pageacts>
  <a class="btn line" href="orders.php">← Kembali ke Daftar</a>
  <button class="btn line" type=button onclick=window.print()><?=adm_icon('printer')?> Cetak</button>
 </div>
</div>

<div class="grid2 split48">
 <div>
  <div class="card">
   <div class=cardh><h3>Item Pesanan</h3><span class=csub><?=count($items)?> produk</span></div>
   <div class=tablewrap><table class=adtable>
    <?php foreach($items as$i){?>
    <tr>
     <td style="width:56px"><?php if($i['image'])echo "<img class=thumb src='".B."/uploads/".e($i['image'])."' alt=''>";?></td>
     <td><b><?=e($i['name'])?></b>
      <?php if(!empty($i['custom']))echo "<br><span class=cust>Kustom: ".str_replace("\n","<br>",e($i['custom']))."</span>";?>
      <br><small class=csub><?=rp($i['price'])?> × <?=number_format($i['qty'],0,',','.')?></small></td>
     <td class=num><b><?=rp((int)$i['qty']*(int)$i['price'])?></b></td>
    </tr><?php }?>
    <tr><td colspan=2>Subtotal produk</td><td class=num><b><?=rp($subtotal)?></b></td></tr>
    <tr><td colspan=2>Ongkos kirim (<?=e($o['shipping_method'])?>)</td><td class=num><?=rp($o['shipping_cost'])?></td></tr>
    <tr><td colspan=2>Diskon<?=($o['voucher_code']?' (voucher '.e($o['voucher_code']).')':'')?></td><td class=num>- <?=rp($o['discount'])?></td></tr>
    <tr class=adtr><th colspan=2>TOTAL</th><th class=num><?=rp($o['total'])?></th></tr>
   </table></div>
   <p class=adnote>Nilai pesanan = subtotal produk + ongkir − diskon, sama dengan total yang dibayar. Laba periode mengikuti <a class=olink href="<?=B?>/admin/profit.php">Laporan Keuntungan</a>.</p>
  </div>

  <div class="card">
   <div class=cardh><h3>Timeline Status</h3><span class=csub><?=count($hist)?count($hist).' catatan':'riwayat mulai tercatat sejak sekarang'?></span></div>
   <?php if(!$hist)echo "<p class=adempty>Belum ada riwayat perubahan status untuk pesanan ini.</p>";else{?>
   <ul class=timeline>
    <?php foreach($hist as$h){$ic=['dibayar'=>'card','diproses'=>'clock','dikirim'=>'truck','selesai'=>'check','dibatalkan'=>'alert','menunggu'=>'clock','menunggu_pembayaran'=>'clock'][$h['status']]??'dot';?>
     <li><span class=tl-dot><?=adm_icon($ic)?></span>
      <div><b><?=e($stLabel[$h['status']]??$h['status'])?></b>
       <p><?=e($h['note']??'—')?></p>
       <small class=csub><?=e(date('d M Y, H:i',strtotime($h['created'])))?> · <?=e($h['created_by']??'sistem')?></small></div></li><?php }?>
   </ul><?php }?>
   <form method=post class="adform" style="margin-top:10px">
    <input type=hidden name=a value=note>
    <label class=flabel>Tambah catatan admin<input name=note placeholder="mis. Pelanggan minta kirim setelah jam 4 sore" required></label>
    <button class="btn line">Simpan Catatan</button>
   </form>
  </div>

  <?php if($returns){?>
  <div class="card">
   <div class=cardh><h3>Pengajuan Retur</h3></div>
   <div class=tablewrap><table class=adtable><tr><th>Tanggal<th>Produk<th>Qty<th>Alasan<th>Status</tr>
   <?php foreach($returns as$r)echo "<tr><td>".e(date('d M Y',strtotime($r['created'])))."</td><td>".e($r['name'])."</td><td>".(int)$r['qty']."</td><td>".e($r['reason_cat']??$r['reason'])."</td><td><span class='tag ".e($r['status'])."'>".str_replace('_',' ',e($r['status']))."</span></td></tr>";?>
   </table></div>
  </div><?php }?>
 </div>

 <div>
  <div class="stats vert">
   <div class="st rose"><span class=chip><?=adm_icon('card')?></span><div><span>Total Tagihan</span><b><?=rp($o['total'])?></b><small class=stsub><?=e($o['payment_method'])?></small></div></div>
   <div class="st green"><span class=chip><?=adm_icon('coins')?></span><div><span>Status Bayar</span><b style="font-size:17px"><?=($o['paid']?'LUNAS':co_pay_status_text($o['payment_status']))?></b>
    <small class=stsub><?=($o['paid_at']?e(date('d M Y, H:i',strtotime($o['paid_at']))):'belum ada penerimaan dana')?></small></div></div>
  </div>

  <div class="card">
   <div class=cardh><h3>Pembayaran</h3></div>
   <div class=tablewrap><table class="adtable adkv">
    <tr><td>Metode</td><td class=num><b><?=e($o['payment_method'])?></b></td></tr>
    <tr><td>Status</td><td class=num><span class="tag <?=($o['paid']?'selesai':'diproses')?>"><?=co_pay_status_text($o['payment_status'])?></span></td></tr>
    <tr><td>Dibayar pada</td><td class=num><?=($o['paid_at']?e(date('d M Y, H:i',strtotime($o['paid_at']))):'<span class=csub>—</span>')?></td></tr>
    <?php if(!empty($o['proof']))echo "<tr><td>Bukti transfer</td><td class=num><a href='".B."/uploads/".e($o['proof'])."' target=_blank>Lihat bukti</a></td></tr>";?>
   </table></div>
   <?php if(!$o['paid']){?>
   <form method=post style="margin-top:10px">
    <input type=hidden name=a value=pay>
    <button class="btn" onclick="return confirm('Konfirmasi pembayaran pesanan ini?')"><?=adm_icon('check')?> Konfirmasi Pembayaran Diterima</button>
   </form>
   <p class=adnote>Setelah dikonfirmasi, pesanan otomatis masuk status <b>diproses</b> dan angka penjualan ikut terhitung pada laporan (bila periode pembayaran valid).</p>
   <?php }?>
  </div>

  <div class="card">
   <div class=cardh><h3>Pengiriman</h3></div>
   <div class=tablewrap><table class="adtable adkv">
    <tr><td>Penerima</td><td class=num><b><?=e($o['receiver'])?></b></td></tr>
    <tr><td>Telepon</td><td class=num><?=e($o['receiver_phone'])?></td></tr>
    <tr><td>Alamat</td><td class=num style="text-align:left;max-width:250px"><?=e($o['address'])?></td></tr>
    <tr><td>Metode kirim</td><td class=num><?=e($o['shipping_method'])?><?=(!empty($o['ship_km'])?' · '.co_km_fmt($o['ship_km']).' km':'')?></td></tr>
    <tr><td>Kurir</td><td class=num><?=e($o['courier']?:'—')?></td></tr>
    <tr><td>No. resi</td><td class=num><?=e($o['resi']?:'—')?></td></tr>
   </table></div>
   <form method=post class="adform">
    <input type=hidden name=a value=resi>
    <label class=flabel>Nomor resi<input name=resi value="<?=e($o['resi']??'')?>" placeholder="mis. JNE-001234567"></label>
    <label class=flabel>Nama kurir<input name=courier value="<?=e($o['courier']??'')?>" placeholder="mis. JNE / Kurir Toko"></label>
    <button class="btn line">Simpan Resi</button>
   </form>
   <?php if(!empty($o['ship_km'])&&$o['shipping_method']==='Kurir Toko'){?>
   <p class=adnote>Jarak tempuh <?=co_km_fmt($o['ship_km'])?> km — ongkir dihitung otomatis dari tarif toko.</p><?php }?>
  </div>

  <div class="card">
   <div class=cardh><h3>Ubah Status</h3></div>
   <form method=post class="adform">
    <input type=hidden name=a value=status>
    <label class=flabel>Status pesanan<select name=status>
     <?php foreach($stLabel as$k=>$v)echo "<option value='$k' ".($k===$o['status']?'selected':'').">$v</option>";?>
    </select></label>
    <button class=btn onclick="return confirm('Ubah status pesanan ini? Pelanggan akan melihat perubahannya.')">Terapkan Status</button>
   </form>
   <p class=adnote>Membatalkan pesanan akan <b>mengembalikan stok</b> produk dan tercatat di riwayat stok. Setiap perubahan masuk timeline.</p>
  </div>

  <div class="card">
   <div class=cardh><h3>Data Pelanggan</h3></div>
   <div class=tablewrap><table class="adtable adkv">
    <tr><td>Nama</td><td class=num><b><?=e($o['un'])?></b></td></tr>
    <tr><td>Email</td><td class=num><?=e($o['ue'])?></td></tr>
    <tr><td>Telepon</td><td class=num><?=e($o['up']?:'—')?></td></tr>
   </table></div>
   <p class=adnote><?=adm_icon('users')?> Data pelanggan hanya ditampilkan untuk pemenuhan pesanan dan tidak dibagikan ke pihak lain.</p>
  </div>
 </div>
</div>

<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
