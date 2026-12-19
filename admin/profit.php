<?php require '../config.php';need(true);
/* =========================================================
   LAPORAN KEUNTUNGAN
   ---------------------------------------------------------
   Laba bersih = Penjualan setelah retur − Biaya operasional
   - Penjualan bersih : hanya transaksi valid (sudah dibayar,
                         tidak dibatalkan), sudah dikurangi diskon
                         & nilai retur yang disetujui.
   - Biaya operasional: catatan pengeluaran berjenis "operasional".
   - Pembelian stok/inventaris TIDAK dikurangi di sini — kas
     keluarnya nyata, jadi ditampilkan terpisah sebagai informasi.
   - Saat filter satu produk aktif, biaya operasional toko tidak
     dibebankan ke produk tersebut; angka menjadi laba kotor produk.
   ========================================================= */

$period=(string)($_GET['period']??'month');
if(!in_array($period,['today','7d','30d','month','year','custom','all'],true))$period='month';
$pr=period_range($period,(string)($_GET['from']??''),(string)($_GET['to']??''));
$pid=(int)($_GET['pid']??0);
$grp=in_array($_GET['grp']??'',['day','week','month'],true)?$_GET['grp']:null;
if($grp===null){
 /* Otomatis sesuai rentang periode: pendek → harian (lebih rinci), panjang →
    bulanan. Sebelumnya selalu bulanan — periode "Bulan Ini" hanya jadi satu
    titik sehingga grafiknya tidak terbaca. Tab Harian/Mingguan/Bulanan tetap
    bisa memilih manual. */
 $ds=!empty($pr['start'])?strtotime($pr['start']):null;
 $de=!empty($pr['end'])?strtotime($pr['end']):null;
 $span=($ds!==null&&$de!==null&&$de>=$ds)?($de-$ds)/86400:999;
 $grp=$span<=92?'day':'month';
}
$prods=$pdo->query("SELECT id,name FROM products ORDER BY name")->fetchAll();
$pname='';foreach($prods as$p)if((int)$p['id']===$pid)$pname=$p['name'];

/* ---------- perhitungan inti ---------- */
$penjualan=sales_summary($pdo,$pr,$pid);
$ret=returns_value($pdo,$pr,$pid);
$exp=expenses_summary($pdo,$pr);           /* operasional & inventaris (seluruh toko) */

$netSetelahRetur=$penjualan['net']-$ret['nilai'];
$expDipakai=$pid?0:$exp['operasional'];    /* jangan membebankan biaya toko ke satu produk */
$labaKotor=$netSetelahRetur;                /* tanpa HPP: laba kotor = penjualan setelah retur */
$labaBersih=$labaKotor-$expDipakai;
$margin=$netSetelahRetur?round($labaBersih/$netSetelahRetur*100,1):0;
$marginKotor=$netSetelahRetur?round($labaKotor/$netSetelahRetur*100,1):0;
$labaLabel=$pid?'Laba Kotor Produk':'Laba Bersih';
$labaSub=$pid?'sebelum biaya operasional toko':'setelah biaya operasional';
$marginLabel=$pid?'Margin Kontribusi':'Margin Bersih';
$marginSub=$pid?'laba kotor ÷ penjualan':'laba ÷ penjualan';

/* ---------- deret waktu laba ---------- */
$trend=sales_trend($pdo,$pr,$grp,$pid);
$netVals=[];$retVals=[];$netAfterVals=[];
foreach($trend['keys']as$k)$netVals[]=(int)$trend['rows'][$k]['net'];
$cond=sales_cond('o');$w=period_where(sales_date('o'),$pr);
$fmt=['day'=>'%Y-%m-%d','week'=>'%x-%v','month'=>'%Y-%m'][$grp];

/* Retur per titik waktu — memakai tanggal retur yang sama dengan returns_value(). */
$rw=period_where('r.created',$pr);
$rs=$pdo->prepare("SELECT DATE_FORMAT(r.created,?) k,COALESCE(SUM(r.qty*oi.price),0) v
 FROM returns r JOIN orders o ON o.id=r.order_id
 JOIN (SELECT order_id,product_id,MIN(price) price FROM order_items GROUP BY order_id,product_id) oi
   ON oi.order_id=r.order_id AND oi.product_id=r.product_id
 WHERE r.status IN ('disetujui','selesai') AND ".sales_cond('o')." AND $rw".($pid?' AND r.product_id=?':'')." GROUP BY k");
$ra=[$fmt];if($pid)$ra[]=$pid;$rs->execute($ra);
$rraw=[];foreach($rs->fetchAll()as$r)$rraw[(string)$r['k']]=(int)$r['v'];
foreach($trend['keys']as$k){$rv=(int)($rraw[$k]??0);$retVals[]=$rv;$netAfterVals[]=max(0,$netVals[count($retVals)-1]-$rv);}

/* Biaya operasional per titik waktu (garis kedua grafik). Saat filter produk
   aktif biaya toko tidak dibebankan, sehingga garisnya ditampilkan nol. */
$es=$pdo->prepare("SELECT DATE_FORMAT(date,?) k,COALESCE(SUM(amount),0) v
 FROM expenses WHERE kind='operasional' AND ".period_where('date',$pr)." GROUP BY k");
$es->execute([$fmt]);
$eraw=[];foreach($es->fetchAll()as$r)$eraw[(string)$r['k']]=(int)$r['v'];
$exVals=[];foreach($trend['keys']as$k)$exVals[]=($pid?0:($eraw[$k]??0));

/* ---------- rekap bulanan laba (sumber data sama dengan ringkasan) ---------- */
$monNet=[];$monRet=[];$monExp=[];
if($pid){
 $mn=$pdo->prepare("SELECT DATE_FORMAT(".sales_date('o').",'%Y-%m') m,COALESCE(SUM(i.qty*i.price),0) v
  FROM orders o JOIN order_items i ON i.order_id=o.id WHERE $cond AND $w AND i.product_id=? GROUP BY m");
 $mn->execute([$pid]);
}else{
 /* Nilai pesanan = produk + ongkir − diskon, sama seperti sales_summary(). */
 $mn=$pdo->prepare("SELECT x.m,SUM(x.n) v FROM (
  SELECT DATE_FORMAT(".sales_date('o').",'%Y-%m') m,
   COALESCE(SUM(i.qty*i.price),0)+COALESCE(MAX(o.shipping_cost),0)-COALESCE(MAX(o.discount),0) n
  FROM orders o JOIN order_items i ON i.order_id=o.id
  WHERE $cond AND $w GROUP BY o.id
 ) x GROUP BY x.m");
 $mn->execute();
}
foreach($mn->fetchAll()as$r)$monNet[$r['m']]=(int)$r['v'];

$mr=$pdo->prepare("SELECT DATE_FORMAT(r.created,'%Y-%m') m,COALESCE(SUM(r.qty*oi.price),0) v
 FROM returns r JOIN orders o ON o.id=r.order_id
 JOIN (SELECT order_id,product_id,MIN(price) price FROM order_items GROUP BY order_id,product_id) oi
   ON oi.order_id=r.order_id AND oi.product_id=r.product_id
 WHERE r.status IN ('disetujui','selesai') AND ".sales_cond('o')." AND $rw".($pid?' AND r.product_id=?':'')." GROUP BY m");
$mra=[];if($pid)$mra[]=$pid;$mr->execute($mra);
foreach($mr->fetchAll()as$r)$monRet[$r['m']]=(int)$r['v'];

if(!$pid){
 $me=$pdo->prepare("SELECT DATE_FORMAT(date,'%Y-%m') m,COALESCE(SUM(amount),0) v FROM expenses WHERE kind='operasional' AND ".period_where('date',$pr)." GROUP BY m");
 $me->execute();foreach($me->fetchAll()as$r)$monExp[$r['m']]=(int)$r['v'];
}
$months=array_unique(array_merge(array_keys($monNet),array_keys($monRet),array_keys($monExp)));
sort($months);
$monRows=[];foreach($months as$m){
 $n=$monNet[$m]??0;$r=$monRet[$m]??0;$x=$pid?0:($monExp[$m]??0);
 $monRows[]=['m'=>$m,'net'=>$n,'ret'=>$r,'exp'=>$x,'labaKotor'=>$n-$r,'laba'=>$n-$r-$x];
}

/* ---------- opsi grafik "Penjualan vs Biaya Operasional" ----------
   Batang berdampingan pada SATU skala rupiah (selisih tinggi batang =
   laba bersih), label sumbu-Y berangka bulat, dan tooltip rinci. */
$yfmt=function($v){return rp_short($v);};
$tipf=function($i)use($trend,$netAfterVals,$exVals,$pid){
 $t=(string)($trend['labels'][$i]??'');
 $p=(int)($netAfterVals[$i]??0);
 $out=$t.' · Penjualan: '.rp($p);
 if(!$pid){$x=(int)($exVals[$i]??0);$out.=' · Biaya: '.rp($x).' · Laba bersih: '.rp($p-$x);}
 return $out;
};
$copt=['yfmt'=>$yfmt,'tipfmt'=>$tipf,'vfmt'=>function($si,$v){return rp_short($v);}];
$cs=$pid
 ? 'Produk <b>'.e($pname).'</b> · penjualan setelah retur <b>'.rp($netSetelahRetur).'</b> · laba kotor <b>'.rp($labaBersih).'</b> · margin <b>'.number_format($margin,1,'.',',').'%</b>'
 : 'Penjualan <b>'.rp($netSetelahRetur).'</b> − biaya operasional <b>'.rp($expDipakai).'</b> = laba bersih <b>'.rp($labaBersih).'</b> · margin <b>'.number_format($margin,1,'.',',').'%</b>';
$note=$pid
 ? '<b>Cara membaca:</b> tinggi batang = penjualan produk setelah retur pada <b>satu skala rupiah yang sama</b> di sumbu-Y. Arahkan kursor ke batang untuk angka pasti periode itu. Tab <b>Harian/Mingguan/Bulanan</b> mengubah rincian sumbu-X. Periode tanpa transaksi tidak menampilkan batang.'
 : '<b>Cara membaca:</b> kedua batang memakai <b>satu skala rupiah yang sama</b>, sehingga <b>selisih tinggi batang penjualan dan batang biaya = laba bersih</b> periode tersebut — makin lebar selisihnya makin untung; bila batang biaya lebih tinggi, periode itu rugi. Arahkan kursor ke batang untuk angka pasti penjualan, biaya, dan laba. Tab <b>Harian/Mingguan/Bulanan</b> mengubah rincian sumbu-X. Periode tanpa transaksi tidak menampilkan batang.';

adm_head('Laporan Keuntungan','profit');?>
<div class=pagehead>
 <div><h2>Laporan Keuntungan</h2><p>Periode <b><?=e($pr['label'])?></b><?=($pid?' · produk <b>'.e($pname).'</b>':'')?> · rumus: <b><?=($pid?'Penjualan produk setelah retur':'Penjualan setelah retur − Biaya operasional')?></b></p></div>
 <div class=pageacts>
  <button class="btn line" type=button onclick=window.print()><?=adm_icon('printer')?> Cetak / Simpan PDF</button>
 </div>
</div>

<?=period_tabs($period,'profit.php',(string)($_GET['from']??''),(string)($_GET['to']??''))?>

<form class="filter adfilter" method=get>
 <input type=hidden name=period value="<?=e($period)?>">
 <?php if($period==='custom'):?><input type=hidden name=from value="<?=e($_GET['from']??'')?>"><input type=hidden name=to value="<?=e($_GET['to']??'')?>"><?php endif;?>
 <input type=hidden name=grp value="<?=e($grp)?>">
 <label class=flabel>Produk<select name=pid onchange=this.form.submit()>
  <option value=0>Semua produk</option>
  <?php foreach($prods as$p)echo "<option value='{$p['id']}' ".($pid===(int)$p['id']?'selected':'').">".e($p['name'])."</option>";?>
 </select></label>
 <button class=btn>Tampilkan</button>
 <?php if($pid):?><a class="btn alt" href="?period=<?=e($period)?>">Reset</a><?php endif;?>
</form>

<?php if($pid){?>
<div class="flash warn"><?=adm_icon('alert')?> <b>Filter produk aktif.</b> Laba yang ditampilkan adalah <b>laba kotor produk</b> (penjualan setelah retur). Ongkir, diskon pesanan, dan biaya operasional toko tidak dialokasikan ke satu produk.</div>
<?php }?>

<div class="stats c5">
 <div class="st pink"><span class=chip><?=adm_icon('trophy')?></span><div><span><?=e($labaLabel)?></span><b><?=rp($labaBersih)?></b><small class=stsub><?=e($labaSub)?></small></div></div>
 <div class="st sage"><span class=chip><?=adm_icon('percent')?></span><div><span><?=e($marginLabel)?></span><b><?=number_format($margin,1,'.',',')?>%</b><small class=stsub><?=e($marginSub)?></small></div></div>
 <div class="st green"><span class=chip><?=adm_icon('check')?></span><div><span>Penjualan Setelah Retur</span><b><?=rp($netSetelahRetur)?></b><small class=stsub>valid & sudah dibayar</small></div></div>
 <div class="st rose"><span class=chip><?=adm_icon('building')?></span><div><span>Biaya Operasional<?=($pid?' Toko':'')?></span><b><?=rp($exp['operasional'])?></b><small class=stsub><?=($pid?'tidak dibebankan saat filter produk':number_format($exp['jml_operasional'],0,',','.').' catatan')?></small></div></div>
 <div class="st gold"><span class=chip><?=adm_icon('package')?></span><div><span>Belanja Stok (info)</span><b><?=rp($exp['inventaris'])?></b><small class=stsub>belum dikurangi dari laba</small></div></div>
</div>

<div class="card">
 <div class=cardh><h3><?=($pid?'Penjualan Produk':'Penjualan vs Biaya Operasional')?></h3>
  <span class=csub><?=$cs?></span>
  <div class=gtabs><?php foreach([['day','Harian'],['week','Mingguan'],['month','Bulanan']]as$g):?>
   <a class="<?=($grp===$g[0]?'on':'')?>" href="?<?=e(http_build_query(array_merge($_GET,['grp'=>$g[0]])))?>"><?=$g[1]?></a><?php endforeach;?></div>
 </div>
 <?=adm_bar_chart($trend['labels'],array_merge(
   [['name'=>'Penjualan setelah retur','color'=>'#a85c77','values'=>$netAfterVals]],
   $pid?[]:[['name'=>'Biaya operasional','color'=>'#c5a46d','values'=>$exVals]]),210,$copt)?>
 <p class=adnote><?=$note?></p>
</div>

<div class="card">
 <div class=cardh><h3>Rekap Laba per Bulan</h3></div>
 <?php if(!$monRows)echo "<p class=adempty>Belum ada transaksi valid pada periode ini.</p>";else{?>
 <div class=tablewrap><table class="adtable striped">
  <?php if($pid){?>
  <tr><th>Bulan<th class=num>Penjualan<th class=num>Retur<th class=num>Laba Kotor<th class=num>Margin</tr>
  <?php foreach($monRows as$r){$cls=$r['labaKotor']>=0?'pos':'neg';$mg=$r['net']?round($r['labaKotor']/$r['net']*100,1):0;?>
   <tr><td><b><?=date('M Y',strtotime($r['m'].'-01'))?></b></td>
    <td class=num><?=rp($r['net'])?></td><td class=num><?=rp($r['ret'])?></td>
    <td class="num <?=$cls?>"><b><?=rp($r['labaKotor'])?></b></td><td class="num <?=$cls?>"><?=number_format($mg,1,'.',',')?>%</td></tr><?php }?>
  <tr class=adtr><th>Total</th><th class=num><?=rp(array_sum(array_column($monRows,'net')))?></th><th class=num><?=rp(array_sum(array_column($monRows,'ret')))?></th>
   <th class=num><?=rp(array_sum(array_column($monRows,'labaKotor')))?></th><th class=num><?=number_format($marginKotor,1,'.',',')?>%</th></tr>
  <?php }else{?>
  <tr><th>Bulan<th class=num>Penjualan<th class=num>Retur<th class=num>Operasional<th class=num>Laba Bersih<th class=num>Margin</tr>
  <?php foreach($monRows as$r){$cls=$r['laba']>=0?'pos':'neg';$mg=$r['net']?round($r['laba']/$r['net']*100,1):0;?>
   <tr><td><b><?=date('M Y',strtotime($r['m'].'-01'))?></b></td>
    <td class=num><?=rp($r['net'])?></td><td class=num><?=rp($r['ret'])?></td>
    <td class=num><?=rp($r['exp'])?></td>
    <td class="num <?=$cls?>"><b><?=rp($r['laba'])?></b></td><td class="num <?=$cls?>"><?=number_format($mg,1,'.',',')?>%</td></tr><?php }?>
  <tr class=adtr><th>Total</th><th class=num><?=rp(array_sum(array_column($monRows,'net')))?></th><th class=num><?=rp(array_sum(array_column($monRows,'ret')))?></th>
   <th class=num><?=rp(array_sum(array_column($monRows,'exp')))?></th><th class=num><?=rp(array_sum(array_column($monRows,'laba')))?></th>
   <th class=num><?=number_format($margin,1,'.',',')?>%</th></tr>
  <?php }?>
 </table></div>
 <p class=adnote>Penjualan per bulan memakai nilai pesanan valid (produk + ongkir − diskon) lalu dikurangi retur yang disetujui pada bulan tersebut.<?=($pid?' Biaya operasional toko tidak dibebankan saat filter produk.':'')?> Biaya operasional dijumlahkan dari catatan pengeluaran berjenis operasional pada bulan yang sama.</p>
 <?php }?>
</div>

<p class=adnote><?=adm_icon('alert')?> <b>Transparansi angka:</b> seluruh angka berasal dari transaksi valid & catatan pengeluaran nyata. Pembelian stok/inventaris ditampilkan terpisah sebagai informasi dan belum dikurangi dari laba (kas keluar nyata pada periode pembeliannya).</p>

<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
