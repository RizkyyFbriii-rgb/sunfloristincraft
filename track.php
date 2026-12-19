<?php require 'config.php';need();
$id=(int)($_GET['id']??0);
$s=$pdo->prepare("SELECT * FROM orders WHERE id=?");$s->execute([$id]);$o=$s->fetch();
if(!$o||($o['user_id']!=user()['id']&&user()['role']!='admin')){flash('Pesanan tidak ditemukan.');header('Location: '.(user()['role']=='admin'?B.'/admin/crm.php':'account.php'));exit;}
$it=$pdo->prepare("SELECT oi.qty,oi.price,oi.custom,p.name,p.image,p.id pid FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?");$it->execute([$id]);$items=$it->fetchAll();
$no=$pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id=? AND id<=?");$no->execute([$o['user_id'],$id]);$no=(int)$no->fetchColumn();

$pi=co_parse_pay($o['payment_method']);$cod=$pi['type']==='cod';
$paid=(int)$o['paid']===1;$batal=$o['status']==='dibatalkan';
$shipInfo=co_shipping()[$o['shipping_method']]??null;$eta=$shipInfo['eta']??'—';
$courier=trim((string)($o['courier']??''))!==''?(string)$o['courier']:(string)$o['shipping_method'];
$resi=trim((string)($o['resi']??''));
$payDone=($paid||$cod)&&!($batal&&!$paid);

/* ---- 5 tahap pesanan, terhubung langsung ke status & waktu asli di database ---- */
$stages=[
 ['t'=>'Pesanan Dibuat','d'=>'Pesanan Anda kami terima dan tersimpan di sistem Sunfloristincraft.','ts'=>$o['created'],'done'=>true],
 ['t'=>'Pembayaran Dikonfirmasi','d'=>$cod?'Pembayaran tunai (COD) dilakukan saat pesanan diterima kurir.':'Pembayaran kami terima, pesanan siap kami proses.','ts'=>($o['paid_at']??($cod?$o['created']:null)),'done'=>$payDone],
 ['t'=>'Pesanan Diproses','d'=>'Pesanan sedang dirangkai, dikemas, dan disiapkan kurir oleh tim kami.','ts'=>$o['processed_at'],'done'=>in_array($o['status'],['diproses','dikirim','selesai'],true)],
 ['t'=>'Pesanan Dikirim','d'=>'Pesanan dalam perjalanan ke alamat tujuan Anda.','ts'=>$o['shipped_at'],'done'=>in_array($o['status'],['dikirim','selesai'],true)],
 ['t'=>'Pesanan Selesai','d'=>'Pesanan telah diterima. Terima kasih sudah berbelanja di Sunfloristincraft.','ts'=>$o['completed_at'],'done'=>$o['status']==='selesai'],
];
$doneN=0;foreach($stages as $st)if($st['done'])$doneN++;
$pct=(int)round($doneN/count($stages)*100);
$active=null;foreach($stages as $i=>$st)if(!$st['done']){$active=$i;break;}

$fmt=function($t){return $t?date('d M Y, H:i',strtotime($t)):'';};
$pesan=$batal?'Pesanan ini dibatalkan. Proses pengiriman tidak dilanjutkan.'
 :(in_array($o['status'],['dikirim','selesai'],true)?"Pesanan sedang dikirim menggunakan $courier. Estimasi tiba $eta setelah dikirim."
 :($o['status']==='selesai'?'Pesanan selesai. Terima kasih sudah berbelanja di Sunfloristincraft.'
 :($o['status']==='diproses'?'Pembayaran terkonfirmasi. Pesanan sedang kami proses, mohon menunggu pengiriman.'
 :($cod?'Pesanan dibuat. Siapkan uang tunai saat kurir tiba.':'Menunggu pembayaran dari Anda — selesaikan agar pesanan segera diproses.'))));
$retState=co_retur_state($o);
$sub=0;foreach($items as $r)$sub+=$r['qty']*$r['price'];
$fee=(int)$o['shipping_cost'];$feeTxt=$fee>0?rp($fee):'Gratis';
$canRetur=!$batal&&($o['status']==='dikirim'||$o['status']==='selesai');

shop_head('Detail Pesanan');?>
<style>
.shop .wrap>p>a{color:var(--pink-d)}
/* ---- hero pesanan ---- */
.dk-hero{position:relative;overflow:hidden}
.dk-hero:before{content:"";position:absolute;inset:0;background:radial-gradient(600px 140px at 8% -30%,#fce7f1 0%,transparent 70%),radial-gradient(500px 160px at 95% 130%,#f3ecff 0%,transparent 70%);pointer-events:none}
.dk-hero>*{position:relative}
.dkh{display:flex;gap:20px;justify-content:space-between;align-items:flex-start;flex-wrap:wrap}
.dkh-tags{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.dkh-no{display:flex;align-items:baseline;gap:9px;margin-top:9px;flex-wrap:wrap}
.dkh-no b{font-size:23px;color:#2b2350;letter-spacing:-.01em}
.dkh-no .dkh-total{font-size:14px;color:#6f6f80;font-weight:600}
.dkh-meta{display:flex;flex-wrap:wrap;gap:6px 18px;margin-top:7px;font-size:12.8px;color:#8a8aa3}
.dkh-meta b{color:#5f5770;font-weight:650}
.dkh-prog{flex:1 1 300px;min-width:240px;max-width:430px;background:#ffffffd9;border:1px solid #f6e6ee;border-radius:16px;padding:13px 15px;box-shadow:0 6px 18px #ee6ea110}
.tkp-lab{display:flex;justify-content:space-between;gap:10px;font-size:12.5px;color:#6f6f80;margin-bottom:6px}
.tkp-lab b{color:var(--pink-d);font-weight:700}
.tk-bar{height:10px;border-radius:999px;background:#f4ecf1;overflow:hidden;box-shadow:inset 0 0 0 1px #efe1ea}
.tk-bar i{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#f9b6d1,var(--pink));width:var(--w);transition:width .9s cubic-bezier(.22,1,.36,1);animation:tkgrow .9s .05s cubic-bezier(.22,1,.36,1) backwards}
@keyframes tkgrow{from{width:0}}
.tk-note{margin:13px 0 0;font-size:13.5px;color:#4a4a5c;background:#fdf3f7;border:1px dashed #f6cfe0;border-radius:12px;padding:9px 13px;line-height:1.6}
.dk-acts{display:flex;gap:9px;flex-wrap:wrap;margin-top:14px;align-items:center}
.dk-acts .btn{padding:10px 20px;font-size:13.5px}
.dk-acts .btn.line{background:#fff}
/* ---- grid 2 kolom ---- */
.dk-grid{display:grid;grid-template-columns:1.65fr 1fr;gap:18px;align-items:start;margin-top:14px}
.dk-grid .card{margin:0}
.dk-main,.dk-side{display:grid;gap:14px}
/* sticky di bawah header: .top menempel di top:14px dengan tinggi ±58px (padding 10+10
   + baris tautan 38px) → tepi bawah header ±72px. 86px memberi jarak 14px, sama dengan
   .co-side di checkout.css agar kartu Info Pengiriman & resi tidak tertutup header. */
.dk-side{position:sticky;top:86px}
.card h3{display:flex;align-items:center;gap:8px;margin:0 0 13px;font-size:15.5px;color:#2b2350}
.card h3 .hk{width:5px;height:16px;border-radius:3px;background:linear-gradient(180deg,var(--pink),#f9b6d1);display:inline-block}
/* ---- timeline ---- */
.tl,.tkl{list-style:none;margin:4px 0 0;padding:0;position:relative}
.tklist li{position:relative;padding:0 0 22px 46px;min-height:56px}
.tklist li:before{content:"";position:absolute;left:15px;top:30px;bottom:-4px;width:2px;background:#efe3ec}
.tklist li:last-child:before{display:none}
.tklist li.done:before{background:linear-gradient(#f58ec0,#f9b6d1)}
.tkn{position:absolute;left:0;top:0;width:32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:800;background:#fff;box-shadow:inset 0 0 0 2px #eadfe9;color:#b3a9bd;z-index:1}
.tklist li.done .tkn{background:linear-gradient(145deg,var(--pink),#f56fa4);color:#fff;box-shadow:0 8px 18px #ee6ea155}
.tklist li.on .tkn{background:#fff;color:var(--pink-d);box-shadow:inset 0 0 0 2px var(--pink),0 0 0 5px #fce7f1}
.tklist li.on .tkn i{width:10px;height:10px;border-radius:50%;background:var(--pink);animation:tkpulse 1.4s ease-in-out infinite}
@keyframes tkpulse{0%,100%{opacity:.55}50%{opacity:1}}
.tkc b{display:block;font-size:14.5px;color:#2b2350}
.tklist li.todo .tkc b{color:#a79fb4}
.tkc p{margin:3px 0 0;font-size:13px;color:#6f6f80;line-height:1.6}
.tklist li.todo .tkc p{color:#b0a9bd}
.ttime{display:inline-flex;align-items:center;gap:6px;margin-top:7px;font-size:12px;font-weight:600;color:#159a52;background:#eaf8f0;border-radius:999px;padding:3px 10px}
.tklist li.on .ttime{color:var(--pink-d);background:#fdeef5}
.tklist li.todo .ttime{color:#9a93a8;background:#f5f3f7}
.tk-resi{margin-top:10px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;background:#fdf3f7;border:1px dashed #f6cfe0;border-radius:12px;padding:9px 13px;font-size:13px;color:#5f5770}
.tk-resi b{color:var(--pink-d);font-size:14px;letter-spacing:.04em}
/* ---- info kirim ---- */
.tk-info{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}
.tk-f{background:#fdf7fa;border:1px solid #f6e6ee;border-radius:14px;padding:10px 12px}
.tk-f small{display:block;font-size:11px;color:#9a93a8;text-transform:uppercase;letter-spacing:.07em;font-weight:700}
.tk-f b{display:block;margin-top:4px;font-size:14px;color:#2b2350;word-break:break-word}
.tk-rc{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:7px}
.tk-copy{border:1px solid #f0d7e3;background:#fff;color:var(--pink-d);border-radius:8px;font-size:11.5px;font-weight:700;padding:4px 9px;cursor:pointer;transition:.15s}
.tk-copy:hover{background:var(--pink);color:#fff;border-color:var(--pink)}
.tk-eta{font-size:12.5px;color:#8a8aa3;margin:10px 0 0;line-height:1.6}
/* ---- ringkasan produk & rincian ---- */
.dk-items{list-style:none;margin:0;padding:0}
.dk-items li{display:flex;gap:12px;align-items:center;padding:11px 0;border-bottom:1px solid #f6eff4}
.dk-items li:last-child{border-bottom:0}
.dk-items img,.dk-items .ph{width:52px;height:52px;flex:0 0 52px;object-fit:cover;background:#fdeef3;border:1px solid #f6e7ee;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:22px}
.dk-it{flex:1;min-width:0}
.dk-it b{display:block;font-size:14px;color:#2b2350;line-height:1.4}
.dk-it span{display:block;font-size:12.5px;color:#8a8aa3;margin-top:3px}
.dk-iq{flex:0 0 auto;font-size:12.5px;font-weight:700;color:#5f5770;background:#f7f2f7;border-radius:8px;padding:4px 9px}
.dk-iamt{flex:0 0 auto;font-size:14px;font-weight:700;color:#2b2350;min-width:96px;text-align:right}
.dk-sum{margin-top:12px;border-top:1px dashed #f0e8ee;padding-top:6px}
.dk-help{background:linear-gradient(160deg,#fdf3f8,#fff);border:1px solid #f6e6ee}
.dk-help p{margin:0 0 10px;font-size:13px;color:#5f5770;line-height:1.65}
.dk-help .btn{width:100%;text-align:center}
@media(max-width:900px){
 .dk-grid{grid-template-columns:1fr}
 .dk-side{position:static}
 .dkh-prog{max-width:none}
}
@media(max-width:560px){
 .dkh-no b{font-size:20px}
 .dk-iamt{min-width:0}
 .dk-items li{flex-wrap:wrap}
}
</style>
<?=back_btn(user()['role']=='admin'?B.'/admin/crm_detail.php?id='.$o['user_id']:B.'/account.php','Kembali ke '.(user()['role']=='admin'?'Detail Pelanggan':'Riwayat Pesanan'))?>
<h2>Detail Pesanan #<?=$o['id']?></h2>

<!-- ============ ringkasan atas ============ -->
<div class="card dk-hero">
 <div class=dkh>
  <div class=dkh-l>
   <div class=dkh-tags>
    <span class='tag <?=e($o['status'])?>'><?=str_replace('_',' ',e($o['status']))?></span>
    <?=co_pay_pill($o['paid']?'berhasil':($o['payment_status']?:'menunggu_pembayaran'))?>
   </div>
   <div class=dkh-no><b>Pesanan #<?=$o['id']?></b><span class=dkh-total>Total <?=rp($o['total'])?></span></div>
   <div class=dkh-meta>
    <span>Dibuat <b><?=e($o['created'])?></b></span>
    <?php if($no)echo "<span>Urutan ke-$no riwayat Anda</span>"?>
    <span>Metode <b><?=e($o['payment_method'])?></b><?=($paid?' · lunas':'')?></span>
   </div>
  </div>
  <div class=dkh-prog>
   <div class=tkp-lab><span>Progres pesanan</span><b><?=$doneN?> dari <?=count($stages)?> tahap (<?=$pct?>%)</b></div>
   <div class=tk-bar><i style="--w:<?=$pct?>%"></i></div>
   <div class=tkp-lab style="margin-top:8px"><span>Estimasi tiba</span><b><?=($o['status']==='selesai'?'Sudah diterima':e($eta))?></b></div>
  </div>
 </div>
 <p class=tk-note><?=$pesan?></p>
 <?php if($batal)echo "<p class=tk-note style='background:#fdecec;border-color:#f6c9c9;color:#a4453f'>Pesanan dibatalkan — beberapa tahap di bawah mungkin tidak tercapai.</p>";?>
 <div class=dk-acts>
  <?php if($paid===false&&$o['status']!=='dibatalkan'){?>
   <a class="btn" href="<?=B?>/pay.php?id=<?=$id?>">Bayar Sekarang</a>
   <a class="btn line" href="<?=B?>/pay.php?id=<?=$id?>">Instruksi Pembayaran</a>
  <?php }?>
  <a class="btn line" href="#posisi">Lacak Pesanan</a>
  <?php if($canRetur){?>
   <a class="btn line" href="<?=B?>/retur.php?id=<?=$id?>"><?=($retState['ok'])?'Ajukan Retur / Penukaran':'Ketentuan Retur'?></a>
  <?php }?>
  <a class="btn line" href="<?=B?>/account.php">Riwayat Pesanan</a>
 </div>
</div>

<div class=dk-grid>
 <div class=dk-main>

  <!-- ============ posisi pesanan ============ -->
  <div class=card id=posisi>
   <h3><i class=hk></i>Posisi Pesanan</h3>
   <ol class=tklist>
   <?php foreach($stages as $i=>$st){
    $cls=$st['done']?'done':($i===$active&&!$batal?'on':'todo');
    $mark=$st['done']?'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" style="width:15px;height:15px"><path d="M4.5 12.5l5 5 10-11"/></svg>':($cls==='on'?'<i></i>':($i+1));
    $ts=$fmt($st['ts']);
    ?>
    <li class=<?=$cls?>>
     <span class=tkn><?=$mark?></span>
     <div class=tkc>
      <b><?=$st['t']?></b>
      <p><?=$st['d']?></p>
      <?php if($st['done']){?>
       <span class=ttime><?=($ts?'✔ '.$ts:'✔ tercatat')?></span>
      <?php }elseif($cls==='on'){?>
       <span class=ttime>Sedang berlangsung…</span>
      <?php }else{?>
       <span class=ttime>Menunggu tahap sebelumnya</span>
      <?php }?>
      <?php if($i===3&&$st['done']){?>
       <div class=tk-resi><?=shop_pin('fpin')?><span>Kurir <b><?=e($courier)?></b><?=($resi?' · resi <b>'.e($resi).'</b>':' · nomor resi belum diterbitkan')?></span></div>
      <?php }?>
     </div>
    </li>
   <?php }?>
   </ol>
  </div>

  <!-- ============ ringkasan produk & pembayaran ============ -->
  <div class=card>
   <h3><i class=hk></i>Ringkasan Produk</h3>
   <ul class=dk-items>
    <?php foreach($items as $r){$st=$r['qty']*$r['price'];?>
    <li><?=img($r['image'],$r['name'])?>
     <span class=dk-it><b><?=e($r['name'])?></b><span><?=rp($r['price'])?> per pcs<?=($r['custom']?' · ada kustomisasi':'')?></span></span>
     <span class=dk-iq><?=$r['qty']?> pcs</span>
     <span class=dk-iamt><?=rp($st)?></span></li>
    <?php }?>
   </ul>
   <div class=dk-sum>
    <div class=kv><span>Subtotal produk</span><span><?=rp($sub)?></span></div>
    <div class=kv><span>Ongkos kirim (<?=e($o['shipping_method'])?>)<?=(!empty($o['ship_km'])?' · '.co_km_fmt($o['ship_km']).' km':'')?></span><span><?=$feeTxt?></span></div>
    <?php if((int)$o['discount']>0)echo "<div class=kv disc><span>Diskon ".e($o['voucher_code']?:'voucher')."</span><span>- ".rp($o['discount'])."</span></div>";?>
    <div class=tot><span>Total pembayaran</span><b><?=rp($o['total'])?></b></div>
   </div>
  </div>

  <!-- ============ alamat ============ -->
  <div class=card>
   <h3><i class=hk></i>Alamat Pengiriman</h3>
   <?=co_addr_card(co_order_addr($pdo,$o),['sel'=>1])?>
  </div>
 </div>

 <aside class=dk-side>
  <!-- ============ info pengiriman ============ -->
  <div class=card>
   <h3><i class=hk></i>Informasi Pengiriman</h3>
   <div class=tk-info>
    <div class=tk-f><small>Jasa Pengiriman</small><b><?=e($o['shipping_method'])?></b></div>
    <div class=tk-f><small>Kurir</small><b><?=e($courier)?></b></div>
    <div class=tk-f><small>Nomor Resi</small>
     <b><?=($resi?e($resi):'<span style="color:#b0a9bd;font-weight:600">Belum ada</span>')?></b>
     <?php if($resi)echo "<span class=tk-rc><button type=button class=tk-copy data-copy='".e($resi)."'>Salin resi</button></span>";?>
    </div>
    <div class=tk-f><small>Estimasi Tiba</small><b><?=($o['status']==='selesai'?'Sudah diterima':e($eta))?></b></div>
    <div class=tk-f><small>Jarak Pengiriman</small><b><?=(!empty($o['ship_km'])?co_km_fmt($o['ship_km']).' km':'—')?></b></div>
    <div class=tk-f><small>Ongkos Kirim</small><b><?=$feeTxt?></b></div>
   </div>
   <?php if($resi){?>
    <p class=tk-eta>Simpan nomor resi <b><?=e($resi)?></b> untuk memantau paket Anda melalui kurir <?=e($courier)?>.</p>
   <?php }elseif(in_array($o['status'],['dikirim','selesai'],true)){?>
    <p class=tk-eta>Kurir <?=e($courier)?> akan menghubungi Anda bila nomor resi belum diterbitkan.</p>
   <?php }?>
  </div>

  <!-- ============ bantuan ============ -->
  <div class="card dk-help">
   <h3><i class=hk></i>Butuh Bantuan?</h3>
   <p>Ada pertanyaan soal pesanan ini? Tim kami siap membantu via WhatsApp <b>0852 2160 4934</b> — sebutkan nomor pesanan <b>#<?=$o['id']?></b>.</p>
   <a class="btn line" href="<?=B?>/account.php">Lihat Riwayat Pesanan</a>
  </div>
 </aside>
</div>

<script>
(function(){
 var b=document.querySelector('.tk-copy');
 if(b)b.addEventListener('click',function(){
  var t=b.getAttribute('data-copy')||'';
  var done=function(){var o=b.textContent;b.textContent='Tersalin ✓';setTimeout(function(){b.textContent=o;},1600);};
  if(navigator.clipboard&&navigator.clipboard.writeText)navigator.clipboard.writeText(t).then(done,function(){});
  else{var i=document.createElement('textarea');i.value=t;document.body.appendChild(i);i.select();try{document.execCommand('copy');done();}catch(e){}i.remove();}
 });
})();
</script>
<?php shop_foot();