<?php
/** Read-only explicitly field-limited project view for independent coordinators. */
declare(strict_types=1);
const C2_STATES = ['draft'=>'Awaiting dispatch','open'=>'Awaiting partner','assigned'=>'Assigned','in_progress'=>'In progress','submitted'=>'Awaiting review','approved'=>'Completed','paid'=>'Completed','paused'=>'On hold','cancelled'=>'Cancelled'];
const C2_TYPES = ['CL'=>'Cleaning','WH'=>'Warehouse','LG'=>'Logistics','AI'=>'AI & Digital Transformation','IT'=>'Technology & Security','OT'=>'Other'];
function c2_is_estreet(string $key,array $businesses): bool {
    $name = $businesses[$key]['en'] ?? '';
    // Fail closed: do not expose the other commercial entity's jobs.
    return is_string($name) && preg_match('/^eStreet(?:!|\s|$)/i',$name) === 1;
}
function c2_project_rows(array $jobs,array $businesses): array {
    $rows = [];
    foreach ($jobs as $j) {
        if (!is_array($j) || !c2_is_estreet((string)($j['business'] ?? ''),$businesses)) continue;
        $status=(string)($j['status'] ?? '');
        $lead = '';
        if (!empty($j['assigned']) && is_string($j['assigned'])) {
            $p = p2_get($j['assigned']);
            $lead = is_string($p['name'] ?? null) ? $p['name'] : 'Assigned partner';
        }
        $team = [];
        foreach (j2_crew($j) as $m) if (is_string($m['name'] ?? null) && trim($m['name']) !== '') $team[] = $m['name'];
        // These are the ONLY fields returned. Never expose customer names, contact details,
        // exact addresses, internal notes, tokens, payment amounts, bank data, or raw job JSON.
        $rows[] = ['code'=>(string)($j['code']??''),'day'=>(string)($j['day']??''),'time'=>(string)($j['time']??''),'area'=>j2_area($j),
          'service'=>C2_TYPES[$j['type']??'']??'Other','state'=>C2_STATES[$status]??'Unknown',
          'active'=>!in_array($status,['approved','paid','cancelled'],true),'unassigned'=>in_array($status,['draft','open'],true),'lead'=>$lead,'team'=>$team];
    }
    return $rows;
}
function c2_projects_page(array $rows,string $filter,string $today): string {
    $open = count(array_filter($rows,fn($r)=>$r['active'])); $unassigned = count(array_filter($rows,fn($r)=>$r['unassigned']));
    $s = '<section class="hero"><div class="eyebrow">Operations coordination · 案件調整</div><h1>Projects</h1><div class="sub">Live eStreet project and partner assignment status</div><div class="kpis"><div class="kp"><b>'.count($rows).'</b><span>All projects</span></div><div class="kp"><b>'.$open.'</b><span>Active</span></div><div class="kp"><b>'.$unassigned.'</b><span>Awaiting partner</span></div></div></section>';
    $s .= '<nav aria-label="Project filter" style="display:flex;gap:8px;flex-wrap:wrap;margin:15px 0">';
    foreach (['active'=>'Active','today'=>'Today','all'=>'All projects'] as $key=>$title) $s .= '<a class="b'.($filter===$key?' k':'').'" href="/coordination/?tab=projects&amp;filter='.$key.'">'.e($title).'</a>';
    $s .= '</nav>';
    $visible = array_filter($rows,fn($r)=>$filter==='all'||($filter==='today'&&$r['day']===$today)||($filter==='active'&&$r['active']));
    usort($visible,fn($a,$b)=>[!$a['unassigned'],$a['day']?:'9999',$a['time'],$a['code']] <=> [!$b['unassigned'],$b['day']?:'9999',$b['time'],$b['code']]);
    if (!$visible) return $s . ui_card('briefcase','No projects in this view','',ui_empty('list','Nothing to coordinate here.'));
    foreach ($visible as $r) {
        $body = '<p>'.ui_chip($r['state'],$r['unassigned']?'amber':($r['active']?'blue':'grey')).'</p><p><b>When:</b> '.e(trim($r['day'].' '.$r['time'])?:'Not scheduled').' JST</p><p><b>Area:</b> '.e($r['area']?:'Not recorded').'</p>'
          .'<p><b>Assigned partner:</b> '.e($r['lead']?:'Not yet assigned').'</p>';
        if ($r['team']) $body .= '<p><b>Team:</b> '.e(implode(', ',$r['team'])).'</p>';
        $s .= ui_card('briefcase',$r['code'].' · '.$r['service'],'Read-only project summary',$body);
    }
    return $s;
}
function c2_allow_login(string $email): bool {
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
