<?php require 'config.php';
if(isset($_GET['out'])){
 $cu=user();
 if($cu)try{$pdo->prepare("UPDATE users SET remember=NULL WHERE id=?")->execute([(int)$cu['id']]);}catch(Throwable $e){}
 if(isset($_COOKIE['sfc_r']))setcookie('sfc_r','',time()-3600,'/');
 session_destroy();header('Location: index.php');exit;
}

/* mode tampilan: login | forgot | reset */
$resetTok=preg_replace('/[^a-f0-9]/','',(string)($_GET['reset']??''));
$view='login';
if($resetTok!=='')$view='reset';
elseif(($_GET['mode']??'')==='forgot')$view='forgot';

if($_SERVER['REQUEST_METHOD']=='POST'){
 $act=(string)($_POST['act']??'login');

 if($act==='login'){
  $em=trim((string)($_POST['email']??''));$pw=(string)($_POST['password']??'');
  $err=null;
  if($em==='')$err='Email wajib diisi.';
  elseif(!filter_var($em,FILTER_VALIDATE_EMAIL))$err='Format email tidak valid, contoh: nama@email.com.';
  elseif($pw==='')$err='Password wajib diisi.';
  if(!$err){
   $s=$pdo->prepare("SELECT * FROM users WHERE email=?");$s->execute([$em]);$u=$s->fetch();
   if(!$u||!password_verify($pw,$u['password']))$err='Email atau password salah. Periksa kembali atau buat akun baru.';
  }
  if($err){flash($err,'err');header('Location: auth.php');exit;}
  $_SESSION['u']=$u;
  if(!empty($_POST['remember'])){
   $tok=bin2hex(random_bytes(24));
   try{$pdo->prepare("UPDATE users SET remember=? WHERE id=?")->execute([$tok,(int)$u['id']]);}catch(Throwable $e){}
   $sec=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?1:0;
   setcookie('sfc_r',$tok,time()+2592000,'/','',$sec,true);
  }else{
   try{$pdo->prepare("UPDATE users SET remember=NULL WHERE id=?")->execute([(int)$u['id']]);}catch(Throwable $e){}
   if(isset($_COOKIE['sfc_r']))setcookie('sfc_r','',time()-3600,'/');
  }
  $n=$_SESSION['next']??null;unset($_SESSION['next']);
  $ok=($u['role']=='admin'?'admin/':'index.php');
  if(is_string($n)&&$n!==''&&strpos($n,B.'/')===0&&$u['role']!=='admin')$ok=$n;
  header('Location: '.$ok);exit;
 }

 if($act==='forgot'){
  $em=trim((string)($_POST['email']??''));
  if(!filter_var($em,FILTER_VALIDATE_EMAIL)){flash('Format email tidak valid, contoh: nama@email.com.','err');header('Location: auth.php?mode=forgot');exit;}
  $s=$pdo->prepare("SELECT id FROM users WHERE email=? AND role='customer'");$s->execute([$em]);$row=$s->fetch();
  $sent=false;
  if($row){
   $tok=bin2hex(random_bytes(16));
   try{$pdo->prepare("UPDATE users SET reset_token=?,reset_exp=? WHERE id=?")->execute([$tok,date('Y-m-d H:i:s',time()+3600),(int)$row['id']]);}catch(Throwable $e){}
   $link=B."/auth.php?reset=$tok";
   $body="Permintaan pengaturan ulang password akun Sunfloristincraft.\n\nBuka tautan berikut dalam 1 jam: $link\n\nJika Anda tidak meminta ini, abaikan email ini.";
   $sent=(bool)@mail($em,'Atur Ulang Password Sunfloristincraft',$body,"From: Sunfloristincraft <sunfloristincraft@gmail.com>\r\nContent-Type: text/plain; charset=utf-8");
  }
  if($sent)flash('Jika email terdaftar, tautan pengaturan ulang password sudah dikirim. Periksa kotak masuk Anda (berlaku 1 jam).');
  elseif($row)flash('Email terdaftar, tetapi layanan email server ini belum aktif sehingga tautan tidak dapat dikirim otomatis. Silakan hubungi WhatsApp 0852 2160 4934 dengan menyebut email Anda untuk pengaturan ulang password.','err');
  else flash('Jika email terdaftar, tautan pengaturan ulang password sudah dikirim. Periksa kotak masuk Anda (berlaku 1 jam).');
  header('Location: auth.php');exit;
 }

 if($act==='reset'){
  $tok=preg_replace('/[^a-f0-9]/','',(string)($_POST['token']??''));
  $nw=(string)($_POST['new']??'');$rep=(string)($_POST['rep']??'');
  $s=$pdo->prepare("SELECT id FROM users WHERE reset_token=? AND reset_exp>NOW()");$s->execute([$tok]);$row=$s->fetch();
  if(!$row){flash('Tautan pengaturan ulang tidak valid atau sudah kedaluwarsa. Minta tautan baru.','err');header('Location: auth.php?mode=forgot');exit;}
  if(strlen($nw)<6){flash('Password baru minimal 6 karakter.','err');header('Location: auth.php?reset='.$tok);exit;}
  if($nw!==$rep){flash('Konfirmasi password baru tidak sama.','err');header('Location: auth.php?reset='.$tok);exit;}
  $pdo->prepare("UPDATE users SET password=?,reset_token=NULL,reset_exp=NULL WHERE id=?")->execute([password_hash($nw,PASSWORD_DEFAULT),(int)$row['id']]);
  flash('Password berhasil diatur ulang. Silakan masuk dengan password baru Anda.');
  header('Location: auth.php');exit;
 }
 header('Location: auth.php');exit;
}

shop_head('Masuk');?>
<div class=authwrap>

<?php if($view==='reset'){?>
 <?=back_btn('auth.php','Kembali ke halaman masuk')?>
 <form method=post class="card aform" data-loading>
  <input type=hidden name=act value=reset>
  <input type=hidden name=token value="<?=e($resetTok)?>">
  <?=auth_brand()?>
  <h2>Atur Password Baru</h2>
  <p class=asub>Masukkan password baru untuk akun Anda. Tautan ini berlaku 1 jam.</p>
  <label>Password baru<span class=pww><input name=new type=password autocomplete=new-password minlength=6 required placeholder="Minimal 6 karakter"><button type=button class=pwtog aria-label="Tampilkan password" title="Tampilkan password"><svg class=i-on viewBox="0 0 24 24" fill=none stroke=currentColor stroke-width=2 stroke-linecap=round stroke-linejoin=round aria-hidden=true><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><svg class=i-off viewBox="0 0 24 24" fill=none stroke=currentColor stroke-width=2 stroke-linecap=round stroke-linejoin=round aria-hidden=true><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg></button></span></label>
  <label>Ulangi password baru<span class=pww><input name=rep type=password autocomplete=new-password minlength=6 required placeholder="Ulangi password baru"><button type=button class=pwtog aria-label="Tampilkan password" title="Tampilkan password"><svg class=i-on viewBox="0 0 24 24" fill=none stroke=currentColor stroke-width=2 stroke-linecap=round stroke-linejoin=round aria-hidden=true><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><svg class=i-off viewBox="0 0 24 24" fill=none stroke=currentColor stroke-width=2 stroke-linecap=round stroke-linejoin=round aria-hidden=true><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg></button></span></label>
  <button class="btn full">Simpan Password Baru</button>
 </form>

<?php }elseif($view==='forgot'){?>
 <form method=post class="card aform" data-loading>
  <input type=hidden name=act value=forgot>
  <?=auth_brand()?>
  <h2>Lupa Password?</h2>
  <p class=asub>Masukkan email akun Anda. Kami akan mengirim tautan pengaturan ulang password (berlaku 1 jam).</p>
  <label>Email<input name=email type=email placeholder="nama@email.com" required autofocus></label>
  <button class="btn full">Kirim Tautan Reset</button>
  <p class=aalt>Sudah ingat password? <a class=alink href=auth.php>Masuk di sini</a> · Belum punya akun? <a class=alink href=register.php>Daftar</a></p>
 </form>

<?php }else{?>
 <form method=post class="card aform" data-loading>
  <?=auth_brand()?>
  <h2>Masuk</h2>
  <p class=asub>Belum punya akun? <a class=alink href=register.php>Daftar sekarang</a></p>
  <label>Email<input name=email type=email placeholder="nama@email.com" autocomplete=email required autofocus></label>
  <label>Password<span class=pww><input name=password type=password placeholder="Password Anda" autocomplete=current-password required><button type=button class=pwtog aria-label="Tampilkan password" title="Tampilkan password"><svg class=i-on viewBox="0 0 24 24" fill=none stroke=currentColor stroke-width=2 stroke-linecap=round stroke-linejoin=round aria-hidden=true><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><svg class=i-off viewBox="0 0 24 24" fill=none stroke=currentColor stroke-width=2 stroke-linecap=round stroke-linejoin=round aria-hidden=true><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg></button></span></label>
  <div class=alogrow>
   <label class=acheck><input type=checkbox name=remember value=1> <span>Ingat saya di perangkat ini</span></label>
   <a class=alink href="auth.php?mode=forgot">Lupa password?</a>
  </div>
  <button class="btn full">Masuk</button>
  <p class=aalt>Dengan masuk, Anda dapat langsung melanjutkan belanja dan checkout dari keranjang.</p>
 </form>
<?php }?>
</div>
<script>
/* Tombol lihat/sembunyi password — delegasi, berlaku untuk semua field
   .pwtog di halaman ini (masuk / atur ulang password / daftar). */
document.addEventListener('click',function(e){
 var b=e.target.closest('.pwtog');if(!b)return;
 var i=b.parentNode.querySelector('input');if(!i)return;
 var s=i.type==='password';
 i.type=s?'text':'password';
 b.classList.toggle('on',s);            /* CSS bertukar ikon mata ↔ mata tercoret */
 b.title=s?'Sembunyikan password':'Tampilkan password';
 b.setAttribute('aria-label',b.title);
});
</script>
<?php shop_foot();
