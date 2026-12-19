<?php require '../config.php';need(true);
/* =========================================================
   LAPORAN PENJUALAN
   Hanya memakai transaksi VALID: sudah dibayar (payment berhasil)
   dan tidak dibatalkan. Pesanan belum dibayar/batal tidak masuk
   angka; nilai retur yang disetujui ditampilkan terpisah.
   ========================================================= */

$period=(string)($_GET['period']??'month');
if(!in_array($period,['today','7d','30d','month','year','custom','all'],true))$period='month';
$pr=period_range($period,(string)($_GET['from']??''),(string)($_GET['to']??''));
$pid=(int)($_GET['pid']??0);
$grp=in_array($_GET['grp']??'',['day','week','month'],true)?$_GET['grp']:'day';
$q=trim((string)($_GET['q']??''));
$cond=sales_cond('o');$w=period_where(sales_date('o'),$pr);

/* ---------- produk untuk filter & statistik per produk ---------- */
$prods=$pdo->query("SELECT id,name FROM products ORDER BY name")->fetchAll();
$pname='';foreach($prods as $p)if((int)$p['id']===$pid)$pname=$p['name'];

/* ---------- ringkasan ---------- */
$sum=sales_summary($pdo,$pr,$pid);
$ret=returns_value($pdo,$pr,$pid);
$netSetelahRetur=$sum['net']-$ret['nilai'];

/* ---------- deret waktu (grafik) ---------- */
$trend=sales_trend($pdo,$pr,$grp,$pid);
$seriesVals=[];$transVals=[];
foreach($trend['keys']as$k){$seriesVals[]=(int)$trend['rows'][$k]['net'];$transVals[]=(int)$trend['rows'][$k]['trans'];}

/* ---------- rincian metode pembayaran ----------
   Saat satu produk difilter, nilai metode dihitung dari penjualan produk itu
   saja (bukan total pesanan penuh) supaya donut & porsi konsisten dengan ringkasan. */
if($pid){
 $meth=$pdo->prepare("SELECT o.payment_method,COUNT(DISTINCT o.id) c,COALESCE(SUM(i.qty*i.price),0) v
   FROM orders o JOIN order_items i ON i.order_id=o.id
   WHERE $cond AND $w AND i.product_id=? GROUP BY o.payment_method ORDER BY v DESC");
 $meth->execute([$pid]);
}else{
 $meth=$pdo->prepare("SELECT payment_method,COUNT(*) c,SUM(total) v FROM orders o WHERE $cond AND $w GROUP BY payment_method ORDER BY v DESC");
 $meth->execute();
}
$methods=$meth->fetchAll();
$pal=['#d98fa5','#a8b5a0','#c5a46d','#a85c77','#8fa087','#b79a63','#e3aebf'];
$slices=[];$i=0;foreach($methods as$m)$slices[]=['name'=>(string)($m['payment_method']?:'Lainnya'),'value'=>(int)$m['v'],'color'=>$pal[$i++%count($pal)],'pct'=>$sum['net']?round($m['v']/$sum['net']*100,1).'%':'0%'];

/* ---------- produk terlaris & terendah ---------- */
$pq=$pdo->prepare("SELECT p.id,p.name,SUM(i.qty) unit,COALESCE(SUM(i.qty*i.price),0) nilai,COUNT(DISTINCT o.id) trans
 FROM order_items i JOIN orders o ON o.id=i.order_id JOIN products p ON p.id=i.product_id
 WHERE $cond AND $w".($pid?' AND i.product_id=?':'')." GROUP BY p.id ORDER BY unit DESC,nilai DESC");
if($pid)$pq->execute([$pid]);else$pq->execute();
$sold=$pq->fetchAll();
$top=array_slice($sold,0,5);
$low=array_slice(array_reverse($sold),0,5);

/* ---------- daftar transaksi ----------
   Bila satu produk difilter, qty/items/nilai yang ditampilkan juga hanya
   bagian produk tersebut — bukan total pesanan penuh — agar konsisten. */
$txValue=$pid?"(SELECT COALESCE(SUM(qty*price),0) FROM order_items WHERE order_id=o.id AND product_id=?)":"o.total";
$txQty="(SELECT COALESCE(SUM(qty),0) FROM order_items WHERE order_id=o.id".($pid?" AND product_id=?":"").")";
$txItems="(SELECT GROUP_CONCAT(CONCAT(p.name,' ×',i.qty) SEPARATOR ' · ') FROM order_items i JOIN products p ON p.id=i.product_id WHERE i.order_id=o.id".($pid?" AND i.product_id=?":"").")";
$sql="SELECT o.id,o.created,o.paid,o.paid_at,o.total,$txValue txvalue,o.shipping_cost,o.discount,o.payment_method,o.status,o.payment_status,u.name un,
  $txQty qty,$txItems items
 FROM orders o JOIN users u ON u.id=o.user_id WHERE $cond AND $w";
$args=[];
if($pid)$args=array_merge($args,[$pid,$pid,$pid]);
if($pid){$sql.=" AND EXISTS(SELECT 1 FROM order_items ix WHERE ix.order_id=o.id AND ix.product_id=?)";$args[]=$pid;}
if($q!==''){$sql.=" AND (CAST(o.id AS CHAR) LIKE ? OR u.name LIKE ?)";$args[]="%$q%";$args[]="%$q%";}
$sql.=" ORDER BY o.id DESC LIMIT 300";
$st=$pdo->prepare($sql);$st->execute($args);$tx=$st->fetchAll();

adm_head('Laporan Penjualan','sales');?>
<div class=pagehead>
 <div><h2>Laporan Penjualan</h2><p>Transaksi <b>valid</b> (sudah dibayar & tidak dibatalkan) pada periode <b><?=e($pr['label'])?></b><?=($pid?' · produk <b>'.e($pname).'</b>':'')?></p></div>
 <div class=pageacts>
  <button class="btn line" type=button onclick=window.print()><?=adm_icon('printer')?> Cetak / Simpan PDF</button>
 </div>
</div>

<?=period_tabs($period,'sales.php',(string)($_GET['from']??''),(string)($_GET['to']??''))?>

<form class="filter adfilter" method=get>
 <input type=hidden name=period value="<?=e($period)?>">
 <?php if($period==='custom'):?><input type=hidden name=from value="<?=e($_GET['from']??'')?>"><input type=hidden name=to value="<?=e($_GET['to']??'')?>"><?php endif;?>
 <input type=hidden name=grp value="<?=e($grp)?>">
 <label class=flabel>Produk<select name=pid onchange=this.form.submit()>
  <option value=0>Semua produk</option>
  <?php foreach($prods as$p)echo "<option value='{$p['id']}' ".($pid===(int)$p['id']?'selected':'').">".e($p['name'])."</option>";?>
 </select></label>
 <label class=flabel>Cari transaksi<input name=q value="<?=e($q)?>" placeholder="No. pesanan atau nama pelanggan..."></label>
 <button class=btn>Cari</button>
 <?php if($q||$pid):?><a class="btn alt" href="?period=<?=e($period)?>">Reset</a><?php endif;?>
</form>

<div class=stats>
 <div class="st pink"><span class=chip><?=adm_icon('sales')?></span><div><span>Penjualan Bersih</span><b><?=rp($sum['net'])?></b><small class=stsub>setelah diskon & ongkir</small></div></div>
 <div class="st sage"><span class=chip><?=adm_icon('receipt')?></span><div><span>Transaksi Berhasil</span><b><?=number_format($sum['transaksi'],0,',','.')?></b><small class=stsub>pesanan terbayar</small></div></div>
 <div class="st gold"><span class=chip><?=adm_icon('package')?></span><div><span>Produk Terjual</span><b><?=number_format($sum['unit'],0,',','.')?></b><small class=stsub>unit</small></div></div>
 <div class="st green"><span class=chip><?=adm_icon('target')?></span><div><span>Rata-rata Transaksi</span><b><?=rp($sum['rata'])?></b><small class=stsub>per transaksi</small></div></div>
 <div class="st rose"><span class=chip><?=adm_icon('tag')?></span><div><span>Diskon Voucher</span><b><?=rp($sum['diskon'])?></b><small class=stsub>potongan diberikan</small></div></div>
 <div class="st gold"><span class=chip><?=adm_icon('truck')?></span><div><span>Ongkos Kirim</span><b><?=rp($sum['ongkir'])?></b><small class=stsub>diterima dari pembeli</small></div></div>
 <div class="st pink"><span class=chip><?=adm_icon('return')?></span><div><span>Retur Disetujui</span><b><?=rp($ret['nilai'])?></b><small class=stsub><?=number_format($ret['unit'],0,',','.')?> unit</small></div></div>
 <div class="st green"><span class=chip><?=adm_icon('check')?></span><div><span>Setelah Retur</span><b><?=rp($netSetelahRetur)?></b><small class=stsub>penjualan bersih − retur</small></div></div>
</div>

<div class="card">
 <div class=cardh><h3>Grafik Penjualan</h3>
  <div class=gtabs>
   <?php foreach([['day','Harian'],['week','Mingguan'],['month','Bulanan']]as$g):?>
    <a class="<?=($grp===$g[0]?'on':'')?>" href="?<?=e(http_build_query(array_merge($_GET,['grp'=>$g[0]])))?>"><?=$g[1]?></a>
   <?php endforeach;?>
  </div>
 </div>
 <?=adm_bar_chart($trend['labels'],[
   ['name'=>'Penjualan','color'=>'#a85c77','values'=>$seriesVals]],210,[
   'vfmt'=>function($si,$v){return rp_short($v);},
   'subs'=>array_map(function($t){return number_format($t,0,',','.').' trx';},$transVals),
   'tipfmt'=>function($i)use($trend,$seriesVals,$transVals){
    return (string)($trend['labels'][$i]??'').' · Penjualan: '.rp($seriesVals[$i]??0)
      .' · Transaksi: '.number_format($transVals[$i]??0,0,',','.');}])?>
 <p class=adnote>Grafik memakai tanggal penerimaan pembayaran (<?=($grp==='day'?'per hari':($grp==='week'?'per minggu':'per bulan'))?>). Nilai penjualan = total pesanan yang sudah dibayar; transaksi belum dibayar tidak ditampilkan. Angka kecil di bawah tanggal = <b>jumlah transaksi</b> periode itu.</p>
</div>

<div class=grid2>
 <div class=card>
  <div class=cardh><h3>Rincian Metode Pembayaran</h3></div>
  <?php if(!$methods)echo "<p class=adempty>Belum ada transaksi valid pada periode ini.</p>";else{?>
   <?=adm_pct_bars($slices,['caption'=>rp($sum['net']).' penjualan',
    'vfmt'=>function($v){return rp($v);}])?>
   <div class=tablewrap><table class=adtable><tr><th>Metode<th>Transaksi<th>Nilai<th>Porsi</tr>
   <?php foreach($methods as$m){$p=$sum['net']?round($m['v']/$sum['net']*100,1):0;?>
    <tr><td><?=e($m['payment_method']?:'Belum dipilih')?></td><td><?=number_format($m['c'],0,',','.')?></td><td><?=rp($m['v'])?></td><td><?=number_format($p,1,'.',',')?>%</td></tr><?php }?>
   <tr class=adtr><th>Total<th><?=$sum['transaksi']?><th><?=rp($sum['net'])?><th>100%</tr>
   </table></div>
  <?php }?>
 </div>

 <div class=card>
  <div class=cardh><h3>Produk Terlaris</h3><span class=csub>5 teratas</span></div>
  <?php if(!$top)echo "<p class=adempty>Belum ada produk terjual pada periode ini.</p>";else{?>
  <div class=tablewrap><table class=adtable><tr><th>#<th>Produk<th>Terjual<th>Nilai</tr>
  <?php foreach($top as$i=>$t)echo "<tr><td><span class=rankk>".($i+1)."</span></td><td><b>".e($t['name'])."</b><br><small class=csub>".number_format($t['trans'],0,',','.')." transaksi</small></td><td><b>".number_format($t['unit'],0,',','.')."</b> unit</td><td>".rp($t['nilai'])."</td></tr>";?>
  </table></div><?php }?>
  <?php if(count($sold)>5){?>
  <div class=cardh style="margin-top:14px"><h3>Penjualan Terendah</h3><span class=csub>5 terbawah</span></div>
  <div class=tablewrap><table class=adtable><tr><th>#<th>Produk<th>Terjual<th>Nilai</tr>
  <?php foreach($low as$i=>$t)echo "<tr><td><span class='rankk low'>".(count($sold)-$i)."</span></td><td><b>".e($t['name'])."</b></td><td>".number_format($t['unit'],0,',','.')." unit</td><td>".rp($t['nilai'])."</td></tr>";?>
  </table></div><?php }?>
 </div>
</div>

<div class="card cardtable">
 <div class=cardh><h3>Daftar Transaksi Penjualan</h3><span class=csub><?=number_format(count($tx),0,',','.')." transaksi".(count($tx)>=300?' (batas tampil 300 — saring dengan filter tanggal/pencarian)':'')?></span></div>
 <?php if(!$tx)echo "<p class=adempty>Tidak ada transaksi valid pada periode ini.</p>";else{?>
 <div class=tablewrap><table class="adtable striped">
  <tr><th>Order ID<th>Tanggal Bayar<th>Pelanggan<th>Produk<th>Qty<th>Metode Bayar<th>Status<th>Nilai</tr>
  <?php foreach($tx as$o){
   $badge=$o['paid']?"<span class='tag selesai'>Lunas</span>":co_pay_pill($o['payment_status']);
   echo "<tr><td><a class=olink href='".B."/admin/order_detail.php?id={$o['id']}'>#{$o['id']}</a>"
    ."<td>".($o['paid_at']?e(date('d M Y, H:i',strtotime($o['paid_at']))):'<span class=csub>—</span>')
    ."<td>".e($o['un'])
    ."<td><span class=itemsell>".e($o['items']??'—')."</span>"
    ."<td>".number_format($o['qty'],0,',','.')
    ."<td>".e($o['payment_method'])
    ."<td>$badge <span class='tag ".e($o['status'])."'>".str_replace('_',' ',e($o['status']))."</span>"
    ."<td class=num>".rp($o['txvalue'])."</tr>";
  }?>
  <tr class=adtr><th colspan=7>Total <?=count($tx)>=300?'(batas tampil 300)':'daftar tampil'?> (<?=number_format(count($tx),0,',','.')?> transaksi)<?=($pid?' · hanya nilai produk terpilih':'')?></th><th class=num><?=rp((int)array_sum(array_column($tx,'txvalue')))?></th></tr>
 </table></div>
 <?php }?>
</div>

<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
