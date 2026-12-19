<?php require '../config.php';need(true);
/* =========================================================
   PROMO & DISKON (voucher) — CRUD
   ---------------------------------------------------------
   Voucher dipakai pelanggan saat checkout (co_find_voucher),
   jadi pengaturan di sini langsung berlaku di toko.
   ========================================================= */
if($_SERVER['REQUEST_METHOD']==='POST'){
 $a=(string)($_POST['a']??'');
 $back='vouchers.php?'.http_build_query(array_diff_key($_GET,['a'=>1,'id'=>1]));

 if($a==='save'){
  $id=(int)($_POST['id']??0);
  $code=strtoupper(preg_replace('/[^A-Za-z0-9]/','', (string)($_POST['code']??'')));
  $type=in_array($_POST['type']??'',['fixed','percent'],true)?$_POST['type']:'fixed';
  $value=(int)str_replace(['.',' '],'',(string)($_POST['value']??0));
  $min=(int)str_replace(['.',' '],'',(string)($_POST['min_spend']??0));
  $max=(int)str_replace(['.',' '],'',(string)($_POST['max_disc']??0));
  $quota=(int)($_POST['quota']??0);
  $active=isset($_POST['active'])?1:0;
  $starts=preg_replace('/[^0-9\-]/','',(string)($_POST['starts']??''));if(strlen($starts)!==10)$starts=null;
  $expires=preg_replace('/[^0-9\-]/','',(string)($_POST['expires']??''));if(strlen($expires)!==10)$expires=null;

  $err='';
  if(strlen($code)<3)$err='Kode voucher minimal 3 karakter (huruf/angka).';
  elseif($value<=0)$err='Nilai diskon harus lebih dari 0.';
  elseif($type==='percent'&&$value>100)$err='Diskon persen maksimal 100%.';
  elseif($starts&&$expires&&$expires<$starts)$err='Tanggal kedaluwarsa harus setelah tanggal mulai.';
  if(!$err){
   $s=$pdo->prepare("SELECT id FROM vouchers WHERE code=? AND id<>?");$s->execute([$code,$id]);
   if($s->fetch())$err="Kode $code sudah dipakai voucher lain.";
  }
  if($err)flash($err,'err');
  else{
   if($id){
    $pdo->prepare("UPDATE vouchers SET code=?,type=?,value=?,min_spend=?,max_disc=?,quota=?,active=?,starts=?,expires=? WHERE id=?")
      ->execute([$code,$type,$value,$min,$max,$quota,$active,$starts,$expires,$id]);
    flash('Voucher diperbarui.');
   }else{
    $pdo->prepare("INSERT INTO vouchers(code,type,value,min_spend,max_disc,quota,used,active,starts,expires) VALUES(?,?,?,?,?,?,0,?,?,?)")
      ->execute([$code,$type,$value,$min,$max,$quota,$active,$starts,$expires]);
    notify_add('uang','Voucher baru: '.rp($value).( $type==='percent'?' ('.$value.'%)':''),"Berlaku ".($starts?:'segera')." s/d ".($expires?:'tanpa batas'),B.'/admin/vouchers.php?vact=new','vch:'.$code);
    flash("Voucher $code dibuat.");
   }
  }
  header("Location: $back");exit;
 }

 if($a==='toggle'){
  $id=(int)($_POST['id']??0);
  $pdo->prepare("UPDATE vouchers SET active=1-active WHERE id=?")->execute([$id]);
  flash('Status voucher diubah.');
  header("Location: $back");exit;
 }

 if($a==='del'){
  $id=(int)($_POST['id']??0);
  $s=$pdo->prepare("SELECT used FROM vouchers WHERE id=?");$s->execute([$id]);$u=$s->fetch();
  if($u&&(int)$u['used']>0){
   $pdo->prepare("UPDATE vouchers SET active=0 WHERE id=?")->execute([$id]);
   flash('Voucher sudah pernah dipakai pelanggan, jadi dinonaktifkan (riwayat pesanan tetap utuh).');
  }else{$pdo->prepare("DELETE FROM vouchers WHERE id=?")->execute([$id]);flash('Voucher dihapus.');}
  header("Location: $back");exit;
 }
 header("Location: $back");exit;
}

$list=$pdo->query("SELECT * FROM vouchers ORDER BY active DESC,id DESC")->fetchAll();
/* status hari ini */
foreach($list as&$v){
 if(!$v['active'])$v['state']='nonaktif';
 elseif($v['starts']&&$v['starts']>date('Y-m-d'))$v['state']='akan datang';
 elseif($v['expires']&&$v['expires']<date('Y-m-d'))$v['state']='kedaluwarsa';
 elseif($v['quota']>0&&$v['used']>=$v['quota'])$v['state']='habis';
 else $v['state']='aktif';
}
unset($v);

/* pemakaian nyata per voucher */
$useD=$pdo->query("SELECT voucher_code,COALESCE(SUM(discount),0) d FROM orders WHERE voucher_code IS NOT NULL AND voucher_code<>'' AND paid=1 AND payment_status='berhasil' AND status<>'dibatalkan' GROUP BY voucher_code")->fetchAll(PDO::FETCH_KEY_PAIR);

$totalDiskon=0;foreach($useD as$d)$totalDiskon+=(int)$d;

$ed=null;
if(!empty($_GET['edit'])){$s=$pdo->prepare("SELECT * FROM vouchers WHERE id=?");$s->execute([(int)$_GET['edit']]);$ed=$s->fetch()?:null;}

adm_head('Promo & Diskon','vouchers');?>
<div class=pagehead>
 <div><h2>Promo &amp; Diskon</h2><p><b><?=number_format(count($list),0,',','.')?></b> voucher · <b><?=number_format(array_sum(array_map(fn($v)=>$v['state']==='aktif'?1:0,$list)),0,',','.')?></b> aktif · total diskon terpakai: <b><?=rp($totalDiskon)?></b> (dari transaksi valid)</p></div>
 <div class=pageacts><button class="btn line" type=button onclick=window.print()>🖨 Cetak</button></div>
</div>

<div class="grid2 split48">
 <div class="card">
  <div class=cardh><h3><?=($ed?'Ubah':'Buat')?> Voucher</h3><?php if($ed)echo "<a class=csub href='vouchers.php'>batal ubah</a>";?></div>
  <form method=post class=adform>
   <input type=hidden name=a value=save><input type=hidden name=id value="<?=e($ed['id']??'')?>">
   <label class=flabel>Kode voucher<input name=code required value="<?=e($ed['code']??'')?>" placeholder="mis. HEMAT50" style="text-transform:uppercase">
    <small class=flaphelp>Huruf &amp; angka saja — otomatis menjadi huruf besar. Pelanggan memasukkan kode ini saat checkout.</small></label>
   <div class="formrow">
    <label class=flabel>Jenis diskon<select name=type>
     <option value=fixed <?=($ed['type']??'')==='fixed'?'selected':''?>>Potongan nominal (Rp)</option>
     <option value=percent <?=($ed['type']??'')==='percent'?'selected':''?>>Persen dari belanja (%)</option>
    </select></label>
    <label class=flabel>Nilai diskon<input name=value type=number min=1 required value="<?=e($ed['value']??'')?>" placeholder="mis. 20000"></label>
    <label class=flabel>Minimum belanja (Rp)<input name=min_spend type=number min=0 value="<?=e($ed['min_spend']??0)?>" placeholder="0 = tanpa minimum"></label>
    <label class=flabel>Maks. diskon (Rp)<input name=max_disc type=number min=0 value="<?=e($ed['max_disc']??0)?>" placeholder="0 = tanpa batas"></label>
    <label class=flabel>Kuota pemakaian<input name=quota type=number min=0 value="<?=e($ed['quota']??0)?>" placeholder="0 = tanpa batas">
     <small class=flaphelp>Baris dipakai: <?=number_format((int)($ed['used']??0),0,',','.')?></small></label>
    <label class=flabel>Berlaku mulai<input type=date name=starts value="<?=e($ed['starts']??'')?>">
     <small class=flaphelp>Kosong = langsung aktif</small></label>
    <label class=flabel>Berlaku sampai<input type=date name=expires value="<?=e($ed['expires']??'')?>">
     <small class=flaphelp>Kosong = tanpa batas waktu</small></label>
   </div>
   <div class="frow"><label class=flabel style="margin:0"><input type=checkbox name=active <?=((int)($ed['active']??1))?'checked':''?>> Voucher aktif (bisa dipakai pelanggan)</label>
   <button class=btn><?=($ed?'Simpan Perubahan':'Buat Voucher')?></button></div>
  </form>
  <p class=adnote>Voucher yang dibuat di sini langsung berlaku di halaman keranjang &amp; checkout pelanggan (dicek server: kode, tanggal, kuota, dan minimum belanja).</p>
 </div>

 <div class="card">
  <div class=cardh><h3>Dampak Diskon</h3></div>
  <div class=tablewrap><table class="adtable adkv">
   <tr><td>Total diskon diberikan (transaksi valid)</td><td class=num><b><?=rp($totalDiskon)?></b></td></tr>
   <tr><td>Voucher aktif</td><td class=num><b><?=number_format(array_sum(array_map(fn($v)=>$v['state']==='aktif'?1:0,$list)),0,',','.')?></b></td></tr>
   <tr><td>Pernah dipakai</td><td class=num><b><?=number_format(array_sum(array_map(fn($v)=>(int)$v['used'],$list)),0,',','.')?></b> kali</td></tr>
  </table></div>
  <p class=adnote>Diskon mengurangi nilai penjualan pada Laporan Penjualan &amp; Keuntungan — angka tidak menggelembung.</p>

  <div class=cardh style="margin-top:16px"><h3>Cara Kerja di Toko</h3></div>
  <ul class="notiflist">
   <li><span class=nico>🛒</span><div><b>Pelanggan memasukkan kode</b><p>Sistem memeriksa kode, status aktif, tanggal mulai &amp; berlaku, kuota, dan minimum belanja.</p></div></li>
   <li><span class=nico>💸</span><div><b>Diskon dihitung saat checkout</b><p>Nominal dikurangi dari total belanja dan tersimpan pada pesanan (kolom discount &amp; voucher_code).</p></div></li>
   <li><span class=nico>📊</span><div><b>Tercatat di laporan</b><p>Diskon tampil terpisah di Laporan Penjualan sehingga pendapatan bersih tetap akurat.</p></div></li>
  </ul>
 </div>
</div>

<div class="card cardtable">
 <div class=cardh><h3>Daftar Voucher</h3><span class=csub><?=number_format(count($list),0,',','.')?> voucher</span></div>
 <?php if(!$list)echo "<p class=adempty>Belum ada voucher. Buat voucher pertama lewat formulir di atas.</p>";else{?>
 <div class=tablewrap><table class="adtable striped">
  <tr><th>Kode<th>Jenis<th>Nilai<th>Min. Belanja<th>Masa Berlaku<th>Terpakai<th>Status<th>Aksi</tr>
  <?php foreach($list as$v){
   $cls=['aktif'=>'selesai','akan datang'=>'diproses','kedaluwarsa'=>'dibatalkan','habis'=>'dibatalkan','nonaktif'=>''][$v['state']]??'';
   $term=($v['starts']?date('d M Y',strtotime($v['starts'])):'segera').' – '.($v['expires']?date('d M Y',strtotime($v['expires'])):'tanpa batas');?>
  <tr>
   <td><b style="letter-spacing:.05em"><?=e($v['code'])?></b></td>
   <td><?=($v['type']==='percent'?'Persen':'Nominal')?></td>
   <td class=num><b><?=($v['type']==='percent'?((int)$v['value']).'%':rp($v['value']))?></b>
    <?=((int)$v['max_disc']>0?'<br><small class=csub>maks '.rp($v['max_disc']).'</small>':'')?></td>
   <td class=num><?=((int)$v['min_spend']>0?rp($v['min_spend']):'<span class=csub>—</span>')?></td>
   <td class=nowrap><small><?=e($term)?></small></td>
   <td class=num><?=number_format((int)$v['used'],0,',','.')?> / <?=((int)$v['quota']>0?number_format((int)$v['quota'],0,',','.'):'∞')?></td>
   <td><span class="tag <?=e($cls)?>"><?=e($v['state'])?></span></td>
   <td class=nowrap>
    <a class="mini line" href="?edit=<?=(int)$v['id']?>">Ubah</a>
    <form method=post class=inl style="display:inline"><input type=hidden name=id value=<?=(int)$v['id']?>>
     <button class="mini line" name=a value=toggle><?=((int)$v['active']?'Nonaktifkan':'Aktifkan')?></button></form>
    <form method=post class=inl style="display:inline" onsubmit="return confirm('Hapus voucher ini?')">
     <input type=hidden name=id value=<?=(int)$v['id']?><button class="mini danger" name=a value=del>Hapus</button></form>
   </td>
  </tr><?php }?>
 </table></div>
 <p class=adnote>Voucher yang sudah dipakai pelanggan tidak bisa dihapus agar riwayat pesanan &amp; angka keuangan tetap utuh — hanya dinonaktifkan.</p>
 <?php }?>
</div>

<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
