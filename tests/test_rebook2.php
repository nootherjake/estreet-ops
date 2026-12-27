<?php
declare(strict_types=1);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Tokyo');
$enabled=false;$jobs=[];$n=0;
$root=__DIR__.'/fixture-'.bin2hex(random_bytes(5));
mkdir($root,0700,true);
function w2_cfg():array{global $enabled;return ['rebooking_register_enabled'=>$enabled];}
function w2_data(string $f):string{global $root;return $root.'/'.$f;}
function wo_key():string{return 'synthetic-fixture-key-not-real';}
function j2_load(string $code):?array{global $jobs;return $jobs[$code]??null;}
function ck(bool $value,string $why):void{global $n;if(!$value)throw new RuntimeException('FAIL '.$why);$n++;}
function says(array $p,string $needle):void{ck(str_contains(rb2_dispatch($p),$needle),$needle);}
function db():array{return json_decode(file_get_contents(w2_data('rebooking-register/events.json')),true,64,JSON_THROW_ON_ERROR);}
require dirname(__DIR__).'/workorders--rebook2.php';
$today=rb2_now_day();
$year=rb2_max_expiry(rb2_date($today))->format('Y-m-d');
$someDay=rb2_date($today)->modify('+10 days')->format('Y-m-d');
$old=['code'=>'ES-DEMO-01','invoice_id'=>'in_Demo01','amount_paid'=>12000,'paid_at'=>date('c',time()-60),'day'=>$today,'type'=>'CL','business'=>'estreet','items'=>['Standard cleaning 1K'],'cust_email'=>'sample@example.invalid','status'=>'cancelled'];
$new=['code'=>'ES-DEMO-02','day'=>$someDay,'type'=>'CL','business'=>'estreet','items'=>['Standard cleaning 1K'],'cust_email'=>'sample@example.invalid','status'=>'assigned'];
$jobs[$old['code']]=$old;$jobs[$new['code']]=$new;
$p=['act'=>'rebook_issue','csrf'=>'test-fixed-token','original'=>$old['code'],'amount'=>'12000','refundable'=>'12000','scope_summary'=>'Standard cleaning 1K','verification'=>'verify:demo1','consent'=>'consent:demo1','consent_date'=>$today,'expiry'=>$year,'attest'=>'1'];
$r=['act'=>'rebook_redeem','csrf'=>'test-fixed-token','original'=>$old['code'],'replacement'=>$new['code'],'amount'=>'12000','evidence'=>'rebook:demo1','attest'=>'1'];
$_SERVER['REQUEST_METHOD']='POST';
says($p,'Unavailable.');ck(!is_dir(w2_data('rebooking-register')),'disabled no write');
$enabled=true;says($p,'Unavailable.');ck(!is_dir(w2_data('rebooking-register')),'unauthenticated no write');
session_name('wo2_admin');session_save_path($root);session_id('rb2-test-session');session_start();
$_SESSION['ok']=1;$_SESSION['csrf']='test-fixed-token';
says($p+[],'Recorded'); // actual issuance success
$records=db();ck(count($records['events'])===1,'one event');ck($records['events'][0]['amount']===12000,'amount validated');
ck(!str_contains(json_encode($records),'sample@example.invalid'),'raw customer email not copied');
ck(str_contains(rb2_page('/hooks/wo2.php?admin&tab=rebook','test-fixed-token'),'Unredeemed'),'admin shows unredeemed');
says($p,'already exists');ck(count(db()['events'])===1,'duplicate no event');
$alter=$p;$alter['original']='ES-DEMO-03';$jobs['ES-DEMO-03']=$old;$jobs['ES-DEMO-03']['code']='ES-DEMO-03';
says($alter,'already exists for this invoice');
$jobs['ES-DEMO-03']['invoice_id']='in_Demo03';
$bad=$alter;$bad['amount']='12001';says($bad,'cannot exceed');
$bad=$alter;$bad['amount']='11999.9';says($bad,'whole-yen');
$bad=$alter;$bad['csrf']='wrong';says($bad,'Session expired');
$bad=$alter;$bad['attest']='0';says($bad,'Review');
$bad=$alter;$bad['expiry']='2099-01-01';says($bad,'validity');
$bad=$alter;$bad['consent_date']='2099-01-01';says($bad,'consent date');
$bad=$alter;$bad['consent']='https://example.invalid/private';says($bad,'internal evidence reference');
$jobs['ES-DEMO-03']['status']='open';says($alter,'must be cancelled');$jobs['ES-DEMO-03']['status']='cancelled';
$_SERVER['REQUEST_METHOD']='GET';says($alter,'Session expired');$_SERVER['REQUEST_METHOD']='POST';
$jobs['ES-DEMO-03']['business']='globalaccess';says($alter,'Only bookings sold by eStreet');$jobs['ES-DEMO-03']['business']='estreet';
$jobs['ES-DEMO-03']['amount_paid']=0;says($alter,'paid original invoice');$jobs['ES-DEMO-03']['amount_paid']=12000;
ck(count(db()['events'])===1,'rejections unchanged');
$bad=$r;$bad['amount']='11999';says($bad,'full recorded credit');
$bad=$r;$bad['replacement']=$old['code'];says($bad,'different booking');
$jobs[$new['code']]['status']='open';says($r,'must be confirmed');$jobs[$new['code']]['status']='assigned';
$jobs[$new['code']]['cust_email']='someoneelse@example.invalid';says($r,'Customer mismatch');$jobs[$new['code']]['cust_email']='sample@example.invalid';
$jobs[$new['code']]['items']=['Other service'];says($r,'Service scope mismatch');$jobs[$new['code']]['items']=['Standard cleaning 1K'];
$jobs[$new['code']]['day']='2099-01-01';says($r,'validity period');$jobs[$new['code']]['day']=$someDay;
ck(count(db()['events'])===1,'invalid redemption no event');
says($r,'Redemption recorded');ck(count(db()['events'])===2,'two immutable events');ck(db()['events'][1]['replacement']===$new['code'],'replacement linked');
says($r,'No unredeemed');ck(count(db()['events'])===2,'duplicate redemption no event');
ck(str_contains(rb2_page('/hooks/wo2.php?admin&tab=rebook','test-fixed-token'),'Redeemed'),'shows redeemed');
ck($jobs[$old['code']]===$old&&$jobs[$new['code']]===$new,'no job changes');
ck(rb2_max_expiry(rb2_date('2028-02-29'))->format('Y-m-d')==='2029-02-28','leap date clamp');
$before=db();$tampered=$before;$tampered['events'][0]['amount']=1;file_put_contents(w2_data('rebooking-register/events.json'),json_encode($tampered));
says($alter,'Register unavailable');ck(json_decode(file_get_contents(w2_data('rebooking-register/events.json')),true)['events'][0]['amount']===1,'fail closed no repair');
file_put_contents(w2_data('rebooking-register/events.json'),json_encode($before));
$_SESSION['ok']=0;says($alter,'Unavailable.');try{rb2_page('/hooks/wo2.php?admin&tab=rebook','x');ck(false,'read must fail');}catch(DomainException $e){ck(true,'unauthenticated read denied');}
$enabled=false;$_SESSION['ok']=1;says($alter,'Unavailable.');
session_destroy();
foreach(glob(w2_data('rebooking-register/*'))?:[] as $file)unlink($file);rmdir(w2_data('rebooking-register'));
foreach(glob($root.'/*')?:[] as $file)unlink($file);rmdir($root);
echo "PASS $n assertions, feature disabled/auth/CSRF, issue/redeem, duplicates, limits, scope/customer identity, expiry, tamper fail-closed, no money or jobs mutated.\n";
