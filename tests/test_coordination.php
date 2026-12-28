<?php
declare(strict_types=1);
define('CO2_TEST_DIR',sys_get_temp_dir().'/coord-test-'.bin2hex(random_bytes(5)));
mkdir(CO2_TEST_DIR,0700,true);
function w2_data(string $f=''): string { return CO2_TEST_DIR.'/'.$f; }
function p2_by_login(string $e): ?string { return $e==='partner@example.invalid'?$e:null; }
function p2_all(): array { return ['partner@example.invalid'=>['name'=>'Demo Partner','email'=>'partner@example.invalid','phone'=>'09012345678']]; }
function p2_get(string $e): ?array { return p2_all()[$e]??null; }
function wo_key(): string { return 'test-secret-only'; }
function e(string $s): string {return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function j2_crew(array $j):array { return $j['crew']??[]; }
function j2_area(array $j):string { return $j['area']??''; }
function j2_load(string $code):?array {foreach($GLOBALS['test_jobs']??[] as $j)if($j['code']===$code)return $j;return null;}
function w2_cfg():array { return ['portal_url'=>'https://estreet.jp/partners/login/']; }
function w2_mail(...$args):void { $GLOBALS['test_mail']=$args; }
require dirname(__DIR__).'/workorders--tasks2.php';
require dirname(__DIR__).'/workorders--coordination2.php';
require dirname(__DIR__).'/workorders--ui2.php';
$count=0;
function check($v,$label):void { global $count; $count++; if (!$v) throw new RuntimeException($label); }
try {
    check(str_contains(t2_add_account('task@example.invalid','Task demo'),'Task-only'),'default task-only');
    check(str_contains(t2_add_account('coordinator@example.invalid','Coordinator demo','coordinator'),'Coordinator'),'coordinator added');
    check(!t2_coordinator_active(t2_read(),'task@example.invalid'),'task no coordinator');
    check(t2_coordinator_active(t2_read(),'coordinator@example.invalid'),'explicit coordinator active');
    check(!t2_coordinator_active(t2_read(),'partner@example.invalid'),'delivery partner no coordinator');
    check(t2_add_account('bad@example.invalid','Bad','admin')==='Invalid account role.','no admin escalation');
    $token=t2_issue_link('task@example.invalid');
    check(t2_consume_link($token,true)===null,'ordinary task token denied on coordinator route');
    $token=t2_issue_link('coordinator@example.invalid');
    $session=t2_consume_link($token,true);
    check(is_string($session),'coordinator token consumed');
    check(t2_consume_link($token,true)===null,'one use');
    check(t2_session_identity($session)==='coordinator@example.invalid','session correct');
    check(co2_allow_login('coordinator@example.invalid'),'rate accepted');
    for($i=0;$i<4;$i++) check(co2_allow_login('coordinator@example.invalid'),'rate allowed');
    check(!co2_allow_login('coordinator@example.invalid'),'sixth blocked');
    check(!co2_allow_login('task@example.invalid'),'task-only sign-in denied');
    t2_send_login('coordinator@example.invalid');
    $mail=$GLOBALS['test_mail'];
    check(str_contains($mail[2], 'https://estreet.jp/coordination/?tk='),'correct dedicated sign-in link');
    $jobs=[
      ['code'=>'DEMO-01','business'=>'estreet','type'=>'CL','day'=>'2026-12-28','time'=>'11:30','area'=>'Meguro, Tokyo','status'=>'open','assigned'=>null,'cust_email'=>'private@example.invalid','pay'=>11000,'where'=>'Secret address','cust_phone'=>'08012345678','name'=>'Demo Customer','invoice_id'=>'Secret invoice','internal_notes'=>'Secret notes'],
      ['code'=>'DEMO-02','business'=>'estreet','type'=>'WH','day'=>'2026-12-28','time'=>'14:00','area'=>'Chiba','status'=>'assigned','assigned'=>'partner@example.invalid','crew'=>[['name'=>'Demo Crew','pay'=>99999,'email'=>'other@example.invalid']]],
      ['code'=>'OTHER-ENTITY-DO-NOT-SHOW','business'=>'ga','type'=>'CL','status'=>'open'],
      ['code'=>'UNKNOWN-DO-NOT-SHOW','business'=>'unknown','type'=>'CL','status'=>'open'],
      ['code'=>'DEMO-03','business'=>'estreet','type'=>'IT','day'=>'2026-12-26','time'=>'10:00','area'=>'Tokyo','status'=>'paid','assigned'=>'partner@example.invalid','name'=>'Historical Customer','cust_email'=>'historical@example.invalid','cust_phone'=>'08099999999'],
    ];
    $GLOBALS['test_jobs']=$jobs;
    $rows=co2_project_rows($jobs,['estreet'=>['en'=>'eStreet! (Jake Adebayo)'],'ga'=>['en'=>'Global Access']]);
    check(count($rows)===3,'exclude other entity / unknown');
    check($rows[0]['unassigned'] && $rows[0]['state']==='Awaiting partner','unassigned status');
    check($rows[1]['lead']==='Demo Partner' && $rows[1]['team']===['Demo Crew'],'assigned partner and team');
    check($rows[2]['state']==='Completed','financial status hidden');
    $json=json_encode($rows); $html=co2_projects_page($rows,'all','2026-12-28');
    foreach(['Secret address','Secret invoice','Secret notes','11000','99999','OTHER-ENTITY','UNKNOWN-DO-NOT-SHOW','other@example.invalid','historical@example.invalid','Historical Customer','08099999999'] as $secret)
        check(!str_contains($json,$secret) && !str_contains($html,$secret),'no leakage '.$secret);
    check(str_contains($html,'DEMO-01')&&str_contains($html,'Demo Partner'),'all view');
    check(str_contains($html,'private@example.invalid')&&str_contains($html,'08012345678'),'active customer contact');
    check(str_contains($html,'partner@example.invalid')&&str_contains($html,'09012345678'),'assigned partner contact');
    check(!str_contains(json_encode($rows[2]),'partner@example.invalid'),'historical partner contact hidden');
    $b=['estreet'=>['en'=>'eStreet! (Jake Adebayo)'],'ga'=>['en'=>'Global Access']];
    check(co2_project_note_save('coordinator@example.invalid',['job'=>'DEMO-01','note'=>'Coordination note'],$b),'live note saved');
    check(!co2_project_note_save('task@example.invalid',['job'=>'DEMO-01','note'=>'Unauthorized'],$b),'ordinary task user cannot note');
    check(!co2_project_note_save('coordinator@example.invalid',['job'=>'DEMO-03','note'=>'Historical'],$b),'closed project cannot note');
    check(!co2_project_note_save('coordinator@example.invalid',['job'=>'OTHER-ENTITY-DO-NOT-SHOW','note'=>'Blocked'],$b),'other entity cannot note');
    check(str_contains(co2_project_notes(t2_read(),'DEMO-01'),'Coordination note'),'owner can view note');
    check(!str_contains(co2_projects_page($rows,'active','2026-12-28'),'DEMO-03'),'active filter');
    // Pagination is applied after filtering and ordering, never to raw or unauthorized jobs.
    $many=[];
    for($i=35;$i>=1;$i--){
        $row=$rows[0]; $row['code']=sprintf('PAGE-%02d',$i);
        $row['day']=sprintf('2027-01-%02d',intdiv($i-1,2)+1);
        $row['time']=($i%2===1?'09:00':'12:00'); $row['unassigned']=$i%3===0;
        $row['active']=$i<=32; $many[]=$row;
    }
    $pg1=co2_projects_page($many,'all','2027-01-01','',[],1);
    $pg2=co2_projects_page($many,'all','2027-01-01','',[],2);
    $pg3=co2_projects_page($many,'all','2027-01-01','',[],99);
    check(substr_count($pg1,'co2-project-card')===16&&substr_count($pg2,'co2-project-card')===16&&substr_count($pg3,'co2-project-card')===3,'16 projects per page, final page clamped');
    check(strpos($pg1,'PAGE-01')<strpos($pg1,'PAGE-16')&&!str_contains($pg1,'PAGE-17'),'ascending scheduled date and time');
    check(str_contains($pg2,'PAGE-17')&&str_contains($pg2,'PAGE-32')&&!str_contains($pg2,'PAGE-16'),'second page disjoint');
    check(str_contains($pg1,'filter=all&amp;page=2#projects-grid')&&str_contains($pg3,'filter=all&amp;page=2#projects-grid'),'next and previous preserve filter');
    check(substr_count(co2_projects_page($many,'active','2027-01-01','',[],3),'co2-project-card')===16,'active filter before clamping');
    check(substr_count(co2_projects_page($many,'today','2027-01-01','',[],1),'co2-project-card')===2,'today filter preserved');
    $cu='coordinator@example.invalid'; $tu='task@example.invalid'; $url='/coordination/?tab=tasks';
    check(t2_admin_save(['title'=>'First task','details'=>'Private instructions A','due'=>'2027-01-05','priority'=>'normal','assignee'=>$cu])==='Task assigned.','first task created');
    check(t2_admin_save(['title'=>'Urgent task','details'=>'Private instructions B','due'=>'2027-01-05','priority'=>'urgent','assignee'=>$cu])==='Task assigned.','urgent task created');
    check(t2_admin_save(['title'=>'Other user task','details'=>'DO NOT EXPOSE','due'=>'2027-01-05','priority'=>'urgent','assignee'=>$tu])==='Task assigned.','other task created');
    $byTitle=[]; foreach(t2_read()['tasks'] as $task) $byTitle[$task['title']]=$task['id'];
    $list=t2_worker_page($cu,true,'fixture-csrf',$url,false,true);
    check(strpos($list,'Urgent task')<strpos($list,'First task'),'urgent first');
    check(str_contains($list,'Open task')&&!str_contains($list,'Private instructions A')&&!str_contains($list,'Other user task'),'compact list confined to own assignments');
    $detail=t2_worker_page($cu,true,'fixture-csrf',$url,false,true,$byTitle['Urgent task']);
    check(str_contains($detail,'Back to tasks')&&str_contains($detail,'Private instructions B')&&!str_contains($detail,'Private instructions A'),'detail and back path');
    $unauthorized=t2_worker_page($cu,true,'fixture-csrf',$url,false,true,$byTitle['Other user task']);
    check(str_contains($unauthorized,'This task is unavailable')&&!str_contains($unauthorized,'DO NOT EXPOSE'),'unauthorized task id cannot bypass assignment');
    check(str_contains(t2_worker_page($cu,true,'fixture-csrf',$url),'Private instructions A'),'legacy view preserved');
    // Admin preview resolves only active coordinator identities and keeps navigation in admin.
    $key=hash('sha256',$cu); $base='/admin/?admin&view_as='.$key;
    check(co2_preview_account(t2_read(),$key)===$cu,'active coordinator preview key');
    check(co2_preview_account(t2_read(),hash('sha256',$tu))===null,'task-only identity denied for preview');
    check(co2_preview_account(t2_read(),hash('sha256','partner@example.invalid'))===null,'delivery partner denied');
    check(co2_preview_account(t2_read(),['bad'])===null,'malformed preview key denied');
    $before=file_get_contents(w2_data('internal-tasks.json'));
    $preview=co2_preview_html($detail,$base);
    check(str_contains($preview,'Private instructions B')&&!str_contains($preview,'DO NOT EXPOSE'),'same role-scoped detail');
    check(str_contains($preview,'view_as='.$key.'&amp;tab=tasks'),'back stays in admin preview');
    check(str_contains($preview,'<fieldset disabled')&&!str_contains($preview,'<form'),'mutation form disabled');
    $pview=co2_preview_html($pg1,$base);
    check(str_contains($pview,'view_as='.$key.'&amp;tab=projects&amp;filter=all&amp;page=2#projects-grid'),'pagination preserves preview context');
    $links=co2_preview_html('<a href="tel:123">Call</a><a href="https://manager.line.biz/">LINE</a><script>poll()</script>',$base);
    check(!str_contains($links,'href=')&&!str_contains($links,'<script')&&substr_count($links,'aria-disabled="true"')===2,'outside actions and polling disabled');
    check(file_get_contents(w2_data('internal-tasks.json'))===$before,'preview does not change any coordinator records or tokens');
    $now=date('Y-m-d');
    check(t2_task_scope(['status'=>'todo','due'=>$now],$now)==='today','due today');
    check(t2_task_scope(['status'=>'todo','due'=>'9999-12-31'],$now)==='upcoming','future due date');
    check(t2_task_scope(['status'=>'upcoming','due'=>''],$now)==='upcoming','undated backlog');
    check(t2_task_scope(['status'=>'cancelled','due'=>$now],$now)==='history','cancelled assignments in history');
    $urgentId=$byTitle['Urgent task'];
    $urgentBefore=t2_read()['tasks'][$urgentId];
    check(t2_admin_status($urgentId,(string)$urgentBefore['rev'],'upcoming')==='Task moved to upcoming.','park task');
    $parked=t2_read()['tasks'][$urgentId];
    check($parked['status']==='upcoming'&&$parked['due']==='','no invented deadline');
    check(!t2_worker_save($cu,true,['id'=>$urgentId,'rev'=>(string)$parked['rev'],'status'=>'doing','result'=>'']),'parked tasks cannot start themselves');
    $todayView=t2_worker_page($cu,true,'fixture-csrf',$url,false,true,'','today');
    $upcomingView=t2_worker_page($cu,true,'fixture-csrf',$url,false,true,'','upcoming');
    check(!str_contains($todayView,'Urgent task')&&str_contains($upcomingView,'Urgent task')&&str_contains($upcomingView,'Not scheduled'),'parked task isolated from today');
    check(t2_admin_status($urgentId,(string)$parked['rev'],'todo')==='Task reopened.','admin can start backlog');
    check(t2_read()['tasks'][$urgentId]['due']===$now,'explicit start activates today');
    t2_toggle_account('coordinator@example.invalid',false);
    check(co2_preview_account(t2_read(),$key)===null,'disabled coordinator cannot be previewed');
    check(t2_session_identity($session)===null,'disabled session revoked');
    check(!t2_coordinator_active(t2_read(),'coordinator@example.invalid'),'disabled role denied');
    echo 'Passed '.$count." assertions\n";
} finally { foreach(glob(CO2_TEST_DIR.'/*')?:[] as $f)unlink($f); rmdir(CO2_TEST_DIR); }
