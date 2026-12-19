<?php require 'config.php';
$id=(int)($_GET['id']??0);
if(!user()){$_SESSION['next']=B."/pay.php?id=$id";need();}
$s=$pdo->prepare("SELECT * FROM orders WHERE id=?");$s->execute([$id]);$o=$s->fetch();
if(!$o||((int)$o['user_id']!==(int)user()['id']&&user()['role']!='admin')){flash('Pesanan tidak ditemukan.','err');header('Location: account.php');exit;}
$it=$pdo->prepare("SELECT oi.qty,oi.price,oi.custom,p.name,p.image,p.stock FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=?");
$it->execute([$id]);$items=$it->fetchAll();

$pi=co_parse_pay($o['payment_method']);
$expired=co_is_expired($o);
$ps=$expired?'kedaluwarsa':(string)$o['payment_status'];
$cod=$pi['type']==='cod';
$paid=(int)$o['paid']===1;
$orderGone=in_array($o['status'],['dibatalkan'],true);

if($_SERVER['REQUEST_METHOD']=='POST'){
 $act=(string)($_POST['act']??'');
 $back='pay.php?id='.$id;
 if($act==='mark'&&!$paid&&!$orderGone&&!$cod){
  if($expired){flash('Batas waktu pembayaran habis. Perpanjang dulu untuk melanjutkan.','err');header('Location: '.$back);exit;}
  $pdo->prepare("UPDATE orders SET payment_status='diproses' WHERE id=?")->execute([$id]);
  notify_add('bayar',"Pembayaran pesanan #$id ditandai dikirim",rp($o['total']).' · menunggu verifikasi admin',B.'/admin/order_detail.php?id='.$id,"markpay:$id");
  flash('Pembayaran ditandai sudah dikirim — menunggu verifikasi.');
  header('Location: '.$back);exit;
 }
 if($act==='verify'&&!$paid&&!$orderGone){
  $res=($_POST['res']??'ok')==='fail'?'fail':'ok';
  if($res==='ok'){
   $pdo->prepare("UPDATE orders SET payment_status='berhasil',paid=1,paid_at=NOW(),processed_at=COALESCE(processed_at,NOW()),status=IF(status='menunggu_pembayaran','diproses',status) WHERE id=?")->execute([$id]);
   unset($_SESSION['cart']);
   ord_log($id,'dibayar','Pembayaran diterima (verifikasi pelanggan/otomatis)','sistem');
   notify_add('bayar',"Pembayaran pesanan #$id diterima",rp($o['total']).' — pesanan masuk antrean diproses',B.'/admin/order_detail.php?id='.$id,"pay:$id");
   flash('Pembayaran berhasil dikonfirmasi.');header('Location: success.php?id='.$id);exit;
  }
  $pdo->prepare("UPDATE orders SET payment_status='gagal' WHERE id=?")->execute([$id]);
  notify_add('bayar',"Pembayaran pesanan #$id gagal",rp($o['total']).' — pelanggan perlu mencoba lagi',B.'/admin/order_detail.php?id='.$id,"payfail:$id");
  flash('Simulasi: pembayaran gagal. Silakan coba lagi.','err');header('Location: '.$back);exit;
 }
 if($act==='retry'&&!$paid&&!$orderGone){
  $t=co_parse_pay($o['payment_method']);$ref=co_ref($t['type'],$t['key']??'',$id);
  /* Batas waktu dihitung dengan WAKTU PHP (bukan NOW() MySQL): co_is_expired()
     membandingkan strtotime(deadline) dengan time() PHP, sedangkan zona waktu
     MySQL bisa berbeda dari PHP (di lingkungan ini: Asia/Bangkok vs Europe/Berlin).
     checkout.php juga membuat batas waktu dengan time()+86400, jadi perpanjangan
     24 jam di sini benar-benar 24 jam dan konsisten dengan saat pesanan dibuat. */
  $pdo->prepare("UPDATE orders SET payment_status='menunggu_pembayaran',payment_deadline=?,payment_ref=IF(?='',payment_ref,?) WHERE id=?")
   ->execute([date('Y-m-d H:i:s',time()+86400),$ref,$ref,$id]);
  flash('Batas waktu pembayaran diperpanjang 24 jam.');header('Location: '.$back);exit;
 }
 if($act==='cancel'&&!$paid&&!$orderGone){
  /* ——— Pembatalan idempoten (aman untuk klik ganda / permintaan bersamaan) ———
     1. Baris pesanan dikunci dengan SELECT … FOR UPDATE di dalam transaksi, jadi
        dua request yang datang bersamaan hanya bisa membatalkan SATU kali.
     2. Status & paid dicek ulang di bawah penguncian (bukan dari salinan $o yang
        dibaca sebelum transaksi) — pesanan yang kebetulan baru saja dibayar tidak
        jadi dibatalkan.
     3. Pengembalian stok ikut di dalam transaksi yang sama: bila gagal di tengah,
        seluruh transaksi dibatalkan — tidak ada stok yang kembali sebagian.
     Aturan stok & status yang berlaku tidak berubah: hanya pesanan yang belum
     dibayar dan belum dibatalkan yang boleh dibatalkan. */
  $rowsC=[];
  $pdo->beginTransaction();
  try{
   $st=$pdo->prepare("SELECT status,paid FROM orders WHERE id=? FOR UPDATE");$st->execute([$id]);
   $cur=$st->fetch();
   if(!$cur||(int)$cur['paid']===1||$cur['status']==='dibatalkan'){
    $pdo->rollBack();
    flash($cur&&$cur['status']==='dibatalkan'?'Pesanan ini sudah dibatalkan sebelumnya.':'Pesanan ini sudah dibayar sehingga tidak bisa dibatalkan.','err');
    header('Location: account.php');exit;
   }
   $itc=$pdo->prepare("SELECT product_id,qty FROM order_items WHERE order_id=?");$itc->execute([$id]);
   $rowsC=$itc->fetchAll();
   foreach($rowsC as$rc)stock_change($rc['product_id'],(int)$rc['qty'],'batal',"Pesanan #$id dibatalkan pelanggan — stok dikembalikan",'order',$id,'pelanggan');
   $pdo->prepare("UPDATE orders SET status='dibatalkan',payment_status='dibatalkan' WHERE id=?")->execute([$id]);
   $pdo->commit();
  }catch(Throwable $x){try{$pdo->rollBack();}catch(Throwable $e){}
   flash('Pesanan gagal dibatalkan — silakan coba lagi.','err');header('Location: '.$back);exit;}
  /* stok sudah kembali & tercatat di riwayat stok — notifikasi & jejak status
     ditulis setelah transaksi sukses (notify_add/ord_log menangkap error sendiri) */
  foreach($rowsC as$rc){
   notify_add('stok',"Stok kembali: pesanan #$id dibatalkan",rp($o['total']).' — '.(int)$rc['qty'].' unit dikembalikan',B.'/admin/products.php',"batal:$id");
  }
  ord_log($id,'dibatalkan','Dibatalkan oleh pelanggan — stok dikembalikan','pelanggan');
  flash('Pesanan dibatalkan dan stok dikembalikan.','err');header('Location: account.php');exit;
 }
 if($act==='cod_done'){flash('Terima kasih! Pembayaran tunai dikonfirmasi saat pesanan diterima.');header('Location: success.php?id='.$id);exit;}
 header('Location: '.$back);exit;
}

$bank=co_banks()[$pi['key']??'']??null;
$wallet=co_wallets()[$pi['key']??'']??null;
$ref=(string)($o['payment_ref']??'');
if(in_array($pi['type'],['bank','qris','ewallet'],true)&&$ref===''){$ref=co_ref($pi['type'],$pi['key']??'',$id);try{$pdo->prepare("UPDATE orders SET payment_ref=? WHERE id=?")->execute([$ref,$id]);}catch(Throwable $e){}}

/* banner status */
$map=[
 'menunggu_pembayaran'=>['wait','⏳','Menunggu Pembayaran','Selesaikan pembayaran sebelum batas waktu agar pesanan segera diproses.'],
 'diproses'=>['proc','↻','Pembayaran Diproses','Pembayaran sudah Anda tandai dikirim. Tim kami sedang memverifikasi.'],
 'berhasil'=>['ok','✓','Pembayaran Berhasil','Pembayaran diterima. Pesanan Anda dikonfirmasi dan segera diproses.'],
 'gagal'=>['bad','✕','Pembayaran Gagal','Pembayaran belum diterima. Silakan ulangi atau pilih metode lain.'],
 'kedaluwarsa'=>['bad','!','Pembayaran Kedaluwarsa','Batas waktu habis. Perpanjang pembayaran atau batalkan pesanan.'],
 'dibatalkan'=>['mut','⊘','Pembayaran Dibatalkan','Pesanan ini dibatalkan dan stok telah dikembalikan.'],
];
$bn=$map[$ps]??$map['menunggu_pembayaran'];
if($o['status']==='dibatalkan')$bn=$map['dibatalkan'];
$sub=0;foreach($items as $r)$sub+=$r['qty']*$r['price'];

shop_head('Pembayaran');?>
<?=back_btn(B.'/account.php','Riwayat Pesanan')?>
<div class=co-title><h2>Pembayaran</h2><span class="co-note" style=margin:0>Order ID <b>#<?=e($o['id'])?></b></span></div>
<?=co_stepper(5,$id)?>

<div class="paytop <?=$bn[0]?>">
 <div class=pt-l><span class=pt-i><?=$bn[1]?></span>
  <div><span class=pt-t><?=$bn[2]?></span><span class=pt-s id=ps-text><?=strip_tags($bn[3])?></span></div></div>
 <?php if($o['payment_deadline']&&!$paid&&!$orderGone){?>
 <div class=cd><small>Batas waktu</small><b data-cd="<?=e($o['payment_deadline'])?>">--:--:--</b></div>
 <?php }?>
</div>

<form method=post id=f-pay data-loading>
<input type=hidden name=act value=mark>

<div class=co-grid>
 <div class=co-main>

<?php /* =============== TRANSFER BANK =============== */?>
<?php if($pi['type']==='bank'){?>
 <div class="co-sec">
  <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 10 12 4.5 20.5 10"/><path d="M5.5 10.5V18M9.7 10.5V18M14.3 10.5V18M18.5 10.5V18"/><path d="M3.5 20.5h17"/></svg></i>Transfer Bank — <?=e($pi['label'])?></h3></div>
  <div class=pbox>
   <div class=pb-h><span class=bl style="background:<?=e($bank['bg']??'#5b4b9a')?>"><?=e($bank['short']??'BANK')?></span><b><?=e($bank['label']??$pi['label'])?> — Virtual Account</b></div>
   <div class=pb-b>
    <div class=pline><span class=lk>Nomor Virtual Account<b><?=e($bank['label']??'Bank')?></b></span>
     <span class=lv><span class="val"><?=e(trim(chunk_split($ref,4,' ')))?></span>
      <button type=button class=copybtn data-copy="<?=e($ref)?>" data-copy-label="Nomor rekening">⧉ Salin</button></span></div>
    <div class=pline><span class=lk>Nama Penerima<b>Rekening tujuan</b></span><span class=lv><span class=val><?=e($bank['acct']??'Sunfloristincraft')?></span></span></div>
    <div class=pline><span class=lk>Nominal yang harus ditransfer</span>
     <span class=lv><span class="val big"><?=rp($o['total'])?></span>
      <button type=button class=copybtn data-copy="<?=e($o['total'])?>" data-copy-label="Nominal">⧉ Salin</button></span></div>
    <div class=pline><span class=lk>Status pembayaran</span><span class=lv><?=co_pay_pill($ps)?></span></div>
   </div>
  </div>
  <div class=instr><h5>📋 Cara melakukan pembayaran</h5>
   <ol>
    <li>Buka aplikasi <b>m-banking <?=e($bank['short']??'')?> </b> atau ATM, pilih menu <b>Transfer</b>.</li>
    <li>Masukkan nomor Virtual Account <b><?=e($ref)?></b>.</li>
    <li>Masukkan nominal tepat <b><?=rp($o['total'])?></b> (atau gunakan tombol salin di atas).</li>
    <li>Periksa kembali nama penerima <b><?=e($bank['acct']??'Sunfloristincraft')?></b>, lalu konfirmasi transfer.</li>
    <li>Simpan bukti transfer, lalu kembali ke halaman ini dan tekan <b>Saya Sudah Bayar</b>.</li>
   </ol></div>
  <?php if(!$paid&&!$orderGone&&!$expired)echo "<div class=warnbox data-while-valid>⏱ Transfer harus selesai sebelum batas waktu. Setelah lewat, nomor Virtual Account kedaluwarsa dan pesanan dapat dibatalkan.</div>";?>
 </div>
<?php }?>

<?php /* =============== QRIS =============== */?>
<?php if($pi['type']==='qris'){ $payload=co_qr_payload($o,$pi); $qurl='https://api.qrserver.com/v1/create-qr-code/?size=240x240&margin=10&ecc=M&format=png&data='.urlencode($payload);?>
 <div class="co-sec">
  <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="1.2"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.2"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.2"/><path d="M13.5 13.5h3.2v3.2h-3.2zM20 13.5v3.2M13.5 20h3.2M20 20h.01"/></svg></i>QRIS — Scan untuk Membayar</h3><?=co_pay_pill($ps)?></div>
  <div class=pbox>
   <div class=pb-h><span class="bl bl-qris">QRIS</span><b>National QR Indonesia — scan dengan m-banking atau e-wallet apa pun</b></div>
   <div class=qrwrap>
    <div class=qrframe><img data-qr src="<?=$qurl?>" alt="QRIS pembayaran pesanan #<?=$id?>" width=212 height=212></div>
    <div class=qrref><?=e($ref)?></div>
    <p style="margin:0"><span style="font-size:12px;color:#a294ad;display:block">Total yang harus dibayar</span>
     <b style="font-size:26px;color:var(--pink-d)"><?=rp($o['total'])?></b></p>
    <button type=button class=copybtn data-copy="<?=e($o['total'])?>" data-copy-label="Nominal">⧉ Salin nominal</button>
   </div>
   <div class=pb-b style="padding-top:0">
    <div class=pline style="border-top:1px dashed #f0e8ee"><span class=lk>Nomor referensi QR</span>
     <span class=lv><span class=val><?=e($ref)?></span><button type=button class=copybtn data-copy="<?=e($ref)?>" data-copy-label="Referensi">⧉ Salin</button></span></div>
    <div class=pline><span class=lk>Status pembayaran</span><span class=lv><?=co_pay_pill($ps)?></span></div>
   </div>
  </div>
  <div class=instr><h5>📋 Cara membayar dengan QRIS</h5>
   <ol>
    <li>Buka aplikasi <b>mobile banking</b> atau <b>e-wallet</b> (GoPay, DANA, OVO, ShopeePay).</li>
    <li>Pilih menu <b>Pemindai / Scan QR</b> dan arahkan kamera ke kode di atas.</li>
    <li>Pastikan nominal <b><?=rp($o['total'])?></b> dan nama <b>Sunfloristincraft</b> sudah sesuai.</li>
    <li>Masukkan PIN untuk menyelesaikan pembayaran.</li>
    <li>Kembali ke halaman ini dan tekan <b>Saya Sudah Bayar</b>.</li>
   </ol></div>
  <div class=warnbox>ℹ️ Lingkungan demo ini belum terhubung ke payment gateway resmi. Kode QR berisi referensi pesanan Anda sebagai <b>simulasi tampilan pembayaran</b>, sehingga tidak akan memproses transfer uang sungguhan.</div>
 </div>
<?php }?>

<?php /* =============== E-WALLET =============== */?>
<?php if($pi['type']==='ewallet'&&$wallet){?>
 <div class="co-sec">
  <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5h10.2a1.3 1.3 0 0 1 1.3 1.3V7.5"/><rect x="4" y="7.5" width="16" height="12" rx="2.5"/><path d="M16 13.5h4"/><circle cx="16.4" cy="13.5" r="1" fill="currentColor" stroke="none"/></svg></i>E-Wallet — <?=e($wallet['label'])?></h3><?=co_pay_pill($ps)?></div>
  <div class=pbox>
   <div class=pb-h><span class=bl style="background:<?=e($wallet['bg'])?>"><?=e($wallet['short'])?></span><b>Saldo <?=e($wallet['label'])?></b></div>
   <div class=pb-b>
    <div class=pline><span class=lk>Nomor tujuan<b><?=e($wallet['label'])?> kamu</b></span>
     <span class=lv><span class=val><?=e($wallet['num'])?></span>
      <button type=button class=copybtn data-copy="<?=e(preg_replace('/\s+/','',$wallet['num']))?>" data-copy-label="Nomor tujuan">⧉ Salin</button></span></div>
    <div class=pline><span class=lk>Atas nama<b>Penerima</b></span><span class=lv><span class=val><?=e($wallet['acct'])?></span></span></div>
    <div class=pline><span class=lk>Nominal transfer</span>
     <span class=lv><span class="val big"><?=rp($o['total'])?></span>
      <button type=button class=copybtn data-copy="<?=e($o['total'])?>" data-copy-label="Nominal">⧉ Salin</button></span></div>
    <div class=pline><span class=lk>Referensi</span><span class=lv><span class=val><?=e($ref)?></span></span></div>
    <div class=pline><span class=lk>Status pembayaran</span><span class=lv><?=co_pay_pill($ps)?></span></div>
   </div>
  </div>
  <div class=instr><h5>📋 Cara membayar dengan <?=e($wallet['label'])?></h5>
   <ol>
    <li>Buka aplikasi <b><?=e($wallet['label'])?></b> lalu pilih menu <b>Transfer / Kirim Uang</b>.</li>
    <li>Masukkan nomor tujuan <b><?=e($wallet['num'])?></b> (atas nama <b><?=e($wallet['acct'])?></b>).</li>
    <li>Masukkan nominal <b><?=rp($o['total'])?></b> dan isi catatan dengan referensi <b><?=e($ref)?></b>.</li>
    <li>Konfirmasi dengan PIN, lalu simpan bukti transfer.</li>
   </ol></div>
  <div class=acts-bar style="margin-top:12px">
   <button type=button class="btn" data-ewallet-open="<?=e($wallet['label'])?>">📱 Buka Aplikasi <?=e($wallet['label'])?></button>
  </div>
  <div class=warnbox>ℹ️ Lingkungan demo: pengalihan ke aplikasi <?=e($wallet['label'])?> disimulasikan dan tidak memproses transfer uang sungguhan.</div>
 </div>
<?php }?>

<?php /* =============== COD =============== */?>
<?php if($cod){?>
 <div class="co-sec">
  <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="6" width="19" height="12" rx="2.2"/><circle cx="12" cy="12" r="2.8"/><path d="M6 9.5h.01M18 14.5h.01"/></svg></i>Bayar di Tempat (COD)</h3><?=co_pay_pill($ps)?></div>
  <div class=pbox><div class=pb-b>
   <div class=pline><span class=lk>Metode pembayaran</span><span class=lv><span class=val>COD — Tunai</span></span></div>
   <div class=pline><span class=lk>Nominal siap dibayarkan</span><span class=lv><span class="val big"><?=rp($o['total'])?></span></span></div>
   <div class=pline><span class=lk>Penerima</span><span class=lv><span class=val><?=e($o['receiver']??'—')?></span></span></div>
  </div></div>
  <div class=instr><h5>📋 Sebelum kurir tiba</h5>
   <ul>
    <li>Siapkan uang tunai <b><?=rp($o['total'])?></b> — kurir mungkin tidak menyediakan kembalian.</li>
    <li>Periksa barang sebelum menerima; jika tidak sesuai, kurir dapat membantu proses retur.</li>
    <li>Ubah pesanan hanya bisa dilakukan sebelum pesanan dikirim.</li>
   </ul></div>
 </div>
<?php }?>

<?php /* =============== ALAMAT PENGIRIMAN =============== */?>
<div class="co-sec">
 <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-5.7 7-11a7 7 0 1 0-14 0c0 5.3 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></i>Alamat Pengiriman</h3><a class=lnk href="<?=B?>/account.php">Riwayat Pesanan</a></div>
 <?=co_addr_card(co_order_addr($pdo,$o),['sel'=>1])?>
</div>

<?php /* =============== AKSI =============== */?>
<div class="co-sec" id=act-sec>
 <div class=co-h><h3><i><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3.5h12v17l-2-1.4-2 1.4-2-1.4-2 1.4-2-1.4z"/><path d="M9 8.5h6M9 12.5h6"/></svg></i>Langkah Selanjutnya</h3></div>

 <?php if($ps==='berhasil'){?>
  <div class=okbox style="margin-top:0">✔ Pembayaran berhasil pada <b><?=e($o['paid_at']??$o['created'])?></b>. Anda bisa langsung melihat halaman konfirmasi pesanan.</div>
  <div class=acts-bar><a class="btn" href="<?=B?>/success.php?id=<?=$id?>">Lihat Halaman Pembayaran Berhasil →</a>
   <a class="btn line" href="<?=B?>/track.php?id=<?=$id?>">Lacak Pesanan</a></div>

 <?php }elseif($ps==='dibatalkan'){?>
  <div class="badbox" style="margin-top:0">Pesanan ini sudah dibatalkan. Stok produk telah dikembalikan dan tidak ada pembayaran yang perlu dilakukan.</div>
  <div class=acts-bar><a class="btn" href="<?=B?>/index.php#katalog">Belanja Lagi</a>
   <a class="btn line" href="<?=B?>/account.php">Riwayat Pesanan</a></div>

 <?php }elseif($ps==='kedaluwarsa'){?>
  <div class="badbox" style="margin-top:0">Batas waktu pembayaran habis. Anda dapat memperpanjang waktu pembayaran 24 jam ke depan, atau membatalkan pesanan (stok dikembalikan).</div>
  <div class=acts-bar>
   <button class="btn" type=submit name=act value=retry>⏱ Perpanjang & Bayar Lagi</button>
   <button class="btn line danger" type=submit name=act value=cancel data-confirm="Batalkan pesanan ini?" data-text="Stok produk akan dikembalikan dan pesanan tidak dapat dilanjutkan." data-icon="🛑" data-cls="danger">Batalkan Pesanan</button>
  </div>

 <?php }elseif($ps==='gagal'){?>
  <div class="badbox" style="margin-top:0">Pembayaran terakhir tidak berhasil. Anda bisa mencoba ulang dengan instruksi yang sama, atau membatalkan pesanan.</div>
  <div class=acts-bar>
   <button class="btn" type=submit name=act value=retry>↻ Coba Bayar Lagi</button>
   <button class="btn line danger" type=submit name=act value=cancel data-confirm="Batalkan pesanan ini?" data-text="Stok produk akan dikembalikan." data-icon="🛑" data-cls="danger">Batalkan Pesanan</button>
  </div>

 <?php }elseif($ps==='diproses'){?>
  <div class="okbox" style="margin-top:0">Pembayaran sudah Anda tandai dikirim. Status akan berubah otomatis menjadi <b>berhasil</b> setelah verifikasi.</div>
  <div class=acts-bar>
   <button class="btn line" type=button id=btn-check data-id="<?=$id?>">✓ Cek Status Pembayaran</button>
   <button class="btn line danger" type=submit name=act value=cancel data-confirm="Batalkan pesanan ini?" data-text="Stok produk akan dikembalikan." data-icon="🛑" data-cls="danger">Batalkan</button>
  </div>
  <div class=simpanel>
   <div class=sh><i>🧪</i>Panel Simulasi Pembayaran (Demo)</div>
   <p>Gateway pembayaran resmi belum terhubung. Gunakan tombol di bawah untuk <b>mensimulasikan hasil verifikasi</b> dan melihat alur pembayaran hingga selesai.</p>
   <div class=acts-bar>
    <button class="btn" type=submit name=act value=verify onclick="this.form.res.value='ok'" data-primary>✔ Simulasikan Berhasil</button>
    <button class="btn line" type=submit name=act value=verify onclick="this.form.res.value='fail'">✕ Simulasikan Gagal</button>
   </div>
   <input type=hidden name=res value=ok>
  </div>

 <?php }elseif($cod){?>
  <div class="okbox" style="margin-top:0">Tidak ada pembayaran di muka. Pesanan langsung diproses dan dibayar tunai saat kurir tiba.</div>
  <div class=acts-bar>
   <button class="btn" type=submit name=act value=cod_done>Selesai — Lihat Konfirmasi Pesanan</button>
   <a class="btn line" href="<?=B?>/track.php?id=<?=$id?>">Lacak Pesanan</a>
  </div>

 <?php }else{ /* menunggu_pembayaran — ada dua blok aksi:
      data-while-valid : tampil selama batas waktu masih berjalan (dihide JS saat
                         hitung mundur mencapai 00:00:00)
      data-when-expired: tersembunyi di awal, ditampilkan JS saat waktu habis,
                         berisi info kedaluwarsa + Perpanjang/Batalkan
      Status sebenarnya tetap ditentukan server saat halaman dimuat ulang; blok
      ini hanya mencegah tombol bayar tetap tampak aktif setelah waktu habis. */?>
  <div class="warnbox" style="margin-top:0" data-while-valid>Pastikan Anda sudah mentransfer sesuai nominal di atas sebelum menekan tombol di bawah.</div>
  <div class=acts-bar data-while-valid>
   <button class="btn" type=submit name=act value=mark data-primary>✓ Saya Sudah Bayar</button>
   <button class="btn line" type=button id=btn-check data-id=<?=$id?>>⟳ Cek Status Pembayaran</button>
  </div>
  <div class="acts-bar" style="margin-top:10px" data-while-valid>
   <button class="btn line danger" type=submit name=act value=cancel data-confirm="Batalkan pesanan ini?" data-text="Stok produk akan dikembalikan dan pesanan dibatalkan permanen." data-icon="🛑" data-cls="danger">Batalkan Pesanan</button>
  </div>
  <div class="badbox hidden" style="margin-top:10px" data-when-expired data-expired-note>⏱ Batas waktu pembayaran habis. Anda dapat memperpanjang waktu pembayaran 24 jam ke depan, atau membatalkan pesanan (stok dikembalikan).</div>
  <div class="acts-bar hidden" style="margin-top:10px" data-when-expired>
   <button class="btn" type=submit name=act value=retry>⏱ Perpanjang &amp; Bayar Lagi</button>
   <button class="btn line danger" type=submit name=act value=cancel data-confirm="Batalkan pesanan ini?" data-text="Stok produk akan dikembalikan dan pesanan tidak dapat dilanjutkan." data-icon="🛑" data-cls="danger">Batalkan Pesanan</button>
  </div>
 <?php }?>
</div>

 </div>

 <aside class=co-side>
  <div class=sum>
   <h3>Ringkasan Pesanan</h3>
   <div class=kv><span>Order ID</span><span>#<?=e($o['id'])?></span></div>
   <div class=kv><span>Tanggal dibuat</span><span style="font-size:12.5px"><?=e($o['created'])?></span></div>
   <div class=kv><span>Metode bayar</span><span><?=e($o['payment_method'])?></span></div>
   <div class=kv><span>Pengiriman</span><span><?=e($o['shipping_method'])?></span></div>
   <?php if(!empty($o['ship_km']))echo "<div class=kv><span>Jarak pengiriman</span><span>".co_km_fmt($o['ship_km'])." km</span></div>";?>
   <ul class=mini-list style="margin-top:8px;border-top:1px dashed #f0e8ee">
    <?php foreach($items as $r){?>
     <li><?=img($r['image'])?><span class=mn><b><?=e($r['name'])?></b><span><?=rp($r['price'])?> × <?=$r['qty']?></span></span><span class=mp><?=rp($r['qty']*$r['price'])?></span></li>
    <?php }?>
   </ul>
   <div class=kv style="border-top:1px dashed #f0e8ee"><span>Subtotal produk</span><span><?=rp($sub)?></span></div>
   <div class=kv><span>Ongkos kirim</span><span><?=($o['shipping_cost']?rp($o['shipping_cost']):'Gratis')?></span></div>
   <?php if((int)$o['discount']>0)echo '<div class="kv disc"><span>Diskon '.e($o['voucher_code']?:'voucher').'</span><span>- '.rp($o['discount']).'</span></div>';?>
   <div class=tot><span>Total pembayaran</span><b><?=rp($o['total'])?></b></div>
   <div class=kv style="margin-top:8px"><span>Status pesanan</span><span><span class="tag <?=e($o['status'])?>"><?=str_replace('_',' ',e($o['status']))?></span></span></div>
   <div class=safety><div><b>Perlu bantuan?</b> Hubungi kami di 0852 2160 4934 dengan menyebut Order ID #<?=$id?>.</div></div>
  </div>
  <div class="sum" style="margin-top:14px">
   <div class=acts-bar style="margin-top:0">
    <a class="btn line" href="<?=B?>/cart.php">Ke Keranjang</a>
   </div>
  </div>
 </aside>
</div>
</form>
<?php shop_foot();?>
