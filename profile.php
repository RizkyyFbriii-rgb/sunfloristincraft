<?php require 'config.php';
$u=user();
if(!$u||$u['role']!='customer'){flash('Silakan masuk terlebih dahulu untuk melihat profil.','err');header('Location: '.B.'/auth.php');exit;}
$uid=(int)$u['id'];

if($_SERVER['REQUEST_METHOD']=='POST'){
 $act=(string)($_POST['act']??'');
 $back='profile.php';

 if($act==='prof'){
  $name=trim($_POST['name']??'');$email=trim($_POST['email']??'');$phone=trim($_POST['phone']??'');
  $err=null;
  if(mb_strlen($name)<3)$err='Nama lengkap minimal 3 karakter.';
  elseif(mb_strlen($name)>100)$err='Nama lengkap maksimal 100 karakter.';
  elseif(!filter_var($email,FILTER_VALIDATE_EMAIL))$err='Format email tidak valid.';
  elseif($phone!==''&&strlen(preg_replace('/[^0-9]/','',$phone))<8)$err='Nomor telepon minimal 8 digit.';
  if(!$err){$s=$pdo->prepare("SELECT id FROM users WHERE email=? AND id<>?");$s->execute([$email,$uid]);if($s->fetch())$err='Email tersebut sudah dipakai akun lain.';}
  if($err){flash($err,'err');header('Location: '.$back);exit;}
  $pdo->prepare("UPDATE users SET name=?,email=?,phone=? WHERE id=?")->execute([$name,$email,$phone,$uid]);
  $_SESSION['u']['name']=$name;$_SESSION['u']['email']=$email;$_SESSION['u']['phone']=$phone;
  flash('Profil berhasil diperbarui.');header('Location: '.$back);exit;
 }

 if($act==='ava'){
  $f=$_FILES['avatar']??null;
  if(!$f||($f['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE){flash('Pilih foto terlebih dahulu.','err');header('Location: '.$back);exit;}
  if($f['error']!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])){flash('Unggah foto gagal, silakan coba lagi.','err');header('Location: '.$back);exit;}
  if((int)$f['size']<1||(int)$f['size']>2*1024*1024){flash('Ukuran foto maksimal 2 MB.','err');header('Location: '.$back);exit;}
  $ext=strtolower(pathinfo($f['name']??'',PATHINFO_EXTENSION));
  if(!in_array($ext,['jpg','jpeg','png','webp'],true)){flash('Format foto harus JPG, JPEG, PNG, atau WebP.','err');header('Location: '.$back);exit;}
  $info=@getimagesize($f['tmp_name']);                       /* pastikan isinya benar-benar gambar */
  $map=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
  if(!$info||!isset($map[$info['mime']])){flash('File tersebut bukan gambar yang valid (JPG, JPEG, PNG, atau WebP).','err');header('Location: '.$back);exit;}
  $dir=__DIR__.'/uploads';
  if(!is_dir($dir))@mkdir($dir,0775,true);
  $name='ava_'.$uid.'_'.bin2hex(random_bytes(8)).'.'.$map[$info['mime']];   /* nama unik & aman */
  if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name)){flash('Gagal menyimpan foto ke server.','err');header('Location: '.$back);exit;}
  $cur=$pdo->prepare("SELECT avatar FROM users WHERE id=? AND role='customer'");$cur->execute([$uid]);$cur=(string)($cur->fetchColumn()?:'');
  $pdo->prepare("UPDATE users SET avatar=? WHERE id=?")->execute([$name,$uid]);   /* hanya akun sendiri */
  $_SESSION['u']['avatar']=$name;
  if($cur!==''&&str_starts_with(basename($cur),'ava_'))@unlink($dir.'/'.basename($cur));  /* hapus foto lama, jangan gambar produk */
  flash('Foto profil berhasil diperbarui.');header('Location: '.$back);exit;
 }

 if($act==='avadel'){
  $cur=$pdo->prepare("SELECT avatar FROM users WHERE id=? AND role='customer'");$cur->execute([$uid]);$cur=(string)($cur->fetchColumn()?:'');
  $pdo->prepare("UPDATE users SET avatar=NULL WHERE id=?")->execute([$uid]);
  $_SESSION['u']['avatar']=null;
  if($cur!==''&&str_starts_with(basename($cur),'ava_'))@unlink(__DIR__.'/uploads/'.basename($cur));
  flash('Foto profil dihapus. Avatar default digunakan kembali.');header('Location: '.$back);exit;
 }

 if($act==='pass'){
  $cur=(string)($_POST['cur']??'');$nw=(string)($_POST['new']??'');$rep=(string)($_POST['rep']??'');
  $err=null;
  if($cur===''||$nw==='')$err='Password lama dan password baru wajib diisi.';
  elseif(!password_verify($cur,$u['password']))$err='Password lama tidak sesuai.';
  elseif(strlen($nw)<6)$err='Password baru minimal 6 karakter.';
  elseif($nw!==$rep)$err='Konfirmasi password baru tidak sama.';
  if($err){flash($err,'err');header('Location: '.$back);exit;}
  $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([password_hash($nw,PASSWORD_DEFAULT),$uid]);
  flash('Password berhasil diubah. Gunakan password baru saat masuk berikutnya.');header('Location: '.$back);exit;
 }

 if($act==='addr'){
  $aid=(int)($_POST['id']??0);
  $v=co_addr_input($_POST);
  if($v['err']){flash($v['err'],'err');header('Location: profile.php'.($aid?'&edit='.$aid:'&add=1'));exit;}
  $new=co_addr_save($pdo,$uid,$aid,$v['d']);
  if(!$new){flash('Alamat tidak ditemukan.','err');header('Location: profile.php');exit;}
  if(!empty($_POST['def']))co_addr_default($pdo,$uid,$new);
  flash($aid?'Alamat berhasil diperbarui.':'Alamat berhasil ditambahkan.');header('Location: '.$back);exit;
 }
 if($act==='adel'){
  co_addr_delete($pdo,$uid,(int)($_POST['id']??0));
  flash('Alamat dihapus.');header('Location: '.$back);exit;
 }
 if($act==='adef'){
  co_addr_default($pdo,$uid,(int)($_POST['id']??0));
  flash('Alamat dijadikan alamat utama.');header('Location: '.$back);exit;
 }
 header('Location: '.$back);exit;
}

/* data tampilan */
$me=$pdo->prepare("SELECT * FROM users WHERE id=? AND role='customer'");$me->execute([$uid]);$me=$me->fetch()?:$u;
$addrs=co_addresses($pdo,$uid);
$editA=null;foreach($addrs as $a)if((int)$a['id']===(int)($_GET['edit']??0))$editA=$a;
if(isset($_GET['add']))$editA=null;
$showAdd=isset($_GET['add'])||(!$addrs&&!$editA);
$st=$pdo->prepare("SELECT COUNT(*) c,COALESCE(SUM(total),0) s FROM orders WHERE user_id=? AND status<>'dibatalkan'");$st->execute([$uid]);$st=$st->fetch();

shop_head('Profil');?>
<div class=co-title><h2>Profil Saya</h2><span class="co-note" style="margin:0">Kelola data diri dan alamat pengiriman Anda</span></div>

<div class="succ-grid" style="margin-bottom:16px">
 <div class=sc><small>Total Pesanan</small><b><?=(int)$st['c']?> pesanan</b></div>
 <div class=sc><small>Total Belanja</small><b class=pink><?=rp($st['s'])?></b></div>
 <div class=sc><small>Alamat Tersimpan</small><b><?=count($addrs)?> alamat</b></div>
 <div class=sc><small>Member Sejak</small><b><?=e(date('d M Y',strtotime($me['created']??'now')))?></b></div>
</div>

<div class=co-grid>
 <div class=co-main>

  <div class="co-sec">
   <div class=co-h><h3>Foto Profil</h3></div>
   <div class=ava-row>
    <div class=ava-wrap>
     <?=avatar_html($me,'ava-lg')?>
     <label class=ava-cam for=avaFile title="Pilih foto baru" aria-label="Ubah foto profil">📷</label>
    </div>
    <div class=ava-meta>
     <b class=ava-name><?=e($me['name'])?></b>
     <p class=ava-hint>Foto tampil di profil, navbar, dan ulasan Anda. Format JPG, JPEG, PNG, atau WebP — maksimal 2 MB.</p>
     <form method=post enctype="multipart/form-data" data-loading>
      <input type=hidden name=act value=ava>
      <input type=file id=avaFile name=avatar accept="image/jpeg,image/png,image/webp" hidden>
      <span class=afbtn style="margin-top:0">
       <label class="btn line ava-pick" for=avaFile>📷 Ubah Foto</label>
       <button type=submit class="btn ava-save" id=avaSave hidden>Simpan Foto</button>
      </span>
     </form>
     <?php if(avatar_file($me['avatar']??'')){?>
     <form method=post style="display:inline-block;margin-left:8px">
      <input type=hidden name=act value=avadel>
      <button type=submit class="btn line dl" data-confirm="Hapus foto profil Anda?" data-text="Avatar default dengan inisial nama akan digunakan kembali." data-icon="🗑️" data-cls="danger">Hapus Foto</button>
     </form>
     <?php }?>
    </div>
   </div>
  </div>

  <div class="co-sec">
   <div class=co-h><h3>Informasi Akun</h3><a class=lnk href="<?=B?>/account.php">Riwayat Pesanan</a></div>
   <form method=post data-loading>
    <input type=hidden name=act value=prof>
    <div class=two>
     <label>Nama lengkap<input name=name value="<?=e($me['name'])?>" maxlength=100 required></label>
     <label>Email<input name=email type=email value="<?=e($me['email'])?>" maxlength=100 required></label>
    </div>
    <div class=two>
     <label>Nomor telepon / WhatsApp<input name=phone value="<?=e($me['phone']??'')?>" maxlength=20 placeholder="0812xxxxxxx"></label>
     <label>Alamat email login<input value="<?=e($me['email'])?>" disabled style="background:#f7f5fa;color:#8a8099"></label>
    </div>
    <div class=afbtn><button class="btn">Simpan Perubahan</button>
     <a class="btn line" href="<?=B?>/auth.php?out=1">Keluar dari Akun</a></div>
   </form>
  </div>

  <div class="co-sec">
   <div class=co-h><h3>Ubah Password</h3></div>
   <form method=post data-loading>
    <input type=hidden name=act value=pass>
    <label>Password lama<input name=cur type=password autocomplete=current-password required></label>
    <div class=two>
     <label>Password baru <small>(minimal 6 karakter)</small><input name=new type=password autocomplete=new-password minlength=6 required></label>
     <label>Ulangi password baru<input name=rep type=password autocomplete=new-password minlength=6 required></label>
    </div>
    <div class=afbtn><button class="btn alt">Ubah Password</button></div>
   </form>
  </div>

  <div class="co-sec" id=alamat>
   <div class=co-h><h3>Alamat Pengiriman</h3>
    <?php if(!$editA)echo "<a class=lnk href=\"".B."/profile.php?add=1\">+ Tambah Alamat</a>"?></div>

   <?php if($editA){?>
    <div class=afm><h4>Ubah Alamat — <?=e($editA['label'])?></h4>
     <form method=post data-loading>
      <input type=hidden name=act value=addr><input type=hidden name=id value="<?=$editA['id']?>">
      <div class=two><label>Label alamat<input name=label value="<?=e($editA['label'])?>" maxlength=40 placeholder="Rumah, Kantor..."></label>
       <label>Nomor telepon<input name=phone value="<?=e($editA['phone'])?>" maxlength=30 placeholder="0812xxxxxxx" required></label></div>
      <label>Nama penerima<input name=recipient value="<?=e($editA['recipient'])?>" maxlength=100 required></label>
      <label>Alamat lengkap<textarea name=address rows=3 maxlength=250 required><?=e($editA['address'])?></textarea></label>
      <div class=two><label>Kota / Kabupaten<input name=city value="<?=e($editA['city'])?>" maxlength=80 placeholder="Depok"></label>
       <label>Kode pos<input name=postal value="<?=e($editA['postal'])?>" maxlength=12 placeholder="16411"></label></div>
      <div class=afbtn><button class="btn">Simpan Alamat</button>
       <a class="btn line" href="<?=B?>/profile.php" style="text-align:center">Batal</a></div>
     </form>
    </div>
   <?php }?>

   <?php if($showAdd){?>
    <div id=afm class=afm><h4>Tambah Alamat Baru</h4>
     <form method=post data-loading>
      <input type=hidden name=act value=addr><input type=hidden name=id value=0>
      <div class=two><label>Label alamat<input name=label value="Rumah" maxlength=40 placeholder="Rumah, Kantor, Kos..."></label>
       <label>Nomor telepon<input name=phone value="<?=e($me['phone']??'')?>" maxlength=30 placeholder="0812xxxxxxx"></label></div>
      <label>Nama penerima<input name=recipient value="<?=e($me['name'])?>" maxlength=100></label>
      <label>Alamat lengkap<textarea name=address rows=3 maxlength=250 placeholder="Nama jalan, nomor rumah, RT/RW, kelurahan"></textarea></label>
      <div class=two><label>Kota / Kabupaten<input name=city maxlength=80 placeholder="Depok"></label>
       <label>Kode pos<input name=postal maxlength=12 placeholder="16411"></label></div>
      <label class=frow style="justify-content:flex-start"><input type=checkbox name=def value=1> <span style="font-size:13px">Jadikan alamat utama</span></label>
      <div class=afbtn><button class="btn">Simpan Alamat</button>
       <?php if($addrs)echo "<a class='btn line' href='".B."/profile.php'>Batal</a>";?></div>
     </form>
    </div>
   <?php }?>

   <?php if(!$addrs){?>
    <div class="empty"><span class=big><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width:40px;height:40px;color:var(--pink-d)"><path d="M12 21s7-5.7 7-11a7 7 0 1 0-14 0c0 5.3 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/></svg></span><b>Belum ada alamat tersimpan</b>
     <p>Tambahkan alamat agar proses checkout lebih cepat — nama dan telepon akan otomatis terisi dari profil.</p></div>
   <?php }else{ foreach($addrs as $a){?>
    <div class="addr <?=((int)$a['is_default'])?'sel':''?>">
     <div class=ab>
      <div class=anm><?=e($a['recipient'])?></div>
      <div class=aph><i class=ai>☎</i><span><?=e($a['phone'])?></span></div>
      <div class=asep></div>
      <div class=atl><i class=ai>📍</i><span><?=nl2br(e(co_addr_mini($a)))?></span></div>
      <div class=afoot>
       <span class=abadges>
        <span class=alab><?=e($a['label'])?></span>
        <?php if((int)$a['is_default'])echo "<span class=adef>Utama</span>"?>
       </span>
       <span class=aact>
        <a class="btn line" href="<?=B?>/profile.php?edit=<?=$a['id']?>">Ubah</a>
        <?php if(!(int)$a['is_default']){?>
        <form method=post style="display:inline"><input type=hidden name=act value=adef><input type=hidden name=id value="<?=$a['id']?>">
         <button type=submit class="btn line">Jadikan Utama</button></form>
        <?php }?>
        <form method=post style="display:inline">
         <input type=hidden name=act value=adel><input type=hidden name=id value="<?=$a['id']?>">
         <button type=submit class="btn line dl" data-confirm="Hapus alamat ini?" data-text="<?=e($a['recipient'].' — '.co_addr_mini($a))?>" data-icon="🗑️" data-cls="danger">Hapus</button></form>
       </span>
      </div>
     </div>
    </div>
   <?php }}?>
  </div>

 </div>

 <aside class=co-side>
  <div class=sum>
   <h3>Pengaturan Akun</h3>
   <div class=kv><span>Nama</span><span><?=e($me['name'])?></span></div>
   <div class=kv><span>Email login</span><span style="font-size:12.5px"><?=e($me['email'])?></span></div>
   <div class=kv><span>Telepon</span><span><?=e($me['phone']?:'—')?></span></div>
   <div class=kv><span>Peran</span><span>Pelanggan</span></div>
   <div class=kv><span>Bergabung</span><span style="font-size:12.5px"><?=e($me['created']??'—')?></span></div>
   <div class=safety><div><b>Data Anda aman.</b> Profil dan alamat hanya dapat diubah dari akun ini.</div></div>
   <div class=acts-bar>
    <a class="btn" href="<?=B?>/account.php">Lihat Riwayat Pesanan</a>
    <a class="btn line" href="<?=B?>/index.php#katalog">Lanjut Belanja</a>
   </div>
  </div>
 </aside>
</div>
<script>
/* Preview foto profil sebelum disimpan (tanpa file JS baru — inline di halaman ini) */
(function(){
 var f=document.getElementById('avaFile'),s=document.getElementById('avaSave'),w=document.querySelector('.ava-wrap .ava-lg');
 if(!f||!w)return;
 f.addEventListener('change',function(){
  var file=this.files&&this.files[0];if(!file)return;
  if(['image/jpeg','image/png','image/webp'].indexOf(file.type)<0){alert('Format foto harus JPG, JPEG, PNG, atau WebP.');this.value='';return;}
  if(file.size>2*1024*1024){alert('Ukuran foto maksimal 2 MB.');this.value='';s.hidden=true;return;}
  var old=w.querySelector('img');if(old)old.remove();
  w.classList.remove('ini');w.textContent='';
  var img=document.createElement('img');img.alt='Preview foto profil';
  img.src=URL.createObjectURL(file);w.appendChild(img);
  s.hidden=false;
 });
})();
</script>
<?php shop_foot();
