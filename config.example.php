<?php
date_default_timezone_set('Asia/Jakarta'); /* sinkron dengan zona MySQL (NOW()) */
session_start();
/* ============================================================
   config.example.php — VERSI CONTOH untuk repositori GitHub
   ------------------------------------------------------------
   Salinan config.php dengan kredensial DIGANTI placeholder.
   Cara pakai: salin file ini menjadi config.php lalu isi
   kredensial database Anda sendiri.
   (config.php masuk .gitignore sehingga TIDAK ikut terpublikasi.)
   ============================================================
   Koneksi database dengan deteksi lingkungan otomatis berdasarkan hostname.
   - localhost / 127.0.0.1 / ::1 / IP lokal  -> MySQL lokal (XAMPP/dll)
   - domain hosting                           -> MySQL hosting Anda
   Kredensial hosting tidak pernah ditampilkan ke halaman/layar. */
$__h=strtolower((string)($_SERVER['HTTP_HOST']??($_SERVER['SERVER_NAME']??'')));
if($__h!==''&&$__h[0]==='['){ /* [::1]:8080 -> ::1 */ $__p=strpos($__h,']');$__h=($__p!==false)?substr($__h,1,$__p-1):$__h; }
elseif(substr_count($__h,':')===1){ $__h=(string)preg_replace('/:\d+$/','',$__h); } /* localhost:8080 -> localhost */
$__local=$__h===''||$__h==='localhost'||$__h==='127.0.0.1'||$__h==='::1'
  ||substr($__h,-10)==='.localhost'
  ||filter_var($__h,FILTER_VALIDATE_IP)!==false&&filter_var($__h,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)===false;
if($__local){
 /* ISI SENDIRI — contoh untuk pengembangan lokal */
 $dsn='mysql:host=localhost;dbname=bunga_erp;charset=utf8mb4';$dbu='USER_LOKAL_ANDA';$dbp='PASSWORD_LOKAL_ANDA';
}else{
 /* ISI SENDIRI — contoh untuk hosting produksi */
 $dsn='mysql:host=HOST_DATABASE_ANDA;port=3306;dbname=NAMA_DATABASE_ANDA;charset=utf8mb4';$dbu='USER_DATABASE_ANDA';$dbp='PASSWORD_DATABASE_ANDA';
}
$pdo=new PDO($dsn,$dbu,$dbp,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
unset($__h,$__local,$dsn,$dbu,$dbp);
$d=rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/');
define('B',substr($d,-6)=='/admin'?substr($d,0,-6):$d);
function e($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function rp($n){return 'Rp '.number_format($n,0,',','.');}
function flash($m=null,$t='ok'){if($m){$_SESSION['f']=['m'=>(string)$m,'t'=>$t];return;}$f=$_SESSION['f']??null;unset($_SESSION['f']);if(!$f)return '';if(is_string($f))$f=['m'=>$f,'t'=>'ok'];$ok=($f['t']??'ok')=='ok';return "<div class='flash ".($ok?'':'err')."'>".($ok?'✔':'✖')." ".e($f['m'])."</div>";}
function user(){return $_SESSION['u']??null;}
 function need($admin=false){$u=user();if(!$u||($admin&&$u['role']!='admin')){flash('Silakan masuk terlebih dahulu untuk melanjutkan.','err');header('Location: '.B.'/auth.php');exit;}}
 function img($p,$alt=''){
  $f=$p&&is_file(__DIR__.'/uploads/'.basename($p));
  if($f)return "<img src='".B."/uploads/".e(basename($p))."' alt='".e($alt)."'>";
  /* Placeholder rapi & profesional (bukan emoji): bunga outline lembut di kotak bertekstur halus */
  $lb=$alt!==''?$alt:'Foto belum tersedia';
  return "<div class=ph role=img aria-label='".e($lb)."'>"
    ."<svg class=phic viewBox='0 0 64 64' fill='none' stroke='#d9a0b4' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>"
    ."<ellipse cx='32' cy='17' rx='6.5' ry='9'/>"
    ."<ellipse cx='32' cy='17' rx='6.5' ry='9' transform='rotate(72 32 28)'/>"
    ."<ellipse cx='32' cy='17' rx='6.5' ry='9' transform='rotate(144 32 28)'/>"
    ."<ellipse cx='32' cy='17' rx='6.5' ry='9' transform='rotate(216 32 28)'/>"
    ."<ellipse cx='32' cy='17' rx='6.5' ry='9' transform='rotate(288 32 28)'/>"
    ."<circle cx='32' cy='28' r='4.5' fill='#f7dfe8' stroke='#d9a0b4'/>"
    ."<path d='M32 36v16'/>"
    ."<path d='M32 45c-5.5 0-8.5-2.8-9.5-6.8 4.8-1 8.6.6 9.5 4.4'/>"
    ."<path d='M32 50c4.8 0 7.5-2.4 8.4-5.9-4.2-.9-7.5.5-8.4 3.8'/>"
    ."</svg></div>";
 }
 function card($p,$rv=null,$cat=''){
  $o=(int)$p['stock']<=0;$nm=e($p['name']);
  $badge=$o?"<span class=pstok>Stok Habis</span>":'';
  $chip=$cat?"<span class=pchip>".e($cat).'</span>':'';
  $btn=$o?'Stok Habis':'<i class=pplus aria-hidden=true>+</i> Tambah ke Keranjang';
  return "<div class=pcard><a class=plink href='".B."/product.php?id={$p['id']}'>"
   ."<span class=pmedia>".img($p['image'],$nm).$badge."</span>"
   ."<span class=pbody><span class=pnm>$nm</span>".rating_line($rv)
   ."<b class=pprice>".rp($p['price'])."</b>$chip</span></a>"
   ."<form method=post><input type=hidden name=quick value=1><input type=hidden name=id value={$p['id']}>"
   ."<button class=\"btn pbtn\" ".($o?'disabled':'').">".$btn."</button></form></div>";
 }
 function evlink($f){if(!$f)return '—';$u=B.'/uploads/'.e(basename($f));$v=in_array(strtolower(pathinfo($f,PATHINFO_EXTENSION)),['mp4','webm','mov','avi','mkv']);return $v?"<a href='$u' target=_blank rel=noopener>▶ Video</a>":"<a href='$u' target=_blank rel=noopener><img class=ev src='$u' alt='Bukti retur'></a>";}
 /* ---------- foto profil (avatar) pelanggan ----------
    File disimpan di uploads/ dengan nama unik ava_<rand>.<ext>; kolom users.avatar
    menyimpan nama file saja (basename) agar aman dari path traversal. */
 function avatar_file($a){$a=(string)($a??'');return ($a!==''&&is_file(__DIR__.'/uploads/'.basename($a)))?basename($a):'';}
 function avatar_url($u){$f=avatar_file(is_array($u)?($u['avatar']??''):$u);return $f?B.'/uploads/'.$f:'';}
 function avatar_html($u,$cls='ava',$size=0){
  $name=is_array($u)?(string)($u['name']??''):(string)$u;
  $ini=e(strtoupper(mb_substr(trim($name),0,1)) ?: 'S');
  $st=$size?" style='width:{$size}px;height:{$size}px;font-size:".max(10,intdiv($size,2))."px'":'';
  $url=avatar_url($u);
  if($url)return "<span class='ava $cls'$st><img src='".e($url)."' alt='Foto profil ".e($name)."'></span>";
  return "<span class='ava $cls ini'$st aria-hidden=true>$ini</span>";
 }
 function head($t,$body,$extra=''){static $v=null;if($v===null)$v=(int)@filemtime(__DIR__.'/assets/style.css');$f="<link rel=preconnect href='https://fonts.googleapis.com'><link rel=preconnect href='https://fonts.gstatic.com' crossorigin><link href='https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap' rel=stylesheet>";return "<!doctype html><html lang=id><head><meta charset=utf-8><meta name=viewport content='width=device-width,initial-scale=1'><title>".e($t)." - ".e(st_get('store_name','Sunfloristincraft'))."</title>$f<link rel=stylesheet href='".B."/assets/style.css?v=$v'></head><body class=$body>$extra";}
 function shop_head($t){$c=array_sum($_SESSION['cart']??[]);$u=user();$b=B;
  if($u&&$u['role']=='customer'){ /* foto profil selalu yang terbaru dari DB (bukan cache session) */
   try{global $pdo;$s=$pdo->prepare("SELECT avatar FROM users WHERE id=?");$s->execute([(int)$u['id']]);$av=(string)($s->fetchColumn()?:'');
    if(($_SESSION['u']['avatar']??null)!==($av!==''?$av:null))$_SESSION['u']['avatar']=($av!==''?$av:null);$u=user();
   }catch(Throwable $e){}
  }
 $cur=basename($_SERVER['SCRIPT_NAME']??'');           /* penanda halaman aktif di navbar */
 $isIdx=$cur==='index.php';$isKatalog=$isIdx&&(isset($_GET['cat'])||(string)($_GET['q']??'')!=='');
 $nav="<a href='$b/index.php'".($isIdx&&!$isKatalog?' class=on':'').">Beranda</a>"
   ."<a href='$b/index.php#katalog'".($isKatalog?' class=on':'').">Katalog</a>"
   ."<a href='$b/about.php'".($cur==='about.php'?' class=on':'').">Tentang Kami</a>";
 if($u&&$u['role']=='customer')$nav.="<a href='$b/account.php'".($cur==='account.php'?' class=on':'').">Riwayat Pesanan</a>";
 if($u&&$u['role']=='admin')$nav.="<a href='$b/admin/'>Admin</a>";
 $nav.=$u?"<a href='$b/auth.php?out=1'>Keluar</a>":"<a href='$b/auth.php'>Masuk</a>";
 $who=$u?($u['role']=='customer'?$b.'/profile.php':$b.'/account.php'):$b.'/auth.php';
 $pav=($u&&$u['role']=='customer'&&avatar_file($u['avatar']??''))?"<img class=navava src='".e(avatar_url($u))."' alt='Foto profil'>":'<img src=\'https://img.icons8.com/?size=100&id=99268&format=png&color=000000\' alt=\'Profil\'>';
 $acts="<div class=acts><a class=circ href='$b/cart.php' title='Keranjang'><img src='https://img.icons8.com/?size=100&id=59997&format=png&color=000000' alt='Keranjang'>".($c?"<i class=badge>$c</i>":'')."</a><a class=circ href='$who' title='Profil'>$pav</a></div>";
 $lay="<link rel=stylesheet href='$b/assets/checkout.css?v=".time()."'><link rel=stylesheet href='$b/assets/account.css?v=".time()."'><script src='$b/assets/checkout.js?v=".time()."' defer></script>";
 echo head($t,'shop',"<header class=top><a class=logo href='$b/index.php'><img class=lgo src='".st_logo_url()."' alt='Logo ".e(st_get('store_name','Sunfloristincraft'))."'>".e(st_get('store_name','Sunfloristincraft'))."</a><nav>$nav</nav>$acts</header>").$lay."<main class=wrap>".flash();}
 function shop_foot($close=true){echo ($close?'</main>':'').shop_footer()."<script>(function(){try{if(location.hash)return;var k=/checkout\\.php$/.test(location.pathname)?'sfScroll:checkout':'sfScroll:'+location.pathname+location.search;var raw=sessionStorage.getItem(k);if(raw==null)return;sessionStorage.removeItem(k);var d=JSON.parse(raw);if(!d||typeof d.y!=='number'||d.y<10)return;if(Date.now()-(d.t||0)>30000)return;var y=d.y;window.scrollTo(0,y);var s0=window.scrollY;window.addEventListener('load',function(){if(window.scrollY===s0&&s0<y)window.scrollTo(0,y);});}catch(e){}})();</script></body></html>";}
 /* Sidebar admin dikelompokkan: MENU UTAMA · LAPORAN & KEUANGAN · PENGELOLAAN,
    plus lonceng notifikasi dengan penanda belum dibaca pada topbar. */
 function adm_head($t,$act){
  $groups=[
   'MENU UTAMA'=>[['index','Dashboard',"<rect x='3' y='3' width='7' height='7' rx='1.5'/><rect x='14' y='3' width='7' height='7' rx='1.5'/><rect x='3' y='14' width='7' height='7' rx='1.5'/><rect x='14' y='14' width='7' height='7' rx='1.5'/>"],
     ['products','Produk & Stok',"<path d='M21 8l-9-5-9 5 9 5 9-5z'/><path d='M3 8v8l9 5 9-5V8'/><path d='M12 13v8'/>"],
     ['orders','Pesanan & Pembayaran',"<rect x='2' y='5' width='20' height='14' rx='2'/><line x1='2' y1='10' x2='22' y2='10'/><line x1='6' y1='15' x2='10' y2='15'/>"],
     ['returns','Penukaran & Pengembalian',"<polyline points='1 4 1 10 7 10'/><path d='M3.5 15a9 9 0 1 0 2.1-9.4L1 10'/>"],
     ['crm','CRM Pelanggan',"<path d='M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2'/><circle cx='9' cy='7' r='4'/><path d='M23 21v-2a4 4 0 0 0-3-3.87'/><path d='M16 3.13a4 4 0 0 1 0 7.75'/>"],
     ['reviews','Ulasan & Rating',"<polygon points='12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26'/>"],
     ['vouchers','Promo & Diskon',"<path d='M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.83z'/><line x1='7' y1='7' x2='7.01' y2='7'/>"]],
   'LAPORAN & KEUANGAN'=>[['sales','Laporan Penjualan',"<line x1='18' y1='20' x2='18' y2='10'/><line x1='12' y1='20' x2='12' y2='4'/><line x1='6' y1='20' x2='6' y2='14'/>"],
     ['report','Laporan Pengeluaran',"<line x1='12' y1='1' x2='12' y2='23'/><path d='M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6'/>"],
     ['profit','Laporan Keuntungan',"<polyline points='23 6 13.5 15.5 8.5 10.5 1 18'/><polyline points='17 6 23 6 23 12'/>"]],
   'PENGATURAN'=>[['settings','Pengaturan Toko',"<line x1='4' y1='21' x2='4' y2='14'/><line x1='4' y1='10' x2='4' y2='3'/><line x1='12' y1='21' x2='12' y2='12'/><line x1='12' y1='8' x2='12' y2='3'/><line x1='20' y1='21' x2='20' y2='16'/><line x1='20' y1='12' x2='20' y2='3'/><line x1='1' y1='14' x2='7' y2='14'/><line x1='9' y1='8' x2='15' y2='8'/><line x1='17' y1='16' x2='23' y2='16'/>"],
     ['notifications','Notifikasi',"<path d='M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8'/><path d='M13.7 21a2 2 0 0 1-3.4 0'/>"]],
  ];
  $l='';
  foreach($groups as $label=>$items){
   $l.="<span class=slabel>".e($label)."</span>";
   foreach($items as $it){$k=$it[0];$v=$it[1];$ic=$it[2]??'';$b='';
    if($k==='notifications'){$n=notify_unread();if($n)$b='<i class=sbadge>'.($n>99?'99+':$n).'</i>';}
    $l.="<a class='".($k===$act?'on':'')."' href='".B."/admin/$k.php'>"
      ."<span class=mico><svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>$ic</svg></span>$v$b</a>";
   }
  }
  $u=user();$nm=is_array($u)?(string)($u['name']??'Admin'):'Admin';
  $nu=notify_unread();
  $bell="<a class='ico bell".($nu?' has':'')."' href='".B."/admin/notifications.php' title='Notifikasi admin' aria-label='Notifikasi'>"
    ."<svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8'/><path d='M13.7 21a2 2 0 0 1-3.4 0'/></svg>"
    .($nu?"<i class=bcount>".($nu>99?'99+':$nu).'</i>':'')."</a>";
  $orn="<svg class=sorn viewBox='0 0 74 40' fill='none' stroke='#c5a46d' stroke-width='1.3' stroke-linecap='round' aria-hidden='true'><path d='M37 38V16'/><path d='M37 24c-6-1-11-5-13-11 7-.4 12 3.4 13 9'/><path d='M37 20c6-1 11-5 13-11-7-.4-12 3.4-13 9'/><path d='M37 14c-4-1-7-4-8-8 5-.3 8 2.4 8 6'/><circle cx='37' cy='9' r='3.2'/><path d='M22 34h30'/></svg>";
  $side="<aside class=side><div class=brand><img class=blogo src='".st_logo_url()."' alt=''>"
    ."<span><span class=bname>".e(st_get('store_name','Sunfloristincraft'))."</span><span class=bsub>Panel Admin</span></span></div>$l$orn"
    ."<div class=sfoot><a href='".B."/index.php'><span class=mico><svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6'/><polyline points='15 3 21 3 21 9'/><line x1='10' y1='14' x2='21' y2='3'/></svg></span>Lihat Toko</a>"
    ."<a href='".B."/auth.php?out=1'><span class=mico><svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4'/><polyline points='16 17 21 12 16 7'/><line x1='21' y1='12' x2='9' y2='12'/></svg></span>Keluar</a></div></aside>";
  $jam=(int)date('G');$salam=$jam<11?'Selamat pagi':($jam<15?'Selamat siang':($jam<18?'Selamat sore':'Selamat malam'));
  $hari=['Sunday'=>'Minggu','Monday'=>'Senin','Tuesday'=>'Selasa','Wednesday'=>'Rabu','Thursday'=>'Kamis','Friday'=>'Jumat','Saturday'=>'Sabtu'][date('l')]??date('l');
  $leaf="<svg class=hleaf viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z'/><path d='M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12'/></svg>";
  $top="<div class=topbar><div class=hello>$leaf<b>$salam, ".e($nm)."</b><span>$hari, ".date('d M Y')."</span></div>"
    ."<div class=acts>$bell<a class=ico href='".B."/admin/orders.php' title='Pesanan & Pembayaran'><img src='https://img.icons8.com/?size=100&id=4255&format=png&color=000000' alt=''></a>"
    ."</div></div>";
  echo str_replace('</head>',"<link href='https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&display=swap' rel=stylesheet></head>",head($t,'adm',$side))."<main class=content>$top".flash();}
function adm_foot(){
 /* Posisi scroll sidebar admin dipertahankan antar-halaman (sessionStorage),
    sehingga setelah mengklik menu di bawah (Pengaturan Toko / Notifikasi)
    bar menu tidak melompat kembali ke atas. Bila menu aktif masih berada
    di luar area yang terlihat, sidebar digeser seminimal mungkin saja. */
 $side="<script>(function(){var s=document.querySelector('.side');if(!s)return;var K='admSideScroll';"
    ."try{var v=sessionStorage.getItem(K);if(v!==null){var n=parseInt(v,10);if(n>0)s.scrollTop=n;}}catch(e){}"
    ."var on=s.querySelector('a.on');if(on){var r=on.getBoundingClientRect(),b=s.getBoundingClientRect();"
    ."if(r.bottom>b.bottom)s.scrollTop+=r.bottom-b.bottom+8;else if(r.top<b.top)s.scrollTop-=b.top-r.top+8;}"
    ."try{s.addEventListener('scroll',function(){sessionStorage.setItem(K,String(s.scrollTop));},{passive:true});}catch(e){}"
    ."}());</script>";
 /* Posisi scroll JENDALA halaman juga dipertahankan, mengikuti pola sfScroll
    di shop_foot(): klik tab/filter (path sama, query beda) tidak melompat
    ke atas. Posisi disimpan saat halaman ditinggalkan (pagehide) lalu
    dipulihkan sekali pakai dengan masa berlaku 30 detik — navigasi ke
    halaman lain tetap dimulai dari atas. Parameter detail (?id= / ?edit=)
    sengaja tidak dipulihkan agar form edit selalu terlihat di atas. */
 $scroll="<script>(function(){if(location.hash)return;var K='admScroll:'+location.pathname;"
    ."var det=function(s){var m=String(s||'').match(/[?&](id|edit)=([^&]*)/);return m?m[1]+'='+m[2]:'';};"
    ."try{var raw=sessionStorage.getItem(K);if(raw!=null){sessionStorage.removeItem(K);var d=JSON.parse(raw);"
    ."if(d&&typeof d.y==='number'&&d.y>=10&&Date.now()-(d.t||0)<=30000&&det(d.q)===det(location.search)){"
    ."var y=d.y;window.scrollTo(0,y);var s0=window.scrollY;"
    ."window.addEventListener('load',function(){if(window.scrollY===s0&&s0<y)window.scrollTo(0,y);});}}}"
    ."catch(e){}try{window.addEventListener('pagehide',function(){var y=window.scrollY;if(y>=10)"
    ."sessionStorage.setItem(K,JSON.stringify({y:y,t:Date.now(),q:location.search}));},{passive:true});}catch(e){}"
    ."}());</script>";
 echo "</main>$side$scroll</body></html>";
}

/* =========================================================
   CHECKOUT · ALAMAT · VOUCHER · PEMBAYARAN
   ========================================================= */

function co_ensure_schema($pdo){
 static $done=false;if($done)return;$done=true;
 try{
  $m=[];
  foreach($pdo->query("SELECT TABLE_NAME t,GROUP_CONCAT(COLUMN_NAME) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() GROUP BY TABLE_NAME") as $r)$m[strtolower($r['t'])]=explode(',',$r['c']);
  if(!isset($m['addresses']))$pdo->exec("CREATE TABLE IF NOT EXISTS addresses(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,user_id INT DEFAULT NULL,label VARCHAR(40) DEFAULT 'Rumah',recipient VARCHAR(100) DEFAULT NULL,phone VARCHAR(30) DEFAULT NULL,address TEXT DEFAULT NULL,city VARCHAR(80) DEFAULT NULL,postal VARCHAR(12) DEFAULT NULL,is_default TINYINT(4) DEFAULT 0,created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
  if(!isset($m['vouchers'])){
   $pdo->exec("CREATE TABLE IF NOT EXISTS vouchers(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,code VARCHAR(40) NOT NULL,type ENUM('fixed','percent') DEFAULT 'fixed',value INT DEFAULT 0,min_spend INT DEFAULT 0,max_disc INT DEFAULT 0,quota INT DEFAULT 0,used INT DEFAULT 0,active TINYINT(4) DEFAULT 1,expires DATE DEFAULT NULL,created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_code(code)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
   $pdo->exec("INSERT IGNORE INTO vouchers(code,type,value,min_spend,max_disc,quota,used,active,expires) VALUES('WELCOME10','percent',10,100000,50000,0,0,1,NULL),('HEMAT20000','fixed',20000,150000,0,0,0,1,NULL)");
  }
  $oc=$m['orders']??[];$fresh=!$oc;
  $add=['receiver'=>'VARCHAR(100) DEFAULT NULL','receiver_phone'=>'VARCHAR(30) DEFAULT NULL','address_id'=>'INT(11) DEFAULT NULL','discount'=>'INT(11) NOT NULL DEFAULT 0','voucher_code'=>'VARCHAR(40) DEFAULT NULL',"payment_status"=>"ENUM('menunggu_pembayaran','diproses','berhasil','gagal','kedaluwarsa','dibatalkan') NOT NULL DEFAULT 'menunggu_pembayaran'",'payment_ref'=>'VARCHAR(60) DEFAULT NULL','payment_deadline'=>'DATETIME DEFAULT NULL','paid_at'=>'DATETIME DEFAULT NULL','ship_km'=>'DECIMAL(4,1) DEFAULT NULL',
   /* jejak waktu per tahap + bukti pengiriman (timeline Lacak Pesanan) */
   'processed_at'=>'DATETIME DEFAULT NULL','shipped_at'=>'DATETIME DEFAULT NULL','completed_at'=>'DATETIME DEFAULT NULL',
   'resi'=>'VARCHAR(60) DEFAULT NULL','courier'=>'VARCHAR(60) DEFAULT NULL'];
  $newCols=false;
  foreach($add as $c=>$t)if(!in_array($c,$oc,true)){$pdo->exec("ALTER TABLE orders ADD COLUMN `$c` $t");$newCols=true;}
  if($newCols)try{$pdo->exec("UPDATE orders SET payment_status='berhasil',paid_at=created WHERE paid=1");$pdo->exec("UPDATE orders SET payment_deadline=DATE_ADD(created,INTERVAL 24 HOUR) WHERE payment_deadline IS NULL");}catch(Throwable $e){}
  /* isi waktu tahap lama (data lama dipertahankan; hanya menambah jejak waktu) */
  try{
   $pdo->exec("UPDATE orders SET processed_at=COALESCE(paid_at,created) WHERE status IN ('diproses','dikirim','selesai') AND processed_at IS NULL");
   $pdo->exec("UPDATE orders SET shipped_at=COALESCE(paid_at,created) WHERE status IN ('dikirim','selesai') AND shipped_at IS NULL");
   $pdo->exec("UPDATE orders SET completed_at=COALESCE(paid_at,created) WHERE status='selesai' AND completed_at IS NULL");
  }catch(Throwable $e){}
   /* kolom autentikasi: ingat saya & lupa password */
   $uc=$m['users']??[];
   foreach(['remember'=>'VARCHAR(64) DEFAULT NULL','reset_token'=>'VARCHAR(64) DEFAULT NULL','reset_exp'=>'DATETIME DEFAULT NULL','avatar'=>'VARCHAR(160) DEFAULT NULL','notes'=>'TEXT DEFAULT NULL'] as $c=>$t)
    if(!in_array($c,$uc,true))$pdo->exec("ALTER TABLE users ADD COLUMN `$c` $t");
   /* cache geocoding untuk ongkir berbasis jarak (kolom km dipakai cache rute jalan) */
   if(!isset($m['geo_cache']))$pdo->exec("CREATE TABLE IF NOT EXISTS geo_cache(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,qhash CHAR(32) NOT NULL,query VARCHAR(255) NOT NULL,lat DOUBLE NOT NULL,lng DOUBLE NOT NULL,ok TINYINT(4) NOT NULL DEFAULT 1,km DOUBLE DEFAULT NULL,created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_qhash(qhash)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
   else{
    if(!in_array('ok',$m['geo_cache'],true))$pdo->exec("ALTER TABLE geo_cache ADD COLUMN ok TINYINT(4) NOT NULL DEFAULT 1 AFTER lng");
    if(!in_array('km',$m['geo_cache'],true))$pdo->exec("ALTER TABLE geo_cache ADD COLUMN km DOUBLE DEFAULT NULL AFTER ok");
   }
   /* ulasan & rating produk — hanya berisi penilaian pelanggan asli (tanpa data dummy) */
   if(!isset($m['reviews']))$pdo->exec("CREATE TABLE IF NOT EXISTS reviews(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,product_id INT NOT NULL,user_id INT NOT NULL,order_id INT DEFAULT NULL,rating TINYINT(4) NOT NULL DEFAULT 5,comment TEXT DEFAULT NULL,photos TEXT DEFAULT NULL,created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY idx_rev_product(product_id),UNIQUE KEY uq_rev_user_product(user_id,product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
   else if(!in_array('photos',$m['reviews'],true))$pdo->exec("ALTER TABLE reviews ADD COLUMN photos TEXT DEFAULT NULL AFTER comment");
   /* pengajuan retur: alasan terstruktur + status 'selesai' */
   $rc=$m['returns']??[];
   if(!in_array('reason_cat',$rc,true))$pdo->exec("ALTER TABLE returns ADD COLUMN reason_cat VARCHAR(30) DEFAULT NULL AFTER reason");
   try{$ct=(string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='returns' AND COLUMN_NAME='status'")->fetchColumn();
    if($ct!==''&&stripos($ct,'selesai')===false)$pdo->exec("ALTER TABLE returns MODIFY status ENUM('menunggu','disetujui','ditolak','selesai') DEFAULT 'menunggu'");}catch(Throwable $e){}

   /* ============ MODUL ADMIN: tabel baru (idempoten, tanpa duplikat) ============ */
   $ddl=[
    /* pengaturan toko (nama, kontak, rekening, metode bayar, ongkir, dst.) */
    "CREATE TABLE IF NOT EXISTS store_settings(k VARCHAR(60) NOT NULL PRIMARY KEY,v TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    /* notifikasi admin (pesanan baru, pembayaran, retur, ulasan, stok) */
    "CREATE TABLE IF NOT EXISTS notifications(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,type VARCHAR(30) NOT NULL,title VARCHAR(150) NOT NULL,message TEXT,link VARCHAR(255) DEFAULT '',nkey VARCHAR(90) DEFAULT NULL,is_read TINYINT(4) NOT NULL DEFAULT 0,created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY idx_notif_read(is_read,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    /* riwayat pergerakan stok (masuk/keluar/batal/retur/penyesuaian) */
    "CREATE TABLE IF NOT EXISTS stock_movements(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,product_id INT NOT NULL,delta INT NOT NULL,stock_after INT NOT NULL,type ENUM('masuk','pesanan','batal','retur','penyesuaian') NOT NULL,note VARCHAR(255) DEFAULT NULL,ref_type VARCHAR(20) DEFAULT NULL,ref_id INT DEFAULT NULL,created_by VARCHAR(100) DEFAULT NULL,created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY idx_sm_product(product_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    /* riwayat perubahan harga jual produk */
    "CREATE TABLE IF NOT EXISTS price_history(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,product_id INT NOT NULL,old_price INT DEFAULT NULL,new_price INT DEFAULT NULL,created_by VARCHAR(100) DEFAULT NULL,created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY idx_ph_product(product_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    /* kategori pengeluaran */
    "CREATE TABLE IF NOT EXISTS expense_categories(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,name VARCHAR(80) NOT NULL,kind ENUM('operasional','inventaris') NOT NULL DEFAULT 'operasional',UNIQUE KEY uq_exp_cat(name)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    /* buku pengeluaran toko (biaya operasional & pembelian stok/inventaris) */
    "CREATE TABLE IF NOT EXISTS expenses(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,category_id INT DEFAULT NULL,category VARCHAR(80) NOT NULL,kind ENUM('operasional','inventaris') NOT NULL DEFAULT 'operasional',date DATE NOT NULL,amount INT NOT NULL,note TEXT DEFAULT NULL,receipt VARCHAR(160) DEFAULT NULL,created_by VARCHAR(100) DEFAULT NULL,created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,updated DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,KEY idx_exp_date(date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    /* riwayat perubahan status pesanan (timeline admin & pelanggan) */
    "CREATE TABLE IF NOT EXISTS order_status_history(id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,order_id INT NOT NULL,status VARCHAR(30) NOT NULL,note VARCHAR(255) DEFAULT NULL,created_by VARCHAR(100) DEFAULT NULL,created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY idx_osh_order(order_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
   ];
   foreach($ddl as$q)try{$pdo->exec($q);}catch(Throwable $e){} /* per-statement: satu kegagalan tidak menghentikan sisanya */
   /* kategori pengeluaran bawaan (INSERT IGNORE — tidak menduplikasi bila sudah ada) */
   try{$pdo->exec("INSERT IGNORE INTO expense_categories(name,kind) VALUES
     ('Pembelian Bunga','inventaris'),('Bahan Buket','inventaris'),('Kemasan & Wrapping','inventaris'),
     ('Perlengkapan Toko','operasional'),('Transportasi & Pengiriman','operasional'),
     ('Operasional Toko','operasional'),('Gaji & Upah','operasional'),('Lainnya','operasional')");}catch(Throwable $e){}
   /* kolom tambahan pada tabel lama (harga modal, periode voucher, sembunyikan ulasan) */
   try{$mp=$m['products']??[];if(!in_array('cost',$mp,true))$pdo->exec("ALTER TABLE products ADD COLUMN cost INT DEFAULT NULL AFTER price");}catch(Throwable $e){}
   try{$mv=$m['vouchers']??[];if(!in_array('starts',$mv,true))$pdo->exec("ALTER TABLE vouchers ADD COLUMN starts DATE DEFAULT NULL AFTER active");}catch(Throwable $e){}
   try{$mr=$m['reviews']??[];if(!in_array('hidden',$mr,true))$pdo->exec("ALTER TABLE reviews ADD COLUMN hidden TINYINT(4) NOT NULL DEFAULT 0 AFTER photos");}catch(Throwable $e){}
 }catch(Throwable $e){}
}
co_ensure_schema($pdo);
require __DIR__.'/lib/shipping.php';
require __DIR__.'/lib/store.php';   /* pengaturan, notifikasi, stok, periode, ekspor, grafik */

/* "Ingat saya": masuk otomatis lewat token cookie acak (dibuat di auth.php) */
if(!user()&&!empty($_COOKIE['sfc_r'])&&session_status()===PHP_SESSION_ACTIVE){
 $tk=preg_replace('/[^a-f0-9]/','',(string)$_COOKIE['sfc_r']);
 if(strlen($tk)===48)try{
  $s=$pdo->prepare("SELECT * FROM users WHERE remember=? AND remember IS NOT NULL");$s->execute([$tk]);
  if($r=$s->fetch())$_SESSION['u']=$r;
 }catch(Throwable $e){}
}

/* Metode & detail pembayaran — dapat diaktifkan/nonaktifkan dari Pengaturan Toko */
function co_pay_on($code){return st_on('pay_'.$code.'_on',true);}
function co_banks(){return[
 'BCA'=>['label'=>'Bank BCA','short'=>'BCA','prefix'=>'3601','acct'=>st_get('bank_BCA_acct','Sunfloristincraft'),'bg'=>'#0e5aa7','on'=>st_on('bank_BCA_on',true)],
 'BRI'=>['label'=>'Bank BRI','short'=>'BRI','prefix'=>'8802','acct'=>st_get('bank_BRI_acct','Sunfloristincraft'),'bg'=>'#00449c','on'=>st_on('bank_BRI_on',true)],
 'BNI'=>['label'=>'Bank BNI','short'=>'BNI','prefix'=>'8803','acct'=>st_get('bank_BNI_acct','Sunfloristincraft'),'bg'=>'#f58220','on'=>st_on('bank_BNI_on',true)],
 'Mandiri'=>['label'=>'Bank Mandiri','short'=>'MDR','prefix'=>'8901','acct'=>st_get('bank_Mandiri_acct','Sunfloristincraft'),'bg'=>'#003d7c','on'=>st_on('bank_Mandiri_on',true)],
 'BSI'=>['label'=>'Bank BSI','short'=>'BSI','prefix'=>'8902','acct'=>st_get('bank_BSI_acct','Sunfloristincraft'),'bg'=>'#006f5f','on'=>st_on('bank_BSI_on',true)],
];}
function co_wallets(){return[
 'GoPay'=>['label'=>'GoPay','short'=>'GoPay','num'=>st_get('wallet_GoPay_num','0852 2160 4934'),'acct'=>st_get('wallet_GoPay_acct','Sunfloristincraft'),'bg'=>'#00aae5','on'=>st_on('wallet_GoPay_on',true)],
 'DANA'=>['label'=>'DANA','short'=>'DANA','num'=>st_get('wallet_DANA_num','0852 2160 4934'),'acct'=>st_get('wallet_DANA_acct','Sunfloristincraft'),'bg'=>'#1685e0','on'=>st_on('wallet_DANA_on',true)],
 'OVO'=>['label'=>'OVO','short'=>'OVO','num'=>st_get('wallet_OVO_num','0852 2160 4934'),'acct'=>st_get('wallet_OVO_acct','Sunfloristincraft'),'bg'=>'#4c3494','on'=>st_on('wallet_OVO_on',true)],
 'ShopeePay'=>['label'=>'ShopeePay','short'=>'S-Pay','num'=>st_get('wallet_ShopeePay_num','0852 2160 4934'),'acct'=>st_get('wallet_ShopeePay_acct','Sunfloristincraft'),'bg'=>'#ee4d2d','on'=>st_on('wallet_ShopeePay_on',true)],
];}
function co_shipping(){ $c=ship_cfg(); return[
 'Kurir Toko'=>['fee'=>(int)st_get('ship_base_fee',(int)$c['base_fee']),'eta'=>'1–2 hari','desc'=>'Kurir toko — ongkir mengikuti jarak alamat Anda','dist'=>true,'on'=>st_on('ship_kurir_on',true)],
 'JNE'=>['fee'=>(int)st_get('ship_jne_fee',25000),'eta'=>'2–3 hari','desc'=>'Reguler ke seluruh Indonesia','on'=>st_on('ship_jne_on',true)],
 'Ambil di Toko'=>['fee'=>0,'eta'=>'Siap 1 hari','desc'=>'Ambil langsung di toko','on'=>st_on('ship_ambil_on',true)],
];}
/* ongkir final: metode berbasis jarak memakai hasil kutipan jarak */
function co_ship_fee($k,$q=null){$s=co_shipping();if(!isset($s[$k]))return 0;
 if(!empty($s[$k]['dist']))return isset($q['fee'])?(int)$q['fee']:(int)$s[$k]['fee'];
 return (int)$s[$k]['fee'];}

function co_methods(){return[
 ['code'=>'bank','label'=>'Transfer Bank','desc'=>'Virtual account BCA, BRI, BNI, Mandiri, BSI','icon'=>'🏦','on'=>co_pay_on('bank')],
 ['code'=>'qris','label'=>'QRIS','desc'=>'Scan QR dari aplikasi bank atau e-wallet apa pun','icon'=>'📱','on'=>co_pay_on('qris')],
 ['code'=>'ewallet','label'=>'E-Wallet','desc'=>'GoPay, DANA, OVO, ShopeePay','icon'=>'👛','on'=>co_pay_on('ewallet')],
 ['code'=>'cod','label'=>'Bayar di Tempat (COD)','desc'=>'Bayar tunai saat pesanan diterima kurir','icon'=>'💵','on'=>co_pay_on('cod')],
];}

/* label yang disimpan di orders.payment_method -> tipe pembayaran */
function co_parse_pay($l){
 $l=trim((string)$l);
 if($l==='QRIS')return ['type'=>'qris','label'=>'QRIS'];
 if(stripos($l,'COD')!==false)return ['type'=>'cod','label'=>'Bayar di Tempat (COD)'];
 if(strpos($l,'Transfer ')===0){$b=substr($l,9);$bs=co_banks();return ['type'=>'bank','key'=>$b,'label'=>($bs[$b]['label']??$l),'raw'=>$l];}
 if(strpos($l,'E-Wallet ')===0){$w=substr($l,9);$ws=co_wallets();return ['type'=>'ewallet','key'=>$w,'label'=>($ws[$w]['label']??$l),'raw'=>$l];}
 return ['type'=>'lainnya','label'=>$l!==''?$l:'Belum dipilih'];
}
function co_pay_label($type,$key){
 if($type==='bank')return 'Transfer '.($key?:'BCA');
 if($type==='ewallet')return 'E-Wallet '.($key?:'GoPay');
 if($type==='qris')return 'QRIS';
 if($type==='cod')return 'COD (Bayar di Tempat)';
 return $type;
}
function co_pay_status_text($s){
 return ['menunggu_pembayaran'=>'Menunggu Pembayaran','diproses'=>'Pembayaran Diproses','berhasil'=>'Pembayaran Berhasil','gagal'=>'Pembayaran Gagal','kedaluwarsa'=>'Pembayaran Kedaluwarsa','dibatalkan'=>'Pembayaran Dibatalkan'][$s]??str_replace('_',' ',$s);
}
function co_pay_pill($s){
 $c=['menunggu_pembayaran'=>'p-wait','diproses'=>'p-proc','berhasil'=>'p-ok','gagal'=>'p-bad','kedaluwarsa'=>'p-bad','dibatalkan'=>'p-mut'][$s]??'p-wait';
 $i=['menunggu_pembayaran'=>'◔','diproses'=>'↻','berhasil'=>'✓','gagal'=>'✕','kedaluwarsa'=>'!','dibatalkan'=>'⊘'][$s]??'•';
 return "<span class='pill $c'><i>$i</i>".co_pay_status_text($s)."</span>";
}
function co_order_status_text($s){
 return ['menunggu_pembayaran'=>'Menunggu Pembayaran','diproses'=>'Pesanan Dikonfirmasi','dikirim'=>'Pesanan Dikirim','selesai'=>'Pesanan Selesai','dibatalkan'=>'Pesanan Dibatalkan'][$s]??str_replace('_',' ',$s);
}
/* Ubah status pesanan sekaligus menandai waktu tiap tahapnya — dipakai admin &
   alur pembayaran supaya timeline Lacak Pesanan selalu punya tanggal/waktu asli.
   Kolom waktu hanya diisi sekali (COALESCE) agar riwayat tidak berubah mundur. */
function co_order_set_status($pdo,$oid,$new,$by='admin'){
 $oid=(int)$oid;$new=(string)$new;
 $old=null;try{$s=$pdo->prepare("SELECT status FROM orders WHERE id=?");$s->execute([$oid]);$old=$s->fetchColumn();}catch(Throwable $e){}
 $stages=['diproses'=>'processed_at','dikirim'=>'shipped_at','selesai'=>'completed_at'];
 $set=['status=?'];$p=[$new];
 if(isset($stages[$new])){$on=false;
  foreach($stages as $s=>$c){if($s===$new)$on=true;if($on)$set[]="$c=COALESCE($c,NOW())";}
 }
 $pdo->prepare("UPDATE orders SET ".implode(',',$set)." WHERE id=?")->execute(array_merge($p,[$oid]));
 if($old!==null&&$old!==$new) /* jejak riwayat untuk timeline admin & pelanggan */
  ord_log($oid,$new,'Status diubah dari "'.co_order_status_text($old).'"',$by);
}

/* ---------- keranjang ---------- */
function co_cart_rows($pdo){
 $cart=$_SESSION['cart']??[];$cus=$_SESSION['cart_custom']??[];if(!$cart)return [];
 $in=implode(',',array_map('intval',array_keys($cart)));if($in==='')return [];
 $rows=$pdo->query("SELECT * FROM products WHERE id IN($in)")->fetchAll();$out=[];
 foreach($rows as $r){$q=(int)($cart[$r['id']]??0);if($q<1)continue;$r['qty']=$q;$r['custom']=$cus[$r['id']]['text']??null;$r['subtotal']=$q*$r['price'];$r['over']=$q>$r['stock'];$out[]=$r;}
 return $out;
}
function co_cart_sub($rows){$s=0;foreach($rows as $r)$s+=(int)$r['subtotal'];return $s;}

/* ---------- voucher ---------- */
function co_find_voucher($pdo,$code){
 $code=strtoupper(trim((string)$code));if($code==='')return ['err'=>'Masukkan kode voucher.'];
 if(!st_on('vouchers_enabled',true))return ['err'=>'Promo/voucher sedang dinonaktifkan toko. Silakan lanjutkan tanpa kode.'];
 $s=$pdo->prepare("SELECT * FROM vouchers WHERE code=?");$s->execute([$code]);$v=$s->fetch();
 if(!$v)return ['err'=>'Kode voucher tidak ditemukan.'];
 if(!$v['active'])return ['err'=>'Voucher tidak aktif.'];
 if(!empty($v['starts'])&&$v['starts']>date('Y-m-d'))return ['err'=>'Voucher baru berlaku '.date('d M Y',strtotime($v['starts'])).'.'];
 if($v['expires']!==null&&$v['expires']<date('Y-m-d'))return ['err'=>'Voucher sudah kedaluwarsa.'];
 if($v['quota']>0&&$v['used']>=$v['quota'])return ['err'=>'Kuota voucher sudah habis.'];
 return ['v'=>$v];
}
function co_discount($v,$sub){if(!$v)return 0;if($sub<(int)$v['min_spend'])return 0;$d=$v['type']=='percent'?(int)floor($sub*$v['value']/100):(int)$v['value'];if((int)$v['max_disc']>0)$d=min($d,(int)$v['max_disc']);return min($d,(int)$sub);}

/* ---------- alamat ---------- */
function co_addresses($pdo,$uid){$s=$pdo->prepare("SELECT * FROM addresses WHERE user_id=? ORDER BY is_default DESC,id DESC");$s->execute([$uid]);return $s->fetchAll();}
function co_addr_line($a){$p=[];if(!empty($a['address']))$p[]=$a['address'];if(!empty($a['city']))$p[]=$a['city'];if(!empty($a['postal']))$p[]='Pos '.$a['postal'];return implode(', ',$p);}
function co_addr_full($a){return trim(($a['recipient']?($a['recipient'].($a['phone']?' ('.$a['phone'].')':'')."\n"):'').co_addr_line($a));}
function co_addr_mini($a){return trim(($a['address']??'').(!empty($a['city'])?', '.$a['city']:'').(!empty($a['postal'])?', '.$a['postal']:''));}

/* ---------- validasi & simpan alamat (bersama: checkout + profil) ---------- */
function co_addr_input($p){
 $d=['label'=>trim((string)($p['label']??'')),'recipient'=>trim((string)($p['recipient']??'')),
  'phone'=>trim((string)($p['phone']??'')),'address'=>trim((string)($p['address']??'')),
  'city'=>trim((string)($p['city']??'')),'postal'=>preg_replace('/[^0-9]/','',(string)($p['postal']??''))];
 if($d['label']==='')$d['label']='Rumah';
 $err=null;
 if($d['recipient']===''||$d['phone']===''||$d['address']==='')$err='Nama penerima, nomor telepon, dan alamat lengkap wajib diisi.';
 elseif(strlen(preg_replace('/[^0-9]/','',$d['phone']))<8)$err='Nomor telepon minimal 8 digit.';
 elseif(mb_strlen($d['recipient'])>100)$err='Nama penerima maksimal 100 karakter.';
 elseif(mb_strlen($d['address'])<5)$err='Alamat lengkap minimal 5 karakter (sertakan nama jalan & nomor).';
 elseif(mb_strlen($d['address'])>250)$err='Alamat lengkap maksimal 250 karakter.';
 return ['err'=>$err,'d'=>$d];
}
function co_addr_save($pdo,$uid,$id,$d){
 $id=(int)$id;
 if($id){
  $s=$pdo->prepare("SELECT id FROM addresses WHERE id=? AND user_id=?");$s->execute([$id,$uid]);
  if(!$s->fetch())return 0;
  $pdo->prepare("UPDATE addresses SET label=?,recipient=?,phone=?,address=?,city=?,postal=? WHERE id=? AND user_id=?")
   ->execute([$d['label'],$d['recipient'],$d['phone'],$d['address'],$d['city'],$d['postal'],$id,$uid]);
  return $id;
 }
 $n=$pdo->prepare("SELECT COUNT(*) FROM addresses WHERE user_id=?");$n->execute([$uid]);
 $first=(int)$n->fetchColumn()===0?1:0;
 $pdo->prepare("INSERT INTO addresses(user_id,label,recipient,phone,address,city,postal,is_default) VALUES(?,?,?,?,?,?,?,?)")
  ->execute([$uid,$d['label'],$d['recipient'],$d['phone'],$d['address'],$d['city'],$d['postal'],$first]);
 return (int)$pdo->lastInsertId();
}
function co_addr_delete($pdo,$uid,$id){$pdo->prepare("DELETE FROM addresses WHERE id=? AND user_id=?")->execute([(int)$id,$uid]);}
function co_addr_default($pdo,$uid,$id){
 $pdo->beginTransaction();
 try{
  $pdo->prepare("UPDATE addresses SET is_default=0 WHERE user_id=?")->execute([$uid]);
  $pdo->prepare("UPDATE addresses SET is_default=1 WHERE id=? AND user_id=?")->execute([(int)$id,$uid]);
  $pdo->commit();
 }catch(Throwable $e){try{$pdo->rollBack();}catch(Throwable $x){}}
}

/* ---------- stepper checkout ---------- */
function co_stepper($active,$oid=null){
 $steps=[['Keranjang','Keranjang','cart.php'],['Alamat','Alamat & Pengiriman','checkout.php?step=1'],['Pembayaran','Metode Pembayaran','checkout.php?step=2'],['Konfirmasi','Konfirmasi Pesanan','checkout.php?step=3'],['Bayar','Pembayaran',($oid?'pay.php?id='.(int)$oid:'')],['Selesai','Pembayaran Berhasil',($oid?'success.php?id='.(int)$oid:'')]];
 $h="<ol class=stepper>";
 foreach($steps as $i=>$s){$n=$i+1;$cls=$n<$active?'done':($n==$active?'on':'');
  $inner="<span class=snum>".($n<$active?'✓':$n)."</span><span class=slab>".$s[1]."</span><span class=slabsm>".$s[0]."</span>";
  $h.=($s[2]&&$n<=$active)?"<li class='$cls'><a href='".B."/".$s[2]."' title='".strip_tags($s[1])."'>$inner</a></li>":"<li class='$cls'>$inner</li>";
 }
 return $h."</ol>";
}

/* ---------- detail pembayaran per pesanan ---------- */
function co_deadline($o){return !empty($o['payment_deadline'])?strtotime($o['payment_deadline']):null;}
function co_is_expired($o){
 if((int)$o['paid']===1)return false;
 if(($o['payment_status']??'')!=='menunggu_pembayaran')return false;
 $d=co_deadline($o);return $d!==null&&$d<time();
}
function co_ref($type,$key,$oid){
 if($type==='bank'){$b=co_banks()[$key]??co_banks()['BCA'];return $b['prefix'].str_pad((string)$oid,7,'0',STR_PAD_LEFT).(string)($oid%10);}
 if($type==='ewallet')return 'EW'.str_pad((string)$oid,7,'0',STR_PAD_LEFT).(string)($oid%10);
 if($type==='qris')return 'QR'.str_pad((string)$oid,7,'0',STR_PAD_LEFT).strtoupper(substr(md5('q'.$oid),0,3));
 return '';
}
function co_qr_payload($o,$p){
 $amt=(int)$o['total'];$exp=!empty($o['payment_deadline'])?date('ymdHis',strtotime($o['payment_deadline'])):'';
 return 'ID102001'.str_pad((string)$amt,10,'0',STR_PAD_LEFT).'26'.strlen('SUNFLORISTINCRAFT').'SUNFLORISTINCRAFT'.str_pad((string)$o['id'],7,'0',STR_PAD_LEFT).($o['payment_ref']??'').$exp;
}
function co_money($n){return number_format((int)$n,0,',','.');}

/* =========================================================
   INFORMASI TOKO · FOOTER · RATING & ULASAN · TESTIMONI
   ========================================================= */

/* alamat resmi toko (satu sumber kebenaran untuk footer, kontak & info toko) */
/* Standar tombol navigasi kembali: selalu di pojok kiri atas area konten,
   ikon panah kiri, desain minimalis konsisten di seluruh website. */
function back_btn($href,$label){return "<a class='backtop' href='".e($href)."'><span class='bi' aria-hidden=true>←</span><span>".e($label)."</span></a>";}

function shop_addr(){return st_get('store_address','Jl. Komjen. Pol. M. Jasin No.13, Tugu, Kec. Cimanggis, Kota Depok, Jawa Barat 16451');}
function shop_pin($cls='fpin'){
 return "<svg class='$cls' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M12 21s-7-5.4-7-11a7 7 0 1 1 14 0c0 5.6-7 11-7 11z'/><circle cx='12' cy='10' r='2.6'/></svg>";
}

/* header merek halaman auth: logo resmi + nama toko (tanpa ikon bunga) */
function auth_brand(){
 return "<div class=abrand><span class='aic alogo'><img src='".st_logo_url()."' alt='Logo ".e(st_get('store_name','Sunfloristincraft'))."'></span>"
  ."<span class=abn>".e(st_get('store_name','Sunfloristincraft'))."<small>".e(st_get('store_tagline','Artistry in Bloom'))."</small></span></div>";
}

/* footer situs: identitas, alamat toko, dan kontak — tampil di semua halaman toko
   (semua nilai berasal dari Pengaturan Toko agar selaras dengan halaman admin) */
function shop_footer(){
 $b=B;$addr=shop_addr();
 $nm=st_get('store_name','Sunfloristincraft');$tag=st_get('store_tagline','Artistry in Bloom — rangkaian bunga buatan tangan untuk setiap momen istimewa.');
 $wa=st_get('store_wa','0852 2160 4934');$mail=st_get('store_email','sunfloristincraft@gmail.com');$ig=st_get('store_instagram','sunfloristincraft');
 $igl=preg_replace('/[^A-Za-z0-9._]/','',$ig);
 return "<footer class=sitefoot><div class=sfin>
  <div class=fb1>
   <a class=fbrand href='$b/index.php'><img class=flogo src='".st_logo_url()."' alt='Logo ".e($nm)."'>".e($nm)."</a>
   <p class=ftag>".e($tag)."</p>
  </div>
  <div class=fcol><h4>".shop_pin()." Alamat Toko</h4><p class=faddr>".e($addr)."</p></div>
  <div class=fcol><h4>Hubungi Kami</h4><ul class=flist>
   <li>WhatsApp: <a href='https://wa.me/".e(st_wa_link())."' target='_blank' rel='noopener'>".e($wa)."</a></li>
   <li>Email: <a href='mailto:".e($mail)."'>".e($mail)."</a></li>
   <li>Instagram: <a href='https://instagram.com/".e($igl)."' target='_blank' rel='noopener'>@".e($ig)."</a></li>
   ".(st_get('store_hours','')!==''?"<li>Jam operasional: ".e(st_get('store_hours'))."</li>":'')."
  </ul></div>
 </div>
 <div class=fbot><span>© ".date('Y')." ".e($nm).". Hak cipta dilindungi undang-undang.</span>
  <span class=flinks><a href='$b/index.php#katalog'>Katalog</a><a href='$b/about.php'>Tentang Kami</a><a href='$b/about.php'>Kontak</a></span>
 </div>
 </footer>";
}

/* ---------- rating & ulasan (hanya data asli dari tabel reviews) ---------- */
function stars_html($val,$max=5){
 $pct=$max>0?max(0,min(100,(float)$val/$max*100)):0;$s=str_repeat('★',$max);
 $lab='Rating '.round((float)$val,1)." dari $max";
 return "<span class=stars role=img aria-label='$lab'><span class=sbase>$s</span><span class=sfill style=width:".round($pct,1)."%>$s</span></span>";
}
/* pemilih bintang tanpa JavaScript (urutan DOM 5→1 + row-reverse agar terisi dari kiri) */
function star_pick($name,$cur=5){
 $h="<div class=rvpick role=radiogroup aria-label='Pilih rating'>";
 for($i=5;$i>=1;$i--)$h.="<input type=radio name='$name' id='st$i' value=$i ".((int)$cur===$i?'checked':'')."><label for='st$i' title='$i dari 5'>★</label>";
 return $h."</div>";
}
/* ringkas rating banyak produk dalam satu query (anti N+1) */
function ratings_map($pdo,$ids){
 $ids=array_values(array_unique(array_map('intval',(array)$ids)));$out=[];
 if(!$ids)return $out;
 $in=implode(',',$ids);
 foreach($pdo->query("SELECT product_id,COUNT(*) c,AVG(rating) a FROM reviews WHERE product_id IN($in) AND hidden=0 GROUP BY product_id") as $r)
  $out[(int)$r['product_id']]=['avg'=>(float)$r['a'],'count'=>(int)$r['c']];
 return $out;
}
/* satu baris rating untuk kartu produk: angka + bintang, tanpa angka palsu bila belum ada ulasan */
function rating_line($rv){
 if(empty($rv['count']))
  return "<span class=rtag><span class=\"stars none\"><span class=sbase>".str_repeat('★',5)."</span></span><span class=rtext>Belum ada ulasan</span></span>";
 return "<span class=rtag>".stars_html($rv['avg'])."<span class=rnum>".number_format($rv['avg'],1,'.','.')."/5</span><span class=rcnt>· ".((int)$rv['count'])." ulasan</span></span>";
}
function product_rating($pdo,$pid){$m=ratings_map($pdo,[$pid]);return $m[$pid]??['avg'=>0,'count'=>0];}

/* ---------- kartu alamat baca-satu: susunan sama dengan kartu pilihan checkout ---------- */
function co_addr_card($a,$o=[]){
 if(!$a||($a['recipient']??'')==='')return '';
 $cls='addr ro'.(!empty($o['sel'])?' sel':'');
 $badges="<span class=abadges><span class=alab>".e($a['label']??'Alamat Pengiriman')."</span>"
   .(!empty($a['is_default'])?"<span class=adef>Utama</span>":'')."</span>";
 return "<div class='$cls'><div class=ab>"
  ."<div class=anm>".e($a['recipient']??'—')."</div>"
  ."<div class=aph><i class=ai>☎</i><span>".e($a['phone']??'—')."</span></div>"
  ."<div class=asep></div>"
  ."<div class=atl><i class=ai>📍</i><span>".nl2br(e(co_addr_mini($a)))."</span></div>"
  ."<div class=afoot>$badges".(!empty($o['act'])?"<span class=aact>".$o['act']."</span>":'')."</div>"
  ."</div></div>";
}
/* alamat yang tersimpan pada pesanan (pakai baris addresses bila masih ada) */
function co_order_addr($pdo,$o){
 if(!empty($o['address_id'])){
  $s=$pdo->prepare("SELECT * FROM addresses WHERE id=?");$s->execute([(int)$o['address_id']]);
  if($a=$s->fetch())return $a;
 }
 return ['recipient'=>$o['receiver']??'','phone'=>$o['receiver_phone']??'','address'=>$o['address']??'',
         'city'=>'','postal'=>'','label'=>'Alamat Pengiriman','is_default'=>0];
}

/* ---------- kelayakan pengajuan retur (satu sumber kebenaran) ----------
   Ketentuan toko: produk yang rusak/tidak sesuai/kurang dapat diajukan
   maksimal 1×24 jam sejak pesanan diterima (status dikirim/selesai). */
function co_retur_state($o){
 if(!is_array($o)||!$o)return ['ok'=>false,'why'=>'Pesanan tidak ditemukan.','deadline'=>null,'when'=>null];
 $st=(string)($o['status']??'');
 if((int)($o['paid']??0)!==1&&$st!=='diproses')
  return ['ok'=>false,'why'=>'Retur hanya dapat diajukan setelah pembayaran dikonfirmasi.','deadline'=>null,'when'=>null];
 if(!in_array($st,['dikirim','selesai'],true))
  return ['ok'=>false,'why'=>'Retur dapat diajukan setelah pesanan dikirim atau selesai. Status saat ini: '.co_order_status_text($st).'.','deadline'=>null,'when'=>null];
 $when=$o['completed_at']??$o['shipped_at']??$o['paid_at']??$o['created']??null;
 $ts=$when?strtotime($when):null;$dl=$ts?$ts+86400:null;
 if($dl&&time()>$dl)
  return ['ok'=>false,'why'=>'Batas pengajuan retur 1×24 jam sejak pesanan diterima sudah lewat ('.date('d M Y, H:i',$dl).').','deadline'=>$dl,'when'=>$when];
 return ['ok'=>true,'why'=>'','deadline'=>$dl,'when'=>$when];
}

/* ---------- kelayakan ulasan: hanya produk dari pesanan berstatus selesai ---------- */
function co_review_order($pdo,$uid,$pid){
 $s=$pdo->prepare("SELECT o.id FROM order_items oi JOIN orders o ON o.id=oi.order_id
   WHERE oi.product_id=? AND o.user_id=? AND o.status='selesai' ORDER BY o.id DESC LIMIT 1");
 $s->execute([(int)$pid,(int)$uid]);
 return $s->fetch()?:null;
}

/* label & makna status pengajuan retur (tampil di halaman pelanggan & admin) */
function co_retur_status_text($s){
 return ['menunggu'=>'Menunggu Pemeriksaan','disetujui'=>'Disetujui','ditolak'=>'Ditolak','selesai'=>'Selesai'][$s]??ucfirst((string)$s);
}
function co_retur_status_note($r){
 $t=(string)($r['type']??'kembali');
 return ['menunggu'=>'Tim kami sedang memeriksa bukti dan kondisi produk. Estimasi penanganan 1×24 jam kerja.',
  'disetujui'=>$t==='tukar'?'Pengajuan disetujui — produk pengganti sedang kami siapkan.':'Pengajuan disetujui — pengembalian dana sedang diproses sesuai metode pembayaran.',
  'ditolak'=>'Pengajuan tidak disetujui setelah pemeriksaan. Hubungi kami bila ada pertanyaan lebih lanjut.',
  'selesai'=>'Proses retur telah selesai. Terima kasih sudah menghubungi Sunfloristincraft.'][(string)($r['status']??'')]??'';
}
/* alasan retur terstruktur (pilihan di form pelanggan) */
function co_retur_reasons(){
 return ['rusak'=>'Produk rusak / cacat saat diterima','tidak_sesuai'=>'Tidak sesuai pesanan (model/warna/ukuran)',
         'kurang'=>'Jumlah kurang / tidak lengkap','lainnya'=>'Alasan lainnya'];
}

/* ---------- testimoni pelanggan (diambil dari ulasan yang benar-benar ada) ---------- */
function testi_section($pdo,$limit=6){
 $n=(int)$limit;
 $s=$pdo->prepare("SELECT r.rating,r.comment,r.created,u.name,u.avatar FROM reviews r JOIN users u ON u.id=r.user_id
   WHERE r.hidden=0 AND r.comment IS NOT NULL AND TRIM(r.comment)<>'' ORDER BY r.created DESC,r.id DESC LIMIT $n");
 $s->execute();$list=$s->fetchAll();
 $h="<section class=tsec id=testimoni><div class=sec><h2>Apa Kata Pelanggan</h2></div>";
 if(!$list){
  $h.="<div class=tempty><span class=te-ic>🌸</span><b>Belum ada testimoni</b>
   <p>Testimoni di halaman ini diambil langsung dari ulasan pelanggan yang berbelanja di Sunfloristincraft.
   Jadilah pelanggan pertama yang berbagi pengalaman setelah pesanan Anda selesai.</p></div>";
 }else{
  $h.="<div class=tgrid>";
  foreach($list as $t){
   $h.="<article class=titem>".stars_html($t['rating'])."
    <p class=tq>“".e(trim($t['comment']))."”</p>
    <div class=tp>".avatar_html($t,'tav')."
     <span class=tn><b>".e($t['name'])."</b><small>".e(date('d M Y',strtotime($t['created'])))."</small></span></div>
   </article>";
  }
  $h.="</div>";
 }
 return $h."</section>";
}
