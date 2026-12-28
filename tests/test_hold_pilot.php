<?php
declare(strict_types=1);
require dirname(__DIR__).'/workorders--express-hold-pilot.php';
$n=0;
function ck(bool $v,string $label):void{global $n;$n++;if(!$v)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label."\n";}
$dir=sys_get_temp_dir().'/hold-pilot-'.bin2hex(random_bytes(6));
register_shutdown_function(function()use($dir){foreach(glob($dir.'/*')?:[] as $f)unlink($f);if(is_dir($dir))rmdir($dir);});
$now=1798434000;$day=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Asia/Tokyo'))->modify('+1 day')->format('Y-m-d');
$req=['ref'=>'BK-261228-A1B2C3','plan'=>'Express 1R1K','amount'=>23650,'day'=>$day,'time'=>'10:30','consented_to_hold'=>true];
$customer='cus_FixtureCustomer1';$pi='pi_Fixture123456';$session='cs_test_Fixture123456';
$calls=[];$remote='requires_capture';
$gw=function($method,$path,$params,$key)use(&$calls,&$remote,$customer,$pi,$session){
    $calls[]=[$method,$path,$params,$key];
    if($path==='checkout/sessions')return ['object'=>'checkout.session','livemode'=>false,'mode'=>'payment','customer'=>$customer,'amount_total'=>23650,'currency'=>'jpy','id'=>$session,'url'=>'https://checkout.stripe.com/c/pay/cs_test_Fixture123456'];
    if($method==='GET')return ['id'=>$pi,'livemode'=>false,'amount'=>23650,'currency'=>'jpy','customer'=>$customer,'status'=>$remote,'capture_method'=>'manual','amount_capturable'=>$remote==='requires_capture'?23650:0];
    if(str_ends_with($path,'/capture'))$remote='succeeded';elseif(str_ends_with($path,'/cancel'))$remote='canceled';
    return ['livemode'=>false,'id'=>$pi,'status'=>$remote];
};
$s=hp_start($dir,$req,$customer,'https://example.invalid/s','https://example.invalid/c',$gw);
ck($s['id']===$session&&count($calls)===1&&$calls[0][2]['payment_intent_data']['capture_method']==='manual','test checkout created with manual capture');
ck(hp_start($dir,$req,$customer,'https://example.invalid/s','https://example.invalid/c',$gw)===$s&&count($calls)===1,'duplicate request resumes same session');
ck(hp_start($dir,array_replace($req,['amount'=>1]),$customer,'https://example.invalid/s','https://example.invalid/c',$gw)===null,'same ref changed total rejected');
ck(hp_worker($dir,$req['ref'],$now,$gw)==='idle','no payment operation before verified authorization');
$e=['id'=>'evt_FixtureAuth1','livemode'=>false,'created'=>$now,'type'=>'payment_intent.amount_capturable_updated','data'=>['object'=>['object'=>'payment_intent','id'=>$pi,'customer'=>$customer,'livemode'=>false,'status'=>'requires_capture','capture_method'=>'manual','amount'=>23650,'amount_capturable'=>23650,'amount_received'=>0,'currency'=>'jpy','metadata'=>['source'=>'estreet-express-hold-v1','booking'=>$req['ref'],'plan'=>$req['plan']]]]];
function deliver(string $dir,array $e,int $now):string{$raw=json_encode($e,JSON_THROW_ON_ERROR);$secret='fixture-only';$sig='t='.$now.',v1='.hash_hmac('sha256',$now.'.'.$raw,$secret);return hp_webhook($dir,$raw,$sig,$secret,$now);}
$bad=$e;$bad['data']['object']['customer']='cus_OtherCustomer';ck(deliver($dir,$bad,$now)==='ignored','payment must match saved customer');
ck(deliver($dir,$e,$now)==='ok'&&!eh_dispatch_allowed(hp_read($dir,$req['ref'])),'signed authorization creates hold only');
ck(!hp_accept($dir,$req['ref'],'qualified','2020-01-01','10:30',$now+1),'wrong time rejected');
ck(hp_accept($dir,$req['ref'],'qualified',$day,'10:30',$now+120),'exact acceptance persisted');
ck(hp_worker($dir,$req['ref'],$now+121,$gw)==='await_signed_event'&&$remote==='succeeded','worker captured through fixture gateway');
ck(!eh_dispatch_allowed(hp_read($dir,$req['ref'])),'gateway response alone does not unlock dispatch');
$before=count($calls);ck(hp_worker($dir,$req['ref'],$now+122,$gw)==='await_signed_event'&&count($calls)===$before+1,'recovered worker retrieves gateway, no second capture');
$ok=$e;$ok['id']='evt_FixtureSuccess1';$ok['created']=$now+123;$ok['type']='payment_intent.succeeded';$ok['data']['object']['status']='succeeded';$ok['data']['object']['amount_capturable']=0;$ok['data']['object']['amount_received']=23650;
ck(deliver($dir,$ok,$now+123)==='ok'&&eh_dispatch_allowed(hp_read($dir,$req['ref'])),'verified capture event unlocks dispatch');
$before=count($calls);ck(hp_worker($dir,$req['ref'],$now+124,$gw)==='idle'&&count($calls)===$before,'terminal state persists across worker runs');
echo "TOTAL ".$n." sandbox-adapter assertions\n";
