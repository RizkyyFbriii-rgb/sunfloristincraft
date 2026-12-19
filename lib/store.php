<?php
/* =========================================================
   PUSAT FUNGSI BERSAMA · PENGATURAN TOKO · NOTIFIKASI ·
   RIWAYAT STOK · PERIODE LAPORAN · EKSPOR · GRAFIK
   ---------------------------------------------------------
   Diresis oleh config.php sekali, lalu dipakai halaman toko
   (pelanggan) maupun halaman admin. Semua fitur baru membaca
   dan menulis data lewat fungsi di sini agar tetap terpadu.
   ========================================================= */

/* ================= PENGATURAN TOKO =================
   Tabel store_settings (kunci -> nilai). Nilai default selalu
   disediakan di kode sehingga website tetap jalan bila belum
   ada satupun pengaturan yang disimpan. */
function &__st_cache(){static $c=null;return $c;}
function st_all(){
 $c=&__st_cache();
 if($c!==null)return $c;
 $c=[];
 try{global $pdo;foreach($pdo->query("SELECT k,v FROM store_settings")as$r)$c[(string)$r['k']]=(string)$r['v'];}catch(Throwable $e){}
 return $c;
}
function st_get($k,$d=''){$a=st_all();return array_key_exists($k,$a)?$a[$k]:$d;}
function st_on($k,$d=true){return (int)st_get($k,$d?1:0)===1;}      /* saklar on/off */
function st_set($k,$v){global $pdo;try{$pdo->prepare("INSERT INTO store_settings(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)")->execute([(string)$k,(string)$v]);}catch(Throwable $e){}st_flush();}
function st_del($k){global $pdo;try{$pdo->prepare("DELETE FROM store_settings WHERE k=?")->execute([(string)$k]);}catch(Throwable $e){}st_flush();}
function st_flush(){$c=&__st_cache();$c=null;}

function st_logo_url(){$f=basename((string)st_get('store_logo',''));return ($f&&is_file(dirname(__DIR__).'/uploads/'.$f))?B.'/uploads/'.$f:B.'/assets/logo.png';}
function st_wa_link(){$d=preg_replace('/\D/','',st_get('store_wa','085221604934')); if($d==='')$d='085221604934'; if($d[0]==='0')$d='62'.substr($d,1); return $d;}

/* ================= NOTIFIKASI ADMIN =================
   Dipicu otomatis oleh kejadian nyata: pesanan baru, pembayaran
   masuk, retur baru, ulasan baru, stok menipis. Kolom nkey dipakai
   agar notifikasi serupa tidak menumpuk. */
function notify_add($type,$title,$message,$link='',$key=''){
 global $pdo;
 try{
  $key=(string)$key;
  if($key!==''){ /* cegah duplikat selama masih belum dibaca */
   $s=$pdo->prepare("SELECT id FROM notifications WHERE nkey=? AND is_read=0 LIMIT 1");$s->execute([$key]);
   if($s->fetch())return false;
  }
  $pdo->prepare("INSERT INTO notifications(type,title,message,link,nkey) VALUES(?,?,?,?,?)")
   ->execute([(string)$type,mb_substr((string)$title,0,150),mb_substr((string)$message,0,500),(string)$link,$key!==''?$key:null]);
  return true;
 }catch(Throwable $e){return false;}
}
function notify_unread(){global $pdo;try{return (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE is_read=0")->fetchColumn();}catch(Throwable $e){return 0;}}
function notify_rows($limit=60,$unreadOnly=false){
 global $pdo;$n=max(1,min(200,(int)$limit));
 try{$s=$pdo->prepare("SELECT * FROM notifications".($unreadOnly?" WHERE is_read=0":"")." ORDER BY id DESC LIMIT $n");$s->execute();return $s->fetchAll();}catch(Throwable $e){return[];}
}
function notify_mark_read($id=0){
 global $pdo;
 try{ if((int)$id>0)$pdo->prepare("UPDATE notifications SET is_read=1 WHERE id=?")->execute([(int)$id]);
      else $pdo->prepare("UPDATE notifications SET is_read=1 WHERE is_read=0")->execute();
 }catch(Throwable $e){}
}
function notify_delete($id=0){global $pdo;try{ if((int)$id>0)$pdo->prepare("DELETE FROM notifications WHERE id=?")->execute([(int)$id]); else $pdo->prepare("DELETE FROM notifications")->execute();}catch(Throwable $e){}}

/* ================= PERGERAKAN STOK =================
   Satu-satunya jalan mengubah stok selain transaksi pesanan:
   selalu menulis riwayat (stock_movements) agar stok dapat
   ditelusuri. delta>0 stok masuk, delta<0 stok keluar. */
function stock_change($pid,$delta,$type,$note='',$refType='',$refId=0,$by=''){
 global $pdo;
 $pid=(int)$pid;$delta=(int)$delta;
 if($pid<1||$delta===0)return null;
 if(!in_array($type,['masuk','pesanan','batal','retur','penyesuaian'],true))$type='penyesuaian';
 $pdo->prepare("UPDATE products SET stock=GREATEST(0,stock+?) WHERE id=?")->execute([$delta,$pid]);
 $s=$pdo->prepare("SELECT stock FROM products WHERE id=?");$s->execute([$pid]);$after=(int)$s->fetchColumn();
 $pdo->prepare("INSERT INTO stock_movements(product_id,delta,stock_after,type,note,ref_type,ref_id,created_by) VALUES(?,?,?,?,?,?,?,?)")
  ->execute([$pid,$delta,$after,$type,$note!==''?mb_substr((string)$note,0,255):null,
             $refType!==''?(string)$refType:null,$refId?(int)$refId:null,$by!==''?mb_substr((string)$by,0,100):null]);
 return $after;
}
function stock_label($t){return ['masuk'=>'Stok masuk','pesanan'=>'Keluar (pesanan)','batal'=>'Kembali (dibatalkan)','retur'=>'Retur','penyesuaian'=>'Penyesuaian'][$t]??(string)$t;}

/* ================= RIWAYAT STATUS PESANAN ================= */
function ord_log($oid,$status,$note='',$by='sistem'){
 global $pdo;
 try{$pdo->prepare("INSERT INTO order_status_history(order_id,status,note,created_by) VALUES(?,?,?,?)")
   ->execute([(int)$oid,(string)$status,$note!==''?mb_substr((string)$note,0,255):null,mb_substr((string)($by?:'sistem'),0,100)]);}catch(Throwable $e){}
}
function ord_history($oid){
 global $pdo;
 try{$s=$pdo->prepare("SELECT * FROM order_status_history WHERE order_id=? ORDER BY id ASC");$s->execute([(int)$oid]);return $s->fetchAll();}catch(Throwable $e){return[];}
}

/* ================= PERIODE LAPORAN =================
   Dipakai dashboard, laporan penjualan, pengeluaran & keuntungan
   sehingga semua angka pada satu periode selalu konsisten. */
function period_range($p,$from='',$to=''){
 $p=(string)$p;$from=preg_replace('/[^0-9\-]/','',(string)$from);$to=preg_replace('/[^0-9\-]/','',(string)$to);
 $fd=(strlen($from)===10&&strtotime($from)!==false)?$from:'';$td=(strlen($to)===10&&strtotime($to)!==false)?$to:'';
 if($fd!==''&&$td!==''&&$fd>$td){$tmp=$fd;$fd=$td;$td=$tmp;} /* rentang terbalik tetap diterima */
 $o=['key'=>'all','start'=>null,'end'=>null,'label'=>'Seluruh Waktu','short'=>'Semua'];
 switch($p){
  case 'today':$o['start']=date('Y-m-d 00:00:00');$o['end']=date('Y-m-d 23:59:59');$o['label']='Hari Ini · '.date('d M Y');$o['short']='Hari ini';break;
  case '7d':$o['start']=date('Y-m-d 00:00:00',strtotime('-6 days'));$o['end']=date('Y-m-d 23:59:59');$o['label']='7 Hari Terakhir · '.date('d M',strtotime($o['start'])).' – '.date('d M Y');$o['short']='7 hari';break;
  case '30d':$o['start']=date('Y-m-d 00:00:00',strtotime('-29 days'));$o['end']=date('Y-m-d 23:59:59');$o['label']='30 Hari Terakhir';$o['short']='30 hari';break;
  case 'month':$o['start']=date('Y-m-01 00:00:00');$o['end']=date('Y-m-d 23:59:59');$o['label']='Bulan Ini · '.date('F Y');$o['short']='Bulan ini';break;
  case 'year':$o['start']=date('Y-01-01 00:00:00');$o['end']=date('Y-m-d 23:59:59');$o['label']='Tahun '.date('Y');$o['short']='Tahun ini';break;
  case 'custom':
   if($fd)$o['start']=$fd.' 00:00:00';
   if($td)$o['end']=$td.' 23:59:59';
   $o['key']='custom';
   $o['label']=($fd?date('d M Y',strtotime($fd)):'Awal data').' s/d '.($td?date('d M Y',strtotime($td)):'hari ini');
   $o['short']='Rentang';
   if(!$fd&&!$td){$o['label']='Seluruh Waktu';$o['key']='all';$o['short']='Semua';}
   break;
  default:$o['label']='Seluruh Waktu';
 }
 return $o;
}
/* Rentang pembanding yang SETARA untuk periode sebelumnya.
   - hari ini   -> kemarin
   - bulan ini  -> bulan kalender sebelumnya (tanggal 1 s/d akhir bulan)
   - tahun ini  -> tahun kalender sebelumnya
   - 7/30 hari  -> blok durasi yang sama tepat sebelum periode aktif
   - custom     -> blok durasi yang sama tepat sebelum periode aktif
   - semua      -> tidak ada pembanding */
function period_prev($pr){
 $p=(string)($pr['key']??'all');
 if($p==='all'||empty($pr['start'])||empty($pr['end']))return null;
 $s=strtotime($pr['start']);$e=strtotime($pr['end']);
 if($s===false||$e===false||$e<$s)return null;
 switch($p){
  case 'today':
   $ps=strtotime('-1 day',$s);$pe=strtotime('-1 day',$e);break;
  case 'month':
   $ps=strtotime('-1 month',strtotime(date('Y-m-01',$s)));
   $pe=strtotime('-1 second',strtotime('+1 month',$ps));break;
  case 'year':
   $ps=strtotime('-1 year',strtotime(date('Y-01-01',$s)));
   $pe=strtotime('-1 second',strtotime('+1 year',$ps));break;
  default:
   $dur=$e-$s;$pe=$s-1;$ps=$pe-$dur;
 }
 return ['key'=>'prev','start'=>date('Y-m-d H:i:s',$ps),'end'=>date('Y-m-d H:i:s',$pe),
         'label'=>'Periode sebelumnya','short'=>'Sebelumnya'];
}
/* klausa WHERE pada satu kolom tanggal untuk periode tertentu */
function period_where($col,$pr){
 $w=[];
 if(!empty($pr['start']))$w[]="$col>='".$pr['start']."'";
 if(!empty($pr['end']))$w[]="$col<='".$pr['end']."'";
 return $w?implode(' AND ',$w):'1=1';
}
/* pemilih periode (HTML) — dipakai bersama oleh halaman laporan */
function period_tabs($cur,$base,$customFrom='',$customTo=''){
 $opts=[['today','Hari Ini'],['7d','7 Hari'],['month','Bulan Ini'],['year','Tahun Ini'],['all','Semua']];
 $extra='';
 foreach($_GET as $gk=>$gv)if(!in_array((string)$gk,['period','from','to'],true))
  $extra.='&'.rawurlencode((string)$gk).'='.rawurlencode((string)$gv);
 $h="<div class=ptabs>";
 foreach($opts as $o)$h.="<a class='".($cur===$o[0]?'on':'')."' href='".e($base)."?period=".$o[0].$extra."'>".$o[1]."</a>";
 $h.="<form method=get class=pcustom><input type=hidden name=period value=custom>";
 foreach($_GET as $gk=>$gv)if(!in_array((string)$gk,['period','from','to'],true))$h.="<input type=hidden name='".e((string)$gk)."' value='".e((string)$gv)."'>";
 $h.="<input type=date name=from value='".e($customFrom)."' aria-label='Dari tanggal'>"
    ."<span class=pcdash>–</span><input type=date name=to value='".e($customTo)."' aria-label='Sampai tanggal'>"
    ."<button class='btn alt'>Terapkan</button></form></div>";
 return $h;
}

/* ================= SYARAT PENJUALAN VALID =================
   Hanya pesanan yang SUDAH DIBAYAR (payment berhasil) dan tidak
   dibatalkan yang dihitung sebagai penjualan — pesanan belum
   dibayar/dibatalkan tidak pernah masuk angka laporan. */
function sales_cond($o='o'){return "$o.paid=1 AND $o.payment_status='berhasil' AND $o.status<>'dibatalkan'";}
function sales_date($o='o'){return "COALESCE($o.paid_at,$o.created)";}   /* tanggal penerimaan uang */

/* ================= GRAFIK =================
   Dua konsep saja, keduanya HTML/CSS murni (tanpa pustaka eksternal):
   - adm_bar_chart(): batang per periode + angka di atas batang (tren).
   - adm_pct_bars() : bar persentase horizontal (komposisi).
   Semua markup memakai atribut bernilai kutip agar tidak pernah
   terjadi bug atribut tanpa kutip seperti pada SVG lama. */
/* Nilai rupiah ringkas untuk label sumbu-Y: 20rb · 1,5jt · 1,2M */
function rp_short($v){
 $v=(float)$v;$a=abs($v);$s=$v<0?'-':'';
 if($a<1000)return $s.'Rp '.number_format($a,0,',','.');
 $f=function($n){$t=number_format($n,1,',','.');return substr($t,-2)===',0'?substr($t,0,-2):$t;};
 if($a<1e6)return $s.'Rp '.$f($a/1000).'rb';
 if($a<1e9)return $s.'Rp '.$f($a/1e6).'jt';
 return $s.'Rp '.$f($a/1e9).'M';
}
/* Langkah skala "bulat" (1/2/2,5/5/10 × 10^k) supaya label sumbu-Y berupa
   angka mudah dibaca — maks 68.000 → langkah 20.000 → 0/20rb/40rb/60rb/80rb. */
function adm_nice_step($raw){
 $raw=(float)$raw;if($raw<=0)return 1;
 $e=floor(log10($raw));$f=$raw/pow(10,$e);
 $n=$f<=1?1:($f<=2?2:($f<=2.5?2.5:($f<=5?5:10)));
 return (int)round($n*pow(10,$e));
}
/* Grafik batang (HTML/CSS) — konsep mudah dibaca: tiap periode satu batang,
   angka nilai di atas batang, dan (opsional) label kecil di bawah tanggal.
   $labels : label sumbu-X (mis. '09 Dec')
   $series : [['name'=>'Penjualan','color'=>'#a85c77','values'=>[...]], ...]
             >1 seri → batang berdampingan pada SATU skala yang sama.
   $opt (semua opsional):
     'yfmt'   callable($v)->teks — label angka sumbu-Y di gutter kiri
     'vfmt'   callable($si,$v)->teks — label nilai di atas batang
     'subs'   array — teks kecil per periode di bawah label X (mis. '4 trx')
     'vlab'   true = selalu tampilkan label nilai; false = sembunyikan;
              default otomatis (tampil bila total batang ≤14, selain itu
              hanya batang tertinggi yang diberi angka)
     'tipfmt' callable($i)->teks — tooltip per periode (default: semua seri) */
function adm_bar_chart($labels,$series,$h=210,$opt=[]){
 $n=count($labels);
 $H=max(140,(int)$h);
 if($n<1)return'<p class=adempty>Belum ada data pada periode ini.</p>';
 $yfmt=$opt['yfmt']??null;$vfmt=$opt['vfmt']??null;$tipf=$opt['tipfmt']??null;
 $subs=array_key_exists('subs',$opt)?$opt['subs']:null;
 $ns=max(1,count($series));
 $max=0;foreach($series as$s)foreach(($s['values']??[])as$v)$max=max($max,(float)$v);
 if($max<=0)return'<p class=adempty>Belum ada data pada periode ini.</p>';
 /* skala Y "bulat" (langkah 1/2/2,5/5,10 × 10^k), 4 langkah dari dasar */
 $st=(int)adm_nice_step($max/4);if($st<1)$st=1;
 $ymax=$st*4;
 while($ymax>$max*2&&$ymax>1)$ymax/=2;
 if($ymax<$max)$ymax=$max;
 /* label nilai: otomatis bila ruang cukup; bila padat, hanya batang tertinggi */
 $vlab=$opt['vlab']??null;
 $allLab=$vlab===true||($vlab===null&&$n*$ns<=14);
 $peakLab=$vlab===null&&$n*$ns>14;
 $pkI=0;$pkS=0;
 /* batang tertinggi selalu dihitung — bukan hanya saat $peakLab — supaya labelnya
    dapat diberi penanda .pk (CSS ≤560px: label ini wajib tetap tampil) */
 $pkV=null;
 foreach($series as$si=>$s)foreach(($s['values']??[])as$i=>$v)
  if($pkV===null||(float)$v>$pkV){$pkV=(float)$v;$pkI=(int)$i;$pkS=(int)$si;}
 $padL=$yfmt?70:0;
 $padT=($allLab||$peakLab)?18:0;             /* ruang label di atas batang */
 $Y=function($v)use($ymax,$H,$padT){return $H-((float)$v/$ymax)*($H-$padT);};
 $glines='';
 for($g=1;$g<=3;$g++)$glines.='<i style="top:'.round($Y($g*$ymax/4)/$H*100,2).'%"></i>';
 $cols='';$xh='';
 $step=max(1,(int)ceil($n/10));
 /* ——— penyaringan label untuk layar sempit (360 & 390px, lihat style.css ≤560px) ———
    Lebar plot di HP ±240px sedangkan satu label nilai ±55px, jadi label hanya
    ditampilkan pada tiap kolom ke-$vmStep agar tidak saling bertumpuk. Pada kolom
    terpilih hanya SERI dengan nilai terbesar yang diberi label (bila >1 seri),
    karena dua label dalam satu kolom berjarak ±33px dan pasti saling menimpa. */
 $vmStep=max(1,(int)ceil(55*$n/240));
 $narrowS=[];
 for($i=0;$i<$n;$i++){
  $bi=0;$bv=-1;
  foreach($series as$si=>$s){$v=(float)(($s['values']??[])[$i]??0);if($v>$bv){$bv=$v;$bi=(int)$si;}}
  $narrowS[$i]=$bi;
 }
 /* label sumbu-X di HP maks ±7 yang tampil (label '09 Dec'/'Mgg 49' ±30px) */
 $stepM=max($step,(int)ceil($n/7));
 for($i=0;$i<$n;$i++){
  if(is_callable($tipf))$tip=e((string)$tipf($i));
  else{
   $parts=[e((string)($labels[$i]??''))];
   foreach($series as$s){
    $v=(float)(($s['values']??[])[$i]??0);
    $parts[]=e($s['name']??'').': '.number_format($v,0,',','.');
   }
   $tip=implode(' — ',$parts);
  }
  $inner='';
  foreach($series as$si=>$s){
   $v=(float)(($s['values']??[])[$i]??0);
   $cls=$v>0?'':' z';
   $pct=$v>0?min(100,$v/$ymax*100):0;
   $lab='';
   if($v>0&&is_callable($vfmt)&&($allLab||($peakLab&&$i===$pkI&&$si===$pkS))){
    $lcls='';
    if($i%$vmStep===0&&$si===$narrowS[$i])$lcls.=' vm';   /* tampil di layar sempit */
    if($i===$pkI&&$si===$pkS)$lcls.=' pk';                 /* batang tertinggi */
    $lab='<span class="adval'.$lcls.'">'.e((string)$vfmt($si,$v)).'</span>';
   }
   $inner.='<i class="adbar'.$cls.'" style="height:'.round($pct,2).'%;background:'.e($s['color']??'#a85c77').'">'.$lab.'</i>';
  }
  $cols.='<div class=adcol title="'.$tip.'">'.$inner.'</div>';
  /* Kelas label sumbu-X — TIGA keadaan (bukan logika AND):
       ''       tampil di desktop & HP   (kelipatan $step dan $stepM)
       'mhide'  tampil di desktop saja   (kelipatan $step, bukan $stepM)
       'dsonly' tampil di HP saja        (kelipatan $stepM, bukan $step)
       'hide'   tidak tampil di keduanya
     Versi lama memakai ('hide' diikuti ' mhide') sehingga label di HP harus
     lolos KEDUA filter sekaligus — pada 31 kolom hanya tersisa 2 label,
     padahal seharusnya 7 (ceil(n/stepM)). */
  $vd=($i%$step===0);$vmob=($i%$stepM===0);
  $lc=$vd&&$vmob?'':($vd?'mhide':($vmob?'dsonly':'hide'));
  $xh.='<span class="'.$lc.'">'.e((string)($labels[$i]??''))
      .($subs!==null?'<small>'.e((string)($subs[$i]??'')).'</small>':'').'</span>';
 }
 $yl='';
 if($yfmt){
  for($g=0;$g<=4;$g++){
   $v=$ymax*$g/4;
   $yl.="<span style=\"top:".round($Y($v)/$H*100,2)."%\">".e($yfmt($v))."</span>";
  }
  $yl='<div class="adylabels">'.$yl.'</div>';
 }
 $leg='';if($ns>1)foreach($series as$s)
  $leg.="<span class=adleg><i style='background:".e($s['color']??'#a85c77')."'></i>".e($s['name']??'')."</span>";
 return '<div class=adchart>'
  .'<div class="adplot" style="height:'.$H.'px'.($padL?';--adgut:'.$padL.'px':'').'">'
   .'<div class=adhlines>'.$glines.'</div>'
   .'<div class="adcols'.(($allLab||$peakLab)?' lab':'').'">'.$cols.'</div>'
   .$yl
  .'</div>'
  .'<div class="adxlabels"'.($padL?' style="--adgut:'.$padL.'px"':'').'>'.$xh.'</div>'
  .($leg?'<div class=adlegend>'.$leg.'</div>':'')
  .'</div>';
}
/* Bar persentase horizontal — pengganti donut untuk data komposisi:
   tiap kategori satu bar berwarna, persentase besar di kanan dan nilai
   aslinya di bawahnya, sehingga perbandingan mudah dibaca sekilas.
   $items : [['name'=>'QRIS','value'=>600000,'color'=>'#d98fa5'], ...]
   $opt   : 'caption' => teks kecil di atas daftar (mis. '4 transaksi')
            'vfmt'    => callable($nilai)->teks (default: angka polos) */
function adm_pct_bars($items,$opt=[]){
 $tot=0;foreach($items as$it)$tot+=(float)($it['value']??0);
 if($tot<=0)return'<p class=adempty>Belum ada data.</p>';
 $vfmt=$opt['vfmt']??null;
 $rows='';
 foreach($items as$it){
  $v=(float)($it['value']??0);if($v<=0)continue;
  $p=round($v/$tot*100,1);
  $lab=is_callable($vfmt)?(string)$vfmt($v):number_format($v,0,',','.');
  $tip=e(($it['name']??'').' — '.$lab.' ('.number_format($p,1,'.',',').'%)');
  $rows.='<div class=adprow title="'.$tip.'">'
   .'<span class=adpn>'.e($it['name']??'').'</span>'
   .'<span class=adptrack><i style="width:'.$p.'%;background:'.e($it['color']??'#a85c77').'"></i></span>'
   .'<span class=adpp><b>'.number_format($p,1,'.',',').'%</b><small>'.$lab.'</small></span>'
   .'</div>';
 }
 $cap=$opt['caption']??'';
 return '<div class=adpct>'.($cap?'<div class=adphead>'.e($cap).'</div>':'').$rows.'</div>';
}

/* ================= STOK MENIPIS ================= */
function low_stock_rows($th=null){
 global $pdo;
 $th=(int)($th??st_get('low_stock_threshold',5));if($th<0)$th=0;
 try{$s=$pdo->prepare("SELECT id,name,stock FROM products WHERE stock<=? ORDER BY stock ASC,name ASC");$s->execute([$th]);return$s->fetchAll();}catch(Throwable $e){return[];}
}
/* dibangkitkan sekali per tingkat stok agar tidak menumpuk */
function lowstock_notify(){
 foreach(low_stock_rows()as$r)
  notify_add('stok','Stok hampir habis: '.(string)$r['name'],'Sisa stok tinggal '.(int)$r['stock'].' unit. Segera lakukan penambahan stok.',B.'/admin/products.php?edit='.(int)$r['id'],'stok:'.(int)$r['id'].':'.(int)$r['stock']);
}

/* ================= RINGKASAN PENJUALAN (dipakai dashboard/laporan) =================
   $pr = hasil period_range(); $pid = filter produk (0 = semua).
   Menghitung HANYA pesanan valid (sudah dibayar & tidak dibatalkan). */
function sales_summary($pdo,$pr,$pid=0){
 $cond=sales_cond('o');
 $w=period_where(sales_date('o'),$pr);
 $pid=(int)$pid;
 $iw=$pid?' AND i.product_id=?':'';$ip=$pid?[$pid]:[];
 $s=$pdo->prepare("SELECT COUNT(DISTINCT o.id) t,COALESCE(SUM(i.qty),0) u,COALESCE(SUM(i.qty*i.price),0) k
                   FROM orders o JOIN order_items i ON i.order_id=o.id WHERE $cond AND $w$iw");
 $s->execute($ip);$r=$s->fetch()?:['t'=>0,'u'=>0,'k'=>0];
 $ongkir=0;$diskon=0;
 if(!$pid){ /* ongkir & diskon menempel pada pesanan — hanya dihitung tanpa filter produk */
  $s2=$pdo->prepare("SELECT COALESCE(SUM(shipping_cost),0) a,COALESCE(SUM(discount),0) b FROM orders o WHERE $cond AND $w");
  $s2->execute();$x=$s2->fetch()?:['a'=>0,'b'=>0];
  $ongkir=(int)$x['a'];$diskon=(int)$x['b'];
 }
 $net=(int)$r['k']+$ongkir-$diskon;
 return ['transaksi'=>(int)$r['t'],'unit'=>(int)$r['u'],'kotor'=>(int)$r['k'],
         'ongkir'=>$ongkir,'diskon'=>$diskon,'net'=>$net,
         'rata'=>(int)$r['t']?(int)round($net/(int)$r['t']):0];
}
/* Nilai retur yang DISETUJUI pada periode (dikurangi dari penjualan agar tidak overstated).
   Syarat:
   - hanya pesanan VALID (dibayar & tidak dibatalkan) yang boleh mengurangi penjualan;
   - harga diambil dari baris order_items yang unik per (order, produk) agar
     tidak terduplikasi bila ada lebih dari satu baris produk yang sama;
   - $pid (opsional) membatasi retur pada produk yang sedang difilter. */
function returns_value($pdo,$pr,$pid=0){
 $w=period_where('r.created',$pr);$pid=(int)$pid;
 try{
  $sql="SELECT COALESCE(SUM(r.qty*oi.price),0) v,COALESCE(SUM(r.qty),0) q
        FROM returns r
        JOIN orders o ON o.id=r.order_id
        JOIN (SELECT order_id,product_id,MIN(price) price FROM order_items GROUP BY order_id,product_id) oi
          ON oi.order_id=r.order_id AND oi.product_id=r.product_id
        WHERE r.status IN ('disetujui','selesai') AND ".sales_cond('o')." AND $w";
  $a=[];
  if($pid){$sql.=" AND r.product_id=?";$a[]=$pid;}
  $s=$pdo->prepare($sql);$s->execute($a);
  $x=$s->fetch()?:['v'=>0,'q'=>0];
  return ['nilai'=>(int)$x['v'],'unit'=>(int)$x['q']];
 }catch(Throwable $e){return['nilai'=>0,'unit'=>0];}
}

/* Ringkasan pengeluaran pada periode: "operasional" dipakai menghitung laba,
   "inventaris" (pembelian stok/bahan) ditampilkan terpisah sebagai informasi
   kas keluar dan TIDAK dikurangi dari laba. */
function expenses_summary($pdo,$pr){
 $w=period_where('date',$pr);
 try{$s=$pdo->prepare("SELECT kind,COALESCE(SUM(amount),0) s,COUNT(*) c FROM expenses WHERE $w GROUP BY kind");$s->execute();
  $op=0;$inv=0;$cop=0;$cinv=0;
  foreach($s->fetchAll()as$r){if($r['kind']==='operasional'){$op+=(int)$r['s'];$cop+=(int)$r['c'];}else{$inv+=(int)$r['s'];$cinv+=(int)$r['c'];}}
  return ['operasional'=>$op,'inventaris'=>$inv,'jml_operasional'=>$cop,'jml_inventaris'=>$cinv];}
 catch(Throwable $e){return['operasional'=>0,'inventaris'=>0,'jml_operasional'=>0,'jml_inventaris'=>0];}
}

/* ================= DERET WAKTU PENJUALAN (grafik) =================
   $grp: day | week | month. Periode tanpa batas (Semua Waktu) memakai
   rentang data yang ada; periode berbatas diisi penuh agar grafik
   tidak memiliki lubang pada hari/tanpa transaksi. */
function sales_trend($pdo,$pr,$grp='day',$pid=0){
 if(!in_array($grp,['day','week','month'],true))$grp='day';
 $cond=sales_cond('o');$w=period_where(sales_date('o'),$pr);$pid=(int)$pid;
 /* Kunci minggu memakai ISO year-week (%x-%v di MySQL = o-W di PHP) agar
    label & data tidak pernah bergeser. Sebelumnya MySQL memakai %Y-%U
    sedangkan PHP memakai U (Unix timestamp) sehingga semua minggu kosong. */
 $fmt=['day'=>'%Y-%m-%d','week'=>'%x-%v','month'=>'%Y-%m'][$grp];
 if($pid){
  $s=$pdo->prepare("SELECT DATE_FORMAT(".sales_date('o').",?) k,COUNT(DISTINCT o.id) trans,COALESCE(SUM(i.qty*i.price),0) net,COALESCE(SUM(i.qty),0) unit
                    FROM orders o JOIN order_items i ON i.order_id=o.id WHERE $cond AND $w AND i.product_id=? GROUP BY k");
  $s->execute([$fmt,$pid]);
 }else{
  $s=$pdo->prepare("SELECT DATE_FORMAT(".sales_date('o').",?) k,COUNT(*) trans,COALESCE(SUM(o.total),0) net,0 unit
                    FROM orders o WHERE $cond AND $w GROUP BY k");
  $s->execute([$fmt]);
 }
 $raw=[];foreach($s->fetchAll()as$r)$raw[(string)$r['k']]=['trans'=>(int)$r['trans'],'net'=>(int)$r['net'],'unit'=>(int)$r['unit']];
 $keys=array_keys($raw);sort($keys);
 $from=!empty($pr['start'])?strtotime($pr['start']):null;
 $to=!empty($pr['end'])?strtotime($pr['end']):null;
 $out=[];
 if($from!==null&&$to!==null&&$to>=$from){
  if($grp==='month'){
   $c=strtotime(date('Y-m-01',$from));$end=strtotime(date('Y-m-01',$to));
   while($c<=$end&&count($out)<400){$k=date('Y-m',$c);$out[$k]=$raw[$k]??['trans'=>0,'net'=>0,'unit'=>0];$c=strtotime('+1 month',$c);}
  }elseif($grp==='week'){
   /* mulai dari Senin pada minggu pertama agar minggu parsial di awal/akhir
      periode tetap terwakili (bukan melompat 7 hari dari tanggal mulai). */
   $dow=(int)date('N',$from);$t=strtotime(date('Y-m-d',$from-(($dow-1)*86400)).' 00:00:00');
   while($t<=$to&&count($out)<400){
    $k=date('o-W',$t);
    if(!isset($out[$k]))$out[$k]=$raw[$k]??['trans'=>0,'net'=>0,'unit'=>0];
    $t+=604800;
   }
  }else{
   $t=strtotime(date('Y-m-d',$from).' 00:00:00');$end=strtotime(date('Y-m-d',$to).' 00:00:00');
   while($t<=$end&&count($out)<400){$k=date('Y-m-d',$t);$out[$k]=$raw[$k]??['trans'=>0,'net'=>0,'unit'=>0];$t+=86400;}
  }
 }else{
  /* Semua Waktu: pakai kunci data yang benar-benar ada (tanpa mengarang rentang). */
  foreach($keys as$k)$out[$k]=$raw[$k];
 }
 if(!$out)foreach($raw as$k=>$v)$out[$k]=$v;
 $labels=[];
 foreach(array_keys($out)as$k){
  $labels[]=$grp==='day'?date('d M',strtotime($k))
    :($grp==='week'?'Mgg '.(int)substr($k,6):date('M y',strtotime($k.'-01')));
 }
 return ['keys'=>array_keys($out),'labels'=>$labels,'rows'=>$out];
}

/* ================= IKON ADMIN (SVG) =================
   Ikon garis Lucide-style, satu ketebalan & satu ukuran. Dipakai pada
   kartu statistik, notifikasi, dan tombol agar tampilan admin konsisten
   (bukan emoji, bukan gambar eksternal). */
function adm_icon($name,$cls=''){
 $paths=[
  'sales'=>"<rect x='2' y='6' width='20' height='12' rx='2'/><circle cx='12' cy='12' r='2.5'/><path d='M6 12h.01M18 12h.01'/>",
  'receipt'=>"<path d='M6 2h12v20l-3-2-3 2-3-2-3 2z'/><line x1='9' y1='7' x2='15' y2='7'/><line x1='9' y1='11' x2='15' y2='11'/>",
  'trophy'=>"<path d='M8 21h8'/><path d='M12 17v4'/><path d='M7 4h10v5a5 5 0 0 1-10 0z'/><path d='M7 6H4v2a3 3 0 0 0 3 3'/><path d='M17 6h3v2a3 3 0 0 1-3 3'/>",
  'target'=>"<circle cx='12' cy='12' r='9'/><circle cx='12' cy='12' r='5'/><circle cx='12' cy='12' r='1.3' fill='currentColor' stroke='none'/>",
  'cart'=>"<circle cx='9' cy='20' r='1.4'/><circle cx='18' cy='20' r='1.4'/><path d='M2 3h2l2.6 12.4a2 2 0 0 0 2 1.6h8.8a2 2 0 0 0 2-1.6L21 7H5'/>",
  'clock'=>"<circle cx='12' cy='12' r='9'/><path d='M12 7v5l3 2'/>",
  'check'=>"<circle cx='12' cy='12' r='9'/><path d='M8 12l3 3 5-6'/>",
  'return'=>"<path d='M3 7v5h5'/><path d='M3.5 12a8.5 8.5 0 1 0 2-5.5L3 9'/>",
  'package'=>"<path d='M21 8l-9-5-9 5 9 5 9-5z'/><path d='M3 8v8l9 5 9-5V8'/><path d='M12 13v8'/>",
  'calendar'=>"<rect x='3' y='4' width='18' height='17' rx='2'/><line x1='8' y1='2' x2='8' y2='6'/><line x1='16' y1='2' x2='16' y2='6'/><line x1='3' y1='10' x2='21' y2='10'/>",
  'building'=>"<rect x='4' y='3' width='16' height='18' rx='1'/><path d='M9 7h.01M15 7h.01M9 11h.01M15 11h.01M9 15h.01M15 15h.01'/>",
  'trend'=>"<polyline points='3 17 9 11 13 15 21 7'/><polyline points='15 7 21 7 21 13'/>",
  'tag'=>"<path d='M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L2 12V2h10l8.6 8.6a2 2 0 0 1 0 2.8z'/><line x1='7' y1='7' x2='7.01' y2='7'/>",
  'truck'=>"<rect x='1' y='6' width='13' height='10' rx='1'/><path d='M14 9h4l3 3v4h-7z'/><circle cx='6' cy='18' r='1.7'/><circle cx='17' cy='18' r='1.7'/>",
  'coins'=>"<ellipse cx='12' cy='6' rx='7' ry='3'/><path d='M5 6v5c0 1.7 3.1 3 7 3s7-1.3 7-3V6'/><path d='M5 11v5c0 1.7 3.1 3 7 3s7-1.3 7-3v-5'/>",
  'percent'=>"<line x1='19' y1='5' x2='5' y2='19'/><circle cx='7' cy='7' r='2.2'/><circle cx='17' cy='17' r='2.2'/>",
  'layers'=>"<path d='M12 2l9 5-9 5-9-5 9-5z'/><path d='M3 12l9 5 9-5'/><path d='M3 17l9 5 9-5'/>",
  'bell'=>"<path d='M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8'/><path d='M13.7 21a2 2 0 0 1-3.4 0'/>",
  'star'=>"<polygon points='12 2 15.1 8.3 22 9.3 17 14.1 18.2 21 12 17.8 5.8 21 7 14.1 2 9.3 8.9 8.3'/>",
  'card'=>"<rect x='2' y='5' width='20' height='14' rx='2'/><line x1='2' y1='10' x2='22' y2='10'/><line x1='6' y1='15' x2='10' y2='15'/>",
  'alert'=>"<path d='M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z'/><line x1='12' y1='9' x2='12' y2='13'/><line x1='12' y1='17' x2='12.01' y2='17'/>",
  'download'=>"<path d='M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4'/><polyline points='7 10 12 15 17 10'/><line x1='12' y1='15' x2='12' y2='3'/>",
  'printer'=>"<polyline points='6 9 6 2 18 2 18 9'/><path d='M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2'/><rect x='6' y='14' width='12' height='8'/>",
  'users'=>"<path d='M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2'/><circle cx='9' cy='7' r='4'/><path d='M23 21v-2a4 4 0 0 0-3-3.87'/><path d='M16 3.13a4 4 0 0 1 0 7.75'/>",
  'dot'=>"<circle cx='12' cy='12' r='3'/>",
 ];
 $p=$paths[$name]??$paths['dot'];
 return "<svg class=\"aic".($cls!==''?' '.e($cls):'')."\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"1.8\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\">$p</svg>";
}
