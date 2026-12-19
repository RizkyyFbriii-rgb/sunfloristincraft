<?php require '../config.php';need(true);
/* =========================================================
   LAPORAN PENGELUARAN (buku kas toko) — CRUD NYATA
   ---------------------------------------------------------
   - Setiap catatan adalah uang keluar sungguhan yang diinput
     admin (bukan turunan dari pesanan/ongkir seperti lama).
   - Dua jenis agar rapi:
       · inventaris  = belanja stok/bahan (kas keluar nyata, ditampilkan terpisah dari laba)
       · operasional = biaya jalan (sewa, listrik, gaji, dst.)
                       — inilah yang dikurangi pada Laporan Keuntungan
   ========================================================= */

$period=(string)($_GET['period']??'month');
if(!in_array($period,['today','7d','30d','month','year','custom','all'],true))$period='month';
$pr=period_range($period,(string)($_GET['from']??''),(string)($_GET['to']??''));
$fkind=in_array($_GET['kind']??'',['operasional','inventaris'],true)?$_GET['kind']:'';
$fcat=(int)($_GET['cat']??0);
$q=trim((string)($_GET['q']??''));
$w=period_where('date',$pr);

/* ---------- aksi CRUD (POST) ---------- */
if($_SERVER['REQUEST_METHOD']==='POST'){
 $act=(string)($_POST['act']??'');
 $go=B.'/admin/report.php?period='.rawurlencode($period);
 if(!empty($_GET['from']))$go.='&from='.rawurlencode($_GET['from']);
 if(!empty($_GET['to']))$go.='&to='.rawurlencode($_GET['to']);

 if($act==='add'||$act==='edit'){
  $id=(int)($_POST['id']??0);
  $date=preg_replace('/[^0-9\-]/','',(string)($_POST['date']??''));
  $catId=(int)($_POST['category_id']??0);
  $amount=(int)str_replace(['.',' '],'',(string)($_POST['amount']??0));
  $note=trim((string)($_POST['note']??''));
  $err='';
  if(strlen($date)!==10||strtotime($date)===false)$err='Tanggal tidak valid.';
  elseif($amount<=0)$err='Nominal harus lebih dari Rp 0.';
  /* kategori: pilih yang ada ATU buat baru bila mengetik nama baru */
  $catName=trim((string)($_POST['category_name']??''));
  $kind=in_array($_POST['kind']??'',['operasional','inventaris'],true)?$_POST['kind']:'operasional';
  if($catId>0){
   $s=$pdo->prepare("SELECT * FROM expense_categories WHERE id=?");$s->execute([$catId]);$cat=$s->fetch();
   if(!$cat)$err='Kategori tidak ditemukan.';
   else{$kind=$cat['kind'];$catName=$cat['name'];}
  }elseif($catName!==''){
   $s=$pdo->prepare("SELECT * FROM expense_categories WHERE name=?");$s->execute([$catName]);$cat=$s->fetch();
   if($cat){$catId=(int)$cat['id'];$kind=$cat['kind'];}
   else{
    $pdo->prepare("INSERT INTO expense_categories(name,kind) VALUES(?,?)")->execute([$catName,$kind]);
    $catId=(int)$pdo->lastInsertId();
   }
  }else $err='Pilih atau masukkan kategori pengeluaran.';

  if($err)flash($err,'err');
  elseif($act==='add'){
   $pdo->prepare("INSERT INTO expenses(category_id,category,kind,date,amount,note,created_by) VALUES(?,?,?,?,?,?,?)")
     ->execute([$catId,$catName,$kind,$date,$amount,$note!==''?$note:null,user()['name']??'admin']);
   notify_add('uang','Pengeluaran baru '.rp($amount),"$catName · $date — ".($note?:'tanpa keterangan'),B.'/admin/report.php?period=all','exp:'.$catId.':'.$date.':'.$amount);
   flash('Pengeluaran berhasil dicatat.');
  }else{
   $pdo->prepare("UPDATE expenses SET category_id=?,category=?,kind=?,date=?,amount=?,note=? WHERE id=?")
     ->execute([$catId,$catName,$kind,$date,$amount,$note!==''?$note:null,$id]);
   flash('Pengeluaran berhasil diperbarui.');
  }
  header("Location: $go");exit;
 }

 if($act==='del'){
  $id=(int)($_POST['id']??0);
  $pdo->prepare("DELETE FROM expenses WHERE id=?")->execute([$id]);
  flash('Catatan pengeluaran dihapus.');
  header("Location: $go");exit;
 }
 header("Location: $go");exit;
}

/* ---------- kategori ---------- */
$cats=$pdo->query("SELECT c.*, (SELECT COUNT(*) FROM expenses e WHERE e.category_id=c.id) used FROM expense_categories c ORDER BY c.kind,c.name")->fetchAll();
$fcatName='';foreach($cats as$c)if((int)$c['id']===$fcat)$fcatName=$c['name'];
/* Klausa filter yang sama dipakai daftar, ringkasan, grafik, donut, dan ekspor
   agar seluruh angka pada halaman ini konsisten dengan pilihan pengguna. */
$filter='';$fargs=[];
if($fkind){$filter.=" AND kind=?";$fargs[]=$fkind;}
if($fcat){$filter.=" AND category_id=?";$fargs[]=$fcat;}
if($q!==''){$filter.=" AND (category LIKE ? OR note LIKE ?)";$fargs[]="%$q%";$fargs[]="%$q%";}

/* ---------- daftar pengeluaran ---------- */
$sql="SELECT * FROM expenses WHERE $w";$args=[];
if($fkind){$sql.=" AND kind=?";$args[]=$fkind;}
if($fcat){$sql.=" AND category_id=?";$args[]=$fcat;}
if($q!==''){$sql.=" AND (category LIKE ? OR note LIKE ?)";$args[]="%$q%";$args[]="%$q%";}
$sql.=" ORDER BY date DESC,id DESC LIMIT 500";
$st=$pdo->prepare($sql);$st->execute($args);$rows=$st->fetchAll();

/* ---------- ringkasan ---------- */
function exp_sums($pdo,$w,$fkind='',$fcat=0,$q=''){
 $sql="SELECT kind,COUNT(*) c,COALESCE(SUM(amount),0) s FROM expenses WHERE $w GROUP BY kind";$a=[];
 if($fkind){$sql.=" AND kind=?";$a[]=$fkind;}
 if($fcat){$sql.=" AND category_id=?";$a[]=$fcat;}
 if($q!==''){$sql.=" AND (category LIKE ? OR note LIKE ?)";$a[]="%$q%";$a[]="%$q%";}
 $s=$pdo->prepare($sql);$s->execute($a);$op=0;$inv=0;$n=0;
 foreach($s->fetchAll()as$r){if($r['kind']==='operasional')$op+=(int)$r['s'];else$inv+=(int)$r['s'];$n+=(int)$r['c'];}
 return ['operasional'=>$op,'inventaris'=>$inv,'total'=>$op+$inv,'jml'=>$n];
}
$sum=exp_sums($pdo,$w,$fkind,$fcat,$q);
/* Rata-rata per hari memakai rentang periode aktif; untuk "Semua Waktu"
   (atau custom yang hanya mengisi satu sisi) dipakai rentang tanggal data. */
$sp=$pdo->prepare("SELECT MIN(date) mn,MAX(date) mx FROM expenses WHERE $w$filter");
$sp->execute($fargs);$sp=$sp->fetch()?:['mn'=>null,'mx'=>null];
$spanStart=!empty($pr['start'])?substr($pr['start'],0,10):null;
$spanEnd=!empty($pr['end'])?substr($pr['end'],0,10):null;
if(!empty($sp['mn'])&&($spanStart===null||$spanStart>$sp['mn']))$spanStart=$sp['mn'];
if(!empty($sp['mx'])&&($spanEnd===null||$spanEnd<$sp['mx']))$spanEnd=$sp['mx'];
$avgDaily=0;
if($spanStart&&$spanEnd){$d=max(1,(int)((strtotime($spanEnd)-strtotime($spanStart))/86400)+1);$avgDaily=(int)round($sum['total']/$d);}
$avgBasis=($spanStart&&$spanEnd)?(($pr['start']&&$pr['end'])?'selama periode':'rentang data'):'belum ada data';

/* ---------- rekap bulanan (grafik) — mengikuti filter aktif ---------- */
$mon=$pdo->prepare("SELECT DATE_FORMAT(date,'%Y-%m') m,kind,COALESCE(SUM(amount),0) s FROM expenses WHERE $w$filter GROUP BY m,kind ORDER BY m ASC");
$mon->execute($fargs);$mm=[];
foreach($mon->fetchAll()as$r){$mm[$r['m']][$r['kind']]=(int)$r['s'];$mm[$r['m']]['total']=($mm[$r['m']]['total']??0)+(int)$r['s'];}
$monItems=[];foreach($mm as$m=>$v)$monItems[]=['label'=>date('M',strtotime($m.'-01')),'value'=>$v['total'],'raw'=>rp($v['total']),'color'=>($v['total']>0?'#d98fa5':'#e8ddd2')];

/* ---------- donut per kategori — mengikuti filter aktif ---------- */
$byc=$pdo->prepare("SELECT category,kind,COALESCE(SUM(amount),0) s FROM expenses WHERE $w$filter GROUP BY category,kind ORDER BY s DESC");
$byc->execute($fargs);$bycRows=$byc->fetchAll();
$pal=['#d98fa5','#a8b5a0','#c5a46d','#a85c77','#8fa087','#b79a63','#e3aebf','#c9b8a8','#6f8078'];
$slices=[];$i=0;
foreach($bycRows as$r){$slices[]=['name'=>$r['category'],'value'=>(int)$r['s'],'color'=>$pal[$i++%count($pal)],'pct'=>$sum['total']?round($r['s']/$sum['total']*100,1).'%':'0%'];}

/* ---------- kategori untuk donut terpisah ---------- */
$kinds=[['operasional','Biaya Operasional','#a85c77'],['inventaris','Pembelian Stok/Inventaris','#a8b5a0']];
$kSlices=[];foreach($kinds as$k){if($sum[$k[0]]>0)$kSlices[]=['name'=>$k[1],'value'=>$sum[$k[0]],'color'=>$k[2],'pct'=>$sum['total']?round($sum[$k[0]]/$sum['total']*100,1).'%':'0%'];}

/* ---------- form tambah/edit ---------- */
$edit=null;
if(!empty($_GET['edit'])){
 $s=$pdo->prepare("SELECT * FROM expenses WHERE id=?");$s->execute([(int)$_GET['edit']]);$edit=$s->fetch()?:null;
}

adm_head('Laporan Pengeluaran','report');?>
<div class=pagehead>
 <div><h2>Laporan Pengeluaran</h2><p>Buku kas toko · periode <b><?=e($pr['label'])?></b>. Catatan nyata yang diinput admin — bukan angka turunan dari pesanan.</p></div>
 <div class=pageacts>
  <button class="btn line" type=button onclick=window.print()><?=adm_icon('printer')?> Cetak / Simpan PDF</button>
 </div>
</div>

<?=period_tabs($period,'report.php',(string)($_GET['from']??''),(string)($_GET['to']??''))?>

<div class="grid2 split48">
 <div class=card>
  <div class=cardh><h3><?=($edit?'Ubah':'Tambah')?> Pengeluaran</h3><?php if($edit)echo "<a class=csub href='?period=".e($period)."'>batal ubah</a>";?></div>
  <form method=post class=adform>
   <input type=hidden name=act value="<?=($edit?'edit':'add')?>">
   <?php if($edit):?><input type=hidden name=id value="<?=(int)$edit['id']?>"><?php endif;?>
   <label class=flabel>Tanggal<input type=date name=date required value="<?=e($edit['date']??date('Y-m-d'))?>"></label>
   <label class=flabel>Jenis pengeluaran
    <select name=kind id=expkind onchange="document.getElementById('newcatwrap').style.display=this.value==='new'?'block':'none'">
     <option value=operasional <?=($edit&&$edit['kind']==='operasional')?'selected':''?>>Operasional (biaya jalan)</option>
     <option value=inventaris <?=($edit&&$edit['kind']==='inventaris')?'selected':''?>>Inventaris / belanja stok</option>
    </select>
    <small class=flaphelp>Biaya operasional dikurangi dari keuntungan; belanja stok/inventaris ditampilkan terpisah (belum dikurangi dari laba).</small>
   </label>
   <label class=flabel>Kategori
    <select name=category_id onchange="if(this.value>0){document.getElementById('newcatwrap').style.display='none';var o=this.options[this.selectedIndex];document.getElementById('expkind').value=o.getAttribute('data-kind')||'operasional';}else document.getElementById('newcatwrap').style.display='block'">
     <option value=0>— kategori baru (ketik di bawah) —</option>
     <?php foreach($cats as$c){$sel=((int)($edit['category_id']??0)===(int)$c['id'])?'selected':'';?>
      <option value="<?=(int)$c['id']?>" data-kind="<?=e($c['kind'])?>" <?=$sel?>><?=e($c['name'])?> (<?=e($c['kind'])?>)</option>
     <?php }?>
    </select>
   </label>
   <div id=newcatwrap style="display:<?=($edit&&$edit['category_id'])?'none':'block'?>">
    <label class=flabel>Nama kategori baru<input name=category_name value="<?=e($edit&&!$edit['category_id']?$edit['category']:'')?>" placeholder="mis. Listrik & Air" list=catlist></label>
    <datalist id=catlist><?php foreach($cats as$c)echo "<option value='".e($c['name'])."'>";?></datalist>
   </div>
   <label class=flabel>Nominal (Rp)<input name=amount inputmode=numeric required placeholder="mis. 150000" value="<?=e($edit['amount']??'')?>"></label>
   <label class=flabel>Keterangan<textarea name=note rows=2 placeholder="mis. Bayar listrik toko Desember"><?=e($edit['note']??'')?></textarea></label>
   <button class=btn><?=($edit?'Simpan Perubahan':'Catat Pengeluaran')?></button>
  </form>
 </div>

 <div>
  <div class="stats vert">
   <div class="st pink"><span class=chip><?=adm_icon('coins')?></span><div><span>Total Pengeluaran</span><b><?=rp($sum['total'])?></b><small class=stsub><?=number_format($sum['jml'],0,',','.').' catatan'?></small></div></div>
   <div class="st rose"><span class=chip><?=adm_icon('building')?></span><div><span>Operasional</span><b><?=rp($sum['operasional'])?></b><small class=stsub>dikurangi dari keuntungan</small></div></div>
   <div class="st gold"><span class=chip><?=adm_icon('package')?></span><div><span>Belanja Stok/Inventaris</span><b><?=rp($sum['inventaris'])?></b><small class=stsub>belum dikurangi dari laba</small></div></div>
   <div class="st green"><span class=chip><?=adm_icon('calendar')?></span><div><span>Rata-rata / Hari</span><b><?=rp($avgDaily)?></b><small class=stsub><?=e($avgBasis)?></small></div></div>
  </div>

  <div class=card style="margin-top:14px">
   <div class=cardh><h3>Komposisi</h3></div>
   <?=adm_pct_bars($kSlices,['caption'=>number_format($sum['jml'],0,',','.').' catatan',
    'vfmt'=>function($v){return rp($v);}])?>
   <p class=adnote><b>Inventaris</b> adalah belanja bahan/stok — kas keluar nyata pada periode pembeliannya dan <b>belum dikurangi dari laba</b> (laba = penjualan setelah retur − biaya operasional). Angkanya ditampilkan terpisah supaya jelas.</p>
  </div>
 </div>
</div>

<div class=card>
 <div class=cardh><h3>Pengeluaran per Bulan</h3><span class=csub><?=($fkind||$fcat||$q!==''?'filter aktif':'semua data')?></span></div>
 <?=adm_bar_chart(array_column($monItems,'label'),[
   ['name'=>'Pengeluaran','color'=>'#d98fa5','values'=>array_column($monItems,'value')]],170,[
   'vfmt'=>function($si,$v){return rp_short($v);}])?>
</div>

<form class="filter adfilter" method=get>
 <input type=hidden name=period value="<?=e($period)?>">
 <?php if($period==='custom'):?><input type=hidden name=from value="<?=e($_GET['from']??'')?>"><input type=hidden name=to value="<?=e($_GET['to']??'')?>"><?php endif;?>
 <label class=flabel>Jenis<select name=kind onchange=this.form.submit()>
  <option value="">Semua jenis</option>
  <option value=operasional <?=$fkind==='operasional'?'selected':''?>>Operasional</option>
  <option value=inventaris <?=$fkind==='inventaris'?'selected':''?>>Inventaris / Stok</option>
 </select></label>
 <label class=flabel>Kategori<select name=cat onchange=this.form.submit()>
  <option value=0>Semua kategori</option>
  <?php foreach($cats as$c)echo "<option value='".(int)$c['id']."' ".($fcat===(int)$c['id']?'selected':'').">".e($c['name'])."</option>";?>
 </select></label>
 <label class=flabel>Cari<input name=q value="<?=e($q)?>" placeholder="Kategori atau keterangan..."></label>
 <button class=btn>Saring</button>
 <?php if($q||$fcat||$fkind):?><a class="btn alt" href="?period=<?=e($period)?>">Reset</a><?php endif;?>
</form>

<div class="card cardtable">
 <div class=cardh><h3>Rincian Pengeluaran</h3><span class=csub><?=number_format(count($rows),0,',','.').' catatan'?></span></div>
 <?php if(!$rows)echo "<p class=adempty>Belum ada pengeluaran pada periode ini. Catat pengeluaran pertama lewat formulir di atas.</p>";else{?>
 <div class=tablewrap><table class="adtable striped">
  <tr><th>Tanggal<th>Jenis<th>Kategori<th>Keterangan<th>Nominal<th style="width:120px">Aksi</tr>
  <?php foreach($rows as$r){?>
  <tr>
   <td class=nowrap><?=e(date('d M Y',strtotime($r['date'])))?></td>
   <td><span class="tag <?=($r['kind']==='inventaris'?'diproses':'dikirim')?>"><?=adm_icon($r['kind']==='inventaris'?'package':'building')?> <?=($r['kind']==='inventaris'?'Inventaris':'Operasional')?></span></td>
   <td><b><?=e($r['category'])?></b></td>
   <td><?=e($r['note']??'—')?><br><small class=csub>oleh <?=e($r['created_by']??'—')?> · dicatat <?=e(date('d/m/Y',strtotime($r['created'])))?></small></td>
   <td class=num><b><?=rp($r['amount'])?></b></td>
   <td class=nowrap>
    <a class="mini line" href="?<?=e(http_build_query(array_merge($_GET,['edit'=>$r['id']])))?>">Ubah</a>
    <form method=post style="display:inline" onsubmit="return confirm('Hapus catatan pengeluaran ini?')">
     <input type=hidden name=act value=del><input type=hidden name=id value="<?=(int)$r['id']?>">
     <button class="mini danger" type=submit>Hapus</button>
    </form>
   </td>
  </tr><?php }?>
  <tr class=adtr><th colspan=4>Total daftar tampil <?=count($rows)>=500?'(batas 500)':''?> · <?=number_format(count($rows),0,',','.')?> catatan</th><th class=num><?=rp(array_sum(array_column($rows,'amount')))?></th><th></th></tr>
 </table></div>
 <?php }?>
</div>

<div class="card">
 <div class=cardh><h3>Top Pengeluaran per Kategori</h3></div>
 <?php if(!$bycRows)echo "<p class=adempty>Belum ada data.</p>";else{?>
 <div class=tablewrap><table class=adtable><tr><th>Kategori<th>Jenis<th>Total<th>Porsi</tr>
 <?php foreach($bycRows as$r){$p=$sum['total']?round($r['s']/$sum['total']*100,1):0;?>
  <tr><td><b><?=e($r['category'])?></b></td><td><?=e($r['kind'])?></td><td><?=rp($r['s'])?></td><td><?=number_format($p,1,'.',',')?>%</td></tr><?php }?>
 <tr class=adtr><th colspan=2>Total<th><?=rp($sum['total'])?><th>100%</tr></table></div>
 <?php }?>
</div>

<p class=adnote><?=adm_icon('alert')?> <b>Catatan integritas:</b> angka di halaman ini hanya berasal dari catatan pengeluaran yang diketik admin. Ongkos kirim diterima dari pembeli (bukan pengeluaran) dan pesanan batal tidak dicatat sebagai biaya — agar tidak ada angka yang menggelembung.</p>

<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
