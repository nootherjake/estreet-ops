<?php
/**
 * Private Ops register for specific existing, voluntarily agreed rebookings.
 * Include ONLY from authenticated admin hooks--wo2.php. No customer endpoint,
 * payment/refund API calls, transferable balance, credits purchase, or job mutation.
 * Disabled unless config2.php explicitly sets rebooking_register_enabled === true.
 */
declare(strict_types=1);

function rb2_enabled(): bool { return (w2_cfg()['rebooking_register_enabled'] ?? false) === true; }
function rb2_guard(): void {
    if (!rb2_enabled() || session_status() !== PHP_SESSION_ACTIVE || session_name() !== 'wo2_admin' || ($_SESSION['ok'] ?? null) !== 1) {
        throw new DomainException('Unavailable.');
    }
}
function rb2_post_guard(array $post): void {
    rb2_guard();
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!is_string($post['csrf']??null)||!is_string($_SESSION['csrf']??null)||$_SESSION['csrf']===''||!hash_equals($_SESSION['csrf'],$post['csrf']))throw new DomainException('Session expired.');
}
function rb2_str($v, int $max=120): string {
    if (!is_string($v) || strlen($v) > $max || preg_match('/[\x00-\x1f\x7f]/', $v) || !preg_match('//u',$v)) throw new DomainException('Invalid entry.');
    return trim($v);
}
function rb2_ref($v): string {
    $s = rb2_str($v, 64);
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{2,63}$/D', $s)) throw new DomainException('Use the internal evidence reference, not a URL or customer details.');
    return $s;
}
function rb2_code($v): string {
    $s=rb2_str($v,40);
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{2,39}$/D',$s)) throw new DomainException('Invalid booking reference.');
    return $s;
}
function rb2_jpy($v): int {
    if (!is_string($v) || !preg_match('/^[1-9][0-9]{0,8}$/D',$v)) throw new DomainException('Enter a positive whole-yen amount.');
    return (int)$v;
}
function rb2_date($v): DateTimeImmutable {
    $s=rb2_str($v,10); $tz=new DateTimeZone('Asia/Tokyo');
    $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s,$tz);
    if (!$d || $d->format('Y-m-d')!==$s) throw new DomainException('Enter a valid calendar date.');
    return $d;
}
function rb2_max_expiry(DateTimeImmutable $d): DateTimeImmutable {
    // Clamp 29 February to end of following February, not March.
    $year=(int)$d->format('Y')+1; $month=(int)$d->format('m');
    $limit=$d->setDate($year,$month,1)->modify('last day of this month');
    return $d->setDate($year,$month,min((int)$d->format('d'),(int)$limit->format('d')));
}
function rb2_now_day(): string { return (new DateTimeImmutable('now',new DateTimeZone('Asia/Tokyo')))->format('Y-m-d'); }
function rb2_time(): string { return (new DateTimeImmutable('now',new DateTimeZone('Asia/Tokyo')))->format(DATE_ATOM); }
function rb2_fingerprint(array $j): string {
    $email=strtolower(trim((string)($j['cust_email'] ?? '')));
    if (!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new DomainException('The original or replacement booking has no verified customer email on record.');
    return hash_hmac('sha256','rb2:customer:'.$email,wo_key());
}
function rb2_scope(array $j): string {
    if (($j['business']??null)!=='estreet') throw new DomainException('Only bookings sold by eStreet are eligible.');
    if (!isset($j['type']) || !is_string($j['type']) || $j['type']==='' || !is_array($j['items']??null) || !$j['items']) throw new DomainException('The original or replacement scope is incomplete.');
    $items=[];
    foreach($j['items'] as $item){
        if (!is_string($item) || trim($item)==='') throw new DomainException('The booked service items must be unambiguous.');
        $items[]=trim(preg_replace('/\s+/u',' ',$item));
    }
    sort($items,SORT_STRING);
    // Fingerprint only; do not duplicate invoice line text or customer data into register.
    $details=[]; foreach(['det_en','det_ja'] as $k) { if(isset($j[$k])&&!is_string($j[$k]))throw new DomainException('Invalid service details.'); $details[]=trim(preg_replace('/\s+/u',' ',(string)($j[$k]??''))); }
    return hash_hmac('sha256','rb2:scope:'.json_encode([$j['business'],$j['type'],$items,$details],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),wo_key());
}
function rb2_job(string $code): array {
    $j=j2_load($code);
    if (!is_array($j)||($j['code']??null)!==$code) throw new DomainException('Booking not found.');
    return $j;
}
function rb2_event_hash(array $ev): string {
    unset($ev['hash']);
    return hash_hmac('sha256','rb2:event:'.json_encode($ev,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),wo_key());
}
/** Append-only event stream; status is projected. Hash chain detects corruption but is not independent immutable storage. */
function rb2_projection(array $db): array {
    if (($db['version']??null)!==1 || !isset($db['events']) || !is_array($db['events']) || !array_is_list($db['events'])) throw new RuntimeException('Register corrupt.');
    $records=[]; $invoiceKeys=[]; $replacements=[]; $previous='genesis';
    foreach($db['events'] as $i=>$ev){
        if(!is_array($ev)||($ev['seq']??null)!==$i+1||($ev['previous']??null)!==$previous||!is_string($ev['hash']??null)||!hash_equals(rb2_event_hash($ev),$ev['hash']))throw new RuntimeException('Register integrity failure.');
        $previous=$ev['hash'];
        $id=$ev['original']??'';
        if(($ev['kind']??'')==='issue'){
            if(isset($records[$id])||isset($invoiceKeys[$ev['invoice']??'']))throw new RuntimeException('Duplicate entitlement.');
            foreach(['invoice','customer','scope','consent','consent_date','expiry','scope_summary','verification','at','actor'] as $field) if(!is_string($ev[$field]??null)||$ev[$field]==='') throw new RuntimeException('Invalid issuance event.');
            if(!is_int($ev['amount']??null)||$ev['amount']<=0||!is_int($ev['paid']??null)||$ev['amount']>$ev['paid']||!is_int($ev['refundable']??null)||$ev['amount']>$ev['refundable']||$ev['refundable']>$ev['paid']) throw new RuntimeException('Invalid issuance amounts.');
            $records[$id]=['issued'=>$ev,'redeemed'=>null]; $invoiceKeys[$ev['invoice']]=true;
        } elseif(($ev['kind']??'')==='redeem'){
            if(!isset($records[$id])||$records[$id]['redeemed']!==null||isset($replacements[$ev['replacement']??''])||($ev['replacement']??'')===$id||($ev['amount']??null)!==$records[$id]['issued']['amount'])throw new RuntimeException('Invalid redemption event.');
            if(!is_string($ev['evidence']??null)||$ev['evidence']===''||!is_string($ev['replacement']??null)||$ev['replacement']===''||!is_string($ev['day']??null)||$ev['day']>$records[$id]['issued']['expiry']) throw new RuntimeException('Invalid redemption evidence.');
            $records[$id]['redeemed']=$ev; $replacements[$ev['replacement']]=true;
        }else throw new RuntimeException('Unknown event.');
    }
    return $records;
}
function rb2_directory(): string {
    $dir=w2_data('rebooking-register');
    if(is_link($dir)) throw new RuntimeException('Unsafe storage.');
    if(!is_dir($dir)){
        $old=umask(0077);
        try { if(!@mkdir($dir,0700)&&!is_dir($dir))throw new RuntimeException('Cannot create register.'); }
        finally { umask($old); }
    }
    if(!is_dir($dir)||is_link($dir)||!@chmod($dir,0700))throw new RuntimeException('Unsafe storage.');
    // tempnam returns a canonical path; normalize directory before comparing.
    $canonical=realpath($dir);
    if($canonical===false||!is_dir($canonical))throw new RuntimeException('Unsafe storage.');
    return $canonical;
}
/** Same-directory atomic replacement under exclusive lock; no partial state written. */
function rb2_transaction(callable $operation,bool $write): mixed {
    rb2_guard();
    $dir=rb2_directory(); $file=$dir.'/events.json'; $lock=$dir.'/register.lock';
    if(is_link($lock)||is_link($file))throw new RuntimeException('Unsafe storage.');
    $old=umask(0077);
    try {$h=fopen($lock,'c+b');}finally{umask($old);}
    if(!$h)throw new RuntimeException('Unavailable register.');
    $tmp=null;
    try {
        if(!@chmod($lock,0600)||!flock($h,LOCK_EX))throw new RuntimeException('Unavailable register.');
        if(is_link($file))throw new RuntimeException('Unsafe storage.');
        if(is_file($file)){
            if(!@chmod($file,0600))throw new RuntimeException('Unsafe storage.');
            $raw=file_get_contents($file);
            if($raw===false||$raw==='')throw new RuntimeException('Cannot read register.');
            $db=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
            if(!is_array($db))throw new RuntimeException('Invalid register.');
        }else { $db=['version'=>1,'events'=>[]]; }
        $records=rb2_projection($db);
        $result=$operation($db,$records);
        if(!$write)return $result;
        rb2_projection($db);
        $json=json_encode($db,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
        $tmp=tempnam($dir,'.rb2-');
        if($tmp===false||dirname($tmp)!==$dir)throw new RuntimeException('Cannot stage register.');
        if(!chmod($tmp,0600))throw new RuntimeException('Cannot secure register.');
        $out=fopen($tmp,'wb');
        if(!$out)throw new RuntimeException('Cannot stage register.');
        try {
            $n=fwrite($out,$json);
            if($n!==strlen($json)||!fflush($out)||(function_exists('fsync')&&!fsync($out)))throw new RuntimeException('Cannot save register.');
        } finally {fclose($out);}
        if(!rename($tmp,$file))throw new RuntimeException('Cannot commit register.');
        $tmp=null;
        return $result;
    }finally {if(is_string($tmp)&&is_file($tmp))@unlink($tmp); flock($h,LOCK_UN); fclose($h);}
}
function rb2_append(array &$db,array $ev): void {
    $events=$db['events'];
    $ev['actor']='shared-ops-admin'; // existing login is shared; never claim named individual attribution
    $ev['at']=rb2_time(); $ev['seq']=count($events)+1; $ev['previous']=$events ? $events[count($events)-1]['hash'] : 'genesis';
    $ev['hash']=rb2_event_hash($ev); $db['events'][]=$ev;
}
function rb2_issue(array $p): string {
    rb2_post_guard($p);
    if(($p['attest']??null)!=='1')throw new DomainException('Review the paid/refundable amount, refund history, customer acceptance and agreed scope first.');
    $code=rb2_code($p['original']??null); $amount=rb2_jpy($p['amount']??null);$refundable=rb2_jpy($p['refundable']??null);
    $consent=rb2_ref($p['consent']??null);$verification=rb2_ref($p['verification']??null);
    $consentDate=rb2_date($p['consent_date']??null);$expiry=rb2_date($p['expiry']??null);
    $summary=rb2_str($p['scope_summary']??null,240);if($summary==='')throw new DomainException('Record the agreed service and scope, without personal data.');
    return rb2_transaction(function(array &$db,array $records)use($code,$amount,$refundable,$consent,$verification,$consentDate,$expiry,$summary){
        if(isset($records[$code]))throw new DomainException('An entitlement already exists for this booking.');
        foreach($records as $r)if(($r['redeemed']['replacement']??null)===$code)throw new DomainException('Original is already a replacement for another entitlement; manual review required.');
        $j=rb2_job($code);
        if(($j['status']??'')!=='cancelled')throw new DomainException('Original booking must be cancelled before recording a rebooking entitlement.');
        $invoice=$j['invoice_id']??null;$paid=$j['amount_paid']??null;
        if(!is_string($invoice)||!preg_match('/^in_[A-Za-z0-9]+$/D',$invoice)||!is_int($paid)||$paid<=0||!is_string($j['paid_at']??null)||!strtotime($j['paid_at'])||strtotime($j['paid_at'])>time())throw new DomainException('A paid original invoice is required.');
        if($amount>$refundable||$refundable>$paid)throw new DomainException('Credited amount cannot exceed verified refundable amount or original paid amount.');
        foreach($records as $r)if($r['issued']['invoice']===$invoice)throw new DomainException('An entitlement already exists for this invoice.');
        $originalDay=rb2_date($j['day']??null);
        if($consentDate->format('Y-m-d')>rb2_now_day()||$expiry<$consentDate||$expiry<$originalDay||$expiry>rb2_max_expiry($originalDay))throw new DomainException('Check consent date and agreed validity (no more than 12 months from original date).');
        rb2_append($db,['kind'=>'issue','original'=>$code,'invoice'=>$invoice,'paid'=>$paid,'refundable'=>$refundable,'amount'=>$amount,
            'customer'=>rb2_fingerprint($j),'scope'=>rb2_scope($j),'scope_summary'=>$summary,'consent'=>$consent,'consent_date'=>$consentDate->format('Y-m-d'),'verification'=>$verification,'expiry'=>$expiry->format('Y-m-d')]);
        return 'Recorded rebooking entitlement only; no refund or payment processed.';
    },true);
}
function rb2_redeem(array $p): string {
    rb2_post_guard($p);
    if(($p['attest']??null)!=='1')throw new DomainException('Verify the customer, agreed scope, confirmed replacement and actual agreed credit application first.');
    $code=rb2_code($p['original']??null);$replacement=rb2_code($p['replacement']??null);$amount=rb2_jpy($p['amount']??null);$evidence=rb2_ref($p['evidence']??null);
    return rb2_transaction(function(array &$db,array $records)use($code,$replacement,$amount,$evidence){
        $r=$records[$code]??null;
        if(!$r||$r['redeemed']!==null)throw new DomainException('No unredeemed entitlement for this booking.');
        $i=$r['issued']; if($replacement===$code||$amount!==$i['amount'])throw new DomainException('Use a different booking and the full recorded credit; partial cases require manual review.');
        foreach($records as $other)if(($other['redeemed']['replacement']??null)===$replacement)throw new DomainException('Replacement booking already linked to a redemption.');
        if(isset($records[$replacement]))throw new DomainException('Replacement is itself an original entitlement.');
        $original=rb2_job($code);$new=rb2_job($replacement);
        if(($original['invoice_id']??null)!==$i['invoice']||($original['amount_paid']??null)!==$i['paid'])throw new DomainException('Original payment record changed; manual review required.');
        if(($original['status']??'')!=='cancelled'||!in_array($new['status']??'',['assigned','in_progress','submitted','approved','paid'],true))throw new DomainException('Original must remain cancelled; replacement must be confirmed.');
        if(!hash_equals($i['customer'],rb2_fingerprint($original))||!hash_equals($i['customer'],rb2_fingerprint($new)))throw new DomainException('Customer mismatch; manual review required.');
        if(!hash_equals($i['scope'],rb2_scope($original))||!hash_equals($i['scope'],rb2_scope($new)))throw new DomainException('Service scope mismatch; manual review required.');
        $newDay=rb2_date($new['day']??null)->format('Y-m-d');
        if($newDay>$i['expiry']||$newDay<$i['consent_date'])throw new DomainException('Replacement must fall within the agreed validity period.');
        // Only record evidence of an already confirmed, agreed application, never set payment status or alter work orders.
        rb2_append($db,['kind'=>'redeem','original'=>$code,'replacement'=>$replacement,'amount'=>$amount,'day'=>$newDay,'evidence'=>$evidence]);
        return 'Redemption recorded in register only; no charge, refund or payment processed.';
    },true);
}
function rb2_dispatch(array $post): string {
    // Existing wo2.php performs the same CSRF check first. Recheck here deliberately.
    try {
        rb2_post_guard($post);
        return match($post['act']??null){'rebook_issue'=>rb2_issue($post),'rebook_redeem'=>rb2_redeem($post),default=>throw new DomainException('Unknown register action.')};
    } catch(DomainException $err) {return $err->getMessage();}
      catch(Throwable $err) {return 'Register unavailable. No changes confirmed; verify before retrying.';}
}
function rb2_e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function rb2_page(string $u,string $csrf): string {
    rb2_guard();
    $rows=rb2_transaction(fn(array $db,array $records)=>$records,false);
    $formStart=fn(string $act)=>'<form method="post" action="'.rb2_e($u).'"><input type="hidden" name="csrf" value="'.rb2_e($csrf).'"><input type="hidden" name="act" value="'.$act.'">';
    $field=fn(string $name,string $label,string $type='text')=>'<label style="display:block">'.rb2_e($label).'<input required name="'.$name.'" type="'.$type.'"></label>';
    $s='<div class="card p"><h1>Specific rebooking register</h1><p class="muted">Admin-only record of already agreed booking-specific entitlements. No wallet balance, no payments, no automatic refunds. Use internal evidence IDs; do not enter customer PII.</p></div>';
    $s.='<div class="card p"><h2>Record agreed entitlement</h2>'.$formStart('rebook_issue').$field('original','Original cancelled, paid project reference').$field('amount','Agreed credit (whole JPY)','number').$field('refundable','Verified refundable/remaining paid amount (JPY)','number').$field('scope_summary','Agreed original service/scope summary, no personal data').$field('consent','Customer consent evidence ID').$field('consent_date','Consent date (JST)','date').$field('verification','Payment/refund verification evidence ID').$field('expiry','Agreed valid through date (JST)','date').'<label><input type="checkbox" name="attest" value="1" required> I verified the original payment and refund history, customer’s voluntary acceptance and specific agreed conditions.</label><button class="k">Record entitlement</button></form></div>';
    foreach($rows as $code=>$r){
        $i=$r['issued'];$redeemed=$r['redeemed'];$status=$redeemed!==null?'Redeemed':($i['expiry']<rb2_now_day()?'Past agreed date — manual review':'Unredeemed');
        $s.='<div class="card p"><h2>'.rb2_e($code).' · ¥'.number_format($i['amount']).'</h2><p>'.rb2_e($status).' · valid through '.rb2_e($i['expiry']).'</p><p>'.rb2_e($i['scope_summary']).'</p><p class="muted">Consent '.rb2_e($i['consent']).' · verification '.rb2_e($i['verification']).' · recorded '.rb2_e($i['at']).' by shared Ops admin</p>';
        if($redeemed!==null)$s.='<p>Replacement '.rb2_e($redeemed['replacement']).' ('.rb2_e($redeemed['day']).') · evidence '.rb2_e($redeemed['evidence']).' · recorded '.rb2_e($redeemed['at']).'</p>';
        else $s.='<details><summary>Record already confirmed rebooking</summary>'.$formStart('rebook_redeem').'<input type="hidden" name="original" value="'.rb2_e($code).'">'.$field('replacement','Confirmed replacement project reference').$field('amount','Full agreed credit already applied (whole JPY)','number').$field('evidence','Rebooking / application evidence ID').'<label><input type="checkbox" name="attest" value="1" required> I verified the same customer, unchanged specific service scope, confirmed replacement date and full agreed credit applied separately. No money action will run.</label><button class="k">Record redeemed</button></form></details>';
        $s.='</div>';
    }if(!$rows)$s.='<div class="card p"><p>No entitlements recorded.</p></div>';
    return $s;
}
