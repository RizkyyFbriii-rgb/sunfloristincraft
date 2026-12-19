<?php require '../config.php';need(true);
/* =========================================================
   NOTIFIKASI
   ---------------------------------------------------------
   Peristiwa otomatis/sisi pelanggan: pesanan baru, pembayaran,
   retur, ulasan, stok menipis. Aksi admin sendiri tidak
   membuat notifikasi (hindari spam).
   ========================================================= */
if($_SERVER['REQUEST_METHOD']==='POST'){
 $a=(string)($_POST['a']??'');$id=(int)($_POST['id']??0);
 if($a==='read')notify_mark_read($id);
 elseif($a==='unread'){try{$pdo->prepare("UPDATE notifications SET is_read=0 WHERE id=?")->execute([$id]);}catch(Throwable $e){}}
 elseif($a==='readall')notify_mark_read(0);
 elseif($a==='del')notify_delete($id);
 elseif($a==='delread'){
  try{$pdo->exec("DELETE FROM notifications WHERE is_read=1");}catch(Throwable $e){}
  flash('Notifikasi yang sudah dibaca dihapus.');
 }
 header('Location: notifications.php?'.http_build_query($_GET));exit;
}

$f=in_array($_GET['f']??'',['semua','unread','pesanan','bayar','retur','ulasan','stok','uang'],true)?$_GET['f']:'semua';
$limit=(int)($_GET['n']??100);if($limit<20)$limit=20;if($limit>200)$limit=200;

$sql="SELECT * FROM notifications WHERE 1=1";$args=[];
if($f==='unread')$sql.=" AND is_read=0";
elseif($f!=='semua'){$sql.=" AND type=?";$args[]=$f;}
$sql.=" ORDER BY id DESC LIMIT $limit";
$st=$pdo->prepare($sql);$st->execute($args);$rows=$st->fetchAll();

$tot=(int)$pdo->query("SELECT COUNT(*) FROM notifications")->fetchColumn();
$unread=notify_unread();
$byType=[];foreach($pdo->query("SELECT type,COUNT(*) c FROM notifications GROUP BY type")as$r)$byType[$r['type']]=(int)$r['c'];
$types=['pesanan'=>'📦 Pesanan','bayar'=>'💳 Pembayaran','retur'=>'↩ Retur','ulasan'=>'⭐ Ulasan','stok'=>'📥 Stok','uang'=>'💰 Keuangan'];
$icon=['pesanan'=>'📦','bayar'=>'💳','retur'=>'↩','ulasan'=>'⭐','stok'=>'📥','uang'=>'💰'];

adm_head('Notifikasi','notifications');
?>
<div class=pagehead>
 <div><h2>Notifikasi</h2><p><b><?=number_format($unread,0,',','.')?></b> belum dibaca dari <b><?=number_format($tot,0,',','.')?></b> total · peristiwa masuk otomatis dari pesanan, pembayaran, retur, ulasan &amp; stok</p></div>
 <div class=pageacts>
  <?php if($unread)echo '<form method=post style="display:inline"><input type=hidden name=a value=readall><button class="btn line">✓ Tandai Semua Dibaca</button></form>';?>
  <button class="btn line" type=button onclick=window.print()>🖨 Cetak</button>
 </div>
</div>

<div class="ptabs">
 <a class="<?=($f==='semua'?'on':'')?>" href="?f=semua">Semua <small><?=$tot?></small></a>
 <a class="<?=($f==='unread'?'on':'')?>" href="?f=unread">Belum Dibaca <small><?=$unread?></small></a>
 <?php foreach($types as$k=>$label)if(isset($byType[$k])){?>
  <a class="<?=($f===$k?'on':'')?>" href="?f=<?=e($k)?>"><?=e($label)?> <small><?=$byType[$k]?></small></a>
 <?php }?>
</div>

<div class="card cardtable">
 <div class=cardh><h3><?=($f==='unread'?'Belum Dibaca':($f==='semua'?'Semua Notifikasi':($types[$f]??$f)))?></h3><span class=csub><?=number_format(count($rows),0,',','.')?> ditampilkan</span></div>
 <?php if(!$rows){echo "<p class=adempty>Tidak ada notifikasi pada kategori ini. Notifikasi baru muncul saat pelanggan membuat pesanan, membayar, mengajukan retur, menulis ulasan, atau saat stok menipis.</p>";}else{?>
 <ul class=notiflist>
  <?php foreach($rows as$n){
   $un=!(int)$n['is_read'];
   $ln=(string)$n['link'];if($ln!==''&&$ln[0]==='/')$ln=B.$ln;?>
  <li style="<?=($un?'background:#fbf8f4;':'')?>">
   <span class=nico><?=e($icon[$n['type']]??'🔔')?></span>
   <div style="flex:1;min-width:0">
    <b><?=e($n['title'])?> <?php if($un)echo '<span class="tag diproses" style="margin-left:6px">Baru</span>';?></b>
    <p><?=e($n['message'])?></p>
    <small class=csub><?=e(date('d M Y H:i',strtotime($n['created'])))?></small>
   </div>
   <div class="nowrap" style="text-align:right">
    <?php if($ln)echo '<a class="mini line" href="'.e($ln).'">Buka</a>';?>
    <?php if(!$un)echo '<form method=post class=inl style="display:inline"><input type=hidden name=id value='.(int)$n['id'].'><button class="mini line" name=a value=unread title="Tandai belum dibaca">↺ Belum dibaca</button></form>';
          else echo '<form method=post class=inl style="display:inline"><input type=hidden name=id value='.(int)$n['id'].'><button class="mini line" name=a value=read>✓ Dibaca</button></form>';?>
    <form method=post class=inl style="display:inline" onsubmit="return confirm('Hapus notifikasi ini?')">
     <input type=hidden name=id value=<?=e($n['id'])?>><button class="mini danger" name=a value=del>Hapus</button></form>
   </div>
  </li>
  <?php }?>
 </ul>
 <p class=adnote>Notifikasi dihasilkan oleh aktivitas nyata (pesanan &amp; pembayaran pelanggan, pengajuan retur, ulasan, pergerakan stok) — bukan dibuat manual. Klik <b>Buka</b> untuk langsung menuju halaman terkait.</p>
 <?php }?>
</div>

<?php if($tot>0){?>
<div class=card>
 <div class=cardh><h3>Bersih-bersih</h3></div>
 <div class=inlineform">
  <form method=post style="display:inline"><button class="btn line" name=a value=delread onclick="return confirm('Hapus semua notifikasi yang sudah dibaca?')">Hapus Semua yang Sudah Dibaca</button></form>
  <form method=post style="display:inline" onsubmit="return confirm('Hapus SEMUA notifikasi?')"><button class="btn danger" name=a value=del >Hapus Semua Notifikasi</button></form>
 </div>
</div>
<?php }?>
<script src="<?=B?>/assets/admin.js"></script>
<?php adm_foot();
