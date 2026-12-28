<?php
declare(strict_types=1);
/** Coordinator-only rendering. Caller authenticates the coordinator and CSRF before mutations. */
function hc2_admin_url(?string $id=null):string{return '/coordination/?tab=conversations'.($id===null?'':'&conversation='.rawurlencode($id));}
function hc2_inbox_page(string $operator,string $csrf,string $id=''):string{
    if(!t2_coordinator_active(t2_read(),$operator))return '';
    $s='<section class="hero"><div class="eyebrow">AI to human support</div><h1>Conversations</h1><p>Take over a visitor’s existing chat. Automated replies pause when a human handover begins.</p></section>';
    if(hc2_valid_id($id)){
        $d=hc2_read($id);$s.='<p><a class="b" href="'.e(hc2_admin_url()).'">Back to inbox</a></p>';
        if(!$d)return $s.ui_card('chat','Conversation unavailable','','');
        $owned=$d['owner']===$operator&&$d['state']==='human';$away=$d['seen']<time()-60;
        $body='<p>'.ui_chip($d['state']==='waiting'?'Awaiting coordinator':($d['state']==='closed'?'Closed':'Claimed'),$d['state']==='waiting'?'amber':'grey').' '.ui_chip($away?'Visitor away':'Visitor recently active',$away?'grey':'green').'</p>'
             .'<p><b>Contact:</b> '.e($d['contact']).'</p><p><b>Summary:</b> '.e($d['summary']).'</p>';
        $body.='<div id="hc2-thread" aria-live="polite">';
        foreach($d['messages']as$m){
            $role=($m['role']??'')==='visitor'?'Customer':(($m['role']??'')==='human'?'eStreet team':'AI assistant');
            $body.='<div class="card p" style="margin:8px 0;overflow-wrap:anywhere"><b>'.e($role).'</b> <span class="muted">'.e(date('m/d H:i',(int)$m['at'])).'</span><p style="white-space:pre-wrap">'.e($m['text']).'</p>';
            if(isset($m['email_state'])&&$m['email_state']!=='not_requested')$body.='<p class="muted">Email: '.e($m['email_state']).'</p>';
            $body.='</div>';
        }
        $body.='</div>';
        $hidden=t2_hidden(['csrf'=>$csrf,'conversation'=>$id]);
        if($d['state']==='waiting')$body.='<form method="post" action="'.e(hc2_admin_url($id)).'">'.$hidden.t2_hidden(['act'=>'chat_claim']).'<button class="k">Take over conversation</button></form>';
        elseif($owned){
            $body.='<form method="post" action="'.e(hc2_admin_url($id)).'">'.$hidden.t2_hidden(['act'=>'chat_reply','key'=>bin2hex(random_bytes(16))]).'<label>Reply<textarea name="text" rows="4" maxlength="2000" required></textarea></label>';
            if($away&&filter_var($d['contact'],FILTER_VALIDATE_EMAIL))$body.='<label style="display:block"><input type="checkbox" name="email_fallback" value="1"> Also email this reply to the recorded address (confirm it matches the customer first).</label>';
            $body.='<button class="k" type="submit">Send reply</button></form><form method="post" action="'.e(hc2_admin_url($id)).'">'.$hidden.t2_hidden(['act'=>'chat_close']).'<button class="b">Close conversation</button></form>';
        }elseif($d['state']==='human')$body.='<p class="muted">Another coordinator is handling this conversation.</p>';
        $body.='<p><a class="b" href="'.e(hc2_admin_url($id)).'">Refresh conversation</a></p><script>
        (function(){var thread=document.getElementById("hc2-thread");if(!thread)return;
        var url='.json_encode(hc2_admin_url($id).'&poll=1',JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';var last=0;
        async function update(){if(document.hidden)return;try{var r=await fetch(url,{credentials:"same-origin",cache:"no-store"}),d=await r.json();if(!d.ok)return;var sig=JSON.stringify(d.messages);if(sig===last)return;last=sig;thread.replaceChildren();d.messages.forEach(function(m){var card=document.createElement("div");card.className="card p";card.style.cssText="margin:8px 0;overflow-wrap:anywhere";var b=document.createElement("b");b.textContent=m.role+" · "+m.time;var text=document.createElement("p");text.style.whiteSpace="pre-wrap";text.textContent=m.text;card.append(b,text);if(m.email_state&&m.email_state!=="not_requested"){var e=document.createElement("p");e.className="muted";e.textContent="Email: "+m.email_state;card.append(e);}thread.append(card);});}catch(e){}}
        setInterval(update,8000);document.addEventListener("visibilitychange",update);update();})();
        </script>';
        return $s.ui_card('chat',$d['name']?:'Customer',$d['reference'],$body);
    }
    foreach(hc2_list()as$d){
        $body='<p>'.ui_chip($d['state']==='waiting'?'Waiting':($d['state']==='human'?'In progress':'Closed'),$d['state']==='waiting'?'amber':'grey').'</p><p>'.e($d['service']).' · '.e($d['reference']).'</p><p>'.e(mb_substr($d['summary'],0,220)).'</p><a class="b" href="'.e(hc2_admin_url($d['id'])).'">Open conversation</a>';
        $s.=ui_card('chat',$d['name']?:'Customer','Updated '.e(date('m/d H:i',(int)$d['updated'])),$body);
    }
    return $s;
}
/** Send only a coordinator-approved copy; no autodispatch, no token or extra customer records. */
function hc2_send_email_copy(string $to,string $reference,string $text):bool{
    if(!filter_var($to,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$to))return false;
    $subject='=?UTF-8?B?'.base64_encode('eStreet! support response · '.$reference).'?=';
    $headers="From: eStreet! Support <shay@estreet.jp>\r\nReply-To: shay@estreet.jp\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64";
    // Use the existing test mode to avoid real communications in synthetic fixtures.
    if(!empty(w2_cfg()['test_mode']))return w2_mail($to,'eStreet! support response · '.$reference,'<p>'.nl2br(e($text)).'</p>',$text,[],'','eStreet! Support');
    return mail($to,$subject,chunk_split(base64_encode($text."\n\nShay\neStreet!")),$headers,'-f shay@estreet.jp');
}
