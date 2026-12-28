<?php
/** Read-only explicitly field-limited project view for independent coordinators. */
declare(strict_types=1);
const CO2_STATES = ['draft'=>'Awaiting dispatch','open'=>'Awaiting partner','assigned'=>'Assigned','in_progress'=>'In progress','submitted'=>'Awaiting review','approved'=>'Completed','paid'=>'Completed','paused'=>'On hold','cancelled'=>'Cancelled'];
const CO2_TYPES = ['CL'=>'Cleaning','WH'=>'Warehouse','LG'=>'Logistics','AI'=>'AI & Digital Transformation','IT'=>'Technology & Security','OT'=>'Other'];
function co2_is_estreet(string $key,array $businesses): bool {
    $name = $businesses[$key]['en'] ?? '';
    // Fail closed: do not expose the other commercial entity's jobs.
    return $key === 'estreet' && is_string($name) && preg_match('/^eStreet(?:!|\s|$)/i',$name) === 1;
}
function co2_contact($email,$phone):array {
    $email=is_string($email)?trim($email):'';
    $phone=is_string($phone)?trim($phone):'';
    $dial=preg_replace('/[^0-9+]/','',$phone)??'';
    return ['email'=>filter_var($email,FILTER_VALIDATE_EMAIL)?$email:'','phone'=>preg_match('/^\+?[0-9]{7,15}$/D',$dial)?$dial:''];
}
function co2_live(array $j):bool { return in_array($j['status']??'',['draft','open','assigned','in_progress','submitted','paused'],true); }
function co2_project_rows(array $jobs,array $businesses): array {
    $rows = [];
    foreach ($jobs as $j) {
        if (!is_array($j) || !co2_is_estreet((string)($j['business'] ?? ''),$businesses)) continue;
        $status=(string)($j['status'] ?? '');
        $lead = ''; $partnerContact=['email'=>'','phone'=>'']; $active=co2_live($j);
        if (!empty($j['assigned']) && is_string($j['assigned'])) {
            $p = p2_get($j['assigned']);
            $lead = is_string($p['name'] ?? null) ? $p['name'] : 'Assigned partner';
            if ($active && $p) $partnerContact=co2_contact(function_exists('p2_mail_alias') ? p2_mail_alias($j['assigned']) : ($p['email']??''),$p['phone']??'');
        }
        $team = [];
        foreach (j2_crew($j) as $m) if (is_string($m['name'] ?? null) && trim($m['name']) !== '') $team[] = $m['name'];
        // Allow only operational fields. Contact identity is included ONLY for live eStreet projects;
        // completed/cancelled projects never expose contact details. No exact addresses, financial data or raw records.
        $rows[] = ['code'=>(string)($j['code']??''),'day'=>(string)($j['day']??''),'time'=>(string)($j['time']??''),'area'=>j2_area($j),
          'service'=>CO2_TYPES[$j['type']??'']??'Other','state'=>CO2_STATES[$status]??'Unknown',
          'active'=>$active,'unassigned'=>in_array($status,['draft','open'],true),'lead'=>$lead,'team'=>$team,
          'customer'=>$active?(string)($j['name']??''):'','customer_contact'=>$active?co2_contact($j['cust_email']??'',$j['cust_phone']??''):['email'=>'','phone'=>''],
          'partner_contact'=>$active?$partnerContact:['email'=>'','phone'=>'']];
    }
    return $rows;
}
function co2_contact_html(string $label,array $c):string {
    $links=[];
    if ($c['email']!=='') $links[]='<a class="b" href="mailto:'.e($c['email']).'">Email '.e($label).'</a><p class="muted" style="overflow-wrap:anywhere">'.e($c['email']).'</p>';
    if ($c['phone']!=='') $links[]='<a class="b" href="tel:'.e($c['phone']).'">Call '.e($label).'</a><p class="muted">'.e($c['phone']).'</p>';
    return $links?implode(' ',$links):'<p class="muted">No recorded direct contact for this '.e($label).'.</p>';
}
function co2_project_note_save(string $em,array $post,array $businesses):bool {
    $code=t2_text($post['job']??'',40); $note=t2_text($post['note']??'',1200);
    if ($note===''||!preg_match('/^[A-Za-z0-9-]{1,40}$/D',$code)) return false;
    $j=j2_load($code);
    if (!$j||!co2_live($j)||!co2_is_estreet((string)($j['business']??''),$businesses)) return false;
    return t2_mutate(function(&$d)use($em,$code,$note){
        if(!t2_coordinator_active($d,$em))return false;
        $entries=$d['coord_notes'][$code]??[]; if(count($entries)>=100)return false;
        $entries[]=['at'=>date('c'),'by'=>$em,'text'=>$note];$d['coord_notes'][$code]=$entries;return true;
    });
}
function co2_project_notes(array $d,string $code):string {
    $s='';foreach(array_reverse($d['coord_notes'][$code]??[])as $n){
      if(!is_array($n))continue;
      $s.='<p class="muted">'.e(substr((string)($n['at']??''),0,16)).' JST · '.e($d['accounts'][$n['by']??'']['name']??'Coordinator').'</p><p style="white-space:pre-wrap;overflow-wrap:anywhere">'.e((string)($n['text']??'')).'</p>';
    }
    return $s===''?'<p class="muted">No coordination notes yet.</p>':$s;
}
const CO2_PROJECT_PAGE_SIZE = 16;
function co2_project_page_url(string $filter,int $page):string {
    return '/coordination/?tab=projects&amp;filter='.e($filter).'&amp;page='.$page.'#projects-grid';
}
function co2_projects_pager(string $filter,int $page,int $pages):string {
    if ($pages <= 1) return '';
    $s='<nav class="co2-pagination" aria-label="Project pages">';
    if ($page > 1) $s.='<a class="b w sm" rel="prev" href="'.co2_project_page_url($filter,$page-1).'">← Previous</a>';
    $s.='<span class="muted">Page '.$page.' of '.$pages.'</span>';
    if ($page < $pages) $s.='<a class="b k sm" rel="next" href="'.co2_project_page_url($filter,$page+1).'">Next →</a>';
    return $s.'</nav>';
}
function co2_projects_page(array $rows,string $filter,string $today,string $csrf='',array $d=[],int $page=1): string {
    $open = count(array_filter($rows,fn($r)=>$r['active'])); $unassigned = count(array_filter($rows,fn($r)=>$r['unassigned']));
    $s = '<section class="hero"><div class="eyebrow">Operations coordination · 案件調整</div><h1>Projects</h1><div class="sub">Live eStreet project and partner assignment status</div><div class="kpis"><div class="kp"><b>'.count($rows).'</b><span>All projects</span></div><div class="kp"><b>'.$open.'</b><span>Active</span></div><div class="kp"><b>'.$unassigned.'</b><span>Awaiting partner</span></div></div></section>';
    $s .= '<nav aria-label="Project filter" style="display:flex;gap:8px;flex-wrap:wrap;margin:15px 0">';
    foreach (['active'=>'Active','today'=>'Today','all'=>'All projects'] as $key=>$title) $s .= '<a class="b'.($filter===$key?' k':'').'" href="/coordination/?tab=projects&amp;filter='.$key.'">'.e($title).'</a>';
    $s .= '</nav>';
    $visible = array_filter($rows,fn($r)=>$filter==='all'||($filter==='today'&&$r['day']===$today)||($filter==='active'&&$r['active']));
    usort($visible,fn($a,$b)=>[$a['day']?:'9999',$a['time']?:'99:99',$a['code']] <=> [$b['day']?:'9999',$b['time']?:'99:99',$b['code']]);
    if (!$visible) return $s . ui_card('briefcase','No projects in this view','',ui_empty('list','Nothing to coordinate here.'));
    $total=count($visible);
    $pages=(int)ceil($total/CO2_PROJECT_PAGE_SIZE);
    $page=max(1,min($pages,$page));
    $offset=($page-1)*CO2_PROJECT_PAGE_SIZE;
    $visible=array_slice($visible,$offset,CO2_PROJECT_PAGE_SIZE);
    $s.='<div id="projects-grid" class="co2-project-range muted">Showing '.($offset+1).'–'.($offset+count($visible)).' of '.$total.' projects · Date ↑</div>';
    $s.='<div class="co2-project-grid">';
    foreach ($visible as $r) {
        $body = '<p>'.ui_chip($r['state'],$r['unassigned']?'amber':($r['active']?'blue':'grey')).'</p><p><b>When:</b> '.e(trim($r['day'].' '.$r['time'])?:'Not scheduled').' JST</p><p><b>Area:</b> '.e($r['area']?:'Not recorded').'</p>'
          .'<p><b>Assigned partner:</b> '.e($r['lead']?:'Not yet assigned').'</p>';
        if ($r['team']) $body .= '<p><b>Team:</b> '.e(implode(', ',$r['team'])).'</p>';
        if($r['active']){
          $body.='<details><summary>Live coordination · contact and notes</summary><h3>Customer</h3><p>'.e($r['customer']?:'Not recorded').'</p>'.co2_contact_html('customer',$r['customer_contact'])
             .'<h3>Assigned partner</h3>'.co2_contact_html('partner',$r['partner_contact'])
             .'<p><a class="b" href="https://manager.line.biz/" target="_blank" rel="noopener noreferrer">Open eStreet LINE Official for chat / video calls</a></p><p class="muted">Use approved eStreet channels only; LINE operator access and call availability must be confirmed. Never promise a new time or price without agreement.</p>'
             .'<h3>Field instructions / coordination notes</h3>'.co2_project_notes($d,$r['code']);
          if($csrf!=='')$body.='<form method="post" action="'.co2_project_page_url($filter,$page).'"><input type="hidden" name="act" value="project_note"><input type="hidden" name="csrf" value="'.e($csrf).'"><input type="hidden" name="job" value="'.e($r['code']).'"><label>New coordination note<textarea name="note" maxlength="1200" rows="3" required></textarea></label><button class="k">Save note</button></form>';
          $body.='</details>';
        }
        $s .= ui_card('briefcase',$r['code'].' · '.$r['service'],'',$body,'co2-project-card');
    }
    return $s.'</div>'.co2_projects_pager($filter,$page,$pages);
}
function co2_allow_login(string $email): bool {
    return t2_mutate(function (&$d) use ($email) {
        $now=time(); $rate = array_filter($d['coord_login_rate']??[],fn($v)=>is_array($v)&&($v['time']??0)>$now-3600);
        // Store hashed aliases, not arbitrary guest email addresses. Serialize limits.
        $key=hash('sha256',$email); $ip=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??''));
        $n=0; $same=0;
        foreach ($rate as $entry) { if (($entry['email']??'')===$key) $n++; if (($entry['ip']??'')===$ip) $same++; }
        if ($n>=5 || $same>=20 || count($rate)>=200) { $d['coord_login_rate']=$rate; return false; }
        $rate[]=['time'=>$now,'email'=>$key,'ip'=>$ip]; $d['coord_login_rate']=$rate;
        return t2_coordinator_active($d,$email);
    });
}

/** Resolve an opaque account key only among active coordinator accounts. */
function co2_preview_account(array $d,$key):?string {
    if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D',$key)) return null;
    foreach ($d['accounts'] as $email=>$a) if (hash_equals(hash('sha256',$email),$key) && t2_coordinator_active($d,$email)) return $email;
    return null;
}
/** Render the same UI without mutation forms, outside links, or polling scripts. */
function co2_preview_html(string $html,string $base):string {
    $html=preg_replace('~<script\\b[^>]*>.*?</script\\s*>~is','',$html)??'';
    $html=preg_replace('~<form\\b[^>]*>~i','<fieldset disabled aria-label="Read-only preview" style="border:0;padding:0;margin:0;min-width:0">',$html)??'';
    $html=preg_replace('~</form\\s*>~i','</fieldset>',$html)??'';
    return preg_replace_callback('~href="([^"]*)"~i',function($m)use($base){
        if(str_starts_with($m[1],'/coordination/?'))return 'href="'.e($base).'&amp;'.substr($m[1],strlen('/coordination/?')).'"';
        return 'aria-disabled="true" tabindex="-1"';
    },$html)??'';
}
