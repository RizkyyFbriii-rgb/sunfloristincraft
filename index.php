<?php require 'config.php';
if($_SERVER['REQUEST_METHOD']=='POST'){
 if(!user()){flash('Silakan masuk terlebih dahulu, Anda belum bisa menambahkan produk ke keranjang.','err');header('Location: '.B.'/auth.php');exit;}
 $id=(int)($_POST['id']??0);
 /* Validasi stok di sisi server — mekanisme & pesan sama dengan quick-add di
    product.php: produk hanya masuk keranjang bila id valid dan stock>0.
    Tombol kartu memang sudah disabled saat stok habis, tapi server tetap
    menjadi penentu (bisa dilewat lewat request manual). */
 $ok=$pdo->prepare("SELECT 1 FROM products WHERE id=? AND stock>0");$ok->execute([$id]);
 $qid=$ok->fetch()?$id:0;
 if($qid){$_SESSION['cart'][$qid]=($_SESSION['cart'][$qid]??0)+1;flash('Produk ditambahkan ke keranjang.');}
 else flash('Produk tidak ditemukan atau stoknya habis.','err');
 header('Location: index.php');exit;
}
$cat=(int)($_GET['cat']??0);$q=(string)($_GET['q']??'');
$page=max(1,(int)($_GET['page']??1));$per=12;                 /* pagination katalog (siap saat produk bertambah) */
$s=$pdo->prepare("SELECT * FROM products WHERE (?=0 OR category_id=?) AND name LIKE ? ORDER BY id DESC");$s->execute([$cat,$cat,"%$q%"]);$all=$s->fetchAll();
$pages=max(1,(int)ceil(count($all)/$per));if($page>$pages)$page=$pages;
$list=array_slice($all,($page-1)*$per,$per);
$feat=$pdo->query("SELECT * FROM products WHERE featured=1 LIMIT 4")->fetchAll();$cats=$pdo->query("SELECT * FROM categories")->fetchAll();
$cname=[];foreach($cats as $c)$cname[(int)$c['id']]=$c['name'];
$rv=ratings_map($pdo,array_merge(array_column($all,'id'),array_column($feat,'id')));
$ad=$pdo->query("SELECT email FROM users WHERE role='admin' ORDER BY id LIMIT 1")->fetchColumn()?:'admin@bunga.test';
shop_head('Beranda');?><script>document.documentElement.className+=' js'</script>
<style>.banner.bhome{background:linear-gradient(180deg,rgba(0,0,0,.35),rgba(0,0,0,.55)),url(assets/banner-wedding.jpeg) center/cover no-repeat;color:#fff}.banner.bhome:before{display:none}.banner.bhome .btitle{text-shadow:0 12px 34px rgba(0,0,0,.6)}.banner.bhome .bfoot p{color:#f2f6fa}
.banner.bhome .bfx{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:0;filter:brightness(.72) saturate(1.06);transition:opacity 1.2s ease;pointer-events:none;z-index:0}
.banner.bhome.alt .bfx{opacity:1}
@media(prefers-reduced-motion:reduce){.banner.bhome .bfx{transition:opacity .3s ease}}

/* ——— aksen bunga samar di balik konten beranda & katalog ——— */
.wrap:has(>.banner.bhome){position:relative;isolation:isolate}
.wrap:has(>.banner.bhome)::before,.wrap:has(>.banner.bhome)::after{content:"";position:absolute;left:0;right:0;z-index:-1;pointer-events:none;background-repeat:no-repeat;opacity:.15;-webkit-mask-image:radial-gradient(135% 100% at 50% 42%,#000 26%,transparent 76%);mask-image:radial-gradient(135% 100% at 50% 42%,#000 26%,transparent 76%)}
.wrap:has(>.banner.bhome)::before{top:390px;height:700px;background-image:url(assets/banner-tentang.jpg);background-size:cover;background-position:center 28%}
.wrap:has(>.banner.bhome)::after{top:1080px;bottom:48px;background-image:url(assets/banner-bunga.jpg);background-size:cover;background-position:center 42%;opacity:.11}
body.shop:has(.bhome){background:linear-gradient(rgba(249,215,225,.88),rgba(249,215,225,.92)),url(assets/banner-bunga.jpg) center/cover fixed no-repeat,#f9d7e1}
@media(max-width:640px){
 .wrap:has(>.banner.bhome)::before{top:300px;height:520px}
 .wrap:has(>.banner.bhome)::after{top:900px;opacity:.09}
 body.shop:has(.bhome){background-attachment:scroll}
}</style>
<section class="banner bhome">
<img class=bfx src="<?=B?>/assets/banner-bunga.jpg" alt="">
<div class="btitle rv">Sunfloristincraft</div>
<div class="bfoot rv">
<p>Artistry in Bloom. Thoughtfully handcrafted blooms for every cherished milestone.</p>
<div class=bbtns><a class="btn" href="#katalog">Lihat Katalog</a></div>
</div>
</section>
<script>
/* ——— Slider latar Hero otomatis: crossfade kedua gambar tiap 4,5 detik (tanpa hover/klik) ——— */
(function(){var b=document.querySelector('.banner.bhome');if(!b)return;var im=b.querySelector('.bfx');
function go(){setInterval(function(){if(!document.hidden)b.classList.toggle('alt')},4500)}
if(im&&!im.complete){im.addEventListener('load',go,{once:true});im.addEventListener('error',go,{once:true})}else go();})();
</script>
<div class="sec rv"><h2>Produk Unggulan</h2><a class="btn pink" href="#katalog">Lihat semua</a></div>
<div class="pgrid cards rvg" id=unggulan><?php foreach($feat as $p)echo card($p,$rv[$p['id']]??null,$cname[$p['category_id']]??'');?></div>
<section class="sec rv" id=katalog>
 <div class=ktit><h2>Katalog</h2><p>Rangkaian bunga dan buket segar, dirangkai dengan tangan khusus untuk momen Anda.</p></div>
 <span class=pcount><?=count($all)?> produk</span>
</section>
<form class="filter rv" role=search>
 <input name=q value="<?=e($q)?>" placeholder="Cari produk bunga..." aria-label="Cari produk" autocomplete=off>
 <select name=cat onchange=this.form.submit() aria-label="Filter kategori"><option value=0>Semua kategori</option><?php foreach($cats as $c)echo "<option value={$c['id']} ".($c['id']==$cat?'selected':'').">".e($c['name'])."</option>";?></select>
 <button class=btn>Cari</button>
</form>
<?php if(!$all){?>
<div class="co-sec empty" style="background:#fff;border:1px solid var(--line);border-radius:18px">
 <span class=big><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:40px;height:40px;color:var(--pink-d)"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/></svg></span><b>Produk tidak ditemukan</b>
 <p>Tidak ada produk yang cocok dengan pencarian atau kategori tersebut. Coba kata kunci lain atau lihat semua kategori.</p>
 <a class="btn" href="<?=B?>/index.php#katalog">Reset Pencarian</a>
</div>
<?php }?>
<div class="pgrid cards rvg"><?php foreach($list as $p)echo card($p,$rv[$p['id']]??null,$cname[$p['category_id']]??'');?></div>
<?php if($pages>1){$qs=array_filter(['q'=>$q,'cat'=>$cat,'page'=>0]);?>
<nav class=pager aria-label=Halaman katalog>
 <?php if($page>1){$qs['page']=$page-1;echo "<a href='?".http_build_query($qs)."#katalog' rel=prev aria-label=Sebelumnya>‹</a>";}else echo "<span class='pg off' aria-hidden=true>‹</span>";?>
 <?php for($i=1;$i<=$pages;$i++){$qs['page']=$i;echo $i===$page?"<b class='pg on' aria-current=page>$i</b>":"<a href='?".http_build_query($qs)."#katalog'>$i</a>";}?>
 <?php if($page<$pages){$qs['page']=$page+1;echo "<a href='?".http_build_query($qs)."#katalog' rel=next aria-label=Berikutnya>›</a>";}else echo "<span class='pg off' aria-hidden=true>›</span>";?>
</nav>
<?php }?>
<?=testi_section($pdo)?>
</main>
<script src="<?=B?>/assets/reveal.js"></script>
<?php shop_foot(false);
