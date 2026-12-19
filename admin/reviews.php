<?php require '../config.php';need(true);
/* =========================================================
   ULASAN & RATING
   ---------------------------------------------------------
   - Menampilkan ulasan asli dari pelanggan (bukan dummy).
   - Sembunyikan/tampilkan ulasan → langsung mengubah rating
     rata-rata di halaman produk (kolom reviews.hidden).
   ========================================================= */
if($_SERVER['REQUEST_METHOD']==='POST'){
 $a=(string)($_POST['a']??'');$id=(int)($_POST['id']??0);
 if($a==='hide'||$a==='show'){
  $pdo->prepare("UPDATE reviews SET hidden=? WHERE id=?")->execute([$a==='hide'?1:0,$id]);
  flash($a==='hide'?'Ulasan disembunyikan dari halaman produk.':'Ulasan ditampilkan kembali.');
 }elseif($a==='del'){
  $pdo->prepare("DELETE FROM reviews WHERE id=?")->execute([$id]);
  flash('Ulasan dihapus permanen.');
 }
 header('Location: reviews.php?'.http_build_query(array_diff_key($_GET,['a'=>1,'id'=>1])));exit;
}

$f=in_array($_GET['f']??'',['semua','rating','tersembunyi'],true)?$_GET['f']:'semua';
$frating=(int)($_GET['rating']??0);if($frating<1||$frating>5)$frating=0;
$fq=trim((string)($_GET['q']??''));

$sql="SELECT r.*,p.name pn,p.id pid,u.name un,u.email ue FROM reviews r
 JOIN products p ON p.id=r.product_id JOIN users u ON u.id=r.user_id WHERE 1=1";$args=[];
if($f==='rating')$sql.=" AND r.hidden=0";
elseif($f==='tersembunyi')$sql.=" AND r.hidden=1";
if($frating){$sql.=" AND r.rating=?";$args[]=$frating;}
if($fq!==''){$sql.=" AND (p.name LIKE ? OR u.name LIKE ? OR r.comment LIKE ?)";$args=array_merge($args,["%$fq%","%$fq%","%$fq%"]);}
$sql.=" ORDER BY r.id DESC LIMIT 300";
$st=$pdo->prepare($sql);$st->execute($args);$rows=$st->fetchAll();

/* statistik */
$tot=(int)$pdo->query("SELECT COUNT(*) FROM reviews WHERE hidden=0")->fetchColumn();
$avg=(float)($pdo->query("SELECT AVG(rating) FROM reviews WHERE hidden=0")->fetchColumn()?:0);
$withC=(int)$pdo->query("SELECT COUNT(*) FROM reviews WHERE hidden=0 AND comment IS NOT NULL AND TRIM(comment)<>''")->fetchColumn();
$hidden=(int)$pdo->query("SELECT COUNT(*) FROM reviews WHERE hidden=1")->fetchColumn();
$dist=[];for($i=5;$i>=1;$i--)$dist[$i]=(int)$pdo->query("SELECT COUNT(*) FROM reviews WHERE rating=$i AND hidden=0")->fetchColumn();
$new7=(int)$pdo->query("SELECT COUNT(*) FROM reviews WHERE hidden=0 AND created>DATE_SUB(NOW(),INTERVAL 7 DAY)")->fetchColumn();

/* per produk (rating toko) */
$perProd=$pdo->query("SELECT p.id,p.name,COUNT(r.id) c,AVG(r.rating) a FROM products p LEFT JOIN reviews r ON r.product_id=p.id AND r.hidden=0 GROUP BY p.id HAVING c>0 ORDER BY a DESC,c DESC LIMIT 8")->fetchAll();

adm_head('Ulasan & Rating','reviews');?>
<div class=pagehead>
 <div><h2>Ulasan &amp; Rating</h2><p><b><?=number_format($tot,0,',','.')?></b> ulasan tampil · rata-rata <b><?=number_format($avg,1,'.',',')?> ★</b> · <b><?=number_format($new7,0,',','.')?></b> ulasan 7 hari terakhir · <b><?=number_format($hidden,0,',','.')?></b> tersembunyi</p></div>
 <div class=pageacts>
  <button class="btn line" type=button onclick=window.print()>🖨 Cetak</button>
 </div>
</div>

<div class="grid2 split48">
 <div class=card>
  <div class=cardh><h3>Ringkasan Rating</h3></div>
  <div class="rvhead">
   <div class="rvavg"><b><?=number_format($avg,1,'.',',')?></b>
    <span class="stars"><span class="sbase">★★★★★</span><span class="sfill" style="width:<?=round($avg/5*100)?>%">★★★★★</span></span>
    <small><?=number_format($tot,0,',','.')?> ulasan</small></div>
   <div class="rvmeta" style="flex:1;min-width:220px">
    <?php for($i=5;$i>=1;$i--){$p=$tot?round($dist[$i]/$tot*100):0;?>
     <div style="display:flex;align-items:center;gap:9px;margin:5px 0">
      <span style="font-size:12px;font-weight:700;color:#8a8099;width:34px"><?=$i?> ★</span>
      <span style="flex:1;height:9px;background:#f1ebe3;border-radius:999px;overflow:hidden;display:block">
       <i style="display:block;height:100%;width:<?=$p?>%;background:linear-gradient(90deg,#fbbc04,#f59e00);border-radius:999px"></i></span>
      <span style="font-size:12px;color:#a294ad;width:64px;text-align:right"><?=number_format($dist[$i],0,',','.')?> (<?=number_format($p,0,'.',',')?>%)</span>
     </div><?php }?>
    <p class=adnote>Ulasan bercerita (dengan komentar): <b><?=number_format($withC,0,',','.')?></b>. Menyembunyikan ulasan akan menurunkan rating rata-rata produk secara otomatis.</p>
   </div>
  </div>
 </div>

 <div class=card>
  <div class=cardh><h3>Rating per Produk</h3><span class=csub>terbaik</span></div>
  <?php if(!$perProd)echo "<p class=adempty>Belum ada ulasan sama sekali.</p>";else{?>
  <div class=tablewrap><table class=adtable><tr><th>Produk<th>Ulasan<th>Rating<th>Aksi</tr>
  <?php foreach($perProd as$p){?>
   <tr><td><b><?=e($p['name'])?></b></td><td><?=number_format($p['c'],0,',','.')?></td>
    <td class=nowrap><span class="stars"><span class="sbase">★★★★★</span><span class="sfill" style="width:<?=round((float)$p['a']/5*100)?>%">★★★★★</span></span> <b><?=number_format((float)$p['a'],1,'.',',')?></b></td>
    <td class=nowrap><a class="mini line" href="?f=rating&q=<?=rawurlencode($p['name'])?>">Lihat</a></td></tr><?php }?>
  </table></div><?php }?>
 </div>
</div>

<form class="filter adfilter" method=get>
 <label class=flabel>Tampilan<select name=f onchange=this.form.submit()>
  <?php foreach([['semua','Semua ulasan'],['rating','Hanya yang tampil'],['tersembunyi','Hanya tersembunyi']]as$o)
   echo "<option value='{$o[0]}' ".($f===$o[0]?'selected':'').">{$o[1]}</option>";?>
 </select></label>
 <label class=flabel>Rating<select name=rating onchange=this.form.submit()>
  <option value=0>Semua bintang</option>
  <?php for($i=5;$i>=1;$i--)echo "<option value=$i ".($frating===$i?'selected':'').">$i ★</option>";?>
 </select></label>
 <label class=flabel>Cari<input name=q value="<?=e($fq)?>" placeholder="Nama produk, pelanggan, isi ulasan..."></label>
 <input type=hidden name=f value="<?=e($f)?>">
 <button class=btn>Saring</button>
 <?php if($fq||$frating||$f!=='semua'):?><a class="btn alt" href="reviews.php">Reset</a><?php endif;?>
</form>

<div class="card cardtable">
 <div class=cardh><h3>Daftar Ulasan</h3><span class=csub><?=number_format(count($rows),0,',','.')?> ulasan</span></div>
 <?php if(!$rows)echo "<p class=adempty>Tidak ada ulasan yang cocok dengan filter.</p>";else{?>
 <div class=tablewrap><table class="adtable striped">
  <tr><th>Pelanggan<th>Produk<th>Rating<th>Ulasan<th>Tanggal<th>Status<th>Aksi</tr>
  <?php foreach($rows as$r){$photos=$r['photos']?json_decode($r['photos'],true):[];if(!is_array($photos))$photos=[];?>
  <tr>
   <td><b><?=e($r['un'])?></b><br><small class=csub><?=e($r['ue'])?></small>
    <?php if($r['order_id'])echo "<br><small class=csub>pesanan #".(int)$r['order_id']."</small>";?></td>
   <td><a class=olink href="<?=B?>/product.php?id=<?=(int)$r['pid']?>"><?=e($r['pn'])?></a></td>
   <td class=nowrap><span class="stars"><span class="sbase">★★★★★</span><span class="sfill" style="width:<?=((int)$r['rating'])*20?>%">★★★★★</span></span> <b><?=(int)$r['rating']?></b></td>
   <td style="max-width:330px"><?=e($r['comment']??'—')?>
    <?php if($photos){echo "<br>";foreach(array_slice($photos,0,4)as$ph)echo "<a href='".B."/uploads/".e($ph)."' target=_blank><img class='thumb' style='width:38px;height:38px;margin:4px 4px 0 0' src='".B."/uploads/".e($ph)."' alt=''></a>";}?></td>
   <td class=nowrap><small><?=e(date('d M Y',strtotime($r['created'])))?></small></td>
   <td><span class="tag <?=((int)$r['hidden']?'dibatalkan':'selesai')?>"><?=((int)$r['hidden']?'Tersembunyi':'Tampil')?></span></td>
   <td class=nowrap>
    <form method=post class=inl style="display:inline">
     <input type=hidden name=id value=<?=(int)$r['id']?>
     <button class="mini line" name=a value=<?=((int)$r['hidden']?'show':'hide')?>><?=((int)$r['hidden']?'Tampilkan':'Sembunyikan')?></button>
    </form>
    <form method=post class=inl style="display:inline" onsubmit="return confirm('Hapus ulasan ini permanen?')">
     <input type=hidden name=id value=<?=(int)$r['id']?><button class="mini danger" name=a value=del>Hapus</button>
    </form>
   </td>
  </tr><?php }?>
 </table></div>
 <p class=adnote>Ulasan hanya berasal dari pelanggan yang memesan — tidak ada ulasan palsu. Menyembunyikan ulasan menyembunyikannya dari halaman produk &amp; testimoni, tetapi tetap tersimpan sebagai arsip.</p>
 <?php }?>
</div>

<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
