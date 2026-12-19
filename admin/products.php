<?php require '../config.php';need(true);
/* =========================================================
   PRODUK & STOK
   ---------------------------------------------------------
   - Harga modal (cost) diinput admin - dipakai untuk menghitung nilai inventaris.
   - Semua perubahan stok tercatat di stock_movements (riwayat).
   - Perubahan harga jual tercatat di price_history.
   ========================================================= */

if($_SERVER['REQUEST_METHOD']=='POST'){
 $a=$_POST['a']??'';$to='products.php';
 if($a=='cat'){$n=trim($_POST['name']??'');if($n==='')flash('Nama kategori tidak boleh kosong.','err');else{$pdo->prepare("INSERT INTO categories(name) VALUES(?)")->execute([$n]);flash('Kategori ditambahkan.');}}
 if($a=='catup'){$id=(int)$_POST['id'];$n=trim($_POST['name']??'');if($n==='')flash('Nama kategori tidak boleh kosong.','err');else{$pdo->prepare("UPDATE categories SET name=? WHERE id=?")->execute([$n,$id]);flash('Kategori diperbarui.');}}
 if($a=='catdel'){$id=(int)($_POST['id']??0);
  if($id<1)flash('Kategori tidak ditemukan.','err');
  else{$s=$pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id=?");$s->execute([$id]);$j=(int)$s->fetchColumn();
   if($j)flash("Kategori masih dipakai oleh $j produk. Pindahkan produk itu dulu sebelum kategorinya dihapus.",'err');
   else{$pdo->prepare("DELETE FROM categories WHERE id=?")->execute([$id]);flash('Kategori dihapus.');}}}

 if($a=='save'){
  $id=(int)($_POST['id']??0);$img=$_POST['old']??'';
  if($id)$to="products.php?edit=$id";
  $f=$_FILES['img']??null;
  if($f&&isset($f['error'])&&$f['error']!==UPLOAD_ERR_NO_FILE){
   $ext=strtolower(pathinfo($f['name']??'',PATHINFO_EXTENSION));
   if($f['error']!==UPLOAD_ERR_OK||$f['size']>3*1024*1024){flash('Unggah gagal: ukuran gambar maksimal 3 MB.','err');header("Location: $to");exit;}
   if(!in_array($ext,['jpg','jpeg','png','webp'])){flash('Format gambar harus JPG, JPEG, PNG, atau WEBP.','err');header("Location: $to");exit;}
   $dir=dirname(__DIR__).'/uploads';
   if(!is_dir($dir)&&!@mkdir($dir,0777,true)){flash('Folder uploads tidak dapat dibuat.','err');header("Location: $to");exit;}
   $name=time().'_'.preg_replace('/[^\w.]/','',pathinfo($f['name'],PATHINFO_BASENAME));
   if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name)){flash('Gagal menyimpan gambar ke server.','err');header("Location: $to");exit;}
   if($img&&is_file($dir.'/'.$img))@unlink($dir.'/'.$img);
   $img=$name;
  }
  $price=(int)($_POST['price']??0);
  $costRaw=trim((string)($_POST['cost']??''));
  $cost=($costRaw==='')?null:(int)str_replace(['.',' '],'',$costRaw);
  $stock=max(0,(int)($_POST['stock']??0));
  $name=trim((string)($_POST['name']??''));
  $desc=(string)($_POST['desc']??'');
  $cat=(int)($_POST['cat']??0);
  $feat=isset($_POST['feat'])?1:0;
  if($name===''||$price<=0){flash('Nama dan harga jual wajib diisi (harga minimal Rp 1).','err');header("Location: $to");exit;}

  if($id){
   $old=$pdo->prepare("SELECT * FROM products WHERE id=?");$old->execute([$id]);$old=$old->fetch();
   if(!$old){flash('Produk tidak ditemukan.','err');header("Location: products.php");exit;}
   $pdo->prepare("UPDATE products SET category_id=?,name=?,description=?,price=?,cost=?,stock=?,image=?,featured=? WHERE id=?")
     ->execute([$cat,$name,$desc,$price,$cost,$stock,$img,$feat,$id]);
   /* jejak harga jual berubah */
   if((int)$old['price']!==$price)
    $pdo->prepare("INSERT INTO price_history(product_id,old_price,new_price,created_by) VALUES(?,?,?,?)")->execute([$id,(int)$old['price'],$price,user()['name']??'admin']);
   /* stok berubah lewat form → catat riwayat */
   if((int)$old['stock']!==$stock){
    $delta=$stock-(int)$old['stock'];
    $pdo->prepare("UPDATE products SET stock=? WHERE id=?")->execute([$stock,$id]);
    $pdo->prepare("INSERT INTO stock_movements(product_id,delta,stock_after,type,note,ref_type,created_by) VALUES(?,?,?,?,?,?,?)")
      ->execute([$id,$delta,$stock,'penyesuaian','Perubahan stok lewat form produk ('.(int)$old['stock'].' → '.$stock.')',null,user()['name']??'admin']);
   }
   flash('Produk disimpan.'.($img?' Gambar produk diperbarui.':''));
  }else{
   $pdo->prepare("INSERT INTO products(category_id,name,description,price,cost,stock,image,featured) VALUES(?,?,?,?,?,?,?,?)")
     ->execute([$cat,$name,$desc,$price,$cost,$stock,$img,$feat]);
   $id=(int)$pdo->lastInsertId();
   if($stock>0)stock_change($id,$stock,'masuk','Stok awal saat produk dibuat','produk',$id,user()['name']??'admin');
   flash('Produk ditambahkan.');
  }
 }

 if($a=='del'){
  $id=(int)($_POST['id']??0);
  $pdo->prepare("DELETE FROM products WHERE id=?")->execute([$id]);
  flash('Produk dihapus.');
 }

 if($a=='stk'){ /* tombol +/- cepat pada tabel */
  $id=(int)$_POST['id'];$d=(int)$_POST['d'];
  stock_change($id,$d,'penyesuaian','Penyesuaian cepat dari daftar produk',null,0,user()['name']??'admin');
  flash('Stok diperbarui.');
 }

 if($a=='stkin'){ /* stok masuk (belanja/bahan) dengan keterangan */
  $id=(int)$_POST['id'];$d=(int)$_POST['d'];$note=trim((string)($_POST['note']??''));
  if($d<=0)flash('Jumlah stok masuk harus lebih dari 0.','err');
  else{stock_change($id,$d,'masuk',$note!==''?$note:'Stok masuk',null,0,user()['name']??'admin');flash("Stok masuk $d unit dicatat.");}
 }

 header("Location: $to");exit;
}

$cats=$pdo->query("SELECT c.*,COUNT(p.id) jml FROM categories c LEFT JOIN products p ON p.category_id=c.id GROUP BY c.id ORDER BY c.name")->fetchAll();
$cid=(int)($_GET['cat']??0);$cn='';foreach($cats as $c)if((int)$c['id']==$cid)$cn=$c['name'];if($cid&&!$cn)$cid=0;
$q=trim($_GET['q']??'');
$sql="SELECT p.*,c.name cn,
  (SELECT AVG(rating) FROM reviews WHERE product_id=p.id AND hidden=0) rate,
  (SELECT COUNT(*) FROM reviews WHERE product_id=p.id AND hidden=0) revc
  FROM products p LEFT JOIN categories c ON c.id=p.category_id".($q?" WHERE p.name LIKE ? OR c.name LIKE ?":"")." ORDER BY p.id DESC";
$st=$pdo->prepare($sql);if($q)$st->execute(["%$q%","%$q%"]);else$st->execute();$list=$st->fetchAll();

$ed=['id'=>'','name'=>'','description'=>'','price'=>'','cost'=>'','stock'=>'','image'=>'','featured'=>0,'category_id'=>0];
if(isset($_GET['edit'])){$s=$pdo->prepare("SELECT * FROM products WHERE id=?");$s->execute([$_GET['edit']]);$ed=$s->fetch()?:$ed;}
$edId=(int)($ed['id']??0);

/* riwayat stok & harga untuk produk yang diedit */
$movs=[];$prices=[];
if($edId){
 $s=$pdo->prepare("SELECT * FROM stock_movements WHERE product_id=? ORDER BY id DESC LIMIT 40");$s->execute([$edId]);$movs=$s->fetchAll();
 $s=$pdo->prepare("SELECT * FROM price_history WHERE product_id=? ORDER BY id DESC LIMIT 20");$s->execute([$edId]);$prices=$s->fetchAll();
}

$lowth=(int)st_get('low_stock_threshold',5);
$low=count(low_stock_rows($lowth));
$totVal=0;foreach($list as$p)$totVal+=(int)($p['cost']??0)*(int)$p['stock'];

adm_head('Produk & Stok','products');?>
<div class=pagehead>
 <div><h2>Produk &amp; Stok</h2><p><?=number_format(count($list),0,',','.')?> produk · <?=number_format($low,0,',','.')?> stok menipis (≤<?=$lowth?>) · nilai inventaris berdasar harga modal: <b><?=rp($totVal)?></b></p></div>
 <div class=pageacts>
  <form method=get class=inlineform><input name=q value="<?=e($q)?>" placeholder="Cari produk..."><button class="btn line">Cari</button></form>
  <?php if($q):?><a class="btn line" href="?cat=<?=$cid?>">Reset</a><?php endif;?>
 </div>
</div>

<form class="filter adfilter" method=get>
 <label class=flabel>Kategori<select name=cat onchange=this.form.submit()>
  <option value=0>Semua kategori</option>
  <?php foreach($cats as$c)echo "<option value='".(int)$c['id']."' ".($cid===(int)$c['id']?'selected':'').">".e($c['name'])." (".(int)$c['jml'].")</option>";?>
 </select></label>
 <input type=hidden name=q value="<?=e($q)?>">
 <button class=btn>Saring</button>
</form>

<div class="card">
 <div class=cardh><h3><?=($ed['id']?'Edit':'Tambah')?> Produk</h3><?php if($ed['id'])echo "<a class=csub href='products.php'>batal edit</a>";?></div>
 <form method=post enctype=multipart/form-data class="adform formrow">
  <input type=hidden name=a value=save><input type=hidden name=id value="<?=$ed['id']?>"><input type=hidden name=old value="<?=e($ed['image'])?>">
  <label class=flabel>Nama produk<input name=name placeholder="Nama produk" value="<?=e($ed['name'])?>" required></label>
  <label class=flabel>Kategori<select name=cat>
   <?php foreach($cats as$c)echo "<option value='{$c['id']}' ".($c['id']==$ed['category_id']?'selected':'').">".e($c['name'])."</option>";?>
  </select></label>
  <label class=flabel>Harga jual (Rp)<input name=price type=number min=1 placeholder="Harga jual" value="<?=$ed['price']?>" required>
   <small class=flaphelp>Perubahan harga otomatis tercatat di riwayat harga.</small></label>
  <label class=flabel>Harga modal (Rp)<input name=cost type=number min=0 placeholder="mis. 65000" value="<?=$ed['cost']?>">
   <small class=flaphelp>Dipakai menghitung nilai inventaris. Biarkan kosong bila belum tahu.</small></label>
  <label class=flabel>Stok<input name=stock type=number min=0 placeholder="Stok" value="<?=$ed['stock']?>">
   <small class=flaphelp>Perubahan dicatat di riwayat stok.</small></label>
  <label class=flabel>Deskripsi<textarea name=desc rows=3 placeholder="Deskripsi produk"><?=e($ed['description'])?></textarea></label>
  <label class=flabel>Unggah foto (JPG/PNG/WEBP, maks 3MB)<input type=file name=img accept="image/jpeg,image/png,image/webp"></label>
  <?php if($ed['image']){echo "<div class=thumbprev><img src='".B."/uploads/".e($ed['image'])."' alt=''><span>".e($ed['image'])."<br><small>Ganti dengan memilih file baru.</small></span></div>";}?>
  <div class=frow><label class=flabel><input type=checkbox name=feat <?=$ed['featured']?'checked':''?>> Produk unggulan</label><button class=btn>Simpan</button></div>
 </form>

 <?php if($edId){?>
 <div class=grid2 style="margin-top:16px">
  <div>
   <div class=cardh><h3>Riwayat Stok</h3><span class=csub><?=number_format(count($movs),0,',','.').' perubahan'?></span></div>
   <?php if(!$movs)echo "<p class=adempty>Belum ada perubahan stok tercatat untuk produk ini.</p>";else{?>
   <div class=tablewrap><table class="adtable striped">
    <tr><th>Waktu<th>Jenis<th>Δ<th>Sisa<th>Keterangan</tr>
    <?php foreach($movs as$m){$cls=(int)$m['delta']>=0?'pos':'neg';?>
     <tr><td class=nowrap><?=e(date('d M Y H:i',strtotime($m['created'])))?></td>
      <td><?=e(stock_label($m['type']))?></td>
      <td class=$cls><b><?=((int)$m['delta']>=0?'+':'').(int)$m['delta']?></b></td>
      <td><?=number_format($m['stock_after'],0,',','.')?></td>
      <td><?=e($m['note']??'—')?><br><small class=csub><?=e($m['created_by']??'sistem')?></small></td></tr><?php }?>
   </table></div>
   <form method=post class="adform stkin">
    <input type=hidden name=a value=stkin><input type=hidden name=id value=<?=$edId?>>
    <label class=flabel>Jumlah stok masuk<input type=number name=d min=1 value=1 required></label>
    <label class=flabel>Keterangan<input name=note placeholder="mis. Belanja 50 tangkai mawar"></label>
    <button class=btn> Catat Stok Masuk</button>
   </form>
   <?php }?>
  </div>
  <div>
   <div class=cardh><h3>Riwayat Harga Jual</h3></div>
   <?php if(!$prices)echo "<p class=adempty>Harga jual belum pernah berubah untuk produk ini.</p>";else{?>
   <div class=tablewrap><table class=adtable><tr><th>Waktu<th>Harga Lama<th>Harga Baru<th>oleh</tr>
   <?php foreach($prices as$p)echo "<tr><td class=nowrap>".e(date('d M Y H:i',strtotime($p['created'])))."</td><td>".rp($p['old_price'])."</td><td><b>".rp($p['new_price'])."</b></td><td>".e($p['created_by']??'—')."</td></tr>";?>
   </table></div><?php }?>
   <div class=cardh style="margin-top:14px"><h3>Rating &amp; Terjual</h3></div>
   <div class=tablewrap><table class="adtable adkv">
    <tr><td>Harga modal saat ini</td><td class=num><b><?=($ed['cost']!==''&&$ed['cost']!==null?rp($ed['cost']):'<span class=csub>belum diisi</span>')?></b></td></tr>
    <tr><td>Margin per unit</td><td class=num><b><?=(($ed['cost']!==''&&$ed['cost']!==null&&$ed['price'])?rp((int)$ed['price']-(int)$ed['cost']):'—')?></b></td></tr>
    <tr><td>Rating produk</td><td class=num><b><?=(isset($ed['id'])&&$edId?number_format((float)($pdo->query("SELECT AVG(rating) FROM reviews WHERE product_id=$edId AND hidden=0")->fetchColumn()?:0),1,'.',','):'—')?></b></td></tr>
   </table></div>
  </div>
 </div>
 <?php }?>
</div>

<div class="grid2 split48">
 <div class="card">
  <div class=cardh><h3>Kategori</h3></div>
  <form method=post class=inlineform><input type=hidden name=a value="<?=$cid?'catup':'cat'?>"><input type=hidden name=id value=<?=$cid?>>
   <input name=name placeholder="Nama kategori" value="<?=e($cn)?>" required>
   <button class=btn><?=$cid?'Simpan':'Tambah'?></button>
   <?php if($cid)echo "<a class='btn alt' href='".B."/admin/products.php'>Batal</a>";?>
  </form>
  <ul class=cats><?php if(!$cats)echo "<li><small>Belum ada kategori sama sekali.</small></li>";
  foreach($cats as$c){echo "<li><span>".e($c['name'])."</span><small>{$c['jml']} produk</small>".($cid==(int)$c['id']?"<small class=edit>Sedang diedit</small>":"<a href='?cat={$c['id']}'>Edit</a><form method=post class=inl onsubmit=\"return confirm('Hapus kategori ini? Produk di dalamnya tidak ikut terhapus.')\"><input type=hidden name=a value=catdel><input type=hidden name=id value={$c['id']}><button class='btn del'>Hapus</button></form>")."</li>";}?>
  </ul>
 </div>

 <div class="card">
  <div class=cardh><h3>Stok Menipis (≤<?=$lowth?>)</h3></div>
  <?php $lows=low_stock_rows($lowth);
  if(!$lows)echo "<p class=adempty>Semua stok aman.</p>";else{?>
  <div class=tablewrap><table class=adtable>
   <tr><th>Produk<th class=nowrap>Sisa<th class=nowrap>Aksi</tr>
   <?php foreach($lows as$l){?>
    <tr>
     <td><a class=olink href='?edit=<?=(int)$l['id']?>'><?=e($l['name'])?></a></td>
     <td class=nowrap><span class='tag <?=((int)$l['stock']<=0?'dibatalkan':'diproses')?>'><?=((int)$l['stock']<=0?'HABIS':(int)$l['stock'])?></span></td>
     <td class=nowrap><a class="mini line" href='?edit=<?=(int)$l['id']?>'>Tambah stok</a></td>
    </tr><?php }?>
  </table></div><?php }?>
 </div>
</div>

<div class="card cardtable">
 <div class=cardh><h3>Daftar Produk<?=($q?" — hasil pencarian \"".e($q).'"':'')?></h3><span class=csub><?=number_format(count($list),0,',','.')?> produk</span></div>
 <?php if(!$list)echo "<p class=adempty>Produk tidak ditemukan.</p>";else{?>
 <div class=tablewrap><table class="adtable striped">
  <tr><th>Produk<th>Kategori<th class=num>Harga Jual<th class=num>Modal<th class=num>Margin<th>Stok<th>Rating<th>Aksi</tr>
  <?php foreach($list as$p){
   $cost=$p['cost']!==null?(int)$p['cost']:null;
   $margin=$cost!==null?(int)$p['price']-$cost:null;
   $margCls=$margin===null?'':($margin>=0?'pos':'neg');?>
  <tr>
   <td><b><?=e($p['name'])?></b><?php if($p['featured'])echo " <span class='tag selesai'>★ unggulan</span>";?>
    <?php if((int)$p['revc']>0)echo "<br><small class=csub>".number_format((float)$p['rate'],1,'.',',')." ★ · ".(int)$p['revc']." ulasan</small>";?></td>
   <td><?=e($p['cn']??'—')?></td>
   <td class=num><?=rp($p['price'])?></td>
   <td class=num><?=($cost!==null?rp($cost):"<span class='tag diproses'>belum diisi</span>")?></td>
   <td class="num $margCls"><?=($margin!==null?rp($margin):'—')?></td>
   <td><form method=post class="inl stockstep"><input type=hidden name=a value=stk><input type=hidden name=id value=<?=(int)$p['id']?>>
     <button name=d value=-1 title="Kurangi stok" aria-label="Kurangi stok">−</button>
     <span class="sv <?=($p['stock']<=0?'out':($p['stock']<=$lowth?'low':''))?>"><?=($p['stock']<=0?'HABIS':(int)$p['stock'])?></span>
     <button name=d value=1 title="Tambah stok" aria-label="Tambah stok">+</button></form></td>
   <td><?=(isset($p['rate'])&&$p['rate']!==null?number_format((float)$p['rate'],1,'.',',').' ★':'<span class=csub>—</span>')?></td>
   <td class=nowrap><a class="mini line" href='?edit=<?=(int)$p['id']?>'>Edit</a>
    <form method=post class=inl onsubmit="return confirm('Hapus produk ini? Riwayat stok & harga ikut tercatat terakhir.')">
     <input type=hidden name=a value=del><input type=hidden name=id value=<?=(int)$p['id']?>><button class="mini danger">Hapus</button></form></td>
  </tr><?php }?>
 </table></div>
 <?php }?>
</div>

<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
