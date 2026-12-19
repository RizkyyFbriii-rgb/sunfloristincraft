<?php
/* =========================================================
   ONGKOS KIRIM KURIR TOKO BERBASIS JARAK
   ---------------------------------------------------------
   - Jarak dihitung dari rute mengemudi NYATA (OSRM/OpenStreetMap)
     antara lokasi toko dan alamat pelanggan (di-geocode Nominatim,
     dengan cadangan Nominatim terstruktur & Photon).
   - Hasil geocoding & rute di-cache di tabel geo_cache agar hemat request.
   - Tarif & lokasi toko dapat diubah lewat ship_cfg() saja.
   ========================================================= */

function ship_cfg(){
 return [
  /* Lokasi toko (alamat resmi yang tertera di halaman Tentang Kami).
     Nilai bawaan = koordinat presisi hasil geocoding; dapat diperbarui
     bersama alamatnya lewat Pengaturan Toko. */
  'store'=>st_get('store_address','Jl. Komjen. Pol. M. Jasin No.13, Tugu, Kec. Cimanggis, Kota Depok, Jawa Barat 16451, Indonesia'),
  'store_lat'=>(float)st_get('store_lat','-6.3550218'),
  'store_lng'=>(float)st_get('store_lng','106.8471288'),

  /* Tarif: kelipatan 0,5 km terdekat ke atas (min. 3 km) x Rp 2.000
     3 km = 6.000 · 3,5 km = 7.000 · 4 km = 8.000 · 4,5 km = 9.000 */
  'courier'=>'Kurir Toko',
  'base_km'=>3,
  'base_fee'=>(int)st_get('ship_base_fee',6000),
  'per_km'=>(int)st_get('ship_per_km',2000),
  'step'=>0.5,             /* penampilan jarak selalu kelipatan 0,5 km */

  /* Tarif cadangan bila layanan peta tidak dapat dihubungi
     (TIDAK menampilkan jarak palsu — hanya biaya tetap berlabel). */
  'fallback_fee'=>15000,

  /* Layanan peta */
  'geocode_url'=>'https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=id&q=',
  'geo_struct_url'=>'https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=id',
  'photon_url'=>'https://photon.komoot.io/api/?limit=1&q=',   /* cadangan bila Nominatim tidak mengenali alamat */
  'route_url'=>'https://router.project-osrm.org/route/v1/driving/%F,%F;%F,%F?overview=false',
  'ua'=>'SunfloristincraftShop/1.0 (kontak: sunfloristincraft@gmail.com)',
  'timeout'=>6,
  'cache_days'=>60,
 ];
}

/* ---------------- HTTP kecil (curl, fallback stream) ---------------- */
function co_http_get($url,$timeout=6,$ua=''){
 if($url===''||$url===null)return null;
 $ua=$ua?:'SunfloristincraftShop/1.0';
 if(function_exists('curl_init')){
  $c=curl_init($url);
  curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>$timeout,CURLOPT_CONNECTTIMEOUT=>min($timeout,4),
   CURLOPT_FOLLOWLOCATION=>true,CURLOPT_MAXREDIRS=>3,CURLOPT_USERAGENT=>$ua]);
  $r=curl_exec($c);curl_close($c);
  if($r!==false&&$r!=='')return $r;
 }
 $ctx=stream_context_create(['http'=>['timeout'=>$timeout,'header'=>"User-Agent: $ua\r\n"]]);
 $r=@file_get_contents($url,false,$ctx);
 return ($r!==false&&$r!=='')?$r:null;
}

/* ---------------- geocoding (Nominatim/Photon + cache) ---------------- */
/* inti cache bersama: hasil positif dipakai selamanya, negatif dicoba ulang
   setelah 1 hari. Kunci diberi awalan per sumber agar tidak saling tabrak. */
function co_geo_cached($pdo,$key,$label,$fetch){
 $h=md5($key);
 try{
  $s=$pdo->prepare("SELECT lat,lng,ok,created FROM geo_cache WHERE qhash=?");$s->execute([$h]);
  if($r=$s->fetch()){
   if(!(int)$r['ok']){ /* hasil negatif: coba lagi setelah 1 hari */
    if(strtotime($r['created'])>time()-86400)return null;
   } else return ['lat'=>(float)$r['lat'],'lng'=>(float)$r['lng']];
  }
 }catch(Throwable $e){}
 $pt=$fetch();
 if(!$pt){ /* gagal: cache negatif (bila sudah ada, perbarui waktunya agar retry tetap 1 hari) */
  try{$pdo->prepare("INSERT INTO geo_cache(qhash,query,lat,lng,ok) VALUES(?,?,0,0,0) ON DUPLICATE KEY UPDATE ok=0,created=NOW()")->execute([$h,mb_substr($label,0,255)]);}catch(Throwable $e){}
  return null;
 }
 try{$pdo->prepare("INSERT INTO geo_cache(qhash,query,lat,lng,ok) VALUES(?,?,?,?,1) ON DUPLICATE KEY UPDATE lat=VALUES(lat),lng=VALUES(lng),ok=1,created=NOW()")->execute([$h,mb_substr($label,0,255),$pt['lat'],$pt['lng']]);}catch(Throwable $e){}
 return $pt;
}

/* sumber 1: Nominatim — teks bebas */
function co_geocode($pdo,$query){
 $query=trim((string)$query);if($query==='')return null;
 $cfg=ship_cfg();
 return co_geo_cached($pdo,'N|'.strtolower($query),$query,function()use($cfg,$query){
  $raw=co_http_get($cfg['geocode_url'].urlencode($query),$cfg['timeout'],$cfg['ua']);
  $j=$raw?json_decode($raw,true):null;
  return (is_array($j)&&isset($j[0]['lat'],$j[0]['lon']))?['lat'=>(float)$j[0]['lat'],'lng'=>(float)$j[0]['lon']]:null;
 });
}

/* sumber 2: Nominatim — query terstruktur (street & city terpisah), paling
   teliti untuk alamat Indonesia yang ditulis panjang lengkap */
function co_geocode_struct($pdo,$street,$city,$pos=''){
 $street=trim((string)$street);$city=trim((string)$city);$pos=trim((string)$pos);
 if($street===''||$city==='')return null;
 $cfg=ship_cfg();
 $url=$cfg['geo_struct_url'].'&street='.urlencode($street).'&city='.urlencode($city).($pos!==''?'&postalcode='.urlencode($pos):'');
 return co_geo_cached($pdo,'S|'.strtolower("$street|$city|$pos"),"$street, $city",function()use($cfg,$url){
  $raw=co_http_get($url,$cfg['timeout'],$cfg['ua']);
  $j=$raw?json_decode($raw,true):null;
  return (is_array($j)&&isset($j[0]['lat'],$j[0]['lon']))?['lat'=>(float)$j[0]['lat'],'lng'=>(float)$j[0]['lon']]:null;
 });
}

/* sumber 3 (cadangan): Photon — index OpenStreetMap yang lebih sering
   mengenali nama jalan Indonesia ketika Nominatim kosong */
function co_photon($pdo,$query){
 $query=trim((string)$query);if($query==='')return null;
 $cfg=ship_cfg();
 return co_geo_cached($pdo,'P|'.strtolower($query),$query,function()use($cfg,$query){
  $raw=co_http_get($cfg['photon_url'].urlencode($query),$cfg['timeout'],$cfg['ua']);
  $j=$raw?json_decode($raw,true):null;
  $c=(is_array($j)&&isset($j['features'][0]['geometry']['coordinates']))?$j['features'][0]['geometry']['coordinates']:null;
  return (is_array($c)&&isset($c[0],$c[1]))?['lat'=>(float)$c[1],'lng'=>(float)$c[0]]:null;
 });
}

/* jarak garis lurus (haversine) dalam km — hanya untuk menyaring hasil geocoding */
function co_km_dist($a,$b){
 $R=6371;$dLat=deg2rad($b['lat']-$a['lat']);$dLng=deg2rad($b['lng']-$a['lng']);
 $x=sin($dLat/2)**2+cos(deg2rad($a['lat']))*cos(deg2rad($b['lat']))*sin($dLng/2)**2;
 return 2*$R*asin(min(1,sqrt($x)));
}

/* Pilih hasil pertama yang jatuh wajar dekat jangkauan kota.
   Urutan sumber: Nominatim teks bebas → Nominatim terstruktur ($struct) →
   Photon. Photon memakai jangkauan lebih ketat (20 km) agar jalan dengan
   nama serupa di kota sebelah tidak pernah diterima. */
function co_geocode_best($pdo,$cands,$anchor=null,$maxKm=45,$struct=[]){
 $near=function($pt,$km)use($anchor){return $pt&&(!$anchor||co_km_dist($pt,$anchor)<=$km);};
 foreach($cands as $q){$pt=co_geocode($pdo,$q);if($near($pt,$maxKm))return $pt;}
 foreach($struct as $sc){
  $pt=co_geocode_struct($pdo,$sc[0],$sc[1],$sc[2]??'');
  if($near($pt,$maxKm))return $pt;
 }
 foreach($cands as $q){$pt=co_photon($pdo,$q);if($near($pt,20))return $pt;}
 return null;
}

/* beberapa kandidat kueri: dari paling spesifik ke paling umum
   (hanya kandidat bertingkat jalan — hasil kota-umum tidak dipakai
    agar jarak tidak pernah mengaku untuk alamat yang tidak dikenali).
   Catatan: kueri ber-nomor rumah & alamat panjang lengkap sering tidak
   dikenali layanan peta, sehingga ditambahkan kueri pendek (nama jalan +
   kota) yang jauh lebih sering berhasil — untuk hitungan ongkir, tingkat
   jalan sudah cukup akurat. */
function co_geocode_addr($pdo,$a){
 $street=trim((string)($a['address']??''));$city=trim((string)($a['city']??''));$pos=trim((string)($a['postal']??''));
 $anchor=null;
 if($city!=='')$anchor=co_geocode($pdo,"$city, Indonesia")??co_geocode($pdo,"$city, Jawa Barat, Indonesia");
 if(!$anchor)$anchor=co_store_point($pdo);            /* cadangan: titik toko sebagai jangkauan wajar */
 $street2=preg_replace('/\s+(no\.?|nomor)?\s*\d+[a-zA-Z]?\s*(\/\s*\d+)?$/i','',$street);
 $core=trim(preg_replace('/\s*,.*$/s','',$street2));   /* bagian nama jalan saja (buang RT/RW, kelurahan...) */
 $core2=trim(preg_replace('/\s+(no\.?|nomor)?\s*\d+[a-zA-Z]?\s*(\/\s*\d+)?$/i','',$core)); /* tanpa nomor rumah */
 $cands=[];
 $push=function($s)use(&$cands){$s=trim((string)$s);if($s!==''&&!in_array($s,$cands,true))$cands[]=$s;};
 if($street!==''){
  /* dari paling spesifik ke paling umum. Nama jalan murni (tanpa nomor rumah)
     didahulukan: data peta Indonesia jarang menyimpan nomor rumah, sehingga
     kueri ber-nomor justru sering kosong. Untuk hitungan ongkir, tingkat
     jalan sudah cukup akurat. */
  if($city!==''){
   $push("$core2, $city, Indonesia");
   $push("$core, $city, Indonesia");
   $push("$street2, $city, Indonesia");
   $push("$core2, $city, Jawa Barat, Indonesia");
   if($pos!=='')$push("$street2, $city, $pos, Indonesia");
  }
  $push("$street2, Indonesia");
  $push("$core2, Indonesia");
 }
 $struct=[];
 if($city!==''){
  foreach([$core2,$core,$street2] as $st){
   $st=trim((string)$st);if($st==='')continue;
   $sc=[$st,$city];
   if(!in_array($sc,$struct,true))$struct[]=$sc;
  }
 }
 return co_geocode_best($pdo,$cands,$anchor,45,$struct);
}
function co_store_point($pdo){
 $cfg=ship_cfg();
 if($cfg['store_lat']!==null&&$cfg['store_lng']!==null)return ['lat'=>(float)$cfg['store_lat'],'lng'=>(float)$cfg['store_lng']];
 $cands=[$cfg['store'],'Jalan Komjen Pol M Jasin, Kelapa Dua, Depok, Indonesia',
   'Jalan Komjen Pol M Jasin, Depok, Indonesia','Jl. Komjen Pol M Jasin, Depok, Jawa Barat, Indonesia',
   'Kelapa Dua, Depok, Jawa Barat, Indonesia'];
 return co_geocode_best($pdo,$cands);
}

/* ---------------- routing jarak (OSRM) — hasilnya di-cache agar tidak dihitung ulang ---------------- */
function co_route_km($lat1,$lng1,$lat2,$lng2,$pdo=null){
 $cfg=ship_cfg();
 $key=md5('R|'.round((float)$lat1,6).','.round((float)$lng1,6).'>'.round((float)$lat2,6).','.round((float)$lng2,6));
 if($pdo)try{                                        /* pakai cache bila rute yang sama pernah dihitung */
  $s=$pdo->prepare("SELECT km FROM geo_cache WHERE qhash=? AND ok=1 AND km IS NOT NULL");$s->execute([$key]);
  if(($r=$s->fetch())&&(float)$r['km']>0)return (float)$r['km'];
 }catch(Throwable $e){}
 $url=sprintf($cfg['route_url'],$lng1,$lat1,$lng2,$lat2);   /* OSRM: lon,lat */
 $raw=co_http_get($url,$cfg['timeout'],$cfg['ua']);
 if(!$raw)return null;
 $j=json_decode($raw,true);
 if(!is_array($j)||($j['code']??'')!=='Ok'||!isset($j['routes'][0]['distance']))return null;
 $km=(float)$j['routes'][0]['distance']/1000;
 if($pdo)try{$pdo->prepare("INSERT IGNORE INTO geo_cache(qhash,query,lat,lng,ok,km) VALUES(?,?,?,?,1,?)")
  ->execute([$key,'route '.round($lat1,6).','.round($lng1,6).' -> '.round($lat2,6).','.round($lng2,6),(float)$lat2,(float)$lng2,$km]);}catch(Throwable $e){}
 return $km;
}

/* ---------------- pembulatan & tarif ---------------- */
function co_km_fmt($km){
 $km=(float)$km;
 $s=(fmod($km,1)==0)?(string)(int)$km:number_format($km,1,',','.');
 return $s;
}

/* ongkir = MAX(base_km, BULAT KE ATAS jarak per 0,5 km) x per_km
   3 km → 6.000 · 3,5 km → 7.000 · 4 km → 8.000 · 4,5 km → 9.000 */
function co_fee_from_km($km){
 $cfg=ship_cfg();
 $step=(float)($cfg['step']??0.5);if($step<=0)$step=0.5;
 $km=max(0,(float)$km);
 $billed=max((float)$cfg['base_km'],ceil($km/$step)*$step);   /* kelipatan 0,5 ke atas, minimal 3 km */
 return (int)round($billed*$cfg['per_km']);
}

/* ---------------- kutipan ongkir untuk sebuah alamat ---------------- */
function co_ship_quote($pdo,$addr,$method=null){
 $cfg=ship_cfg();
 if($method===null)$method=$cfg['courier'];
 $ships=co_shipping();
 $m=$ships[$method]??null;
 if(!$m)return ['ok'=>true,'mode'=>'tetap','km'=>null,'fee'=>0,'msg'=>''];
 if(empty($m['dist']))return ['ok'=>true,'mode'=>'tetap','km'=>null,'fee'=>(int)$m['fee'],'msg'=>'Tarif tetap, tidak bergantung pada jarak.'];

 $to=co_geocode_addr($pdo,$addr);
 $from=co_store_point($pdo);
 if(!$to||!$from)return [
  'ok'=>false,'mode'=>'tetap','km'=>null,'fee'=>(int)$cfg['fallback_fee'],
  'msg'=>'Layanan peta belum dapat menghitung jarak ke alamat ini. Dikenakan tarif tetap '
        .rp($cfg['fallback_fee']).' (bukan perhitungan jarak) — hubungi kami bila perlu pengecekan ongkir.'];

 $raw=co_route_km($from['lat'],$from['lng'],$to['lat'],$to['lng'],$pdo);
 if($raw===null)return [
  'ok'=>false,'mode'=>'tetap','km'=>null,'fee'=>(int)$cfg['fallback_fee'],
  'msg'=>'Layanan rute jarak sedang tidak tersedia. Dikenakan tarif tetap '
        .rp($cfg['fallback_fee']).' (bukan perhitungan jarak) — hubungi kami bila perlu pengecekan ongkir.'];

 $show=ceil($raw*2)/2;                 /* bulatkan ke atas ke kelipatan 0,5 km */
 $fee=co_fee_from_km($show);           /* tarif: kelipatan 0,5 km x Rp 2.000 (min. 3 km) */
 return ['ok'=>true,'mode'=>'jarak','km'=>$show,'km_raw'=>$raw,'fee'=>$fee,
  'msg'=>'Jarak rute mengemudi '.co_km_fmt($show).' km (asli '.co_km_fmt($raw).' km) — ongkir '.rp($fee).' (Rp 2.000/km, min. 3 km).'];
}
