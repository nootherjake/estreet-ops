<?php
header('Content-Type: text/plain');
$h='/home/estreetjapan'; $d="$h/repositories/estreet-ops";
$m=['site--c-en.html'=>'cleaning/en','site--c-ja.html'=>'cleaning/ja','site--c-en-pricing.html'=>'cleaning/en/pricing','site--c-ja-pricing.html'=>'cleaning/ja/pricing'];
foreach($m as $f=>$p){ $t="$h/public_html/$p/index.html"; $src=@file_get_contents("$d/$f");
 if($src===false||strpos($src,'name="plan"')===false||!file_exists($t)){echo "$f: skipped\n";continue;}
 @copy($t,$t.'.bak-1225p'); $r=@file_put_contents($t,$src); echo "$f -> $p: ".($r===false?'FAIL':"ok $r")."\n"; }
@unlink(__FILE__);
