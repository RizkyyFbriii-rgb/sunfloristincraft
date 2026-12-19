<?php require 'config.php';

$id=(int)($_GET['id']??0);
$s=$pdo->prepare("SELECT p.*,c.name cn FROM products p LEFT JOIN categories c ON c.id=p.category_id WHERE p.id=?");
$s->execute([$id]);$p=$s->fetch();
if(!$p){flash('Produk tidak ditemukan.','err');header('Location: index.php#katalog');exit;}

/* ---------- ulasan (hanya pelanggan yang pesannya sudah selesai) ---------- */
if($_SERVER['REQUEST_METHOD']=='POST'&&(string)($_POST['act']??'')==='review'){
 if(!st_on('reviews_enabled',true)){flash('Penulisan ulasan sedang dinonaktifkan toko.','err');header('Location: product.php?id='.$id);exit;}
 if(!user()){flash('Silakan masuk terlebih dahulu untuk memberi ulasan.','err');header('Location: '.B.'/auth.php');exit;}
 if(user()['role']!=='customer'){flash('Hanya pelanggan yang dapat memberi ulasan.','err');header('Location: product.php?id='.$id);exit;}
 $rate=(int)($_POST['rating']??0);$body=trim((string)($_POST['comment']??''));
 $err=null;
 if($rate<1||$rate>5)$err='Pilih rating bintang 1 sampai 5.';
 elseif(mb_strlen($body)>500)$err='Ulasan maksimal 500 karakter.';
 if($err){flash($err,'err');header('Location: product.php?id='.$id.'#ulasan');exit;}
 $okOrder=co_review_order($pdo,(int)user()['id'],$id);      /* hanya pesanan berstatus selesai */
 if(!$okOrder){flash('Ulasan dapat diberikan setelah pesanan berstatus selesai.','err');header('Location: product.php?id='.$id);exit;}

 /* foto ulasan: maksimal 4 total — foto lama boleh dipertahankan/dihapus,
    ditambah foto baru (JPG/JPEG/PNG/WEBP, maks 2 MB per file) */
 $curPhotos=[];
 $cq=$pdo->prepare("SELECT photos FROM reviews WHERE product_id=? AND user_id=?");$cq->execute([$id,(int)user()['id']]);
 if($r0=$cq->fetch())$curPhotos=json_decode((string)($r0['photos']??''),true)?:[];
 $keep=[];
 foreach(preg_split('/\r?\n/',(string)($_POST['keep']??'')) as $k){$k=basename(trim((string)$k));if($k!==''&&in_array($k,$curPhotos,true)&&!in_array($k,$keep,true))$keep[]=$k;}
 $new=[];
 $f=$_FILES['photos']??null;
 if($f&&is_array($f['name']??null)){
  $n=count($f['name']);
  $cnt=0;for($i=0;$i<$n;$i++)if(($f['error'][$i]??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$cnt++;
  if($cnt+count($keep)>4){flash('Maksimal 4 foto dokumentasi per ulasan.','err');header('Location: product.php?id='.$id.'#ulasan');exit;}
  for($i=0;$i<$n;$i++){
   if(($f['error'][$i]??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)continue;
   if($f['error'][$i]!==UPLOAD_ERR_OK||$f['size'][$i]>2*1024*1024){flash('Foto maksimal 2 MB per file.','err');header('Location: product.php?id='.$id.'#ulasan');exit;}
   $ext=strtolower(pathinfo($f['name'][$i]??'',PATHINFO_EXTENSION));
   if(!in_array($ext,['jpg','jpeg','png','webp'],true)){flash('Format foto harus JPG, JPEG, PNG, atau WEBP.','err');header('Location: product.php?id='.$id.'#ulasan');exit;}
   if(@getimagesize($f['tmp_name'][$i])===false){flash('Ada file yang bukan gambar yang valid.','err');header('Location: product.php?id='.$id.'#ulasan');exit;}
   $dir=__DIR__.'/uploads';
   if(!is_dir($dir)&&!@mkdir($dir,0777,true)){flash('Folder uploads tidak dapat dibuat.','err');header('Location: product.php?id='.$id.'#ulasan');exit;}
   $name='rev_'.time().'_'.$i.'_'.bin2hex(random_bytes(4)).'.'.$ext;
   if(!move_uploaded_file($f['tmp_name'][$i],$dir.'/'.$name)){flash('Gagal menyimpan foto ulasan.','err');header('Location: product.php?id='.$id.'#ulasan');exit;}
   $new[]=$name;
  }
 }
 $photos=array_merge($new,$keep);
 $pdo->prepare("INSERT INTO reviews(product_id,user_id,order_id,rating,comment,photos) VALUES(?,?,?,?,?,?)
   ON DUPLICATE KEY UPDATE rating=VALUES(rating),comment=VALUES(comment),photos=VALUES(photos),order_id=VALUES(order_id)")
   ->execute([$id,(int)user()['id'],(int)$okOrder['id'],$rate,$body!==''?$body:null,$photos?json_encode($photos,JSON_UNESCAPED_UNICODE):null]);
   $pn='';try{$pn=(string)$pdo->query("SELECT name FROM products WHERE id=".(int)$id)->fetchColumn();}catch(Throwable $e){}
  notify_add('ulasan','Ulasan baru: '.$pn,$rate.'★ dari '.(user()['name']??'pelanggan').($body!==''?' — "'.mb_substr($body,0,90).'"':''),B.'/admin/reviews.php',"rev:$id:".(int)user()['id']);
flash($new?('Terima kasih, ulasan beserta '.count($new).' foto baru Anda tersimpan.'):($body!==''?'Terima kasih, ulasan Anda tersimpan.':'Terima kasih, rating Anda tersimpan.'));
 header('Location: product.php?id='.$id.'#ulasan');exit;
}

if($_SERVER['REQUEST_METHOD']=='POST'){
 if(!user()){flash('Silakan masuk terlebih dahulu untuk menambahkan produk ke keranjang.','err');header('Location: '.B.'/auth.php');exit;}
 if(isset($_POST['quick'])){$qid=(int)$_POST['id'];$ok=$pdo->prepare("SELECT 1 FROM products WHERE id=? AND stock>0");$ok->execute([$qid]);$qid=$ok->fetch()?$qid:0;
  if($qid){$_SESSION['cart'][$qid]=($_SESSION['cart'][$qid]??0)+1;flash('Produk ditambahkan ke keranjang.');}
  else flash('Produk tidak ditemukan atau stoknya habis.','err');
  header('Location: product.php?id='.($qid?:$id));exit;}
 $qty=(int)($_POST['qty']??1);if($qty<1)$qty=1;
 if($qty>$p['stock']){flash("Stok {$p['name']} tersisa {$p['stock']}, jumlah pesanan dikurangi dulu.",'err');header("Location: product.php?id=$id");exit;}
 $karte=trim($_POST['kartu']??'');if(mb_strlen($karte)>200)$karte=mb_substr($karte,0,200);
 $ku=trim($_POST['kustom']??'');if(mb_strlen($ku)>200)$ku=mb_substr($ku,0,200);
 $lines=[];if($ku!=='')$lines[]="Kustomisasi: $ku";
 if($karte!=='')$lines[]="Kartu ucapan: $karte";
 $txt=implode("\n",$lines);
 $_SESSION['cart'][$id]=($_SESSION['cart'][$id]??0)+$qty;
 if($txt!=='')$_SESSION['cart_custom'][$id]=['text'=>$txt];else unset($_SESSION['cart_custom'][$id]);
 flash("Ditambahkan ke keranjang: {$p['name']} ×$qty.");
 header('Location: cart.php');exit;
}

$stok=$p['stock']<=0?'<span class="tag dibatalkan">Stok habis</span>':($p['stock']<=5?"<span class='tag menunggu_pembayaran'>Sisa {$p['stock']} buah</span>":"Tersedia {$p['stock']} buah");
$rel=$pdo->prepare("SELECT * FROM products WHERE category_id=? AND id<>? ORDER BY featured DESC,id DESC LIMIT 4");
$rel->execute([$p['category_id'],$id]);$related=$rel->fetchAll();
if(!$related){$rel=$pdo->prepare("SELECT * FROM products WHERE id<>? ORDER BY featured DESC,id DESC LIMIT 4");$rel->execute([$id]);$related=$rel->fetchAll();}
$rrv=ratings_map($pdo,array_column($related,'id'));
$rcn=$pdo->query("SELECT id,name FROM categories")->fetchAll(PDO::FETCH_KEY_PAIR);   /* nama kategori untuk chip kartu */

/* rating & ulasan produk (data asli dari tabel reviews) */
$rv=product_rating($pdo,$id);
$rvs=$pdo->prepare("SELECT r.id,r.rating,r.comment,r.photos,r.order_id,r.created,u.name,u.avatar FROM reviews r JOIN users u ON u.id=r.user_id WHERE r.product_id=? ORDER BY r.created DESC,r.id DESC");
$rvs->execute([$id]);$rvlist=$rvs->fetchAll();
foreach($rvlist as &$rr){$rr['photos']=json_decode((string)($rr['photos']??''),true);$rr['photos']=is_array($rr['photos'])?$rr['photos']:[];}unset($rr);
$my=null;$eligible=false;
if(user()&&user()['role']==='customer'){
 $mq=$pdo->prepare("SELECT * FROM reviews WHERE product_id=? AND user_id=?");$mq->execute([$id,(int)user()['id']]);$my=$mq->fetch()?:null;
 $eligible=(bool)co_review_order($pdo,(int)user()['id'],$id);   /* hanya pesanan berstatus selesai */
}
$rvOn=st_on('reviews_enabled',true);if(!$rvOn)$eligible=false;   /* saklar dari Pengaturan Toko */
$myPhotos=$my?(json_decode((string)($my['photos']??''),true)?:[]):[];

shop_head('Detail Produk');?>
<style>
.crumb a{color:var(--pink-d);text-decoration:none;font-weight:600;font-size:13px}
.pd{display:grid;grid-template-columns:330px 1fr;gap:26px;align-items:start}
.pd .ph,.pd img{width:100%;height:330px;object-fit:contain;border-radius:18px;background:#fff;border:1px solid #f6e7ee;display:flex;align-items:center;justify-content:center;font-size:74px;padding:6px}
.kat{color:var(--pink-d);font-size:11.5px;font-weight:700;letter-spacing:.12em;text-transform:uppercase}
.pinfo h1{margin:6px 0 2px;font-size:clamp(22px,3vw,30px);color:#2b2350}
.price{display:block;font-size:26px;color:var(--pink-d);margin:10px 0 4px}
.stock{margin:6px 0 16px;color:#6f6f80;font-size:13px}
.pinfo h3{margin:0 0 4px;font-size:15px}
.desc{margin:0 0 4px;line-height:1.8;color:#4a4a5c}
.hint{color:#8a8aa3;font-size:12.5px;margin:0 0 12px}
.klab{font-size:13px;color:#4a4a5c}
.klab small{color:#9a9ab0;font-weight:400}
.qtyin{width:100px}
.cta{display:flex;align-items:center;gap:16px;flex-wrap:wrap}
.totp b{color:var(--pink-d);font-size:19px}
.prrate{margin:7px 0 3px}
@media(max-width:800px){.pd{grid-template-columns:1fr}.pd .ph,.pd img{height:240px;font-size:56px}}
/* ---- ulasan saya ---- */
.rv-mine{background:#fffafd;border:1.5px solid #f3e2ec;border-radius:16px;padding:14px 16px;margin-top:16px}
.rvm-h{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.rvm-h b{color:#2b2350;font-size:14.5px}
.rvm-h small{color:#a294ad;font-size:12px}
.rvm-ok{background:#eaf8f0;color:#159a52;border-radius:999px;padding:3px 10px;font-size:11.5px;font-weight:700}
.rvm-b{margin-top:9px}
.rvm-b p{margin:6px 0 0;font-size:13.5px;color:#4a4a5c;line-height:1.7}
/* ---- galeri foto ulasan ---- */
.rv-photos{display:flex;gap:8px;flex-wrap:wrap;margin-top:9px}
.rv-ph{width:70px;height:70px;padding:0;border:1px solid #f0e2ea;border-radius:12px;overflow:hidden;background:#fff;cursor:zoom-in;transition:.15s}
.rv-ph:hover{border-color:var(--pink);box-shadow:0 8px 18px #ee6ea122}
.rv-ph img{width:100%;height:100%;object-fit:cover;object-position:center;display:block}
/* ---- upload foto ulasan ---- */
.rvup{border:1.5px dashed #f0d7e3;background:#fdf9fb;border-radius:14px;padding:12px;margin-top:6px}
.rvup-row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.rvup-hint{font-size:12.3px;color:#8a8aa3}
.rvup-prev{display:flex;gap:10px;flex-wrap:wrap;margin-top:10px}
.rvup-prev:empty{display:none}
.rvph-t{position:relative;width:74px;height:74px;border-radius:12px;overflow:hidden;border:1px solid #f0d7e3;background:#fff}
.rvph-t img{width:100%;height:100%;object-fit:cover;object-position:center;display:block}
.rvph-t button{position:absolute;top:3px;right:3px;width:22px;height:22px;border:0;border-radius:50%;background:#e2455f;color:#fff;font-size:12px;line-height:1;cursor:pointer;box-shadow:0 3px 8px #0003}
.rvph-t button:hover{background:#c62f48}
.rvph-t span{position:absolute;left:0;right:0;bottom:0;background:rgba(0,0,0,.68);color:#fff;font-size:10px;padding:2px 4px;text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
/* ---- lightbox ---- */
.lbx{position:fixed;inset:0;background:rgba(18,10,16,.93);display:none;align-items:center;justify-content:center;z-index:900;padding:24px}
.lbx.on{display:flex}
.lbx img{max-width:min(90vw,880px);max-height:76vh;border-radius:14px;background:#fff;box-shadow:0 30px 70px rgba(0,0,0,.5);object-fit:contain}
.lb-x{position:absolute;top:14px;right:16px;width:40px;height:40px;border-radius:50%;border:0;background:rgba(255,255,255,.16);color:#fff;font-size:22px;cursor:pointer;line-height:1}
.lb-x:hover{background:rgba(255,255,255,.32)}
.lb-nav{position:absolute;top:50%;transform:translateY(-50%);width:44px;height:44px;border-radius:50%;border:0;background:rgba(255,255,255,.16);color:#fff;font-size:24px;cursor:pointer;line-height:1}
.lb-nav:hover{background:var(--pink)}
.lb-prev{left:16px}.lb-next{right:16px}
.lb-cap{position:absolute;left:0;right:0;bottom:16px;text-align:center;color:#f4e9ef;font-size:13px}
.lb-nav[hidden]{display:none}
@media(max-width:640px){.rv-ph{width:60px;height:60px}.lb-nav{width:38px;height:38px}}
</style>
<?=back_btn(B.'/index.php#katalog','Kembali ke Katalog')?>

<div class="card pd">
 <div class=pmedia><?=img($p['image'])?></div>
 <div class=pinfo>
  <span class=kat><?=e($p['cn']?:'Tanpa Kategori')?></span>
  <h1><?=e($p['name'])?></h1>
  <div class="prrate"><?=rating_line($rv)?></div>
  <b class=price><?=rp($p['price'])?></b>
  <p class=stock>Stok: <?=$stok?></p>
  <h3>Deskripsi</h3>
  <p class=desc><?=e($p['description'])!==''?nl2br(e($p['description'])):'<i>Belum ada deskripsi untuk produk ini.</i>'?></p>
 </div>
</div>

<div class=card>
 <h3>Kustomisasi Bunga</h3>
 <p class=hint>Tulis rangkaian bunga, warna, dan wrapping dalam satu kolom, lalu kartu ucapan bila perlu. Semua boleh dikosongkan dan tidak mengubah harga.</p>
 <form method=post>
  <label class=klab>Rangkaian bunga, warna &amp; wrapping <small>(satu kolom bebas teks, boleh dikosongkan)</small><textarea name=kustom rows=3 maxlength=200 placeholder="cth. Mawar merah, warna pink, pita sutra kraft"></textarea></label>
  <label class=klab>Kartu ucapan <small>(opsional, maksimal 200 huruf)</small>
   <textarea name=kartu rows=3 maxlength=200 placeholder="Tulis pesan Anda, misal: Selamat menempuh hidup baru."></textarea>
  </label>
  <div class=frow>
   <label class=klab>Jumlah<input class=qtyin type=number name=qty value=1 min=1 max=<?=$p['stock']?>></label>
   <div class=cta><span class=totp>Total: <b id=tot><?=rp($p['price'])?></b></span>
   <button class=btn <?=$p['stock']<=0?'disabled':''?>><?=$p['stock']<=0?'Stok Habis':'Tambah ke Keranjang'?></button></div>
  </div>
 </form>
</div>

<div class="card" id=ulasan>
 <div class=rvhead>
  <div class=rvavg>
   <b><?=($rv['count']?number_format($rv['avg'],1,'.','.'):'—')?></b>
   <?=stars_html($rv['count']?$rv['avg']:0)?>
   <small><?=($rv['count']?((int)$rv['count']).' ulasan':'Belum ada ulasan')?></small>
  </div>
  <div class=rvmeta>
   <h3>Ulasan Pelanggan</h3>
   <p>Rating dihitung langsung dari ulasan pelanggan yang berbelanja di Sunfloristincraft — tanpa penilaian palsu. Setiap ulasan menampilkan nama pembeli, jumlah bintang, dan cerita pengalamannya.</p>
  </div>
 </div>

 <?php if($my){?>
 <div class="rv-mine">
  <div class=rvm-h><?=avatar_html(user(),'',30)?><b>Ulasan Anda</b><span class=rvm-ok>✓ Terkirim</span><small>Diperbarui <?=e(date('d M Y',strtotime($my['created'])))?></small></div>
  <div class=rvm-b><?=stars_html($my['rating'])?>
   <?php if(trim((string)$my['comment'])!=='')echo '<p>'.e(trim($my['comment'])).'</p>';else echo '<p style="color:#a294ad"><i>Tanpa komentar — hanya rating.</i></p>';?>
   <?php if($myPhotos&&(!$eligible)){?><div class=rv-photos>
    <?php foreach($myPhotos as $i=>$ph){$bp=basename((string)$ph);if(!is_file(__DIR__.'/uploads/'.$bp))continue;?>
     <button type=button class=rv-ph data-src="<?=B?>/uploads/<?=e($bp)?>" data-cap="Foto ulasan Anda"><img src="<?=B?>/uploads/<?=e($bp)?>" alt="Foto ulasan" loading=lazy></button>
    <?php }?></div><?php }?>
  </div>
  <p class=fhint style="margin:8px 0 0"><?=($rvOn?($eligible?'Gunakan form di bawah untuk memperbarui rating, komentar, atau foto.':'Foto ulasan tampil di galeri halaman ini.'):'Penulisan ulasan sedang dinonaktifkan toko.');?></p>
 </div>
 <?php }?>

 <?php if($eligible){?>
 <form method=post class=rvform data-loading enctype=multipart/form-data>
  <input type=hidden name=act value=review>
  <div style="display:flex;align-items:center;gap:10px;margin-bottom:2px">
   <?=avatar_html(user(),'',34)?>
   <h4 style="margin:0"><?=($my?'Perbarui ulasan Anda':'Tulis ulasan Anda')?></h4>
  </div>
  <p class=fhint>Hanya pelanggan dengan pesanan <b>selesai</b> yang dapat memberi ulasan. Satu akun mengulas satu kali per produk dan boleh diperbarui.</p>
  <label class=flab>Rating Anda</label>
  <?=star_pick('rating',$my['rating']??5)?>
  <label class=flab>Ulasan <small>(opsional, maksimal 500 karakter)</small></label>
  <textarea name=comment rows=3 maxlength=500 placeholder="Ceritakan kualitas, warna, dan pengalaman Anda dengan produk ini..."><?=e($my['comment']??'')?></textarea>

  <label class=flab>Foto dokumentasi <small>(opsional — maksimal 4 foto · JPG/PNG/WEBP · 2 MB per foto)</small></label>
  <div class=rvup>
   <div class=rvup-row>
    <button type=button class="btn line" id=rv-pick-btn>Pilih Foto</button>
    <span class=rvup-hint>Preview tampil sebelum dikirim — foto bisa dihapus (✕) atau diganti dulu.</span>
   </div>
   <input type=file name="photos[]" id=rv-file multiple accept="image/jpeg,image/png,image/webp" style="display:none">
   <input type=hidden name=keep id=rv-keep value="<?=e(implode("\n",$myPhotos))?>">
   <div class=rvup-prev id=rv-prev data-existing='<?=e(json_encode(array_values($myPhotos)))?>'></div>
  </div>

  <div class=afbtn><button class="btn"><?=($my?'Perbarui Ulasan':'Kirim Ulasan')?></button></div>
 </form>
 <?php }elseif(user()&&user()['role']==='customer'){?>
  <div class=rvnone>Ulasan dapat diberikan setelah pesanan berstatus <b>selesai</b>. Terima kasih sudah menunggu — pengalaman Anda sangat berharga bagi kami.</div>
 <?php }?>

 <?php if($rvlist){?>
 <ul class=rvlist>
  <?php foreach($rvlist as $r){?>
  <li class=rvitem>
   <?=avatar_html($r,'rvi-av')?>
   <div class=rvm>
    <div class=rvh><b><?=e($r['name'])?></b><?=stars_html($r['rating'])?><small><?=e(date('d M Y',strtotime($r['created'])))?></small></div>
    <?php if(trim((string)$r['comment'])!=='')echo '<p>'.e(trim($r['comment'])).'</p>';?>
    <?php if($r['photos']){?>
     <div class=rv-photos>
      <?php foreach($r['photos'] as $ph){$bp=basename((string)$ph);if(!is_file(__DIR__.'/uploads/'.$bp))continue;?>
       <button type=button class=rv-ph data-src="<?=B?>/uploads/<?=e($bp)?>" data-cap="<?=e($r['name'])?> · <?=e(date('d M Y',strtotime($r['created'])))?>"><img src="<?=B?>/uploads/<?=e($bp)?>" alt="Foto ulasan <?=e($r['name'])?>" loading=lazy></button>
      <?php }?>
     </div>
    <?php }?>
   </div>
  </li>
  <?php }?>
 </ul>
 <?php }else{?>
  <div class=rvnone>Belum ada ulasan untuk produk ini. Jadilah pelanggan pertama yang berbagi pengalaman setelah pesanan Anda selesai.</div>
 <?php }?>
</div>

<?php if($related){?>
<section class=sec><h2>Produk Lainnya</h2></section>
<div class="pgrid cards"><?php foreach($related as $r)echo card($r,$rrv[$r['id']]??null,$rcn[$r['category_id']]??'');?></div>
<?php }?>
<div class=lbx id=lbx aria-hidden=true role=dialog aria-label="Foto ulasan">
 <button class=lb-x id=lb-x aria-label=Tutup>&times;</button>
 <button class="lb-nav lb-prev" id=lb-prev aria-label="Foto sebelumnya">&#8249;</button>
 <img id=lbx-img src='' alt='Foto ulasan'>
 <button class="lb-nav lb-next" id=lb-next aria-label="Foto berikutnya">&#8250;</button>
 <div class=lb-cap id=lbx-cap></div>
</div>
<script>
(function(){var base=<?=json_encode((int)$p['price'])?>,q=document.querySelector('[name=qty]'),t=document.getElementById('tot');
function up(){var n=parseInt(q.value,10);if(!(n>0))n=1;t.textContent='Rp '+(base*n).toLocaleString('id-ID');}
q.addEventListener('input',up);up();})();

/* ---------- ulasan: preview foto (hapus/ganti sebelum kirim) ---------- */
(function(){
 var fi=document.getElementById('rv-file'),pv=document.getElementById('rv-prev'),kb=document.getElementById('rv-keep'),pb=document.getElementById('rv-pick-btn');
 if(!pv)return;
 var kept=[];try{kept=JSON.parse(pv.getAttribute('data-existing')||'[]');}catch(e){kept=[];}
 if(!Array.isArray(kept))kept=[];
 var added=[];
 function render(){
  pv.innerHTML='';
  added.forEach(function(o,i){
   var d=document.createElement('div');d.className='rvph-t';
   var im=document.createElement('img');im.src=o.url;im.alt='Foto ulasan baru';
   var x=document.createElement('button');x.type='button';x.innerHTML='&#10005;';x.title='Hapus foto ini';
   x.addEventListener('click',function(){URL.revokeObjectURL(o.url);added.splice(i,1);render();});
   var c=document.createElement('span');c.textContent=o.name;
   d.appendChild(im);d.appendChild(x);d.appendChild(c);pv.appendChild(d);
  });
  kept.forEach(function(n,i){
   var d=document.createElement('div');d.className='rvph-t';
   var im=document.createElement('img');im.src='<?=B?>/uploads/'+n;im.alt='Foto ulasan tersimpan';
   var x=document.createElement('button');x.type='button';x.innerHTML='&#10005;';x.title='Hapus foto ini dari ulasan';
   x.addEventListener('click',function(){kept.splice(i,1);sync();});
   var c=document.createElement('span');c.textContent=n;
   d.appendChild(im);d.appendChild(x);d.appendChild(c);pv.appendChild(d);
  });
  if(!added.length&&!kept.length){
   var t=document.createElement('span');t.className='rvup-hint';
   t.textContent='Belum ada foto. Rangkaian bunga terlihat lebih meyakinkan dengan foto asli hasil jepretan Anda.';
   pv.appendChild(t);
  }
 }
 function sync(){if(kb)kb.value=kept.join('\n');render();}
 if(pb)pb.addEventListener('click',function(){fi.click()});
 fi.addEventListener('change',function(){
  var fs=fi.files||[];
  for(var i=0;i<fs.length;i++){
   var f=fs[i];
   if(!/^image\/(jpeg|png|webp)$/.test(f.type)){alert('Format foto harus JPG, JPEG, PNG, atau WEBP: '+f.name);continue;}
   if(f.size>2*1024*1024){alert('Foto maksimal 2 MB per file: '+f.name);continue;}
   if(added.length+kept.length>=4){alert('Maksimal 4 foto per ulasan.');break;}
   added.push({url:URL.createObjectURL(f),name:f.name});
  }
  fi.value='';render();
 });
 render();
})();

/* ---------- lightbox galeri foto ulasan ---------- */
(function(){
 var lb=document.getElementById('lbx');if(!lb)return;
 var img=document.getElementById('lbx-img'),cap=document.getElementById('lbx-cap'),
     prev=document.getElementById('lb-prev'),next=document.getElementById('lb-next'),x=document.getElementById('lb-x');
 var list=[],idx=0;
 function show(){
  var it=list[idx];if(!it)return;
  img.src=it.getAttribute('data-src');img.alt=it.getAttribute('data-cap')||'Foto ulasan';
  cap.textContent=(it.getAttribute('data-cap')||'')+(list.length>1?('  ·  '+(idx+1)+'/'+list.length):'');
  prev.hidden=next.hidden=list.length<2;
 }
 function open(b){list=Array.prototype.slice.call(document.querySelectorAll('.rv-ph'));idx=list.indexOf(b);if(idx<0)return;show();lb.classList.add('on');lb.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';}
 function close(){lb.classList.remove('on');lb.setAttribute('aria-hidden','true');document.body.style.overflow='';}
 function step(d){if(!list.length)return;idx=(idx+d+list.length)%list.length;show();}
 document.addEventListener('click',function(e){
  var b=e.target.closest?e.target.closest('.rv-ph'):null;
  if(b){e.preventDefault();open(b);}
 });
 x.addEventListener('click',close);
 prev.addEventListener('click',function(){step(-1)});
 next.addEventListener('click',function(){step(1)});
 lb.addEventListener('click',function(e){if(e.target===lb)close();});
 document.addEventListener('keydown',function(e){
  if(!lb.classList.contains('on'))return;
  if(e.key==='Escape')close();
  else if(e.key==='ArrowLeft')step(-1);
  else if(e.key==='ArrowRight')step(1);
 });
})();
</script>
<?php shop_foot();?>
