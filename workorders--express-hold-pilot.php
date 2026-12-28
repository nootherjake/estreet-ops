<?php
declare(strict_types=1);
require_once __DIR__.'/workorders--express-hold2.php';
/**
 * Local Stripe sandbox adapter (not deployed). The caller supplies a private directory,
 * authenticates coordinator/partner actions, and injects a test gateway. No live mode is accepted.
 */
function hp_locked(string $dir,string $ref,callable $f) {
    if(!eh_ref($ref))throw new InvalidArgumentException('Bad booking ref.');
    if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Cannot create private hold store.');
    if(is_link($dir))throw new RuntimeException('Invalid hold store.');
    $path=rtrim($dir,'/').'/'.$ref.'.json';
    $lock=fopen($path.'.lock','c');if(!$lock)throw new RuntimeException('Cannot lock hold.');
    chmod($path.'.lock',0600);
    try{
        if(!flock($lock,LOCK_EX))throw new RuntimeException('Cannot lock hold.');
        $s=is_file($path)?json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR):null;
        if($s!==null&&!is_array($s))throw new RuntimeException('Invalid hold record.');
        $before=$s;$result=$f($s);
        if($s!==$before&&is_array($s)){
            $tmp=tempnam($dir,'hp');if(!$tmp)throw new RuntimeException('Cannot stage hold.');
            try{$bytes=json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);if(!chmod($tmp,0600)||file_put_contents($tmp,$bytes)!==strlen($bytes)||!rename($tmp,$path))throw new RuntimeException('Cannot save hold.');}
            finally{if(is_file($tmp))unlink($tmp);}
        }
        return $result;
    }finally{flock($lock,LOCK_UN);fclose($lock);}
}
function hp_read(string $dir,string $ref):?array{return hp_locked($dir,$ref,function(&$s){return $s;});}
function hp_customer($v):bool{return is_string($v)&&preg_match('/^cus_[A-Za-z0-9]{5,100}$/D',$v)===1;}
/** Create the private request first and then idempotently create a test Checkout Session.
 * Stripe Customer is expected to have been created in TEST mode by the authenticated integration.
 * A valid exact repeat returns the existing Checkout URL; changed terms are rejected.
 */
function hp_start(string $dir,array $request,string $customer,string $success,string $cancel,callable $gateway):?array {
    if(!hp_customer($customer))return null;
    $candidate=eh_create($request);if(!$candidate)return null;$ref=$candidate['ref'];
    $candidate['expected_customer']=$customer;
    $private=hp_locked($dir,$ref,function(&$s)use($candidate){
        if($s===null){$s=$candidate;return $s;}
        foreach(['ref','plan','amount','requested_day','requested_time','expected_customer'] as $k)if(($s[$k]??null)!==$candidate[$k])return null;
        return $s;
    });
    if(!$private||$private['state']!=='awaiting_authorization')return null;
    if(!empty($private['session']))return ['ref'=>$ref,'id'=>$private['session'],'url'=>$private['checkout_url']];
    $fields=eh_checkout_fields($private,$customer,$success,$cancel);
    $out=$gateway('POST','checkout/sessions',$fields,'hold-checkout-'.$ref);
    if(!is_array($out)||($out['object']??null)!=='checkout.session'||($out['livemode']??null)!==false||($out['mode']??null)!=='payment'||($out['customer']??null)!==$customer||($out['amount_total']??null)!==$private['amount']||($out['currency']??null)!=='jpy'||!is_string($out['id']??null)||!preg_match('/^cs_test_[A-Za-z0-9]{10,200}$/D',$out['id'])||!is_string($out['url']??null)||parse_url($out['url'],PHP_URL_SCHEME)!=='https'||parse_url($out['url'],PHP_URL_HOST)!=='checkout.stripe.com')return null;
    return hp_locked($dir,$ref,function(&$s)use($out,$customer,$ref){
        if(!$s||$s['expected_customer']!==$customer||$s['state']!=='awaiting_authorization')return null;
        if(isset($s['session'])&&$s['session']!==$out['id'])return null;
        $s['session']=$out['id'];$s['checkout_url']=$out['url'];
        return ['ref'=>$ref,'id'=>$s['session'],'url'=>$s['checkout_url']];
    });
}
/** Signed PaymentIntent events must also match the persisted test Checkout customer.
 * Return retry when the event races session creation, fail closed for other mismatches.
 */
function hp_webhook(string $dir,string $raw,string $signature,string $secret,int $now):string {
    $e=eh_verified_event($raw,$signature,$secret,$now);if(!$e)return 'invalid_signature';
    $v=$e['data']['object']??null;$ref=$v['metadata']['booking']??null;
    if(!is_array($v)||!eh_ref($ref))return 'ignored';
    return hp_locked($dir,$ref,function(&$s)use($e,$v,$now){
        if(!$s||empty($s['session']))return 'retry';
        if(($v['customer']??null)!==$s['expected_customer'])return 'ignored';
        return eh_event($s,$e,$now)?'ok':'ignored';
    });
}
/** Actor authentication and customer consent evidence are enforced by the calling portal, not by this store. */
function hp_accept(string $dir,string $ref,string $partner,string $day,string $time,int $now):bool {
    return hp_locked($dir,$ref,function(&$s)use($partner,$day,$time,$now){return $s!==null&&eh_partner_accept($s,$partner,$day,$time,$now);});
}
function hp_alternative(string $dir,string $ref,string $day,string $time,string $evidence,int $now):bool {
    return hp_locked($dir,$ref,function(&$s)use($day,$time,$evidence,$now){return $s!==null&&eh_agree_alternative($s,$day,$time,$evidence,$now);});
}
function hp_decline(string $dir,string $ref,int $now):bool {
    return hp_locked($dir,$ref,function(&$s)use($now){return $s!==null&&eh_release($s,$now,true);});
}
/** Worker can be restarted without losing the pending action. Do not mark terminal from an HTTP response:
 * only a verified event does that. Multiple workers submit the same idempotency key.
 * Retrieve current PaymentIntent after a transport failure before retry; do not send a different action.
 */
function hp_worker(string $dir,string $ref,int $now,callable $gateway):string {
    $action=hp_locked($dir,$ref,function(&$s)use($now){
        if(!$s)return null;
        eh_release($s,$now,false);
        return eh_pending_action($s);
    });
    if($action===null)return 'idle';
    $s=hp_read($dir,$ref);
    if(!$s||($s['livemode']??true)!==false||eh_pending_action($s)!==$action)return 'stale';
    $current=$gateway('GET','payment_intents/'.$s['pi'],[],null);
    if(!is_array($current)||($current['livemode']??null)!==false||($current['id']??null)!==$s['pi']||($current['amount']??null)!==$s['amount']||($current['currency']??null)!=='jpy'||($current['customer']??null)!==$s['expected_customer']||($current['capture_method']??null)!=='manual')return 'reconcile';
    if(in_array($current['status']??'',['succeeded','canceled','processing'],true))return 'await_signed_event';
    if(($current['status']??null)!=='requires_capture'||($current['amount_capturable']??null)!==$s['amount'])return 'reconcile';
    $params=$action['operation']==='capture'?['amount_to_capture'=>$action['amount']]:[];
    $gateway('POST',$action['path'],$params,$action['idempotency']);
    return 'await_signed_event';
}

/** Actual Stripe test gateway, unavailable until a test-restricted key is provisioned securely.
 * No values are printed or logged; never accepts any live credential or arbitrary endpoint.
 */
function hp_test_gateway():callable {
    $key=getenv('STRIPE_TEST_RESTRICTED_KEY');
    if(!is_string($key)||!preg_match('/^(?:rk|sk)_test_[A-Za-z0-9_]+$/D',$key))throw new RuntimeException('Stripe test credential unavailable.');
    return function(string $method,string $path,array $params,?string $idem)use($key):?array{
        $allowed=($method==='POST'&&$path==='checkout/sessions')||($method==='GET'&&preg_match('~^payment_intents/pi_[A-Za-z0-9]{10,80}$~D',$path))||($method==='POST'&&preg_match('~^payment_intents/pi_[A-Za-z0-9]{10,80}/(?:capture|cancel)$~D',$path));
        if(!$allowed)throw new InvalidArgumentException('Unsupported sandbox operation.');
        if(!function_exists('curl_init'))throw new RuntimeException('HTTPS client unavailable.');
        $headers=['Authorization: Bearer '.$key,'Stripe-Version: 2024-06-20'];
        if($idem!==null)$headers[]='Idempotency-Key: '.$idem;
        $ch=curl_init('https://api.stripe.com/v1/'.$path);
        $opts=[CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>12,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2];
        if($method==='POST')$opts+=[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($params)];
        curl_setopt_array($ch,$opts);
        $raw=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        if(!is_string($raw)||$code<200||$code>=300)return null;
        $out=json_decode($raw,true);return is_array($out)&&($out['livemode']??null)===false?$out:null;
    };
}
