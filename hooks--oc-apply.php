<?php
// One-off installer: indicative office cleaning ranges. Dry run unless go=1. Removed after use.
if(($_GET['k']??'')!=='fdb19b30dd03f416af347475'){http_response_code(404);exit;}
header('Content-Type: text/plain; charset=utf-8'); date_default_timezone_set('Asia/Tokyo');
$h='/home/estreetjapan'; $src="$h/repositories/estreet-ops"; $web="$h/public_html"; $go=($_GET['go']??'')==='1';
$jobs=[
['cleaning/en/business/regular-cleaning/index.html','site--oc-en-business-regular-cleaning.html','70eb75c688654e06d878e511ebeb581a64a34caa','841aefb4753ab2bb94288ce3d6f40604e5f9f929'],
['cleaning/en/faq/index.html','site--oc-en-faq.html','f694aa49314c5e7702e0fcbce70aff9059c9f086','37dbf6703e80a7c680bf4bc6032e75f0c0d92cb4'],
['cleaning/en/pricing/index.html','site--oc-en-pricing.html','ed74a7647782639887d3c76c0b82511e590970de','7b5f6325b91e3af43129b2775ff042b6b740e50f'],
['cleaning/en/services/office-cleaning/index.html','site--oc-en-services-office-cleaning.html','67d5abc81efb2a1f1a6168cfca1d5634ded288c2','4f9da9824e00faac1bc37f35d12f434f5a65c77a'],
['cleaning/en/solutions/commercial-office-cleaning-tokyo/index.html','site--oc-en-solutions-commercial-office-cleaning-tokyo.html','75fa22402a2b4122a4e1978c831338a638d8dc20','74d87d59457b36d1832eefc3267dba175010d8d7'],
['cleaning/ja/business/regular-cleaning/index.html','site--oc-ja-business-regular-cleaning.html','cb6b1ad8b6806d41d846acce4bc642b61b554350','99f6930f00b0edcb1c74c0d31979d6babb3a9722'],
['cleaning/ja/faq/index.html','site--oc-ja-faq.html','0d3486abea035495396326baa3f346d8d75bdfed','b273f73579c136c96c226792dd688eb670ef7a2f'],
['cleaning/ja/pricing/index.html','site--oc-ja-pricing.html','e04ba07f25cbadfa8a0a237536f0d107cc030f66','c22a7717917b37f31a560593ce1d0ae9d83304ce'],
['cleaning/ja/services/office-cleaning/index.html','site--oc-ja-services-office-cleaning.html','94b3884a3b4c442c8305a584d2ec2190fa89fbe7','50fb9f414e467ae0eca5f24075704fe7dab7fe79'],
['cleaning/ja/solutions/commercial-office-cleaning-tokyo/index.html','site--oc-ja-solutions-commercial-office-cleaning-tokyo.html','90001953aa1992a4b6d82ba225d291b14f16d9fd','51dc024a6f32c9ce0fbf80b5e358d9d9209f8714']
];
$anchor='HAND OVER to our team (call submit_request';
$note=<<<'NOTE'
LARGER OFFICES AND PREMISES (planning guidance only, never a quote; this is the only exception to quoting prices through get_price): for weekly regular maintenance the indicative budget per visit, tax included, is from 8,470 yen for a standard small office, typically 16,500 to 24,200 yen for about 100 to 200 square metres or several zones, and typically 24,200 to 33,000 yen for about 200 to 350 square metres or more than one floor. Larger sites, extensive washrooms, high-traffic venues, deep cleaning, carpet extraction or machine work are custom quotes. If asked, share the matching range, say clearly that it is an indicative planning range and not a fixed quote, then hand over as below. Never calculate, narrow down or confirm a price from these ranges, and never apply them to homes or to building common area contracts.
NOTE;
$plan=[]; $ok=true;
foreach($jobs as [$rel,$f,$old,$new]){ $t="$web/$rel"; $s=@file_get_contents("$src/$f"); $cur=@sha1_file($t);
  if($cur===$new){echo "already $rel\n";continue;}
  if($s===false||sha1($s)!==$new){echo "BAD SOURCE $f\n";$ok=false;continue;}
  if($cur!==$old){echo "CHANGED ON SERVER $rel ($cur)\n";$ok=false;continue;}
  echo "ready $rel\n"; $plan[$t]=$s; }
$chat="$web/cleaning/api/chat.php"; $c=@file_get_contents($chat);
if($c===false){echo "chat: file not found, skipped\n";}
elseif(strpos($c,'LARGER OFFICES AND PREMISES')!==false){echo "chat: already\n";}
elseif(substr_count($c,$anchor)!==1){echo "chat: anchor not unique, skipped\n";}
else{ $c2=str_replace($anchor,$note."\n\n".$anchor,$c);
  try{token_get_all($c2,TOKEN_PARSE);$plan[$chat]=$c2;echo "ready chat.php (syntax ok)\n";}catch(Throwable $e){echo "chat: syntax check failed, skipped\n";} }
$map="$web/cleaning/sitemap.xml"; $m=@file_get_contents($map);
if($m!==false){ $n=0; foreach($jobs as $j){ $loc='https://estreet.jp/'.substr($j[0],0,-10);
    $m=preg_replace('~(<loc>'.preg_quote($loc,'~').'</loc>\s*<lastmod>)[^<]*(</lastmod>)~','${1}2026-12-30${2}',$m,1,$k); $n+=$k; }
  echo "sitemap: $n of ".count($jobs)." lastmod entries\n"; if($n&&$m!==file_get_contents($map))$plan[$map]=$m; }
if(!$ok){echo "STOP: nothing written\n";exit;}
if(!$plan){echo "Nothing to write\n";exit;}
if(!$go){echo "DRY RUN: ".count($plan)." files would be written\n";exit;}
$bk="$h/backups/office-ranges-".date('Ymd-His');
if(!@mkdir($bk,0700,true)){echo "STOP: cannot create backup folder\n";exit;}
foreach($plan as $t=>$s){ $b=$bk.'/'.str_replace('/','__',substr($t,strlen($web)+1)); if(!copy($t,$b)||sha1_file($b)!==sha1_file($t)){echo "STOP: backup failed, nothing written\n";exit;} }
foreach($plan as $t=>$s){ $tmp="$t.tmp-oc"; $mode=fileperms($t)&0777;
  if(file_put_contents($tmp,$s)!==strlen($s)){@unlink($tmp);echo "FAIL write $t\n";continue;}
  chmod($tmp,$mode); echo (rename($tmp,$t)&&sha1_file($t)===sha1($s)?'written ':'FAIL ').substr($t,strlen($web)+1)."\n"; }
echo "backup: ".basename($bk)."\n";
