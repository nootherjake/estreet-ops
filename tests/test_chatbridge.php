<?php
declare(strict_types=1);
$dir=sys_get_temp_dir().'/hc2-'.bin2hex(random_bytes(5));mkdir($dir,0700,true);putenv('ESTREET_HANDOVER_DIR='.$dir);
require dirname(__DIR__).'/workorders--chatbridge2.php';
$n=0;function ck($ok,$what){global$n;$n++;if(!$ok)throw new RuntimeException($what);}
try{
 $a=hc2_create(['reference'=>'DEMO-001','name'=>'Demo customer','contact'=>'guest@example.invalid','summary'=>'Asking for a booking update','service'=>'Cleaning'],[['role'=>'user','content'=>'May I have an update?'],['role'=>'assistant','content'=>'Our team can assist.']],'en','0123456789abcdef01234567');
 $b=hc2_create(['reference'=>'DEMO-002','contact'=>'other@example.invalid'],[['role'=>'user','content'=>'Another customer']],'ja');
 ck(hc2_paused_sid('0123456789abcdef01234567'),'AI paused for same browser session');
 ck(!hc2_paused_sid('abcdef0123456789abcdef01'),'unrelated browser session unaffected');
 ck(hc2_valid_id($a['id'])&&hc2_valid_token($a['token']),'capability format');
 ck($a['id']!==$b['id']&&$a['token']!==$b['token'],'independent random sessions');
 $row=hc2_read($a['id']);ck(!str_contains(json_encode($row),$a['token']),'store hash only');
 ck($row['state']==='waiting'&&$row['owner']==='','handoff pauses before claim');
 ck(hc2_public_poll($a['id'],$b['token'],0)===null,'wrong token denied');
 ck(hc2_public_poll($b['id'],$a['token'],0)===null,'cross-session denied');
 $r=hc2_public_poll($a['id'],$a['token'],$a['cursor']);ck($r['state']==='waiting'&&$r['messages']===[],'poll waiting');
 $key=bin2hex(random_bytes(16));$r=hc2_append_visitor($a['id'],$a['token'],$key,'Please let me know');ck($r['ok'],'visitor message stored');
 ck(hc2_append_visitor($a['id'],$a['token'],$key,'Please let me know')['seq']===$r['seq'],'dedup visitor retries');
 ck(hc2_reply($a['id'],'operator@example.invalid',bin2hex(random_bytes(16)),'Premature',false)===null,'cannot reply before claim');
 ck(hc2_claim($a['id'],'operator@example.invalid'),'claim');
 ck(!hc2_claim($a['id'],'another@example.invalid'),'cannot steal conversation');
 ck(hc2_reply($a['id'],'another@example.invalid',bin2hex(random_bytes(16)),'Other',false)===null,'owner enforced');
 $k=bin2hex(random_bytes(16));$r=hc2_reply($a['id'],'operator@example.invalid',$k,'Time confirmed? We will check.',true);ck(!$r['email'],'online visitor no fallback email');
 ck(hc2_reply($a['id'],'operator@example.invalid',$k,'Time confirmed? We will check.',true)['duplicate'],'dedup human reply');
 $poll=hc2_public_poll($a['id'],$a['token'],$a['cursor']);ck(count($poll['messages'])===1&&$poll['messages'][0]['text']==='Time confirmed? We will check.','same visitor receives human message');
 ck(!str_contains(json_encode($poll),'guest@example.invalid')&&!str_contains(json_encode($poll),'operator@example.invalid')&&!str_contains(json_encode($poll),'secret_hash'),'public projection safe');
 $poll2=hc2_public_poll($b['id'],$b['token'],0);ck($poll2['messages']===[],'another visitor cannot see reply');
 hc2_mutate($a['id'],function(&$d){$d['seen']=time()-61;return true;});
 $r=hc2_reply($a['id'],'operator@example.invalid',bin2hex(random_bytes(16)),'An update from our team',true);ck($r['email']&&$r['to']==='guest@example.invalid','manual offline fallback');
 hc2_email_state($a['id'],'operator@example.invalid',$r['seq'],true);$row=hc2_read($a['id']);ck(end($row['messages'])['email_state']==='accepted','email status recorded');
 hc2_mutate($b['id'],function(&$d){$d['contact']='LINE: account';$d['seen']=time()-61;return true;});hc2_claim($b['id'],'operator@example.invalid');
 ck(!hc2_reply($b['id'],'operator@example.invalid',bin2hex(random_bytes(16)),'No email',true)['email'],'non-email contact no fallback');
 ck(hc2_close($a['id'],'operator@example.invalid'),'close');
 ck(hc2_append_visitor($a['id'],$a['token'],bin2hex(random_bytes(16)),'late')===null,'closed visitor blocked');
 ck(hc2_reply($a['id'],'operator@example.invalid',bin2hex(random_bytes(16)),'late',false)===null,'closed reply denied');
 ck(hc2_public_poll($a['id'],$a['token'],0)['state']==='closed','closed state visible');
 ck(count(hc2_list())===2,'inbox shows both');
 ck(hc2_text('Card 4111 1111 1111 1111')==='Card [number removed]','redact card-like numbers');
 hc2_mutate($b['id'],function(&$d){$d['created']=time()-HC2_TTL-1;return true;});ck(hc2_read($b['id'])===null,'expired conversation inaccessible');
 echo "Passed $n assertions\n";
}finally{foreach(glob($dir.'/sid/*.json')?:[]as$f)unlink($f);if(is_dir($dir.'/sid'))rmdir($dir.'/sid');foreach(scandir($dir)as$f)if($f!=='.'&&$f!=='..')unlink("$dir/$f");rmdir($dir);}
