<?php
/** Private, capability-authenticated human handovers. No Stripe or booking mutations. */
declare(strict_types=1);
const HC2_LIMIT = 120;
const HC2_TTL = 30 * 86400;
function hc2_root():string {
    $p=getenv('ESTREET_HANDOVER_DIR')?:'/home/estreetjapan/chatdata/handoffs-v1';
    if(!is_dir($p)&&!mkdir($p,0700,true)&&!is_dir($p))throw new RuntimeException('Handover unavailable');
    return $p;
}
function hc2_valid_id($id):bool {return is_string($id)&&preg_match('/^[a-f0-9]{32}$/D',$id)===1;}
function hc2_valid_token($token):bool {return is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)===1;}
function hc2_text($v,int $n=2000):string {
    if(!is_string($v))return '';
    $s=trim(mb_substr(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u','',$v)??'',0,$n));
    // A support chat never needs full card numbers. Avoid retaining likely card-number strings.
    return preg_replace('/(?<!\d)(?:\d[ -]?){13,19}(?!\d)/u','[number removed]',$s)??'';
}
function hc2_path(string $id):string {if(!hc2_valid_id($id)) throw new InvalidArgumentException('Invalid conversation');return hc2_root().'/'.$id.'.json';}
function hc2_read(string $id):?array {
    $p=hc2_path($id);if(!is_file($p))return null;
    $d=json_decode((string)file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($d)||($d['id']??'')!==$id||!is_array($d['messages']??null))throw new RuntimeException('Invalid handover');
    if(($d['created']??0)<time()-HC2_TTL)return null;
    return $d;
}
function hc2_write(string $id,array $d):void {
    $path=hc2_path($id);$tmp=tempnam(dirname($path),'.conv-');if(!$tmp)throw new RuntimeException('Storage error');
    try {
        $bytes=json_encode($d,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if(file_put_contents($tmp,$bytes)!==strlen($bytes)||!chmod($tmp,0600)||!rename($tmp,$path))throw new RuntimeException('Storage error');
    }finally{if(is_file($tmp))unlink($tmp);}
}
function hc2_mutate(string $id,callable $fn){
    $p=hc2_path($id);if(!is_file($p))return null;
    $h=fopen($p.'.lock','c');if(!$h||!flock($h,LOCK_EX))throw new RuntimeException('Storage lock');
    chmod($p.'.lock',0600);
    try{$d=hc2_read($id);if($d===null)return null;$r=$fn($d);if($r!==null)hc2_write($id,$d);return $r;}
    finally{flock($h,LOCK_UN);fclose($h);}
}
function hc2_sid_path(string $sid):?string{
    if(preg_match('/^[a-f0-9]{16,32}$/D',$sid)!==1)return null;
    $dir=hc2_root().'/sid';if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))return null;
    return $dir.'/'.hash('sha256',$sid).'.json';
}
function hc2_paused_sid(string $sid):bool{
    $p=hc2_sid_path($sid);if(!$p||!is_file($p))return false;
    $id=json_decode((string)file_get_contents($p),true);
    return hc2_valid_id($id)&&hc2_read($id)!==null; // No token or contact detail is returned.
}
function hc2_pause_sid(string $sid,string $id):void{
    $p=hc2_sid_path($sid);if(!$p)return;
    $tmp=tempnam(dirname($p),'.sid-');if(!$tmp)throw new RuntimeException('Cannot pause AI session');
    try{if(file_put_contents($tmp,json_encode($id))===false||!chmod($tmp,0600)||!rename($tmp,$p))throw new RuntimeException('Cannot pause AI session');}
    finally{if(is_file($tmp))unlink($tmp);}
}
function hc2_create(array $lead,array $history,string $lang,string $sid=''):array{
    // Only invoked by the server following a saved human handover; not a public create API.
    hc2_purge();$id=bin2hex(random_bytes(16));$token=bin2hex(random_bytes(32));$messages=[];
    foreach(array_slice($history,-24)as$m){
        if(!is_array($m)||!in_array($m['role']??'', ['user','assistant'],true))continue;
        $c=hc2_text($m['content']??'');if($c==='')continue;
        $messages[]=['seq'=>count($messages)+1,'role'=>$m['role']==='user'?'visitor':'assistant','text'=>$c,'at'=>time(),'key'=>''];
    }
    $ref=hc2_text($lead['reference']??'',60);
    $contact=hc2_text($lead['contact']??'',200);
    $d=['id'=>$id,'secret_hash'=>hash('sha256',$token),'reference'=>$ref,'name'=>hc2_text($lead['name']??'',100),'contact'=>$contact,'summary'=>hc2_text($lead['summary']??'',1500),
        'service'=>hc2_text($lead['service']??'',100),'lang'=>$lang==='ja'?'ja':'en','state'=>'waiting','owner'=>'','created'=>time(),'updated'=>time(),'seen'=>time(),'messages'=>$messages];
    hc2_write($id,$d);hc2_pause_sid($sid,$id);
    return ['id'=>$id,'token'=>$token,'cursor'=>count($messages)];
}
function hc2_auth(array $d,$token):bool{return hc2_valid_token($token)&&hash_equals((string)($d['secret_hash']??''),hash('sha256',$token));}
function hc2_public_poll(string $id,string $token,int $after):?array{
    return hc2_mutate($id,function(&$d)use($token,$after){
        if(!hc2_auth($d,$token))return null;
        $d['seen']=time();
        $messages=[];
        foreach($d['messages']as$m)if(($m['seq']??0)>$after&&($m['role']??'')==='human')
            $messages[]=['seq'=>$m['seq'],'text'=>$m['text'],'at'=>$m['at']];
        return ['state'=>$d['state'],'messages'=>$messages,'cursor'=>count($d['messages'])];
    });
}
function hc2_append_visitor(string $id,string $token,string $key,string $text):?array{
    $text=hc2_text($text);if($text===''||!hc2_valid_id($key))return null;
    return hc2_mutate($id,function(&$d)use($token,$key,$text){
        if(!hc2_auth($d,$token)||$d['state']==='closed')return null;
        foreach($d['messages']as$m)if(($m['role']??'')==='visitor'&&($m['key']??'')===$key)return ['ok'=>true,'seq'=>$m['seq']];
        if(count($d['messages'])>=HC2_LIMIT)return ['ok'=>false,'code'=>'limit'];
        $recent=count(array_filter($d['messages'],fn($m)=>$m['role']==='visitor'&&($m['key']??'')!==''&&$m['at']>time()-60));
        if($recent>=15)return ['ok'=>false,'code'=>'rate'];
        $seq=count($d['messages'])+1;$d['messages'][]=['seq'=>$seq,'role'=>'visitor','text'=>$text,'at'=>time(),'key'=>$key];$d['seen']=$d['updated']=time();
        return ['ok'=>true,'seq'=>$seq];
    });
}
function hc2_claim(string $id,string $operator):bool{
    return hc2_mutate($id,function(&$d)use($operator){
        if($operator===''||$d['state']==='closed'||($d['owner']!==''&&$d['owner']!==$operator))return null;
        $d['state']='human';$d['owner']=$operator;$d['updated']=time();return true;
    })===true;
}
function hc2_reply(string $id,string $operator,string $key,string $text,bool $email):?array {
    $text=hc2_text($text);if($text===''||!hc2_valid_id($key)||$operator==='')return null;
    return hc2_mutate($id,function(&$d)use($operator,$key,$text,$email){
        if($d['state']!=='human'||$d['owner']!==$operator)return null;
        foreach($d['messages']as$m)if(($m['role']??'')==='human'&&($m['key']??'')===$key)return ['duplicate'=>true,'email'=>false];
        if(count($d['messages'])>=HC2_LIMIT)return null;
        // Operator opts in only when the visitor is away and verified the address.
        $fallback=$email&&($d['seen']??0)<time()-60&&filter_var($d['contact'],FILTER_VALIDATE_EMAIL);
        $seq=count($d['messages'])+1;
        $d['messages'][]=['seq'=>$seq,'role'=>'human','text'=>$text,'at'=>time(),'key'=>$key,'email_state'=>$fallback?'pending':'not_requested'];
        $d['updated']=time();
        return ['duplicate'=>false,'email'=>$fallback,'to'=>$fallback?$d['contact']:'','reference'=>$d['reference'],'seq'=>$seq,'text'=>$text];
    });
}
function hc2_email_state(string $id,string $operator,int $seq,bool $accepted):void{
    hc2_mutate($id,function(&$d)use($operator,$seq,$accepted){
        if($d['owner']!==$operator)return null;
        foreach($d['messages']as&$m)if($m['seq']===$seq&&($m['email_state']??'')==='pending'){$m['email_state']=$accepted?'accepted':'failed';return true;}
        return null;
    });
}
function hc2_close(string $id,string $operator):bool{
    return hc2_mutate($id,function(&$d)use($operator){if($d['owner']!==$operator||$d['state']!=='human')return null;$d['state']='closed';$d['updated']=time();return true;})===true;
}
function hc2_list():array{
    hc2_purge();$files=glob(hc2_root().'/*.json')?:[];usort($files,fn($a,$b)=>filemtime($b)<=>filemtime($a));
    $out=[];foreach(array_slice($files,0,250)as$p){
        $id=basename($p,'.json');if(!hc2_valid_id($id))continue;
        try{$d=hc2_read($id);if($d!==null)$out[]=$d;}catch(Throwable$e){}
    }
    return $out;
}
function hc2_purge():int{
    // Run bounded maintenance at most hourly; no cross-conversation token disclosure.
    $stamp=hc2_root().'/.purge-lock';$gate=fopen($stamp,'c+');if(!$gate||!flock($gate,LOCK_EX))return 0;
    chmod($stamp,0600);$n=0;
    try{
        rewind($gate);$last=(int)stream_get_contents($gate);if($last>time()-3600)return 0;
        ftruncate($gate,0);rewind($gate);fwrite($gate,(string)time());fflush($gate);
        foreach(glob(hc2_root().'/*.json')?:[]as$p){
            $id=basename($p,'.json');if(!hc2_valid_id($id))continue;
            $h=fopen($p.'.lock','c');if(!$h||!flock($h,LOCK_EX))continue;
            try{
              if(!is_file($p))continue;
              $record=json_decode((string)file_get_contents($p),true);
              if(is_array($record)&&isset($record['created'])&&$record['created']<time()-HC2_TTL){unlink($p);$n++;}
            }finally{flock($h,LOCK_UN);fclose($h);}
        }
        foreach(glob(hc2_root().'/sid/*.json')?:[] as $sp)if(filemtime($sp)<time()-HC2_TTL)unlink($sp);
        return $n;
    }finally{flock($gate,LOCK_UN);fclose($gate);}
}
