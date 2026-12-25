<?php
header('Content-Type: text/plain');
$h='/home/estreetjapan'; $d="$h/repositories/estreet-ops";
$m=['site--business-operations.html'=>'business-operations','site--ja-business-operations.html'=>'ja/business-operations','site--business-operations-property-facilities.html'=>'business-operations/property-facilities','site--ja-business-operations-property-facilities.html'=>'ja/business-operations/property-facilities'];
foreach($m as $f=>$p){ $t="$h/public_html/$p/index.html"; $src=@file_get_contents("$d/$f");
 if($src===false||strpos($src,'regular plan')===false&&strpos($src,'定期プラン')===false){echo "$f: source bad\n";continue;}
 $r=@file_put_contents($t,$src); echo "$f -> $p: ".($r===false?'FAIL '.json_encode(error_get_last()):"ok $r bytes")."\n"; }
