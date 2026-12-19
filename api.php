<?php
/* API mini untuk halaman checkout / pembayaran (status pembayaran) */
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

function j($a){echo json_encode($a,JSON_UNESCAPED_UNICODE);exit;}
if(!user())j(['ok'=>0,'msg'=>'Silakan masuk terlebih dahulu.']);
$a=(string)($_GET['a']??'');
$id=(int)($_GET['id']??0);

if($a==='status'){
 $s=$pdo->prepare("SELECT * FROM orders WHERE id=?");$s->execute([$id]);$o=$s->fetch();
 if(!$o||((int)$o['user_id']!==(int)user()['id']&&user()['role']!='admin'))j(['ok'=>0,'msg'=>'Pesanan tidak ditemukan.']);
 $expired=co_is_expired($o);
 $ps=$expired?'kedaluwarsa':(string)$o['payment_status'];
 if((int)$o['paid']===1)$ps='berhasil';
 if($o['status']==='dibatalkan')$ps='dibatalkan';
 $okState=$ps==='berhasil';
 $txt=co_pay_status_text($ps).' — pesanan #'.$o['id'];
 if(!empty($o['payment_deadline'])&&$ps==='menunggu_pembayaran')$txt.=' · batas '.$o['payment_deadline'];
 j(['ok'=>1,'ok_state'=>$okState,'text'=>$txt,'status'=>$ps,'paid'=>(int)$o['paid'],
    'changed'=>($ps!==(string)$o['payment_status']||$expired),
    'reload'=>in_array($ps,['berhasil','kedaluwarsa','dibatalkan'],true)]);
}
/* Kutipan ongkir Kurir Toko (berbasis jarak) — dipanggil JS saat alamat /
   jasa pengiriman dipilih, agar angka pastinya langsung tampil di langkah 1.
   Hasilnya juga disimpan ke session supaya konsisten dengan render server. */
if($a==='shipquote'){
 $ships=co_shipping();
 $ship=(string)($_GET['ship']??'');$aid=(int)($_GET['addr']??0);
 if(!isset($ships[$ship])||empty($ships[$ship]['dist']))j(['ok'=>0,'msg'=>'Jasa pengiriman tidak dikenal.']);
 $s=$pdo->prepare("SELECT * FROM addresses WHERE id=? AND user_id=?");$s->execute([$aid,(int)user()['id']]);
 if(!($addr=$s->fetch()))j(['ok'=>0,'msg'=>'Alamat tidak ditemukan.']);
 $res=co_ship_quote($pdo,$addr,$ship);
 $q=['addr_id'=>$aid,'mode'=>$res['mode'],'km'=>$res['km'],'fee'=>(int)$res['fee'],'ok'=>$res['ok'],'msg'=>$res['msg']];
 if(!isset($_SESSION['co'])||!is_array($_SESSION['co']))$_SESSION['co']=[];
 $_SESSION['co']['addr_id']=$aid;$_SESSION['co']['ship']=$ship;$_SESSION['co']['ship_q']=$q;
 j(['ok'=>1,'okq'=>$res['ok']?1:0,'fee'=>(int)$res['fee'],'km'=>$res['km'],
    'km_fmt'=>($res['km']!==null?co_km_fmt($res['km']):''),'msg'=>(string)$res['msg']]);
}
j(['ok'=>0,'msg'=>'Permintaan tidak dikenal.']);
