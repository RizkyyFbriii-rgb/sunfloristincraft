<?php require '../config.php';need(true);
/* =========================================================
   PENUKARAN & PENGEMBALIAN (retur)
   ---------------------------------------------------------
   - Persetujuan retur mengembalikan stok DAN tercatat di
     riwayat stok (stock_movements) — jejak transaksi nyata.
   - Nilai retur disetujui dipakai sebagai PENGURANG pada
     Laporan Penjualan/Keuntungan (returns_value), sehingga
     angka penjualan tidak menggelembung.
   - Aksi admin tidak membuat notifikasi (peristiwa otomatis
     hanya dari sisi pelanggan).
   ========================================================= */
if($_SERVER['REQUEST_METHOD']==='POST'){
 $id=(int)($_POST['id']??0);
 $st=in_array($_POST['st']??'',['disetujui','ditolak','selesai'],true)?$_POST['st']:'ditolak';
 $back='returns.php?'.http_build_query(array_diff_key($_GET,['id'=>1,'st'=>1]));
 $r=$pdo->prepare("SELECT rt.*,u.name un,p.name pn FROM returns rt JOIN users u ON u.id=rt.user_id JOIN products p ON p.id=rt.product_id WHERE rt.id=?");
 $r->execute([$id]);$ret=$r->fetch();
 if(!$ret){flash('Pengajuan retur tidak ditemukan.','err');header("Location: $back");exit;}
 $was=$ret['status'];
 if($st==='selesai'&&$was!=='disetujui')$st=$was;      /* 'selesai' hanya setelah disetujui */
 if($st===$was){flash('Status pengajuan tidak berubah.');header("Location: $back");exit;}

 try{
  $jenisTxt=$ret['type']==='tukar'?'penukaran':'pengembalian';
  if($st==='disetujui'){
   /* stok kembali + jejak riwayat */
   stock_change($ret['product_id'],(int)$ret['qty'],'retur',
     "Retur disetujui ({$jenisTxt}) — pesanan #".(int)$ret['order_id'],
     'return',$id,'admin');
  }elseif($st==='ditolak'&&$was==='disetujui'){
   /* keputusan dibatalkan: stok ditarik kembali (tak boleh minus) */
   $p=$pdo->prepare("SELECT stock FROM products WHERE id=?");$p->execute([$ret['product_id']]);$cur=(int)$p->fetchColumn();
   $take=min((int)$ret['qty'],$cur);
   if($take>0)stock_change($ret['product_id'],-$take,'penyesuaian',
     "Persetujuan retur dibatalkan — stok ditarik kembali (pesanan #".(int)$ret['order_id'].")",
     'return',$id,'admin');
  }
  $pdo->prepare("UPDATE returns SET status=? WHERE id=?")->execute([$st,$id]);
  flash("Pengajuan ".($ret['type']==='tukar'?'penukaran':'pengembalian')." #".$id." kini berstatus ".co_retur_status_text($st).'.');
 }catch(Throwable $e){flash('Gagal memperbarui status retur.','err');}
 header("Location: $back");exit;
}

$f=in_array($_GET['f']??'',['semua','menunggu','disetujui','ditolak','selesai'],true)?$_GET['f']:'semua';
$ty=in_array($_GET['t']??'',['semua','tukar','kembali'],true)?$_GET['t']:'semua';
$q=trim((string)($_GET['q']??''));

$sql="SELECT rt.*,u.name un,u.email ue,p.name pn,p.image pi,
  i.harg
  FROM returns rt
  JOIN users u ON u.id=rt.user_id JOIN products p ON p.id=rt.product_id
  LEFT JOIN (SELECT order_id,product_id,MIN(price) harg FROM order_items GROUP BY order_id,product_id) i
    ON i.order_id=rt.order_id AND i.product_id=rt.product_id
  WHERE 1=1";$args=[];
if($f!=='semua'){$sql.=" AND rt.status=?";$args[]=$f;}
if($ty!=='semua'){$sql.=" AND rt.type=?";$args[]=$ty;}
if($q!==''){$sql.=" AND (u.name LIKE ? OR u.email LIKE ? OR p.name LIKE ? OR CAST(rt.order_id AS CHAR) LIKE ?)";$args=array_merge($args,["%$q%","%$q%","%$q%","%$q%"]);}
$sql.=" ORDER BY FIELD(rt.status,'menunggu','disetujui','ditolak','selesai'), rt.id DESC LIMIT 300";
$st=$pdo->prepare($sql);$st->execute($args);$list=$st->fetchAll();

/* ringkasan */
$tot=(int)$pdo->query("SELECT COUNT(*) FROM returns")->fetchColumn();
$men=(int)$pdo->query("SELECT COUNT(*) FROM returns WHERE status='menunggu'")->fetchColumn();
$set=(int)$pdo->query("SELECT COUNT(*) FROM returns WHERE status IN ('disetujui','selesai')")->fetchColumn();
$val=returns_value($pdo,period_range('all'));
$valAll=(int)$pdo->query("SELECT COALESCE(SUM(r.qty*i.price),0) FROM returns r JOIN order_items i ON i.order_id=r.order_id AND i.product_id=r.product_id WHERE r.status IN ('disetujui','selesai')")->fetchColumn();
$unitRet=(int)$pdo->query("SELECT COALESCE(SUM(qty),0) FROM returns WHERE status IN ('disetujui','selesai')")->fetchColumn();

adm_head('Penukaran & Pengembalian','returns');?>
<div class=pagehead>
 <div><h2>Penukaran &amp; Pengembalian</h2><p><b><?=number_format($tot,0,',','.')?></b> pengajuan · <b><?=number_format($men,0,',','.')?></b> menunggu diproses · <b><?=number_format($set,0,',','.')?></b> disetujui (<?=number_format($unitRet,0,',','.')?> unit kembali) · nilai retur <b><?=rp($valAll)?></b></p></div>
 <div class=pageacts>
  <button class="btn line" type=button onclick=window.print()>🖨 Cetak</button>
 </div>
</div>

<div class="stats">
 <div class="st rose"><div><span>Total Pengajuan</span><b><?=number_format($tot,0,',','.')?></b><small class=stsub>seluruh waktu</small></div></div>
 <div class="st yellow"><div><span>Menunggu Diproses</span><b><?=number_format($men,0,',','.')?></b><small class=stsub>perlu pemeriksaan tim</small></div></div>
 <div class="st green"><div><span>Disetujui</span><b><?=number_format($set,0,',','.')?></b><small class=stsub>stok dikembalikan &amp; tercatat</small></div></div>
 <div class="st pink"><div><span>Nilai Retur Disetujui</span><b><?=rp($valAll)?></b><small class=stsub>jadi pengurang penjualan</small></div></div>
</div>

<form class="filter adfilter" method=get>
 <label class=flabel>Status<select name=f onchange=this.form.submit()>
  <?php foreach([['semua','Semua status'],['menunggu','Menunggu'],['disetujui','Disetujui'],['ditolak','Ditolak'],['selesai','Selesai']]as$o)
   echo "<option value='{$o[0]}' ".($f===$o[0]?'selected':'').">{$o[1]}</option>";?>
 </select></label>
 <label class=flabel>Jenis<select name=t onchange=this.form.submit()>
  <?php foreach([['semua','Semua jenis'],['tukar','Penukaran'],['kembali','Pengembalian']]as$o)
   echo "<option value='{$o[0]}' ".($ty===$o[0]?'selected':'').">{$o[1]}</option>";?>
 </select></label>
 <label class=flabel>Cari<input name=q value="<?=e($q)?>" placeholder="Pelanggan, produk, no. pesanan..."></label>
 <button class=btn>Saring</button>
 <?php if($q||$f!=='semua'||$ty!=='semua'):?><a class="btn alt" href="returns.php">Reset</a><?php endif;?>
</form>

<div class="card cardtable">
 <div class=cardh><h3>Daftar Pengajuan</h3><span class=csub><?=number_format(count($list),0,',','.')?> ditampilkan</span></div>
 <?php if(!$list)echo "<p class=adempty>Tidak ada pengajuan retur yang cocok dengan filter.</p>";else{?>
 <div class=tablewrap><table class="adtable striped">
  <tr><th class=num>#<th>Pesanan<th>Pelanggan<th>Produk<th class=num>Jumlah<th>Jenis<th>Alasan<th>Bukti<th>Tanggal<th>Status<th>Aksi</tr>
  <?php foreach($list as$r){
   $dis=in_array($r['status'],['disetujui','selesai','ditolak'],true)?'disabled':'';
   $cat=co_retur_reasons()[$r['reason_cat']??'']??null;
   $nilai=(int)$r['qty']*(int)($r['harg']??0);?>
  <tr>
   <td class=num><?=e($r['id'])?></td>
   <td><a class=olink href="order_detail.php?id=<?=e($r['order_id'])?>">#<?=e($r['order_id'])?></a></td>
   <td><b><?=e($r['un'])?></b><br><small class=csub><?=e($r['ue'])?></small></td>
   <td><div style="display:flex;gap:9px;align-items:center">
     <?php if($r['pi'])echo "<img class=thumb src='".B."/uploads/".e($r['pi'])."' alt=''>";?>
     <span><a class=olink href="<?=B?>/product.php?id=<?=e($r['product_id'])?>"><?=e($r['pn'])?></a>
     <br><small class=csub>nilai <?=rp($nilai)?></small></span></div></td>
   <td class=num><b><?=number_format((int)$r['qty'],0,',','.')?></b></td>
   <td><span class="tag <?=($r['type']==='tukar'?'diproses':'dikirim')?>"><?=($r['type']==='tukar'?'Penukaran':'Pengembalian')?></span></td>
   <td style="max-width:280px"><small><b><?=e($cat?:'—')?></b><?=($r['reason']?'<br>'.e($r['reason']):'')?></small></td>
   <td class=nowrap><?=evlink($r['evidence']??'')?></td>
   <td class=nowrap><small><?=e(date('d M Y',strtotime($r['created'])))?></small></td>
   <td><span class="tag <?=e($r['status'])?>"><?=e(co_retur_status_text($r['status']))?></span></td>
   <td class=nowrap>
    <?php if($r['status']==='menunggu'){?>
    <form method=post class=inl style="display:inline" onsubmit="return confirm('Setujui pengajuan ini? Stok akan dikembalikan dan tercatat di riwayat.')">
     <input type=hidden name=id value=<?=e($r['id'])?>><button class="mini line" name=st value=disetujui>✓ Setujui</button></form>
    <form method=post class=inl style="display:inline" onsubmit="return confirm('Tolak pengajuan ini?')">
     <input type=hidden name=id value=<?=e($r['id'])?>><button class="mini danger" name=st value=ditolak>Tolak</button></form>
    <?php }elseif($r['status']==='disetujui'){?>
    <form method=post class=inl style="display:inline" onsubmit="return confirm('Tandai selesai?')">
     <input type=hidden name=id value=<?=e($r['id'])?>><button class="mini line" name=st value=selesai>✓ Selesai</button></form>
    <form method=post class=inl style="display:inline" onsubmit="return confirm('Batalkan persetujuan? Stok akan ditarik kembali.')">
     <input type=hidden name=id value=<?=e($r['id'])?>><button class="mini danger" name=st value=ditolak>Batal</button></form>
    <?php }else{?>
    <span class=csub>—</span>
    <?php }?>
   </td>
  </tr><?php }?>
 </table></div>
 <p class=adnote>Persetujuan retur <b>mengembalikan stok</b> dan selalu tercatat di riwayat stok (jejak bisa ditelusuri). Nilai retur disetujui otomatis menjadi <b>pengurang</b> pada Laporan Penjualan &amp; Keuntungan agar pendapatan tidak menggelembung.</p>
 <?php }?>
</div>
<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
