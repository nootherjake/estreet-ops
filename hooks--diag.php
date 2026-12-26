<?php
header('Content-Type: text/plain'); date_default_timezone_set('Asia/Tokyo');
$h='/home/estreetjapan'; $d="$h/repositories/estreet-ops"; $dir="$h/public_html/cleaning/assets"; $ts=date('Ymd-His');
$jobs=[['ec-nav.js','site--sup-ec-nav.js','dbe715bb1c5b143563be6186289d6b24b5979ce5','7372b8029d2bbe4016351bf8c84a71b7a016f5f1'],['ec.css','site--sup-ec.css','9819aa7b5e50454c03741e26492251508049bc61','16ef9ae64b678ae53974091eeac6b3c666a9a22a']];
$plan=[];
foreach($jobs as [$t,$src,$old,$new]){ $tp="$dir/$t"; $s=@file_get_contents("$d/$src");
 echo "$t: path ".(file_exists($tp)?'exists':'MISSING')." writable=".(is_writable($tp)?'yes':'no')." size=".(@filesize($tp))." sha1=".(@sha1_file($tp))."\n";
 if($s===false||sha1($s)!==$new){echo "  source bad\n";$plan=null;break;}
 if(sha1_file($tp)!==$old){echo "  current file differs from the tested version; not touching\n";$plan=null;break;}
 $plan[]=[$tp,$s,$new]; }
if($plan){ foreach($plan as [$tp,$s,$new]){ $bk=$tp.'.bak-'.$ts; if(!@copy($tp,$bk)){echo "backup FAIL $tp\n";break;} $r=@file_put_contents($tp,$s); echo basename($tp)." backup=".basename($bk)." wrote=".var_export($r,true)." verify=".(sha1_file($tp)===$new?'ok':'MISMATCH')."\n"; } }
@unlink(__FILE__);
