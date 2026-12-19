<?php require '../config.php';need(true);
/* =========================================================
   CRM PELANGGAN
   ---------------------------------------------------------
   Hanya transaksi valid (terbayar & tidak dibatalkan) yang
   dihitung sebagai belanja pelanggan agar angka loyalitas
   tidak menggelembung. Data pelanggan bersifat privat.
   ========================================================= */
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['a']??'')==='note'){
 $id=(int)($_POST['id']??0);$txt=mb_substr(trim((string)($_POST['note']??'')),0,500);
 try{
  $pdo->prepare("UPDATE users SET notes=? WHERE id=? AND role='customer'")->execute([$txt,$id]);
  flash($txt?'Catatan pelanggan disimpan.':'Catatan pelanggan dikosongkan.');
 }catch(Throwable $e){flash('Gagal menyimpan catatan.','err');}
 header('Location: crm_detail.php?id='.$id);exit;
}

$f=in_array($_GET['f']??'',['semua','pembeli','vip','baru','belum'],true)?$_GET['f']:'semua';
$sort=in_array($_GET['by']??'',['belanja','pesanan','nama','baru'],true)?$_GET['by']:'belanja';
$q=trim((string)($_GET['q']??''));

/* segmen: VIP = total belanja valid >= 1.000.000 ; baru = daftar <= 30 hari */
$seg=['pembeli'=>"HAVING jml>0",'vip'=>"HAVING tot>=1000000",'baru'=>"HAVING baru=1",'belum'=>"HAVING jml=0"];
$sql="SELECT u.id,u.name,u.email,u.phone,u.created,u.notes,
  COUNT(o.id) jml, COALESCE(SUM(o.total),0) tot, MAX(COALESCE(o.paid_at,o.created)) lasto,
  (u.created>=DATE_SUB(NOW(),INTERVAL 30 DAY)) baru
 FROM users u LEFT JOIN orders o ON o.user_id=u.id AND ".sales_cond('o')."
 WHERE u.role='customer'".($q?" AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)":"")."
 GROUP BY u.id ".($seg[$f]??'')." ORDER BY ".($sort==='nama'?"u.name ASC":($sort==='baru'?"u.created DESC":($sort==='pesanan'?"jml DESC,tot DESC":"tot DESC,jml DESC"))).",u.id DESC LIMIT 400";
$st=$pdo->prepare($sql);
if($q)$st->execute(["%$q%","%$q%","%$q%"]);else$st->execute();
$list=$st->fetchAll();

/* ringkasan toko (semua pelanggan, transaksi valid) */
$totCust=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='customer'")->fetchColumn();
$buyer=(int)$pdo->query("SELECT COUNT(DISTINCT user_id) FROM orders o WHERE ".sales_cond())->fetchColumn();
$new30=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='customer' AND created>=DATE_SUB(NOW(),INTERVAL 30 DAY)")->fetchColumn();
$totSpend=(float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders o WHERE ".sales_cond())->fetchColumn();
$repeat=(int)$pdo->query("SELECT COUNT(*) FROM (SELECT user_id FROM orders o WHERE ".sales_cond()." GROUP BY user_id HAVING COUNT(*)>1)x")->fetchColumn();
$avgC=$totCust?round($totSpend/max(1,$buyer),0):0;

adm_head('CRM Pelanggan','crm');?>
<div class=pagehead>
 <div><h2>CRM Pelanggan</h2><p><b><?=number_format($totCust,0,',','.')?></b> pelanggan terdaftar · <b><?=number_format($buyer,0,',','.')?></b> pernah membeli · <b><?=number_format($repeat,0,',','.')?></b> pembeli berulang · belanja valid total <b><?=rp($totSpend)?></b></p></div>
 <div class=pageacts>
  <button class="btn line" type=button onclick=window.print()>🖨 Cetak</button>
 </div>
</div>

<div class="stats">
 <div class="st rose"><div><span>Pelanggan Terdaftar</span><b><?=number_format($totCust,0,',','.')?></b><small class=stsub><?=number_format($new30,0,',','.')?> baru 30 hari</small></div></div>
 <div class="st green"><div><span>Pernah Membeli</span><b><?=number_format($buyer,0,',','.')?></b><small class=stsub><?=number_format($totCust?round($buyer/$totCust*100):0,0,'.',',')?>% dari pelanggan</small></div></div>
 <div class="st yellow"><div><span>Pembeli Berulang</span><b><?=number_format($repeat,0,',','.')?></b><small class=stsub><?=number_format($buyer?round($repeat/$buyer*100):0,0,'.',',')?>% dari pembeli</small></div></div>
 <div class="st pink"><div><span>Rata-rata per Pembeli</span><b><?=rp($avgC)?></b><small class=stsub>hanya transaksi valid</small></div></div>
</div>

<form class="filter adfilter" method=get>
 <label class=flabel>Cari<input name=q value="<?=e($q)?>" placeholder="Nama, email, atau telepon..."></label>
 <label class=flabel>Segmen<select name=f onchange=this.form.submit()>
  <?php foreach([['semua','Semua pelanggan'],['pembeli','Pernah membeli'],['vip','VIP (≥ Rp 1.000.000)'],['baru','Baru (30 hari)'],['belum','Belum pernah beli']]as$o)
   echo "<option value='{$o[0]}' ".($f===$o[0]?'selected':'').">{$o[1]}</option>";?>
 </select></label>
 <label class=flabel>Urutkan<select name=by onchange=this.form.submit()>
  <?php foreach([['belanja','Belanja terbesar'],['pesanan','Paling banyak pesanan'],['nama','Nama A–Z'],['baru','Terbaru bergabung']]as$o)
   echo "<option value='{$o[0]}' ".($sort===$o[0]?'selected':'').">{$o[1]}</option>";?>
 </select></label>
 <button class=btn>Saring</button>
 <?php if($q||$f!=='semua'||$sort!=='belanja'):?><a class="btn alt" href="crm.php">Reset</a><?php endif;?>
</form>

<div class="card cardtable">
 <div class=cardh><h3>Daftar Pelanggan</h3><span class=csub><?=number_format(count($list),0,',','.')?> pelanggan</span></div>
 <?php if(!$list)echo "<p class=adempty>Tidak ada pelanggan yang cocok dengan filter.</p>";else{?>
 <div class=tablewrap><table class="adtable striped">
  <tr><th class=num>#<th>Pelanggan<th>Bergabung<th class=num>Pesanan Valid<th class=num>Total Belanja<th>Terakhir Belanja<th>Aksi</tr>
  <?php $no=0;foreach($list as$c){$no++;?>
  <tr>
   <td class=num><?=$no?></td>
   <td><b><?=e($c['name'])?></b><br><small class=csub><?=e($c['email'])?><?=($c['phone']?' · '.e($c['phone']):'')?></small>
    <?php if((int)$c['jml']===0)echo '<br><span class="tag menunggu_pembayaran">belum beli</span>';
          elseif((float)$c['tot']>=1000000)echo '<br><span class="tag selesai">VIP</span>';
          if((int)$c['baru'])echo ' <span class="tag diproses">baru</span>';?></td>
   <td class=nowrap><small><?=e(date('d M Y',strtotime($c['created'])))?></small></td>
   <td class=num><?=number_format((int)$c['jml'],0,',','.')?></td>
   <td class=num><b><?=rp($c['tot'])?></b></td>
   <td class=nowrap><small><?=($c['lasto']?e(date('d M Y',strtotime($c['lasto']))):'<span class=csub>—</span>')?></small></td>
   <td class=nowrap><a class="mini line" href="crm_detail.php?id=<?=(int)$c['id']?>">Detail</a></td>
  </tr><?php }?>
 </table></div>
 <p class=adnote>🔒 Data pelanggan bersifat <b>privat</b> — hanya ditampilkan untuk keperluan layanan pesanan. Total belanja dihitung dari <b>transaksi valid</b> (terbayar &amp; tidak dibatalkan), sehingga angka loyalitas akurat.</p>
 <?php }?>
</div>
<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
