<?php
declare(strict_types=1);
/**
 * Express card-hold state machine. NOT included in production deploy.
 * All gateways must be injected by a test runner; no credentials or network calls here.
 * Signed Stripe events, customer-approved booking terms, and actual partner acceptance
 * are separate facts. An authorization is never recorded as revenue or a confirmed job.
 */
const EH_HOLD_LIMIT=1200;
function eh_ref($v):bool {return is_string($v)&&preg_match('/^BK-[0-9]{6}-[0-9A-F]{6}$/D',$v)===1;}
function eh_pi($v):bool {return is_string($v)&&preg_match('/^pi_[A-Za-z0-9]{10,80}$/D',$v)===1;}
function eh_slot(string $day,string $time):?int {
    $x=$day.' '.$time;
    $dt=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$x,new DateTimeZone('Asia/Tokyo'));
    return $dt&&$dt->format('Y-m-d H:i')===$x?$dt->getTimestamp():null;
}
function eh_create(array $request):?array {
    $ref=$request['ref']??null;$plan=$request['plan']??null;$amount=$request['amount']??null;
    if(!eh_ref($ref)||!is_string($plan)||!preg_match('/^Express (1R1K|1DK|1LDK|2LDK|3LDK|4LDK)$/D',$plan)||!is_int($amount)||$amount<1)return null;
    $day=$request['day']??'';$time=$request['time']??'';
    if(!is_string($day)||!is_string($time)||eh_slot($day,$time)===null)return null;
    if(($request['consented_to_hold']??false)!==true)return null;
    return ['ref'=>$ref,'plan'=>$plan,'amount'=>$amount,'currency'=>'jpy','day'=>$day,'time'=>$time,
        'state'=>'awaiting_authorization','livemode'=>false,'pi'=>null,'authorized_at'=>null,'deadline'=>null,'partner'=>null,'resolution'=>null,
        'events'=>[],'last_event_at'=>0,'action'=>null,'requested_day'=>$day,'requested_time'=>$time,'slot_consent'=>'checkout'];
}
/** Checkout parameters for isolated Stripe TEST mode. Do not inherit auto-charge fallbacks. */
function eh_checkout_fields(array $s,string $customer,string $success,string $cancel):array {
    if(($s['livemode']??true)!==false||($s['state']??'')!=='awaiting_authorization')throw new InvalidArgumentException('Test-only checkout.');
    $meta=['source'=>'estreet-express-hold-v1','booking'=>$s['ref'],'plan'=>$s['plan']];
    return ['mode'=>'payment','customer'=>$customer,'payment_method_types'=>['card'],'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>'jpy','unit_amount'=>$s['amount'],'product_data'=>['name'=>$s['plan'],'description'=>'Requested time; payment captured after partner confirmation.']]]],
      'payment_intent_data'=>['capture_method'=>'manual','metadata'=>$meta],'metadata'=>$meta,'success_url'=>$success,'cancel_url'=>$cancel];
}
/** Verify Stripe-style t/v1 HMAC of exact raw body, with clock tolerance, before decoding. */
function eh_verified_event(string $body,string $header,string $secret,int $now):?array {
    if(strlen($body)>262144||$secret==='')return null;
    $t=null;$sigs=[];
    foreach(explode(',',$header)as $part){
        $kv=explode('=',trim($part),2);if(count($kv)!==2)continue;
        if($kv[0]==='t'&&ctype_digit($kv[1]))$t=(int)$kv[1];
        elseif($kv[0]==='v1'&&preg_match('/^[a-f0-9]{64}$/D',$kv[1]))$sigs[]=$kv[1];
    }
    if($t===null||abs($now-$t)>300)return null;
    $expect=hash_hmac('sha256',$t.'.'.$body,$secret);$ok=false;
    foreach($sigs as $sig)if(hash_equals($expect,$sig)){$ok=true;break;}
    if(!$ok)return null;
    $e=json_decode($body,true);return is_array($e)?$e:null;
}
function eh_event(array &$s,array $event,int $now):bool {
    if(($event['livemode']??null)!==false||($s['livemode']??true)!==false)return false;
    $type=$event['type']??'';$id=$event['id']??null;$at=$event['created']??null;
    if(!is_string($id)||!preg_match('/^evt_[A-Za-z0-9]{5,100}$/D',$id)||!is_int($at)||$at<1||$at>$now+60)return false;
    if(isset($s['events'][$id]))return true;
    if(!in_array($type,['payment_intent.amount_capturable_updated','payment_intent.succeeded','payment_intent.canceled'],true))return false;
    $v=$event['data']['object']??null;$m=$v['metadata']??[];
    if(!is_array($v)||($v['object']??null)!=='payment_intent'||!eh_pi($v['id']??null)||($v['livemode']??null)!==false||($v['capture_method']??null)!=='manual'
       ||($v['currency']??null)!==$s['currency']||($v['amount']??null)!==$s['amount']||($m['source']??null)!=='estreet-express-hold-v1'||($m['booking']??null)!==$s['ref']||($m['plan']??null)!==$s['plan'])return false;
    if($s['pi']!==null&&$s['pi']!==$v['id'])return false;
    if($type==='payment_intent.amount_capturable_updated'){
        if(($v['status']??null)!=='requires_capture'||($v['amount_capturable']??null)!==$s['amount']||($v['amount_received']??0)!==0)return false;
        if($s['state']==='awaiting_authorization'){
            $s['state']='authorized';$s['pi']=$v['id'];$s['authorized_at']=min($at,$now);
            $s['deadline']=$s['authorized_at']+EH_HOLD_LIMIT;
        }elseif(!in_array($s['state'],['authorized','capture_pending','release_pending','captured','released'],true))return false;
        // Duplicate/delayed authorization doesn't reset deadline or downgrade a terminal state.
    }elseif($type==='payment_intent.succeeded'){
        if($s['pi']===null||!in_array($s['state'],['capture_pending','captured'],true)||($v['status']??null)!=='succeeded'||($v['amount_received']??null)!==$s['amount']||($v['amount_capturable']??null)!==0)return false;
        if($s['partner']===null||$s['slot_consent']==='')return false;
        if($s['state']==='capture_pending'){$s['state']='captured';$s['resolution']='confirmed';$s['captured_at']=min($at,$now);$s['action']=null;}
    }else{
        if(!in_array($s['state'],['awaiting_authorization','authorized','release_pending','capture_pending','released'],true)||($v['status']??null)!=='canceled'||($v['amount_received']??0)!==0)return false;
        $s['pi']=$v['id'];$s['state']='released';$s['resolution']='not_charged';$s['action']=null;
    }
    $s['events'][$id]=$at;$s['last_event_at']=max((int)$s['last_event_at'],$at);
    return true;
}
/** Only an authenticated coordinator may record a documented customer's acceptance of an alternate time.
 * Production caller must verify this permission and evidence; no browser query or untrusted chat is accepted.
 */
function eh_agree_alternative(array &$s,string $day,string $time,string $consentRef,int $now):bool {
    if($s['state']!=='authorized'||$now>=$s['deadline']||$consentRef===''||strlen($consentRef)>180||eh_slot($day,$time)===null||eh_slot($day,$time)<=$now)return false;
    $s['day']=$day;$s['time']=$time;$s['slot_consent']=$consentRef;$s['partner']=null;return true;
}
/** Actual partner acceptance of the exact consented slot. Caller must authenticate partner and lock booking. */
function eh_partner_accept(array &$s,string $partner,string $day,string $time,int $now):bool {
    if($s['state']!=='authorized'||$now>=$s['deadline']||$partner===''||strlen($partner)>254||$day!==$s['day']||$time!==$s['time']||eh_slot($day,$time)<=$now||$s['slot_consent']==='')return false;
    $s['partner']=$partner;$s['state']='capture_pending';$s['action']='capture';return true;
}
/** Release after explicit decline or deadline only while there is no accepted partner/capture in progress. */
function eh_release(array &$s,int $now,bool $customerDeclined=false):bool {
    if($s['state']!=='authorized'||(!$customerDeclined&&$now<$s['deadline']))return false;
    $s['state']='release_pending';$s['action']='release';return true;
}
/** Stable idempotency keys. The integration must retrieve actual gateway state after any uncertain response.
 * Never attempt release while capture is pending without first reconciling the PaymentIntent.
 */
function eh_pending_action(array $s):?array {
    if(!eh_pi($s['pi']??null))return null;
    if($s['state']==='capture_pending'&&$s['action']==='capture')return ['operation'=>'capture','path'=>'payment_intents/'.$s['pi'].'/capture','amount'=>$s['amount'],'idempotency'=>'estreet-hold-capture-'.$s['ref']];
    if($s['state']==='release_pending'&&$s['action']==='release')return ['operation'=>'release','path'=>'payment_intents/'.$s['pi'].'/cancel','idempotency'=>'estreet-hold-release-'.$s['ref']];
    return null;
}
function eh_is_paid(array $s):bool{return $s['state']==='captured'&&$s['resolution']==='confirmed';}
function eh_dispatch_allowed(array $s):bool{return eh_is_paid($s)&&is_string($s['partner'])&&$s['partner']!=='';}
function eh_escalation(array $s,int $now,bool $offered):bool {
    return $s['state']==='authorized'&&$now>=$s['authorized_at']+($offered?600:300)&&$now<$s['deadline'];
}
