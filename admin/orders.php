<?php require '../config.php';need(true);
/* =========================================================
   PESANAN & PEMBAYARAN
   ---------------------------------------------------------
   - Filter status/pembayaran/pencarian/periode.
   - Konfirmasi pembayaran & ubah status tersinkron ke halaman
     pelanggan (tabel orders yang sama) + riwayat status.
   - Pembatalan mengembalikan stok lewat stock_movements (jejak rapi).
   ========================================================= */
$seq=function($id)use($pdo){return (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE id<=$id")->fetchColumn();};

if($_SERVER['REQUEST_METHOD']=='POST'){
 $id=(int)($_POST['id']??0);
 $o=$id?$pdo->query("SELECT * FROM orders WHERE id=$id")->fetch():null;
 if(!$o){flash('Pesanan tidak ditemukan.','err');header('Location: orders.php');exit;}

 if(isset($_POST['save_resi'])){
  $resi=preg_replace('/[^A-Za-z0-9\-\. ]/','',(string)($_POST['resi']??''));$resi=mb_substr(trim($resi),0,60);
  $cr=preg_replace('/[^A-Za-z0-9 \-\.&]/','',(string)($_POST['courier']??''));$cr=mb_substr(trim($cr),0,60);
  $pdo->prepare("UPDATE orders SET resi=?,courier=? WHERE id=?")->execute([$resi,$cr,$id]);
  ord_log($id,$o['status'],$resi?"Nomor resi $resi ($cr) dicatat":"Nomor resi dikosongkan",'admin');
  notify_add('pesanan',"Resi pesanan #$id",($resi?"$cr · $resi":"Resi dikosongkan"),B.'/admin/order_detail.php?id='.$id,"resi:$id:$resi");
  flash($resi?"Nomor resi pesanan #".$seq($id)." disimpan.":"Nomor resi pesanan #".$seq($id)." dikosongkan.");
  header('Location: orders.php');exit;
 }

 if(isset($_POST['pay'])){
  /* konfirmasi pembayaran diterima — hanya sekali, status mengikuti alur */
  $pdo->prepare("UPDATE orders SET paid=1,status=IF(status IN ('menunggu_pembayaran'),'diproses',status),payment_status='berhasil',paid_at=NOW(),processed_at=COALESCE(processed_at,NOW()) WHERE id=? AND paid=0")->execute([$id]);
  ord_log($id,'dibayar','Pembayaran diterima & dikonfirmasi admin','admin');
  notify_add('bayar',"Pembayaran pesanan #$id diterima",rp($o['total'])." dari ".$o['payment_method'],B.'/admin/order_detail.php?id='.$id,"pay:$id");
  flash("Pembayaran pesanan #".$seq($id)." dikonfirmasi.");
  header('Location: orders.php');exit;
 }

 if(isset($_POST['mark_shipped'])){
  $pdo->prepare("UPDATE orders SET resi=COALESCE(NULLIF(?,''),resi),courier=COALESCE(NULLIF(?,''),courier) WHERE id=?")
    ->execute([preg_replace('/[^A-Za-z0-9\-\. ]/','',(string)($_POST['resi']??'')),preg_replace('/[^A-Za-z0-9 \-\.&]/','',(string)($_POST['courier']??'')),$id]);
  co_order_set_status($pdo,$id,'dikirim','admin');
  notify_add('pesanan',"Pesanan #$id dikirim",rp($o['total'])." — pelanggan sudah bisa melihat statusnya.",B.'/admin/order_detail.php?id='.$id,"ship:$id");
  flash("Pesanan #".$seq($id)." ditandai dikirim.");
  header('Location: orders.php');exit;
 }

 if(isset($_POST['status'])){
  $st=(string)$_POST['status'];
  $allowed=['menunggu_pembayaran','diproses','dikirim','selesai','dibatalkan'];
  if(!in_array($st,$allowed,true))flash('Status tidak dikenal.','err');
  elseif($st==='dibatalkan'&&$o['status']!=='dibatalkan'){
   /* kembalikan stok + catat riwayat (hanya bila sebelumnya belum dibatalkan) */
   $pdo->prepare("UPDATE products p JOIN order_items i ON i.product_id=p.id SET p.stock=p.stock+i.qty WHERE i.order_id=?")->execute([$id]);
   $it=$pdo->prepare("SELECT product_id,qty FROM order_items WHERE order_id=?");$it->execute([$id]);
   foreach($it->fetchAll()as$r)
    $pdo->prepare("INSERT INTO stock_movements(product_id,delta,stock_after,type,note,ref_type,ref_id,created_by) VALUES(?,?,(SELECT stock FROM products WHERE id=?),?,?,?,?,?)")
      ->execute([(int)$r['product_id'],(int)$r['qty'],(int)$r['product_id'],'batal',"Pesanan #$id dibatalkan — stok dikembalikan",'order',$id,user()['name']??'admin']);
   co_order_set_status($pdo,$id,'dibatalkan','admin');
   notify_add('retur',"Pesanan #$id dibatalkan",'Stok produk telah dikembalikan.',B.'/admin/order_detail.php?id='.$id,"batal:$id");
   flash("Pesanan #".$seq($id)." dibatalkan & stok dikembalikan.");
  }else{
   co_order_set_status($pdo,$id,$st,'admin');
   if($st==='selesai')notify_add('pesanan',"Pesanan #$id selesai",rp($o['total']),B.'/admin/order_detail.php?id='.$id,"selesai:$id");
   flash("Status pesanan #".$seq($id)." diubah.");
  }
  header('Location: orders.php');exit;
 }

 if(isset($_POST['del'])){
  if($o['paid'])flash('Pesanan yang sudah dibayar tidak dapat dihapus agar data keuangan tetap utuh.','err');
  else{$pdo->prepare("DELETE FROM order_items WHERE order_id=?")->execute([$id]);$pdo->prepare("DELETE FROM orders WHERE id=?")->execute([$id]);flash("Pesanan #$id dihapus.");}
  header('Location: orders.php');exit;
 }
 header('Location: orders.php');exit;
}

/* ---------- filter ---------- */
$fs=in_array($_GET['st']??'',['menunggu_pembayaran','diproses','dikirim','selesai','dibatalkan','semua'],true)?$_GET['st']:'semua';
$fp=in_array($_GET['pay']??'',['lunas','belum','gagal','semua'],true)?$_GET['pay']:'semua';
$fq=trim((string)($_GET['q']??''));
$period=(string)($_GET['period']??'all');
if(!in_array($period,['today','7d','30d','month','year','custom','all'],true))$period='all';
$pr=period_range($period,(string)($_GET['from']??''),(string)($_GET['to']??''));

$sql="SELECT o.*,u.name un,u.email ue FROM orders o JOIN users u ON u.id=o.user_id WHERE 1=1";$args=[];
if($fs!=='semua'){$sql.=" AND o.status=?";$args[]=$fs;}
if($fp==='lunas')$sql.=" AND o.paid=1 AND o.payment_status='berhasil'";
elseif($fp==='belum')$sql.=" AND (o.paid=0 OR o.payment_status<>'berhasil')";
elseif($fp==='gagal')$sql.=" AND o.payment_status='gagal'";
if($fq!==''){$sql.=" AND (CAST(o.id AS CHAR) LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR o.resi LIKE ?)";$args=array_merge($args,["%$fq%","%$fq%","%$fq%","%$fq%"]);}
if(!empty($pr['start'])){$sql.=" AND o.created>=?";$args[]=$pr['start'];}
if(!empty($pr['end'])){$sql.=" AND o.created<=?";$args[]=$pr['end'];}
$sql.=" ORDER BY o.id DESC LIMIT 400";
$st=$pdo->prepare($sql);$st->execute($args);$list=$st->fetchAll();
$no=0;foreach($list as &$x){$x['no']=++$no;}unset($x);

/* item pesanan sekaligus (hindari N+1) */
$ids=array_map(fn($o)=>(int)$o['id'],$list);
$itemsMap=[];
if($ids){
 $in=implode(',',$ids);
 foreach($pdo->query("SELECT i.order_id,p.name,i.qty,i.price,i.custom FROM order_items i JOIN products p ON p.id=i.product_id WHERE i.order_id IN($in) ORDER BY i.id") as$it)
  $itemsMap[(int)$it['order_id']][]=$it;
}

/* ringkasan */
$cnt=function($w,$a=[])use($pdo){$s=$pdo->prepare("SELECT COUNT(*) FROM orders o JOIN users u ON u.id=o.user_id WHERE $w");$s->execute($a);return(int)$s->fetchColumn();};
$cAll=$cnt('1=1');
$cMenunggu=$cnt("o.status IN ('menunggu_pembayaran')");
$cDiproses=$cnt("o.status='diproses'");
$cDikirim=$cnt("o.status='dikirim'");
$cSelesai=$cnt("o.status='selesai'");
$cBatal=$cnt("o.status='dibatalkan'");
$cBelumBayar=$cnt("o.paid=0 AND o.payment_status<>'gagal' AND o.status<>'dibatalkan'");
$sumList=(int)array_sum(array_map(fn($o)=>$o['paid']?(int)$o['total']:0,$list));

adm_head('Pesanan & Pembayaran','orders');?>
<div class=pagehead>
 <div><h2>Pesanan &amp; Pembayaran</h2><p><?=number_format($cAll,0,',','.')?> pesanan total · periode tampil: <b><?=e($pr['label'])?></b> · total nilai tampil (terbayar): <b><?=rp($sumList)?></b></p></div>
 <div class=pageacts>
  <a class="btn line" href="<?=B?>/admin/sales.php">Laporan Penjualan →</a>
  <button class="btn line" type=button onclick=window.print()><?=adm_icon('printer')?> Cetak</button>
 </div>
</div>

<div class=stats>
 <div class="st sage"><span class=chip><?=adm_icon('cart')?></span><div><span>Menunggu Diproses</span><b><?=number_format($cMenunggu,0,',','.')?></b><small class=stsub>perlu tindakan</small></div></div>
 <div class="st gold"><span class=chip><?=adm_icon('clock')?></span><div><span>Belum Dibayar</span><b><?=number_format($cBelumBayar,0,',','.')?></b><small class=stsub>menunggu pembayaran</small></div></div>
 <div class="st rose"><span class=chip><?=adm_icon('truck')?></span><div><span>Sedang Dikirim</span><b><?=number_format($cDikirim,0,',','.')?></b><small class=stsub>dalam perjalanan</small></div></div>
 <div class="st green"><span class=chip><?=adm_icon('check')?></span><div><span>Selesai</span><b><?=number_format($cSelesai,0,',','.')?></b><small class=stsub>· dibatalkan <?=number_format($cBatal,0,',','.')?></small></div></div>
</div>

<form class="filter adfilter" method=get>
 <label class=flabel>Status<select name=st onchange=this.form.submit()>
  <?php foreach([['semua','Semua status'],['menunggu_pembayaran','Menunggu Pembayaran'],['diproses','Diproses'],['dikirim','Dikirim'],['selesai','Selesai'],['dibatalkan','Dibatalkan']]as$o)
   echo "<option value='{$o[0]}' ".($fs===$o[0]?'selected':'').">{$o[1]}</option>";?>
 </select></label>
 <label class=flabel>Pembayaran<select name=pay onchange=this.form.submit()>
  <?php foreach([['semua','Semua'],['lunas','Sudah lunas'],['belum','Belum lunas'],['gagal','Gagal']]as$o)
   echo "<option value='{$o[0]}' ".($fp===$o[0]?'selected':'').">{$o[1]}</option>";?>
 </select></label>
 <label class=flabel>Periode<select name=period onchange=this.form.submit()>
  <?php foreach([['all','Semua waktu'],['today','Hari ini'],['7d','7 hari'],['month','Bulan ini'],['year','Tahun ini']]as$o)
   echo "<option value='{$o[0]}' ".($period===$o[0]?'selected':'').">{$o[1]}</option>";?>
 </select></label>
 <label class=flabel>Cari<input name=q value="<?=e($fq)?>" placeholder="No. pesanan, nama, email, resi..."></label>
 <button class=btn>Saring</button>
 <?php if($fq||$fs!=='semua'||$fp!=='semua'||$period!=='all'):?><a class="btn alt" href="orders.php">Reset</a><?php endif;?>
</form>

<div class="card cardtable">
 <div class=cardh><h3>Daftar Pesanan</h3><span class=csub><?=number_format(count($list),0,',','.')?> pesanan ditampilkan</span></div>
 <?php if(!$list)echo "<p class=adempty>Tidak ada pesanan yang cocok dengan filter.</p>";else{?>
 <div class=tablewrap><table class="adtable striped">
  <tr><th>#<th>Pelanggan<th>Produk<th>Nilai<th>Pembayaran<th>Status<th>Aksi</tr>
  <?php foreach($list as$o){
   $its=$itemsMap[(int)$o['id']]??[];
   $ds='';foreach($its as$i)$ds.=($ds?' · ':'').e($i['name']).' ×'.$i['qty'];
   $cus=array_filter(array_map(fn($i)=>trim((string)($i['custom']??'')),$its));
   $payCls=$o['paid']?'selesai':($o['payment_status']==='gagal'?'dibatalkan':($o['payment_status']==='menunggu_pembayaran'?'diproses':''));
   ?>
  <tr>
   <td><a class=olink href="<?=B?>/admin/order_detail.php?id=<?=(int)$o['id']?>">#<?=(int)($o['no']??$o['id'])?></a><br>
    <small class=csub><?=e(date('d M Y',strtotime($o['created'])))?></small></td>
   <td><b><?=e($o['un'])?></b><br><small class=csub><?=e($o['ue'])?></small>
    <br><small class=csub><?=e(trim(($o['receiver']??'').' · '.($o['receiver_phone']??'')))?></small></td>
   <td><span class=itemsell><?=($ds?:'—')?></span>
    <?php if($cus)echo "<br><span class=cust>Kustom: ".e(implode(' | ',array_slice($cus,0,2))).(count($cus)>2?' …':'')."</span>";?>
    <br><small class=csub><?=e($o['shipping_method'])?><?=(!empty($o['ship_km'])?' · '.co_km_fmt($o['ship_km']).' km':'')?></small></td>
   <td class=num><b><?=rp($o['total'])?></b><br><small class=csub><?=e($o['payment_method'])?></small></td>
   <td>
    <span class="tag <?=e($payCls)?>"><?=($o['paid']?'LUNAS':co_pay_status_text($o['payment_status']))?></span>
    <?=($o['paid_at']?'<br><small class=csub>'.e(date('d M Y H:i',strtotime($o['paid_at']))).'</small>':'')?>
    <?=(!$o['paid']&&$o['payment_status']!=='gagal'?"<form method=post class=inl><input type=hidden name=id value={$o['id']}><button name=pay value=1 class='mini line'>Konfirmasi bayar</button></form>":'')?>
   </td>
   <td>
    <span class='tag <?=e($o['status'])?>'><?=str_replace('_',' ',e($o['status']))?></span>
    <?php if(!empty($o['resi']))echo "<br><small class=csub>".e($o['courier']?:'Kurir').": ".e($o['resi'])."</small>";?>
    <form method=post class=inl style="margin-top:5px">
     <input type=hidden name=id value=<?=(int)$o['id']?>>
     <select name=status onchange=this.form.submit() class=mini>
      <?php foreach(['menunggu_pembayaran','diproses','dikirim','selesai','dibatalkan']as$s)
       echo "<option value=$s ".($s===$o['status']?'selected':'').">".str_replace('_',' ',$s)."</option>";?>
     </select>
    </form>
   </td>
   <td class=nowrap>
    <a class="mini line" href="<?=B?>/admin/order_detail.php?id=<?=(int)$o['id']?>">Detail</a>
    <?php if(!$o['paid']){?>
    <form method=post class=inl onsubmit="return confirm('Hapus pesanan ini? (hanya pesanan yang belum dibayar)')">
     <input type=hidden name=id value=<?=(int)$o['id']?>><input type=hidden name=del value=1>
     <button class="mini danger">Hapus</button></form><?php }?>
   </td>
  </tr><?php }?>
 </table></div>
 <p class=adnote>Perubahan status & konfirmasi pembayaran langsung terlihat di halaman pelanggan (track/account) karena memakai data yang sama. Riwayat lengkapnya ada di halaman Detail.</p>
 <?php }?>
</div>

<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
