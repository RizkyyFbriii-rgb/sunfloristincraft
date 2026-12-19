<?php require '../config.php';need(true);
/* =========================================================
   DASHBOARD ADMIN — statistik nyata dari transaksi valid
   ---------------------------------------------------------
   Semua angka memakai syarat penjualan valid (sudah dibayar &
   tidak dibatalkan) dan periode yang sama dengan halaman laporan,
   sehingga angka dashboard = angka laporan.
   ========================================================= */

$period=(string)($_GET['period']??'month');
if(!in_array($period,['today','7d','30d','month','year','custom','all'],true))$period='month';
$pr=period_range($period,(string)($_GET['from']??''),(string)($_GET['to']??''));
$w=period_where(sales_date('o'),$pr);
$cond=sales_cond('o');

/* ---------- ringkasan periode ---------- */
$sum=sales_summary($pdo,$pr);
$ret=returns_value($pdo,$pr);
$exp=expenses_summary($pdo,$pr);
$netSetelahRetur=$sum['net']-$ret['nilai'];
$labaBersih=$netSetelahRetur-$exp['operasional'];

/* ---------- dibanding periode sebelumnya (rentang setara) ---------- */
$prevLabel='';$prev=null;
if($p2=period_prev($pr)){
 $prev=sales_summary($pdo,$p2);$prevLabel='vs periode sebelumnya';
}

/* ---------- deret waktu ---------- */
$trend=sales_trend($pdo,$pr,'day');
$vals=[];$trs=[];foreach($trend['keys']as$k){$vals[]=(int)$trend['rows'][$k]['net'];$trs[]=(int)$trend['rows'][$k]['trans'];}

/* ---------- kartu lain ---------- */
$stat=function($q,$d=0)use($pdo){try{return (int)$pdo->query($q)->fetchColumn();}catch(Throwable $e){return$d;}};
/* Pesanan baru = dibuat pada periode aktif (bukan antrian lama). */
$pesananBaru=$stat("SELECT COUNT(*) FROM orders o WHERE o.status<>'dibatalkan' AND ".period_where('o.created',$pr));
/* Antrian operasional di bawah sengaja memakai SEMUA tanggal agar benar-benar
   menunjukkan beban kerja saat ini; label kartunya menjelaskan hal ini. */
$bayarMenunggu=$stat("SELECT COUNT(*) FROM orders WHERE paid=0 AND payment_status='menunggu_pembayaran' AND status<>'dibatalkan'");
/* Pesanan selesai memakai tanggal penyelesaian, bukan tanggal pembayaran. */
$selesaiBln=$stat("SELECT COUNT(*) FROM orders o WHERE o.status='selesai' AND ".period_where('COALESCE(o.completed_at,o.paid_at,o.created)',$pr));
$produkHabis=$stat("SELECT COUNT(*) FROM products WHERE stock<=0");
$produkMenipis=count(low_stock_rows());
$reviewBaru=$stat("SELECT COUNT(*) FROM reviews WHERE hidden=0 AND created>DATE_SUB(NOW(),INTERVAL 7 DAY)");
$returMenunggu=$stat("SELECT COUNT(*) FROM returns WHERE status='menunggu'");
$totalProduk=$stat("SELECT COUNT(*) FROM products");
$totalPelanggan=$stat("SELECT COUNT(*) FROM users WHERE role='customer'");
$totalPesanan=$stat("SELECT COUNT(*) FROM orders");

/* ---------- produk terlaris ---------- */
$top=$pdo->prepare("SELECT p.id,p.name,SUM(i.qty) unit,COALESCE(SUM(i.qty*i.price),0) nilai FROM order_items i JOIN orders o ON o.id=i.order_id JOIN products p ON p.id=i.product_id WHERE $cond AND $w GROUP BY p.id ORDER BY unit DESC,nilai DESC LIMIT 5");
$top->execute();$top=$top->fetchAll();

/* ---------- penjualan per metode pembayaran ---------- */
$meth=$pdo->prepare("SELECT payment_method,COUNT(*) c FROM orders o WHERE $cond AND $w GROUP BY payment_method ORDER BY c DESC");
$meth->execute();$methods=$meth->fetchAll();
$pal=['#d98fa5','#a8b5a0','#c5a46d','#a85c77','#8fa087','#b79a63','#e3aebf','#c9b8a8','#6f8078'];
$slices=[];$i=0;foreach($methods as$m)$slices[]=['name'=>(string)($m['payment_method']?:'Belum dipilih'),'value'=>(int)$m['c'],'color'=>$pal[$i++%count($pal)],'pct'=>$sum['transaksi']?round($m['c']/$sum['transaksi']*100,1).'%':'0%'];

/* ---------- pesanan terbaru ---------- */
$recent=$pdo->prepare("SELECT o.id,o.created,o.total,o.status,o.payment_status,o.paid,u.name un,
  (SELECT GROUP_CONCAT(CONCAT(p.name,' ×',i.qty) SEPARATOR ' · ') FROM order_items i JOIN products p ON p.id=i.product_id WHERE i.order_id=o.id) items
 FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 8");
$recent->execute();$recent=$recent->fetchAll();

/* ---------- stok & notifikasi ---------- */
$low=low_stock_rows(5);
$notif=notify_rows(6,true);

adm_head('Dashboard','index');?>
<div class=pagehead>
 <div><h2>Dashboard</h2><p>Ringkasan toko periode <b><?=e($pr['label'])?></b> — seluruh angka berasal dari transaksi valid.</p></div>
 <div class=pageacts>
  <a class="btn line" href="<?=B?>/admin/sales.php?period=<?=e($period)?>">Lihat Laporan Penjualan →</a>
 </div>
</div>

<?=period_tabs($period,'index.php',(string)($_GET['from']??''),(string)($_GET['to']??''))?>

<div class=stats>
 <div class="st pink"><span class=chip><?=adm_icon('sales')?></span><div><span>Penjualan Bersih</span><b><?=rp($sum['net'])?></b>
  <small class=stsub><?=e($prevLabel)?>: <?=($prev?rp($prev['net']):'—')?><?=($prev&&$prev['net']!==0?' ('.(($sum['net']-$prev['net'])>=0?'+':'').rp($sum['net']-$prev['net']).')':'')?></small></div></div>
 <div class="st sage"><span class=chip><?=adm_icon('receipt')?></span><div><span>Transaksi Berhasil</span><b><?=number_format($sum['transaksi'],0,',','.')?></b><small class=stsub><?=number_format($sum['unit'],0,',','.')?> unit terjual</small></div></div>
 <div class="st gold"><span class=chip><?=adm_icon('trophy')?></span><div><span>Laba Bersih</span><b><?=rp($labaBersih)?></b><small class=stsub>setelah retur & biaya operasional</small></div></div>
 <div class="st rose"><span class=chip><?=adm_icon('target')?></span><div><span>Rata-rata Transaksi</span><b><?=rp($sum['rata'])?></b><small class=stsub><?=e($prevLabel)?>: <?=($prev?rp($prev['rata']):'—')?></small></div></div>
</div>

<div class=stats>
 <div class="st rose"><span class=chip><?=adm_icon('cart')?></span><div><span>Pesanan Baru</span><b><?=number_format($pesananBaru,0,',','.')?></b><small class=stsub>dibuat pada periode ini</small></div></div>
 <div class="st gold"><span class=chip><?=adm_icon('clock')?></span><div><span>Belum Dibayar</span><b><?=number_format($bayarMenunggu,0,',','.')?></b><small class=stsub>antrian saat ini · semua tanggal</small></div></div>
 <div class="st green"><span class=chip><?=adm_icon('check')?></span><div><span>Pesanan Selesai</span><b><?=number_format($selesaiBln,0,',','.')?></b><small class=stsub>selesai pada periode ini</small></div></div>
 <div class="st pink"><span class=chip><?=adm_icon('return')?></span><div><span>Retur Menunggu</span><b><?=number_format($returMenunggu,0,',','.')?></b><small class=stsub>antrian saat ini · semua tanggal</small></div></div>
</div>

<div class="card">
 <div class=cardh><h3>Grafik Penjualan</h3>
  <div class=gtabs>
   <a class="<?=($period==='today'?'on':'')?>" href="?period=today">Harian</a>
   <a class="<?=($period==='7d'||$period==='30d'?'on':'')?>" href="?period=7d">7 Hari</a>
   <a class="<?=($period==='month'?'on':'')?>" href="?period=month">Bulan Ini</a>
   <a class="<?=($period==='year'?'on':'')?>" href="?period=year">Tahun Ini</a>
  </div>
 </div>
 <?=adm_bar_chart($trend['labels'],[
   ['name'=>'Penjualan','color'=>'#a85c77','values'=>$vals]],210,[
   'vfmt'=>function($si,$v){return rp_short($v);},
   'subs'=>array_map(function($t){return number_format($t,0,',','.').' trx';},$trs),
   'tipfmt'=>function($i)use($trend,$vals,$trs){
    return (string)($trend['labels'][$i]??'').' · Penjualan: '.rp($vals[$i]??0)
      .' · Transaksi: '.number_format($trs[$i]??0,0,',','.');}])?>
 <p class=adnote>Penjualan = total pesanan yang <b>sudah dibayar & tidak dibatalkan</b>, dihitung pada tanggal pembayaran diterima. Angka kecil di bawah tanggal = <b>jumlah transaksi</b> periode itu.</p>
</div>

<div class=grid2>
 <div class=card>
  <div class=cardh><h3>Pesanan Terbaru</h3><a class=csub href="<?=B?>/admin/orders.php">lihat semua →</a></div>
  <?php if(!$recent)echo "<p class=adempty>Belum ada pesanan.</p>";else{?>
  <div class=tablewrap><table class=adtable>
   <tr><th>Order<th>Pelanggan<th>Produk<th>Total<th>Status</tr>
   <?php foreach($recent as$o){?>
   <tr>
    <td><a class=olink href="<?=B?>/admin/order_detail.php?id=<?=(int)$o['id']?>">#<?=(int)$o['id']?></a><br><small class=csub><?=e(date('d M, H:i',strtotime($o['created'])))?></small></td>
    <td><?=e($o['un'])?></td>
    <td><span class=itemsell><?=e($o['items']??'—')?></span></td>
    <td class=num><?=rp($o['total'])?></td>
    <td><?=co_pay_pill($o['payment_status'])?> <span class='tag <?=e($o['status'])?>'><?=str_replace('_',' ',e($o['status']))?></span></td>
   </tr><?php }?>
  </table></div><?php }?>
 </div>

 <div class=card>
  <div class=cardh><h3>Metode Pembayaran</h3></div>
  <?php if(!$methods)echo "<p class=adempty>Belum ada transaksi pada periode ini.</p>";else{?>
   <?=adm_pct_bars($slices,['caption'=>number_format($sum['transaksi'],0,',','.').' transaksi',
    'vfmt'=>function($v){return number_format($v,0,',','.').' transaksi';}])?>
   <div class=tablewrap><table class=adtable><tr><th>Metode<th>Jumlah<th>Porsi</tr>
   <?php foreach($methods as$m){$p=$sum['transaksi']?round($m['c']/$sum['transaksi']*100,1):0;?>
    <tr><td><?=e($m['payment_method']?:'Belum dipilih')?></td><td><?=number_format($m['c'],0,',','.')?></td><td><?=number_format($p,1,'.',',')?>%</td></tr><?php }?>
   </table></div>
  <?php }?>
 </div>
</div>

<div class=grid2>
 <div class=card>
  <div class=cardh><h3>Produk Terlaris</h3><a class=csub href="<?=B?>/admin/sales.php?period=<?=e($period)?>">detail →</a></div>
  <?php if(!$top)echo "<p class=adempty>Belum ada penjualan pada periode ini.</p>";else{?>
  <div class=tablewrap><table class=adtable><tr><th>#<th>Produk<th>Terjual<th>Nilai</tr>
  <?php foreach($top as$i=>$t)echo "<tr><td><span class=rankk>".($i+1)."</span></td><td><b>".e($t['name'])."</b></td><td>".number_format($t['unit'],0,',','.')." unit</td><td>".rp($t['nilai'])."</td></tr>";?>
  </table></div><?php }?>
 </div>

 <div class=card>
  <div class=cardh><h3><?=adm_icon('alert')?> Stok Menipis</h3><a class=csub href="<?=B?>/admin/products.php">kelola →</a></div>
  <?php if(!$low)echo "<p class=adempty>Semua stok aman.</p>";else{?>
  <div class=tablewrap><table class=adtable><tr><th>Produk<th>Sisa Stok</tr>
  <?php foreach($low as$l){$cls=$l['stock']<=0?'dibatalkan':'diproses';?>
   <tr><td><a class=olink href="<?=B?>/admin/products.php?edit=<?=(int)$l['id']?>"><?=e($l['name'])?></a></td>
    <td><span class='tag <?=$cls?>'><?=($l['stock']<=0?'HABIS':'tinggal '.(int)$l['stock'])?></span></td></tr><?php }?>
  </table></div>
  <p class=adnote>Produk habis: <b><?=number_format($produkHabis,0,',','.')?></b> · menipis (≤5): <b><?=number_format($produkMenipis,0,',','.')?></b></p>
  <?php }?>
 </div>
</div>

<div class=grid2>
 <div class=card>
  <div class=cardh><h3>Notifikasi Terbaru</h3><a class=csub href="<?=B?>/admin/notifications.php">semua →</a></div>
  <?php if(!$notif)echo "<p class=adempty>Tidak ada notifikasi baru.</p>";else{?>
  <ul class=notiflist>
  <?php foreach($notif as$n){$ic=['pesanan'=>'cart','bayar'=>'card','retur'=>'return','ulasan'=>'star','stok'=>'package','uang'=>'coins'][$n['type']]??'bell';?>
   <li><span class=nico><?=adm_icon($ic)?></span><div><b><?=e($n['title'])?></b><p><?=e($n['message'])?></p>
   <small class=csub><?=e(date('d M Y, H:i',strtotime($n['created'])))?></small></div></li><?php }?>
  </ul>
  <?php }?>
 </div>

 <div class=card>
  <div class=cardh><h3>Ikhtisar Toko</h3></div>
  <div class=tablewrap><table class="adtable adkv">
   <tr><td>Produk aktif</td><td class=num><b><?=number_format($totalProduk,0,',','.')?></b></td></tr>
   <tr><td>Pelanggan terdaftar</td><td class=num><b><?=number_format($totalPelanggan,0,',','.')?></b></td></tr>
   <tr><td>Total pesanan (semua waktu)</td><td class=num><b><?=number_format($totalPesanan,0,',','.')?></b></td></tr>
   <tr><td>Penjualan periode (kotor)</td><td class=num><b><?=rp($sum['kotor'])?></b></td></tr>
   <tr><td>Ongkos kirim diterima</td><td class=num><b><?=rp($sum['ongkir'])?></b></td></tr>
   <tr><td>Diskon voucher diberikan</td><td class=num><b><?=rp($sum['diskon'])?></b></td></tr>
   <tr><td>Nilai retur disetujui</td><td class=num><b><?=rp($ret['nilai'])?></b></td></tr>
   <tr><td>Biaya operasional</td><td class=num><b><?=rp($exp['operasional'])?></b></td></tr>
   <tr><td>Belanja stok/inventaris (info)</td><td class=num><b><?=rp($exp['inventaris'])?></b></td></tr>
   <tr class=adtr><th>Laba bersih periode</th><th class=num><?=rp($labaBersih)?></th></tr>
  </table></div>
  <p class=adnote>Laba bersih = Penjualan setelah retur − Biaya operasional. Belanja stok/inventaris belum dikurangi dari laba — kas keluarnya nyata, jadi ditampilkan terpisah sebagai informasi.</p>
 </div>
</div>

<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
