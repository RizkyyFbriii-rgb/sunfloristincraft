<?php require 'config.php';
$u=user();if(!$u||$u['role']!='customer'){flash('Silakan masuk terlebih dahulu untuk mengajukan penukaran/pengembalian.');header('Location: '.B.'/auth.php');exit;}
$id=(int)($_GET['id']??0);
$oq=$pdo->prepare("SELECT * FROM orders WHERE id=? AND user_id=?");$oq->execute([$id,user()['id']]);$o=$oq->fetch();
if(!$o){flash('Pesanan tidak ditemukan.');header('Location: account.php');exit;}
$nq=$pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id=? AND id<=?");$nq->execute([user()['id'],$id]);$no=(int)$nq->fetchColumn();
$iq=$pdo->prepare("SELECT oi.product_id,oi.qty,oi.price,p.name,p.image FROM order_items oi JOIN products p ON p.id=oi.product_id WHERE oi.order_id=? ORDER BY oi.id");
$iq->execute([$id]);$items=$iq->fetchAll();$byId=array_column($items,null,'product_id');
$state=co_retur_state($o);              /* ketentuan & batas waktu (satu sumber kebenaran) */
$REASONS=co_retur_reasons();

/* ---------------- kirim pengajuan ---------------- */
if($_SERVER['REQUEST_METHOD']=='POST'){
 if(!$state['ok']){flash($state['why'],'err');header("Location: retur.php?id=$id");exit;}
 $pid=(int)($_POST['product_id']??0); $qty=max(1,(int)($_POST['qty']??1));
 $type=($_POST['type']??'')==='tukar'?'tukar':'kembali';
 $cat=(string)($_POST['reason_cat']??''); if(!isset($REASONS[$cat]))$cat='';
 $txt=trim((string)($_POST['reason']??''));
 if(!isset($byId[$pid])){flash('Produk tidak ada dalam pesanan ini.','err');header("Location: retur.php?id=$id");exit;}
 if($qty>$byId[$pid]['qty']){flash("Jumlah melebihi qty yang dibeli (maks {$byId[$pid]['qty']}).",'err');header("Location: retur.php?id=$id");exit;}
 if($cat===''){flash('Pilih salah satu alasan retur.','err');header("Location: retur.php?id=$id");exit;}
 if(mb_strlen($txt)<10){flash('Tulis penjelasan minimal 10 karakter agar pemeriksaan lebih cepat.','err');header("Location: retur.php?id=$id");exit;}
 if(mb_strlen($txt)>1000)$txt=mb_substr($txt,0,1000);
 $ev='';
 $f=$_FILES['evidence']??null;
 if(($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
  if($f['error']!==UPLOAD_ERR_OK||$f['size']>8*1024*1024){flash('Unggah bukti gagal: ukuran maksimal 8 MB.','err');header("Location: retur.php?id=$id");exit;}
  $ext=strtolower(pathinfo($f['name']??'',PATHINFO_EXTENSION));
  $vid=in_array($ext,['mp4','webm','mov','avi','mkv'],true);
  $img=in_array($ext,['jpg','jpeg','png','webp'],true);
  if(!$vid&&!$img){flash('Format bukti harus foto (JPG, JPEG, PNG, WEBP) atau video (MP4, WEBM, MOV, AVI, MKV).','err');header("Location: retur.php?id=$id");exit;}
  if($img&&@getimagesize($f['tmp_name'])===false){flash('File yang diunggah bukan gambar yang valid.','err');header("Location: retur.php?id=$id");exit;}
  $dir=__DIR__.'/uploads';
  if(!is_dir($dir)&&!@mkdir($dir,0777,true)){flash('Folder uploads tidak dapat dibuat.','err');header("Location: retur.php?id=$id");exit;}
  $name='ret_'.time().'_'.bin2hex(random_bytes(5)).'.'.$ext;
  if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name)){flash('Gagal menyimpan bukti ke server.','err');header("Location: retur.php?id=$id");exit;}
  $ev=$name;
 }
 try{
  $pdo->prepare("INSERT INTO returns(order_id,user_id,product_id,qty,type,reason_cat,reason,evidence,status) VALUES(?,?,?,?,?,? ,?,?, 'menunggu')")
    ->execute([$id,user()['id'],$pid,$qty,$type,$cat,$txt,$ev]);
  notify_add('retur','Pengajuan '.($type=='tukar'?'penukaran':'pengembalian')." baru (#$id)",rp($qty).' unit · '.($cat?:'tanpa kategori alasan').' — menunggu pemeriksaan',B.'/admin/returns.php',"ret:$id:".$pid);
  flash('Pengajuan '.($type=='tukar'?'penukaran':'pengembalian')." pesanan #$no terkirim — menunggu pemeriksaan tim kami.");
 }catch(Exception $x){flash('Gagal mengirim pengajuan.','err');}
 header("Location: retur.php?id=$id");exit;
}

/* ---------------- riwayat pengajuan ---------------- */
$rq=$pdo->prepare("SELECT rt.*,p.name pn,p.image pi FROM returns rt JOIN products p ON p.id=rt.product_id WHERE rt.order_id=? ORDER BY rt.id DESC");
$rq->execute([$id]);$rs=$rq->fetchAll();

shop_head('Penukaran & Pengembalian');?>
<style>
@import url('https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,600&display=swap');
.shop .wrap>p>a{color:var(--pink-d)}
/* ============ COVER HALAMAN ============ */
.rt-cover{position:relative;overflow:hidden;border-radius:22px;margin:0 0 18px;min-height:250px;display:flex;align-items:flex-end;box-shadow:0 20px 44px rgba(90,45,70,.22);isolation:isolate}
.rt-cover .rtcv-img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:center 42%;z-index:0;transform:scale(1.02)}
.rt-cover .rtcv-ov{position:absolute;inset:0;z-index:1;background:linear-gradient(100deg,rgba(38,22,40,.84) 0%,rgba(44,26,44,.66) 40%,rgba(50,30,48,.28) 72%,rgba(60,36,54,.14) 100%)}
.rt-cover .rtcv-ov:after{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(30,16,32,.28) 0%,transparent 34%,transparent 70%,rgba(30,16,32,.34) 100%)}
.rtcv-in{position:relative;z-index:2;padding:26px 30px 28px;max-width:640px;color:#fff}
.rtcv-in .backtop{position:relative;z-index:2;background:rgba(255,255,255,.16);border-color:rgba(255,255,255,.34);color:#fff;backdrop-filter:blur(4px);box-shadow:none;margin-bottom:16px;padding:7px 15px 7px 12px;font-size:12.5px}
.rtcv-in .backtop:hover{background:rgba(255,255,255,.3);border-color:rgba(255,255,255,.5);color:#fff;box-shadow:none}
.rtcv-in .backtop .bi{font-size:14px}
.rtcv-kick{display:block;font-size:11px;font-weight:700;letter-spacing:.32em;text-transform:uppercase;color:#f9c9dd;margin-bottom:6px}
.rtcv-in h1{margin:0;font-family:'Cormorant Garamond',Georgia,serif;font-weight:600;font-size:42px;line-height:1.08;letter-spacing:.01em;color:#fff;text-shadow:0 2px 18px rgba(0,0,0,.3)}
.rtcv-in h1 em{font-style:italic;color:#ffd9e8}
.rtcv-in p{margin:9px 0 0;font-size:13.5px;line-height:1.65;color:rgba(255,255,255,.86);max-width:470px}
.rtcv-chips{display:flex;gap:8px;flex-wrap:wrap;margin-top:15px;align-items:center}
.rtcv-chip{font-size:12px;font-weight:650;color:#fff;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.3);border-radius:999px;padding:5px 13px;backdrop-filter:blur(3px)}
.rtcv-chip b{color:#ffd9e8}
@media(max-width:640px){
 .rt-cover{min-height:216px;border-radius:16px}
 .rtcv-in{padding:20px 18px 22px}
 .rtcv-in h1{font-size:31px}
 .rtcv-in p{font-size:12.8px}
}
/* ============ latar bunga samar (selektif) ============ */
.rt-hist{position:relative;overflow:hidden}
.rt-hist:before{content:"";position:absolute;top:-30px;right:-40px;width:420px;height:190px;background:url('assets/banner-tentang.jpg') center 26%/cover no-repeat;opacity:.12;pointer-events:none;-webkit-mask-image:linear-gradient(to left,#000 10%,transparent 85%);mask-image:linear-gradient(to left,#000 10%,transparent 85%)}
.rt-hist>*{position:relative;z-index:1}
/* ============ grid ============ */
.rt-grid{display:grid;grid-template-columns:1.4fr .9fr;gap:18px;align-items:start}
.rt-grid .card{margin:0}
.rt-main,.rt-side{display:grid;gap:14px}
@media(max-width:880px){.rt-grid{grid-template-columns:1fr}.rt-side{order:-1}}
.card h3{display:flex;align-items:center;gap:8px;margin:0 0 13px;font-size:15.5px;color:#2b2350}
.card h3 .hk{width:5px;height:16px;border-radius:3px;background:linear-gradient(180deg,var(--pink),#f9b6d1);display:inline-block}
/* ---- ringkasan pesanan ---- */
.rt-ords{display:flex;gap:14px;flex-wrap:wrap;align-items:center;justify-content:space-between;background:linear-gradient(135deg,#fdf3f8,#fdf9ff);border:1px solid #f6e6ee;border-radius:14px;padding:12px 15px;margin-bottom:6px}
.rt-ords b{color:#2b2350}
.rt-ords .rt-om{display:flex;gap:6px 16px;flex-wrap:wrap;font-size:12.5px;color:#8a8aa3;margin-top:4px}
.rt-ords .rt-om b{color:#5f5770;font-weight:650}
.rt-rows{list-style:none;margin:6px 0 0;padding:0}
.rt-rows li{display:flex;gap:12px;align-items:center;padding:11px 0;border-bottom:1px solid #f6eff4}
.rt-rows li:last-child{border-bottom:0}
.rt-rows img,.rt-rows .ph{width:50px;height:50px;flex:0 0 50px;object-fit:cover;background:#fdeef3;border:1px solid #f6e7ee;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:21px}
.rt-rm{flex:1;min-width:0}
.rt-rm b{display:block;font-size:14px;color:#2b2350;line-height:1.4}
.rt-rm span{display:block;font-size:12.5px;color:#8a8aa3;margin-top:3px}
.rt-ra{flex:0 0 auto;font-size:12.5px;font-weight:700;color:#5f5770;background:#f7f2f7;border-radius:8px;padding:4px 9px}
.rt-rt{flex:0 0 auto;font-size:14px;font-weight:700;color:#2b2350;min-width:92px;text-align:right}
/* ---- form ---- */
label.flab{display:block;font-size:12.8px;font-weight:700;color:#5f5770;margin:15px 0 0;letter-spacing:.01em}
label.flab small{font-weight:400;color:#a294ad}
label.flab input,label.flab select,label.flab textarea{margin-top:6px}
.f2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
@media(max-width:640px){.f2{grid-template-columns:1fr}}
.rt-hint{font-size:12.3px;color:#8a8aa3;margin:6px 0 0;line-height:1.6}
/* kartu pilihan (produk & jenis) */
.rt-prods{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:10px;margin-top:7px}
.rt-pick{position:relative;display:flex;gap:10px;align-items:center;background:#fff;border:1.5px solid #f0e2ea;border-radius:14px;padding:10px 12px;cursor:pointer;transition:.15s}
.rt-pick:hover{border-color:#f5b8d2;background:#fffbfd}
.rt-pick input{position:absolute;opacity:0;pointer-events:none}
.rt-pick:has(input:checked),.rt-pick.sel{border-color:var(--pink);background:#fdf3f8;box-shadow:0 6px 16px #ee6ea122}
.rt-pick:has(input:checked):after,.rt-pick.sel:after{content:"✔";position:absolute;top:8px;right:10px;width:20px;height:20px;border-radius:50%;background:var(--pink);color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 10px #ee6ea155}
.rt-pick img,.rt-pick .ph{width:46px;height:46px;border-radius:10px;object-fit:cover;background:#f8eff4;display:flex;align-items:center;justify-content:center;flex:0 0 46px;font-size:19px}
.rt-pick b{display:block;font-size:13.5px;color:#2b2350;line-height:1.35}
.rt-pick span.rt-q{display:block;font-size:12px;color:#8a8aa3;margin-top:2px}
/* jenis pengajuan */
.rt-types{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:7px}
@media(max-width:560px){.rt-types{grid-template-columns:1fr}}
.rt-type{position:relative;display:flex;gap:10px;align-items:flex-start;border:1.5px solid #f0e2ea;border-radius:14px;padding:11px 13px;cursor:pointer;background:#fff;transition:.15s}
.rt-type:hover{border-color:#f5b8d2}
.rt-type input{position:absolute;opacity:0;pointer-events:none}
.rt-type:has(input:checked){border-color:var(--pink);background:#fdf3f8;box-shadow:0 6px 16px #ee6ea122}
.rt-type .rtic{width:34px;height:34px;flex:0 0 34px;border-radius:10px;background:#fdeef5;display:flex;align-items:center;justify-content:center;font-size:16px;color:var(--pink-d)}
.rt-type .rtic svg{width:17px;height:17px}
.rt-type b{display:block;font-size:13.5px;color:#2b2350}
.rt-type span{display:block;font-size:12px;color:#8a8aa3;margin-top:2px;line-height:1.5}
/* alasan: chips radio */
.rt-chips{display:grid;grid-template-columns:repeat(auto-fill,minmax(215px,1fr));gap:9px;margin-top:7px}
.rt-chip{position:relative;display:flex;gap:9px;align-items:center;border:1.5px solid #f0e2ea;border-radius:12px;padding:10px 12px;cursor:pointer;background:#fff;font-size:13px;color:#4a4a5c;transition:.15s;line-height:1.4}
.rt-chip:hover{border-color:#f5b8d2;background:#fffbfd}
.rt-chip input{position:absolute;opacity:0;pointer-events:none}
.rt-chip:has(input:checked){border-color:var(--pink);background:#fdf3f8;color:var(--pink-d);box-shadow:0 5px 14px #ee6ea11c}
.rt-chip .rd{width:17px;height:17px;flex:0 0 17px;border-radius:50%;border:2px solid #d9c6d4;background:#fff;position:relative;transition:.15s}
.rt-chip:has(input:checked) .rd{border-color:var(--pink)}
.rt-chip:has(input:checked) .rd:after{content:"";position:absolute;inset:3px;border-radius:50%;background:var(--pink)}
/* upload dropzone */
.rt-up{border:1.5px dashed #f0c9dd;background:linear-gradient(160deg,#fdf9fb,#fdf3f8);border-radius:16px;padding:18px 14px;margin-top:7px;text-align:center;transition:.15s;cursor:pointer}
.rt-up.over{border-color:var(--pink);background:#fdf0f6;box-shadow:0 0 0 4px #fce7f1}
.rt-up .upic{width:46px;height:46px;margin:0 auto 8px;border-radius:50%;background:#fff;display:flex;align-items:center;justify-content:center;box-shadow:0 6px 16px #ee6ea133;color:var(--pink-d)}
.rt-up .upic svg{width:22px;height:22px}
.rt-up b{display:block;font-size:14px;color:#2b2350}
.rt-up .ups{display:block;font-size:12.3px;color:#8a8aa3;margin-top:4px;line-height:1.6}
.rt-up .btn{margin-top:10px}
.rt-prev{display:flex;gap:12px;flex-wrap:wrap;margin-top:12px;justify-content:center;align-items:flex-start}
.rt-prev:empty{display:none}
.rt-thumb{position:relative;width:96px;height:96px;border-radius:14px;overflow:hidden;border:2px solid #f0d7e3;background:#fff;box-shadow:0 6px 16px #00000012}
.rt-thumb img,.rt-thumb video{width:100%;height:100%;object-fit:cover;display:block}
.rt-thumb .rt-x{position:absolute;top:4px;right:4px;width:24px;height:24px;border-radius:50%;border:0;background:#e2455f;color:#fff;font-size:12px;line-height:1;cursor:pointer;box-shadow:0 3px 8px #0003;z-index:2}
.rt-thumb .rt-nm{position:absolute;left:0;right:0;bottom:0;background:#000000a8;color:#fff;font-size:10.5px;padding:3px 5px;text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.rt-swap{display:inline-flex;gap:6px;align-items:center;font-size:12.3px;font-weight:650;color:var(--pink-d);background:#fff;border:1px solid #f0d7e3;border-radius:999px;padding:6px 14px;cursor:pointer;transition:.15s}
.rt-swap:hover{background:var(--pink);color:#fff;border-color:var(--pink)}
.rt-pvmeta{font-size:12.3px;color:#8a8aa3;text-align:center;align-self:center;max-width:240px;line-height:1.6}
.rt-pvmeta b{color:#5f5770}
/* tombol aksi */
.afbtn{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:16px}
.afbtn .btn{padding:12px 26px;font-size:14px}
.afbtn .btn.line{background:#fff}
.afbtn .rt-hint{margin:0;flex:1 1 200px}
/* ---- aside: ketentuan ---- */
.rt-terms{list-style:none;margin:0;padding:0}
.rt-terms li{display:flex;gap:9px;align-items:flex-start;font-size:13.2px;color:#5f5770;line-height:1.65;margin-bottom:9px}
.rt-terms li .tick{flex:0 0 18px;width:18px;height:18px;border-radius:50%;background:#eaf8f0;color:#159a52;font-size:10px;font-weight:800;display:flex;align-items:center;justify-content:center;margin-top:2px}
.rt-terms li b{color:#2b2350}
.rt-flow{margin-top:12px;background:#fdf9fb;border:1px solid #f6e6ee;border-radius:14px;padding:12px 13px}
.rt-flow h4{margin:0 0 10px;font-size:13px;color:#2b2350}
.rt-flow ol{list-style:none;margin:0;padding:0;counter-reset:fl}
.rt-flow li{position:relative;padding:0 0 14px 30px;counter-increment:fl;font-size:12.6px;color:#5f5770;line-height:1.55}
.rt-flow li:last-child{padding-bottom:0}
.rt-flow li:before{content:counter(fl);position:absolute;left:0;top:0;width:20px;height:20px;border-radius:50%;background:var(--pink);color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center}
.rt-flow li:not(:last-child):after{content:"";position:absolute;left:9.5px;top:22px;bottom:2px;width:1.5px;background:#f3d9e6}
.rt-flow li b{display:block;color:#2b2350;font-size:13px}
.rt-state{border-radius:14px;padding:13px 15px;font-size:13.5px;line-height:1.7}
.rt-state.ok{background:#f2fbf6;border:1px solid #cdeeda;color:#1c6b45}
.rt-state.no{background:#fff7ec;border:1px solid #f5dfc0;color:#8a5a1d}
.rt-state b{display:block;margin-bottom:4px;font-size:14px}
/* ---- riwayat: kartu modern ---- */
.rt-hd{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:14px}
.rt-hd h3{margin:0}
.rt-count{font-size:12px;font-weight:750;color:var(--pink-d);background:#fdeef5;border:1px solid #f7dbe8;border-radius:999px;padding:5px 13px}
.rt-list{display:grid;gap:14px}
.rt-card{border:1px solid #f1e6ed;border-radius:18px;background:#fff;overflow:hidden;box-shadow:0 2px 10px rgba(150,80,110,.05);transition:box-shadow .2s}
.rt-card:hover{box-shadow:0 12px 28px rgba(150,80,110,.11)}
.rt-ch{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px 18px;background:linear-gradient(135deg,#fdf6fa,#fcfbff);border-bottom:1px solid #f6ecf3}
.rt-ch-no{display:flex;gap:11px;align-items:center;min-width:0}
.rt-ch-ic{width:38px;height:38px;flex:0 0 38px;border-radius:12px;background:linear-gradient(145deg,var(--pink),#f78cb8);color:#fff;display:flex;align-items:center;justify-content:center;box-shadow:0 6px 14px #ee6ea144}
.rt-ch-ic svg{width:18px;height:18px}
.rt-ch b{display:block;font-size:14.5px;color:#2b2350}
.rt-ch small{display:block;font-size:12.2px;color:#9a93a8;margin-top:2px}
.rt-badge{display:inline-flex;align-items:center;gap:7px;font-size:12px;font-weight:750;border-radius:999px;padding:6px 14px;white-space:nowrap;border:1px solid transparent;letter-spacing:.01em}
.rt-badge i{width:7px;height:7px;border-radius:50%;background:currentColor;flex:0 0 7px}
.rt-badge.menunggu{background:#fff6e2;color:#9a6b00;border-color:#f4e3b4}
.rt-badge.disetujui{background:#e9f9ef;color:#1c7a46;border-color:#c6eed6}
.rt-badge.ditolak{background:#fdecec;color:#c0392b;border-color:#f6cfcf}
.rt-badge.selesai{background:linear-gradient(135deg,#fce7f1,#f3e8ff);color:#a0447c;border-color:#f6d6e6}
.rt-cb{display:flex;gap:13px;padding:15px 18px 0;align-items:flex-start}
/* foto riwayat: ukuran tetap agar tidak melebihi kartu & tetap proporsional di HP */
.rt-cb>img,.rt-cb>.ph{width:84px;height:84px;flex:0 0 84px;min-width:0;max-width:100%;object-fit:cover;border-radius:14px;background:#f8eff4;border:1px solid #f6ecf3;overflow:hidden}
.rt-cb>.ph{display:flex;align-items:center;justify-content:center;font-size:26px}
.rt-cb>.ph .phic{width:100%;height:100%}
.rt-cbody{flex:1;min-width:0}
.rt-cfoot{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:12px 18px 14px;margin-top:12px;border-top:1px dashed #f2e9f1}
.rt-more{display:inline-flex;align-items:center;gap:7px;font-size:12.8px;font-weight:700;color:var(--pink-d);background:#fff;border:1px solid #f0d7e3;border-radius:999px;padding:7px 16px;cursor:pointer;transition:.15s;font-family:inherit}
.rt-more:hover{background:var(--pink);color:#fff;border-color:var(--pink)}
.rt-more svg{width:12px;height:12px;transition:transform .25s}
.rt-card.open .rt-more svg{transform:rotate(180deg)}
.rt-detail{display:none;padding:0 18px 16px}
.rt-card.open .rt-detail{display:block}
.rt-detail .rt-ev{background:#fdf9fb;border:1px solid #f6ecf3;border-radius:14px;padding:12px 14px}
.rt-when{font-size:12.3px;color:#9a93a8;font-weight:500}
/* stepper status */
.rt-steps{display:flex;gap:0;margin:2px 0 12px;flex-wrap:wrap}
.rts{flex:1 1 120px;position:relative;display:flex;gap:8px;align-items:center;padding-right:10px;min-width:110px}
.rts:not(:last-child):after{content:"";position:absolute;left:26px;right:6px;top:11px;height:2px;background:#efe3ec;z-index:0}
.rts.done:not(:last-child):after{background:linear-gradient(90deg,#f58ec0,#f9b6d1)}
.rts i{position:relative;z-index:1;width:22px;height:22px;flex:0 0 22px;border-radius:50%;background:#fff;box-shadow:inset 0 0 0 2px #eadfe9;color:#b3a9bd;font-size:10px;font-weight:800;font-style:normal;display:flex;align-items:center;justify-content:center}
.rts.done i{background:linear-gradient(145deg,var(--pink),#f56fa4);color:#fff;box-shadow:0 5px 12px #ee6ea155}
.rts.now i{background:#fff;box-shadow:inset 0 0 0 2px var(--pink),0 0 0 4px #fce7f1;color:var(--pink-d)}
.rts.now i:after{content:"";width:8px;height:8px;border-radius:50%;background:var(--pink);animation:rtpl 1.4s ease-in-out infinite}
@keyframes rtpl{0%,100%{transform:scale(.7);opacity:.6}50%{transform:scale(1.15);opacity:1}}
.rts.bad i{background:#fdecec;box-shadow:inset 0 0 0 2px #f0b9b9;color:#c0392b}
.rts em{position:relative;z-index:1;font-style:normal;font-size:12px;font-weight:650;color:#a79fb4;background:#fff;padding-right:6px;white-space:nowrap}
.rts.done em,.rts.now em{color:#2b2350}
.rts.bad em{color:#c0392b}
@media(max-width:560px){.rts em{font-size:11.5px}}
.rt-ib{display:flex;gap:12px;align-items:flex-start}
.rt-ib img.rt-pi,.rt-ib .ph.rt-pi{width:56px;height:56px;border-radius:12px;object-fit:cover;background:#f8eff4;flex:0 0 56px}
.rt-meta{display:flex;flex-wrap:wrap;gap:6px 14px;font-size:12.5px;color:#6f6f80;margin-top:5px}
.rt-meta b{color:#2b2350}
.rt-reason{margin:8px 0 0;font-size:13.5px;color:#4a4a5c;line-height:1.65}
.rt-reason .rcat{display:inline-block;background:#fdeef5;color:var(--pink-d);border-radius:999px;padding:2px 10px;font-size:11.5px;font-weight:700;margin-right:6px}
.rt-note{margin:9px 0 0;font-size:12.5px;color:#8a8aa3;background:#fdf9fb;border-radius:10px;padding:8px 11px;line-height:1.6}
.rt-ev{margin-top:9px}
.rt-ev img.ev{width:74px;height:74px;object-fit:cover;border-radius:10px;border:1px solid #f0d7e3;display:block}
.rt-ev a{font-size:12.5px}
.rt-empty{text-align:center;padding:26px 14px;color:#8a8aa3;font-size:13.5px}
.rt-empty b{display:block;color:#5f5770;margin-bottom:5px;font-size:14.5px}
</style>
<!-- ============ cover halaman ============ -->
<section class=rt-cover>
 <img class=rtcv-img src="<?=B?>/assets/banner-wedding.jpeg" alt="Rangkaian bunga Sunfloristincraft">
 <span class=rtcv-ov></span>
 <div class=rtcv-in>
  <?=back_btn(B.'/account.php','Kembali ke Riwayat Pesanan')?>
  <span class=rtcv-kick>Layanan Pelanggan</span>
  <h1>Penukaran &amp; <em>Pengembalian</em></h1>
  <p>Ajukan pengembalian dana atau penukaran produk dengan proses yang cepat, transparan, dan selalu terpantau hingga selesai.</p>
  <div class=rtcv-chips>
   <span class=rtcv-chip>Pesanan <b>#<?=$o['id']?></b></span>
   <span class=rtcv-chip>Dibuat <b><?=e(date('d M Y',strtotime($o['created'])))?></b></span>
   <span class="tag <?=e($o['status'])?>"><?=str_replace('_',' ',e($o['status']))?></span>
  </div>
 </div>
</section>

<div class="rt-grid">
 <div class=rt-main>

  <!-- ============ ringkasan pesanan & produk ============ -->
  <div class=card>
   <h3><i class=hk></i>Ringkasan Produk</h3>
   <div class=rt-ords>
    <div>
     <b>Pesanan #<?=$o['id']?></b>
     <div class=rt-om>
      <span>Dibuat <b><?=e($o['created'])?></b></span>
      <span>Total <b><?=rp($o['total'])?></b></span>
      <span>Ongkir <b><?=($o['shipping_cost']?(int)$o['shipping_cost']>0?rp($o['shipping_cost']):'Gratis':'Gratis')?></b><?=(!empty($o['ship_km'])?' · '.co_km_fmt($o['ship_km']).' km':'')?></span>
     </div>
    </div>
    <span class="tag <?=e($o['status'])?>"><?=str_replace('_',' ',e($o['status']))?></span>
   </div>
   <ul class=rt-rows>
    <?php foreach($items as $r){?>
     <li><?=img($r['image'],$r['name'])?>
      <span class=rt-rm><b><?=e($r['name'])?></b><span><?=rp($r['price'])?> × <?=$r['qty']?> dibeli</span></span>
      <span class=rt-ra>×<?=$r['qty']?></span>
      <span class=rt-rt><?=rp($r['price']*$r['qty'])?></span></li>
    <?php }?>
   </ul>
  </div>

  <?php if($state['ok']){?>
  <div class=card>
   <h3><i class=hk></i>Ajukan Pengajuan</h3>
   <form method=post enctype=multipart/form-data id=rt-form data-loading>
    <label class=flab>Pilih Produk yang Diretur</label>
    <div class=rt-prods data-pick>
     <?php foreach($items as $i=>$r){?>
      <label class="rt-pick<?=($i===0?' sel':'')?>">
       <input type=radio name=product_id value="<?=$r['product_id']?>" <?=($i===0?'checked':'')?> data-qty="<?=$r['qty']?>">
       <?=img($r['image'],$r['name'])?>
       <div style=min-width:0><b><?=e($r['name'])?></b><span class=rt-q>Stok dibeli ×<?=$r['qty']?> · <?=rp($r['price'])?></span></div>
      </label>
     <?php }?>
    </div>

    <div class=f2 style="margin-top:4px">
     <div>
      <label class=flab>Jenis Pengajuan</label>
      <div class=rt-types>
       <label class=rt-type>
        <input type=radio name=type value=kembali checked>
        <span class=rtic><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="6" width="19" height="12" rx="2.5"/><circle cx="12" cy="12" r="2.6"/><path d="M6 12h.01M18 12h.01"/></svg></span>
        <span><b>Pengembalian</b><span>Dana dikembalikan setelah bukti diperiksa tim kami.</span></span>
       </label>
       <label class=rt-type>
        <input type=radio name=type value=tukar>
        <span class=rtic><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h13l-3.5-3.5M20 16H7l3.5 3.5"/></svg></span>
        <span><b>Penukaran</b><span>Produk pengganti dikirim setelah pengajuan disetujui.</span></span>
       </label>
      </div>
     </div>
     <div>
      <label class=flab for=rt-qty>Jumlah <small>(maks sesuai yang dibeli)</small></label>
      <input type=number name=qty id=rt-qty min=1 max="<?=$items[0]['qty']?>" value=1>
     </div>
    </div>

    <label class=flab>Alasan Retur <small>(pilih salah satu)</small></label>
    <div class=rt-chips>
     <?php foreach($REASONS as $k=>$v){?>
      <label class=rt-chip><input type=radio name=reason_cat value="<?=e($k)?>"><span class=rd></span><?=e($v)?></label>
     <?php }?>
    </div>

    <label class=flab>Penjelasan <small>(wajib, 10–1000 karakter — sebutkan kondisi produk)</small>
     <textarea name=reason rows=3 minlength=10 maxlength=1000 required placeholder="Contoh: bunga patah di sisi kiri dan kemasan penyok saat paket diterima."></textarea></label>

    <label class=flab>Foto / Video Bukti <small>(opsional, membantu pemeriksaan lebih cepat)</small></label>
    <div class=rt-up id=rt-drop>
     <span class=upic><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M17 8l-5-5-5 5"/><path d="M12 3v12"/></svg></span>
     <b>Tarik & letakkan file ke sini</b>
     <span class=ups>JPG, JPEG, PNG, WEBP atau video MP4 — maksimal 8 MB.<br>Foto dapat diganti atau dihapus sebelum dikirim.</span>
     <button type=button class="btn line" id=rt-pick-btn>Pilih Foto</button>
     <input type=file name=evidence id=rt-file accept="image/jpeg,image/png,image/webp,video/*" style="display:none">
     <div class=rt-prev id=rt-prev></div>
    </div>

    <div class=afbtn>
     <button class=btn>Kirim Pengajuan Retur</button>
     <a class="btn line" href="<?=B?>/account.php">Kembali</a>
     <span class=rt-hint>Dengan mengirim, Anda menyetujui ketentuan retur toko.</span>
    </div>
   </form>
  </div>
  <?php }else{?>
  <div class=card>
   <h3><i class=hk></i>Ajukan Pengajuan</h3>
   <div class="rt-state no"><b>Pengajuan belum dapat diajukan untuk pesanan ini</b><?=e($state['why'])?>
    <?=($state['deadline']?'<br>Batas waktu: '.date('d M Y, H:i',$state['deadline']).' (1×24 jam sejak pesanan diterima).':'')?>
    <br>Pastikan pesanan berstatus <b>dikirim</b> atau <b>selesai</b> dan masih dalam masa 1×24 jam sejak diterima.</div>
   <p class=rt-hint style="margin-top:12px">Ada masalah dengan pesanan di luar ketentuan di atas? Hubungi WhatsApp <b>0852 2160 4934</b> dan sebutkan pesanan #<?=$o['id']?>.</p>
  </div>
  <?php }?>
 </div>

 <aside class=rt-side>
  <div class=card>
   <h3><i class=hk></i>Ketentuan &amp; Proses Retur</h3>
   <ul class=rt-terms>
    <li><span class=tick>✔</span><span><b>Batas waktu 1×24 jam</b> sejak pesanan diterima (status dikirim/selesai).</span></li>
    <li><span class=tick>✔</span><span><b>Syarat:</b> produk rusak, tidak sesuai pesanan, atau jumlah kurang — disertai foto/video bukti.</span></li>
    <li><span class=tick>✔</span><span><b>Produk yang sudah dipakai/dicuci</b> tidak dapat diajukan. Keputusan tim kami final setelah bukti diperiksa.</span></li>
   </ul>
   <div class=rt-flow>
    <h4>Proses pengajuan</h4>
    <ol>
     <li><b>Kirim pengajuan</b>Lengkapi alasan &amp; unggah bukti.</li>
     <li><b>Pemeriksaan 1×24 jam kerja</b>Tim kami memverifikasi bukti &amp; kondisi produk.</li>
     <li><b>Keputusan &amp; penyelesaian</b>Dana 3–5 hari kerja, atau produk pengganti dikirim.</li>
    </ol>
   </div>
   <?php if($state['ok']){?>
    <div class="rt-state ok" style="margin-top:12px"><b>Pesanan ini memenuhi syarat</b>Batas pengajuan sampai <?=date('d M Y, H:i',$state['deadline'])?>.</div>
   <?php }?>
  </div>
 </aside>
</div>

<div class="card rt-hist" style="margin-top:18px">
 <div class=rt-hd>
  <h3><i class=hk></i>Status &amp; Riwayat Pengajuan</h3>
  <?php if($rs)echo '<span class=rt-count>'.count($rs).' pengajuan</span>'?>
 </div>
 <?php if(!$rs){?>
  <div class=rt-empty><b>Belum ada pengajuan untuk pesanan ini</b>Pengajuan retur yang Anda kirim akan tampil di sini lengkap dengan status pemeriksaannya.</div>
 <?php }else{?>
  <div class=rt-list>
  <?php foreach($rs as $r){
   $cat=$REASONS[$r['reason_cat']??'']??null;
   $stt=co_retur_status_text($r['status']);
   $st=(string)$r['status'];
   /* stepper: terkirim → pemeriksaan → keputusan */
   $s2=($st==='menunggu')?'now':'done';
   if($st==='menunggu'){$s3='todo';$s3lab='Menunggu keputusan';}
   elseif($st==='ditolak'){$s3='bad';$s3lab='Ditolak';}
   elseif($st==='selesai'){$s3='done';$s3lab='Selesai';}
   else{$s3='now';$s3lab='Disetujui';}
   $adaEv=($r['evidence']??'')!=='';
   ?>
   <article class=rt-card>
    <div class=rt-ch>
     <div class=rt-ch-no>
      <span class=rt-ch-ic><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 4H7a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2"/><rect x="9" y="2.5" width="6" height="3.5" rx="1.2"/><path d="M9 11h6M9 15h4"/></svg></span>
      <div style=min-width:0>
       <b>Pengajuan #<?=$r['id']?> · <?=($r['type']=='tukar'?'Penukaran':'Pengembalian')?></b>
       <small>Diajukan <?=e(date('d M Y, H:i',strtotime($r['created'])))?> · Pesanan #<?=$o['id']?></small>
      </div>
     </div>
     <span class="rt-badge <?=e($st)?>"><i></i><?=e($stt)?></span>
    </div>
    <div style="padding:15px 18px 0">
     <div class=rt-steps>
      <span class="rts done"><i>✔</i><em>Terkirim</em></span>
      <span class="rts <?=$s2?>"><i></i><em>Pemeriksaan</em></span>
      <span class="rts <?=$s3?>"><i></i><em><?=e($s3lab)?></em></span>
     </div>
    </div>
    <div class=rt-cb>
     <?=img($r['pi'],$r['pn'])?>
     <div class=rt-cbody>
      <b style="font-size:14px;color:#2b2350"><?=e($r['pn'])?></b>
      <div class=rt-meta><span>Jumlah: <b><?=$r['qty']?></b></span></div>
      <p class=rt-reason><?=($cat?'<span class=rcat>'.e($cat).'</span>':'')?><?=e($r['reason'])?></p>
      <p class=rt-note><b style="color:var(--pink-d)"><?=e($stt)?></b> — <?=e(co_retur_status_note($r))?></p>
     </div>
    </div>
    <div class=rt-cfoot>
     <span class=rt-when><?=($adaEv?'Ada foto/video bukti terlampir':'Tanpa foto bukti')?></span>
     <button type=button class=rt-more>Lihat Detail<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg></button>
    </div>
    <div class=rt-detail>
     <div class=rt-ev><?=($adaEv?('<span style="font-size:12.5px;color:#8a8aa3;display:block;margin-bottom:7px">Bukti terlampir</span>'.evlink($r['evidence'])):'<span style="font-size:12.5px;color:#b0a9bd">Tanpa foto bukti — pengajuan tetap kami periksa.</span>')?></div>
    </div>
   </article>
  <?php }?>
  </div>
 <?php }?>
</div>

<script>
(function(){
 var form=document.getElementById('rt-form');if(!form)return;
 /* pilih produk: batas jumlah ikut qty yang dibeli */
 var qty=document.getElementById('rt-qty');
 form.addEventListener('change',function(e){
  var lab=e.target.closest?e.target.closest('.rt-pick'):null;
  if(e.target.name==='product_id'){
   form.querySelectorAll('.rt-pick').forEach(function(x){x.classList.remove('sel')});
   if(lab)lab.classList.add('sel');
   var m=parseInt(e.target.getAttribute('data-qty'),10)||1;
   if(qty){qty.max=m;if(parseInt(qty.value,10)>m)qty.value=m;}
  }
 });
 /* foto bukti: dropzone + preview + hapus/ganti sebelum dikirim */
 var fi=document.getElementById('rt-file'),pv=document.getElementById('rt-prev'),pb=document.getElementById('rt-pick-btn'),drop=document.getElementById('rt-drop');
 if(pb)pb.addEventListener('click',function(e){e.stopPropagation();fi.click()});
 if(drop)drop.addEventListener('click',function(e){if(e.target.closest('button'))return;fi.click()});
 function clearAll(){fi.value='';if(pv)pv.innerHTML='';}
 window.rtRemove=function(){clearAll()};
 function show(f){
  if(!f)return;
  if(f.size>8*1024*1024){alert('Ukuran file maksimal 8 MB.');clearAll();return;}
  var isImg=/^image\/(jpeg|png|webp)$/.test(f.type);
  var isVid=/^video\//.test(f.type);
  if(!isImg&&!isVid){alert('Format harus JPG, JPEG, PNG, WEBP, atau video.');clearAll();return;}
  if(pv)pv.innerHTML='';
  var wrap=document.createElement('div');wrap.className='rt-thumb';
  var url=URL.createObjectURL(f);
  var media=document.createElement(isVid?'video':'img');
  if(isVid){media.src=url;media.muted=true;}else{media.src=url;media.alt='Foto bukti';}
  var x=document.createElement('button');x.type='button';x.className='rt-x';x.innerHTML='&#10005;';
  x.title='Hapus foto ini';x.addEventListener('click',function(e){e.stopPropagation();URL.revokeObjectURL(url);clearAll();});
  var nm=document.createElement('span');nm.className='rt-nm';nm.textContent=f.name;
  wrap.appendChild(media);wrap.appendChild(x);wrap.appendChild(nm);
  if(pv){
   var meta=document.createElement('span');meta.className='rt-pvmeta';
   meta.innerHTML='<b>Bukti siap dikirim</b><br>File tervalidasi — hapus atau ganti bila perlu.';
   var swap=document.createElement('button');swap.type='button';swap.className='rt-swap';swap.textContent='Ganti foto';
   swap.addEventListener('click',function(e){e.stopPropagation();fi.click();});
   pv.appendChild(wrap);pv.appendChild(meta);pv.appendChild(swap);
  }
 }
 if(fi)fi.addEventListener('change',function(){show(fi.files&&fi.files[0])});
 /* drag & drop */
 if(drop){
  ['dragenter','dragover'].forEach(function(ev){drop.addEventListener(ev,function(e){e.preventDefault();drop.classList.add('over')})});
  ['dragleave','drop'].forEach(function(ev){drop.addEventListener(ev,function(e){e.preventDefault();drop.classList.remove('over')})});
  drop.addEventListener('drop',function(e){
   var fs=e.dataTransfer&&e.dataTransfer.files;if(!fs||!fs.length)return;
   try{fi.files=fs;}catch(err){}
   show(fs[0]);
  });
 }
})();
/* kartu riwayat: buka/tutup detail lampiran */
document.querySelectorAll('.rt-more').forEach(function(b){
 b.addEventListener('click',function(){
  var c=b.closest?b.closest('.rt-card'):null;
  if(c)c.classList.toggle('open');
 });
});
</script>
<?php shop_foot();