<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/workorders/chatbridge2.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');
function hb_out(array $a,int $code=200):never{http_response_code($code);echo json_encode($a,JSON_UNESCAPED_UNICODE);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')hb_out(['ok'=>false],405);
$origin=(string)($_SERVER['HTTP_ORIGIN']??'');
if(!in_array($origin,['https://estreet.jp','https://www.estreet.jp'],true))hb_out(['ok'=>false],403);
if((int)($_SERVER['CONTENT_LENGTH']??0)>12000)hb_out(['ok'=>false],413);
$stream=fopen('php://input','rb');$raw=$stream?stream_get_contents($stream,12001):false;if($stream)fclose($stream);if(!is_string($raw)||strlen($raw)>12000)hb_out(['ok'=>false],413);
$in=json_decode($raw,true);
if(!is_array($in)||!hc2_valid_id($in['id']??null)||!hc2_valid_token($in['token']??null))hb_out(['ok'=>false],404);
try{
 if(($in['act']??'')==='poll'){$r=hc2_public_poll($in['id'],$in['token'],max(0,(int)($in['after']??0)));if($r===null)hb_out(['ok'=>false],404);hb_out(['ok'=>true]+$r);}
 if(($in['act']??'')==='message'&&hc2_valid_id($in['key']??null)&&is_string($in['text']??null)){$r=hc2_append_visitor($in['id'],$in['token'],$in['key'],$in['text']);if($r===null)hb_out(['ok'=>false],404);hb_out($r);}
}catch(Throwable$e){hb_out(['ok'=>false],503);}
hb_out(['ok'=>false],400);
