<?php require 'config.php';
if(user()){header('Location: index.php');exit;}
$old=['name'=>'','email'=>'','phone'=>''];
if($_SERVER['REQUEST_METHOD']=='POST'){
 $old=['name'=>trim((string)($_POST['name']??'')),'email'=>trim((string)($_POST['email']??'')),
       'phone'=>trim((string)($_POST['phone']??''))];
 $pw=(string)($_POST['password']??'');$rep=(string)($_POST['rep']??'');
 $err=null;
 if(mb_strlen($old['name'])<3)$err='Nama lengkap minimal 3 karakter.';
 elseif(mb_strlen($old['name'])>100)$err='Nama lengkap maksimal 100 karakter.';
 elseif(!filter_var($old['email'],FILTER_VALIDATE_EMAIL))$err='Format email tidak valid, contoh: nama@email.com.';
 elseif($old['phone']!==''&&strlen(preg_replace('/[^0-9]/','',$old['phone']))<8)$err='Nomor telepon minimal 8 digit (atau dikosongkan).';
 elseif(strlen($pw)<6)$err='Password minimal 6 karakter.';
 elseif($pw!==$rep)$err='Konfirmasi password tidak sama.';
 if(!$err){
  $s=$pdo->prepare("SELECT id FROM users WHERE email=?");$s->execute([$old['email']]);
  if($s->fetch())$err='Email sudah terdaftar. Silakan masuk atau gunakan email lain.';
 }
 if($err){flash($err,'err');}
 else{
  try{
   $pdo->prepare("INSERT INTO users(name,email,password,phone,role) VALUES(?,?,?,?, 'customer')")
       ->execute([$old['name'],$old['email'],password_hash($pw,PASSWORD_DEFAULT),$old['phone']]);
   flash('Registrasi berhasil! Silakan masuk dengan akun baru Anda.');
   header('Location: auth.php');exit;
  }catch(Exception $x){flash('Email sudah terdaftar. Silakan masuk.','err');}
 }
}

shop_head('Daftar Akun');?>
<div class=authwrap>
<form method=post class="card aform" data-loading>
 <?=auth_brand()?>
 <h2>Daftar Akun</h2>
 <p class=asub>Sudah punya akun? <a class=alink href=auth.php>Masuk di sini</a></p>
 <label>Nama lengkap<input name=name value="<?=e($old['name'])?>" placeholder="Nama Anda" maxlength=100 required autofocus></label>
 <label>Email<input name=email type=email value="<?=e($old['email'])?>" placeholder="nama@email.com" maxlength=100 required></label>
 <label>Nomor telepon / WhatsApp <small>(opsional)</small><input name=phone value="<?=e($old['phone'])?>" placeholder="0812xxxxxxx" maxlength=20></label>
 <label>Password<span class=pww><input name=password type=password placeholder="Minimal 6 karakter" minlength=6 autocomplete=new-password required><button type=button class=pwtog aria-label="Tampilkan password" title="Tampilkan password"><svg class=i-on viewBox="0 0 24 24" fill=none stroke=currentColor stroke-width=2 stroke-linecap=round stroke-linejoin=round aria-hidden=true><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><svg class=i-off viewBox="0 0 24 24" fill=none stroke=currentColor stroke-width=2 stroke-linecap=round stroke-linejoin=round aria-hidden=true><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg></button></span></label>
 <label>Ulangi password<span class=pww><input name=rep type=password placeholder="Ulangi password" minlength=6 autocomplete=new-password required><button type=button class=pwtog aria-label="Tampilkan password" title="Tampilkan password"><svg class=i-on viewBox="0 0 24 24" fill=none stroke=currentColor stroke-width=2 stroke-linecap=round stroke-linejoin=round aria-hidden=true><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><svg class=i-off viewBox="0 0 24 24" fill=none stroke=currentColor stroke-width=2 stroke-linecap=round stroke-linejoin=round aria-hidden=true><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg></button></span></label>
 <button class="btn full">Daftar Sekarang</button>
 <p class=aalt>Password minimal 6 karakter. Setelah mendaftar Anda akan diarahkan ke halaman masuk.</p>
</form>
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
