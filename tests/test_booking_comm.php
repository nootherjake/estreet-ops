<?php
declare(strict_types=1);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Tokyo');
define('S2_PAGE','https://estreet.jp/hooks/support.php');
$base=sys_get_temp_dir().'/estreet-bc-test-'.bin2hex(random_bytes(6));
@mkdir($base,0700,true);@mkdir($base.'/outbox',0700,true);
register_shutdown_function(function () use ($base) { if (!is_dir($base)) return; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); rmdir($base); });
foreach (glob($base.'/outbox/*') ?: [] as $f) unlink($f);
foreach (glob($base.'/bookpay/paid-status/*') ?: [] as $f) unlink($f);
putenv('BP_DATA='.$base.'/bookpay');
$jobs=[];$ops=[];$n=0;
function ck(bool $v,string $label):void { global $n; if (!$v) throw new RuntimeException('FAIL '.$label); $n++; echo 'PASS '.$label."\n"; }
function w2_cfg():array{return ['test_mode'=>true,'admin_url'=>'https://example.invalid/admin/'];}
function wo_cfg():array{return ['notify'=>['ops@example.invalid','second@example.invalid']];}
function w2_data(string $p):string {global $base;return $base.'/'.$p;}
function w2_log(string $s):void{}
function w2_mail(string $to,string $sub,string $html,string $text,array $p=[],string $t='',string $from=''):bool {global $ops;$ops[]=[$to,$sub,$text];return true;}
function j2_note(array &$j,string $s):void{$j['log'][]=$s;}
function j2_load(string $c):?array{global $jobs;return $jobs[$c]??null;}
function j2_list():array{global $jobs;return array_values($jobs);}
function j2_locked(string $c,callable $fn){global $jobs;if (!isset($jobs[$c])){$nil=null;return $fn($nil);}return $fn($jobs[$c]);}
function j2_full_addr(array $j):string{return $j['where'];}
function w2_thread(string $c,string $t):string{return '';}
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function yen(?int $n):string{return '¥'.number_format($n);}
function day_short(string $s):string{return $s;}
function day_en(string $s):string{return $s;}
function m_t(string $s):string{return $s;}
function m_page(string $a,string $b=''):string{return $a.' '.$b;}
function m_hero(array $a):string{return implode(' ',array_map('strval',$a));}
function m_sec(string $a,string $b,string $c,string $d,bool $first=false):string{return $b.' '.$c.' '.$d;}
function m_callout(string $a,string $b,string $c,string $d):string{return $c.' '.$d;}
function m_foot_customer(string $a,string $b):string{return $a.' '.$b;}
function m_end():string{return '';}
function m_list(array $a):string{return json_encode($a);}
function m_simple(string $a,string $b,string $c):string{return $a.' '.$b.' '.$c;}
function messages():array{global $base;$r=[];foreach(glob($base.'/outbox/*')?:[] as $p)$r[]=file_get_contents($p);return $r;}
function clearMessages():void{global $base;foreach(glob($base.'/outbox/*')?:[] as $p)unlink($p);}
function p2_by_login(string $em):?string{return null;}
function p2_all():array{return [];}
function p2_get(string $em):?array{return ['active'=>true,'profile'=>['verified'=>true]];}
function p2_mail_alias(string $em):string{return $em;}
function av_state(string $em,string $day):?array{return $em==='qualified@example.invalid'?['am']:null;}
function av_slot_of(string $time):string{return 'am';}
function j2_to_offer(array $j):array{return ['qualified@example.invalid','unknown@example.invalid'];}
function j2_offered(string $code):array{return $GLOBALS['fixture_offers'][$code]??[];}
function j2_email(array $j,string $kind,string $to,string $note=''):bool{$GLOBALS['fixture_offers'][$j['code']][]=$to;return true;}
require __DIR__.'/../workorders--tasks2.php';
require __DIR__.'/../workorders--bookcomm2.php';
require __DIR__.'/../workorders--cust2.php';
$now=time();
$baseEvent=['livemode'=>true,'type'=>'invoice.paid','created'=>$now,'data'=>['object'=>['object'=>'invoice','status'=>'paid','currency'=>'jpy','id'=>'in_Test1234567890','amount_paid'=>23650,'metadata'=>['source'=>'book-now','booking'=>'BK-261227-ABC123','plan'=>'Express 1R1K'],'status_transitions'=>['paid_at'=>$now]]]];
$proof=bc_event($baseEvent,$now);ck(is_array($proof)&&$proof['ref']==='BK-261227-ABC123'&&$proof['amount']===23650,'signed event fixture eligible');
foreach (['livemode'=>false,'type'=>'invoice.created'] as $k=>$v){$bad=$baseEvent;$bad[$k]=$v;ck(bc_event($bad,$now)===null,'ignored '.$k);}
foreach (['status'=>'open','currency'=>'usd','amount_paid'=>0,'id'=>'nonsense','object'=>'checkout.session'] as $k=>$v){$bad=$baseEvent;$bad['data']['object'][$k]=$v;ck(bc_event($bad,$now)===null,'ignored invoice '.$k);}
foreach (['booking'=>'QT-261227-ABC123','source'=>'manual','plan'=>'whatever'] as $k=>$v){$bad=$baseEvent;$bad['data']['object']['metadata'][$k]=$v;ck(bc_event($bad,$now)===null,'ignored metadata '.$k);}
ck(bc_proof_write($proof),'atomic payment proof write');ck(bc_proof_write($proof),'duplicate event proof idempotent');
$conf=$proof;$conf['invoice']='in_Another111111';ck(!bc_proof_write($conf),'conflicting invoice cannot replace proof');
ck(bc_proof_read($proof['ref'],['plan'=>$proof['plan'],'total'=>$proof['amount']])['paid_at']===$now,'verified matching status');
ck(bc_proof_read($proof['ref'],['plan'=>$proof['plan'],'total'=>1])===null,'amount mismatch not shown as paid');
ck(bc_proof_read($proof['ref'],['plan'=>'Express 2LDK','total'=>$proof['amount']])===null,'plan mismatch not shown as paid');
ck(bc_proof_read('../../secret',['plan'=>'Express 1R1K','total'=>23650])===null,'path traversal refused');
$j=['code'=>'ES-0001-CL','business'=>'estreet','type'=>'CL','historical'=>false,'amount_paid'=>23650,'booking_comm'=>$proof,'status'=>'draft','assigned'=>null,'accepted_at'=>null,'cust_mail'=>[],'cust_email'=>'fixture@example.invalid','where'=>'Fixture address','day'=>date('Y-m-d'),'time'=>'19:00','checklist'=>[],'invoice_number'=>'F-123','pay'=>null];
$jobs[$j['code']]=$j;$code=$j['code'];
bc_customer_sync($code);ck(count(messages())===1,'immediate receipt while draft and no staff pay');
$m=messages()[0];ck(str_contains($m,'Payment received')&&str_contains($m,'BK-261227-ABC123')&&str_contains($m,'separate update')&&!str_contains($m,'Your booking is confirmed'),'receipt distinguishes team and payment with booking reference');
bc_customer_sync($code);ck(count(messages())===1,'retry produces no duplicate customer receipt');
ck(bc_tick($now+899)===0&&count($ops)===0,'no escalation before 15 minutes');
ck(bc_tick($now+900)===1&&count($ops)===2,'one escalation to each configured operations recipient at 15 minutes');
ck(!str_contains($ops[0][2],'Fixture address')&&!str_contains($ops[0][2],'fixture@example.invalid'),'escalation excludes customer address and email');
ck(bc_tick($now+901)===0&&count($ops)===2,'repeated worker does not flood ops');
$jobs[$code]['status']='assigned';$jobs[$code]['assigned']='partner@example.invalid';$jobs[$code]['accepted_at']='2026-12-27T14:00:00+09:00';
bc_customer_sync($code);ck(count(messages())===2,'new staffing notice after actual acceptance');
$m=implode(' ',messages());ck(str_contains($m,'Your cleaning team is confirmed')&&!str_contains($m,'partner@example.invalid'),'staffing mail preserves partner privacy');
bc_customer_sync($code);ck(count(messages())===2,'accept retry deduplicated');
$jobs[$code]['status']='open';$jobs[$code]['assigned']=null;$jobs[$code]['accepted_at']=null;
bc_customer_sync($code);ck(count(messages())===3&&str_contains(implode(' ',messages()),'replacement team'),'replacement update after partner drops');
bc_customer_sync($code);ck(count(messages())===3,'replacement update not duplicated');
$jobs[$code]['status']='assigned';$jobs[$code]['assigned']='different@example.invalid';$jobs[$code]['accepted_at']='2026-12-27T14:10:00+09:00';
bc_customer_sync($code);ck(count(messages())===4,'new accepted replacement sends separate truthful update');
bc_tick($now+1000);ck(count($ops)===2,'accepted job does not escalate again');
// Canceled/legacy/missing dates/old records safety.
clearMessages();$ops=[];$jobs=[];$jobs[$code]=$j;$jobs[$code]['status']='cancelled';bc_tick($now+900);ck(count(messages())===0&&count($ops)===0,'cancelled job no mail/alert');
$jobs[$code]=$j;unset($jobs[$code]['booking_comm']);bc_tick($now+900);ck(count(messages())===0&&count($ops)===0,'legacy job without marker never activated');
$jobs[$code]=$j;$jobs[$code]['historical']=true;bc_tick($now+900);ck(count(messages())===0&&count($ops)===0,'historical job not activated');
$jobs[$code]=$j;$jobs[$code]['day']='';$jobs[$code]['time']='';$jobs[$code]['where']='';bc_customer_sync($code);ck(count(messages())===1,'payment receipt still sent when scheduling details missing');
$jobs[$code]['status']='assigned';$jobs[$code]['assigned']='partner@example.invalid';$jobs[$code]['accepted_at']='2026-12-27T14:00:00+09:00';bc_customer_sync($code);ck(count(messages())===1,'staffing notice withheld with incomplete schedule');
clearMessages();$jobs[$code]=$j;$jobs[$code]['cust_email']='not-email';bc_tick($now+900);ck(count(messages())===0&&count($ops)===2,'invalid customer email cannot prevent operations escalation');
clearMessages();$ops=[];$jobs[$code]=$j;bc_tick($now+86401);ck(count(messages())===0&&count($ops)===0,'stale new marker not retried after 24h');
// Express settings are explicit and apply only to newly paid bookings.
$jobs=[];$ops=[];clearMessages();
ck(t2_add_account('coordinator@example.invalid','Coordinator','coordinator')!=='','fixture coordinator account');
ck(t2_dispatch_save(['operator'=>'nobody@example.invalid','auto_offer'=>'1'])==='Select an active coordinator.','invalid escalation owner fails closed');
ck(t2_dispatch_save(['operator'=>'coordinator@example.invalid','auto_offer'=>'1'])==='Express dispatch settings saved.','explicit dispatch settings');
$cfg=bc_dispatch_policy();$now2=time()+2;
$express=$j;$express['code']='ES-EXPRESS-CL';$express['day']=date('Y-m-d',$now2+86400);$express['time']='11:00';$express['booking_comm']['ref']='BK-261228-DEF123';$express['booking_comm']['paid_at']=$now2;$express['booking_comm']['invoice']='in_FixtureExpress123';$express['travel']=['mode'=>'none','amount'=>0];
$jobs[$express['code']]=$express;
ck(bc_proof_write($express['booking_comm']),'new synthetic paid proof');
ck(bc_auto_offer($express['code'],$now2+60,$cfg),'automatic offer for known package');
$sent=$jobs[$express['code']];
ck($sent['pay']===11000&&$sent['status']==='open'&&j2_offered($express['code'])===['qualified@example.invalid'],'only qualified available partner offered inclusive preset');
ck(!bc_auto_offer($express['code'],$now2+120,$cfg)&&count(j2_offered($express['code']))===1,'no duplicate offers');
ck(!bc_escalation_due($sent,$now2+599,$cfg)&&bc_escalation_due($sent,$now2+600,$cfg),'ten-minute acceptance deadline');
ck(bc_escalate($express['code'],$now2+600,$cfg),'escalation notified');
$taskId=$jobs[$express['code']]['booking_comm']['dispatch_task'];
$task=t2_read()['tasks'][$taskId];ck($task['assignee']==='coordinator@example.invalid'&&$task['priority']==='urgent','one urgent coordinator task');
ck(count($ops)===3&&str_contains($ops[2][2],'scope=today&task=')&&!str_contains($ops[2][2],'/admin/'),'coordinator receives scoped portal link');
ck(!bc_escalate($express['code'],$now2+601,$cfg)&&count(t2_read()['tasks'])===1&&count($ops)===3,'task and notifications idempotent');
$draft=$express;$draft['code']='ES-UNPRICED-CL';$draft['booking_comm']['ref']='BK-261228-ABC999';$draft['booking_comm']['plan']='Express 2LDK';$draft['booking_comm']['amount']=41800;$draft['amount_paid']=41800;$jobs[$draft['code']]=$draft;
ck(!bc_auto_offer($draft['code'],$now2+60,$cfg)&&$jobs[$draft['code']]['pay']===null,'unapproved plan not auto-offered');
ck(!bc_escalation_due($draft,$now2+299,$cfg)&&bc_escalation_due($draft,$now2+300,$cfg),'no offer escalates at five minutes');
$old=$express;$old['booking_comm']['paid_at']=$cfg['enabled_at']-1;ck(!bc_express_new($old,$cfg),'existing bookings excluded from new workflow');
echo "TOTAL $n verified assertions\n";
