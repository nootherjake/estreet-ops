<?php
declare(strict_types=1);
define('C2_TEST_DIR',sys_get_temp_dir().'/coord-test-'.bin2hex(random_bytes(5)));
mkdir(C2_TEST_DIR,0700,true);
function w2_data(string $f=''): string { return C2_TEST_DIR.'/'.$f; }
function p2_by_login(string $e): ?string { return $e==='partner@example.invalid'?$e:null; }
function p2_all(): array { return ['partner@example.invalid'=>['name'=>'Demo Partner']]; }
function p2_get(string $e): ?array { return p2_all()[$e]??null; }
function wo_key(): string { return 'test-secret-only'; }
function e(string $s): string {return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function j2_crew(array $j):array { return $j['crew']??[]; }
function j2_area(array $j):string { return $j['area']??''; }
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
    check(c2_allow_login('coordinator@example.invalid'),'rate accepted');
    for($i=0;$i<4;$i++) check(c2_allow_login('coordinator@example.invalid'),'rate allowed');
    check(!c2_allow_login('coordinator@example.invalid'),'sixth blocked');
    check(!c2_allow_login('task@example.invalid'),'task-only sign-in denied');
    t2_send_login('coordinator@example.invalid');
    $mail=$GLOBALS['test_mail'];
    check(str_contains($mail[2], 'https://estreet.jp/coordination/?tk='),'correct dedicated sign-in link');
    $jobs=[
      ['code'=>'DEMO-01','business'=>'es','type'=>'CL','day'=>'2026-12-28','time'=>'11:30','area'=>'Meguro, Tokyo','status'=>'open','assigned'=>null,'cust_email'=>'private@example.invalid','pay'=>11000,'where'=>'Secret address','cust_phone'=>'secret phone','name'=>'Secret customer','invoice_id'=>'Secret invoice','internal_notes'=>'Secret notes'],
      ['code'=>'DEMO-02','business'=>'es','type'=>'WH','day'=>'2026-12-28','time'=>'14:00','area'=>'Chiba','status'=>'assigned','assigned'=>'partner@example.invalid','crew'=>[['name'=>'Demo Crew','pay'=>99999,'email'=>'other@example.invalid']]],
      ['code'=>'OTHER-ENTITY-DO-NOT-SHOW','business'=>'ga','type'=>'CL','status'=>'open'],
      ['code'=>'UNKNOWN-DO-NOT-SHOW','business'=>'unknown','type'=>'CL','status'=>'open'],
      ['code'=>'DEMO-03','business'=>'es','type'=>'IT','day'=>'2026-12-26','time'=>'10:00','area'=>'Tokyo','status'=>'paid','assigned'=>'partner@example.invalid'],
    ];
    $rows=c2_project_rows($jobs,['es'=>['en'=>'eStreet! (Jake Adebayo)'],'ga'=>['en'=>'Global Access']]);
    check(count($rows)===3,'exclude other entity / unknown');
    check($rows[0]['unassigned'] && $rows[0]['state']==='Awaiting partner','unassigned status');
    check($rows[1]['lead']==='Demo Partner' && $rows[1]['team']===['Demo Crew'],'assigned partner and team');
    check($rows[2]['state']==='Completed','financial status hidden');
    $json=json_encode($rows); $html=c2_projects_page($rows,'all','2026-12-28');
    foreach(['private@example.invalid','Secret address','Secret customer','secret phone','Secret invoice','Secret notes','11000','99999','OTHER-ENTITY','UNKNOWN-DO-NOT-SHOW','other@example.invalid','partner@example.invalid'] as $secret)
        check(!str_contains($json,$secret) && !str_contains($html,$secret),'no leakage '.$secret);
    check(str_contains($html,'DEMO-01')&&str_contains($html,'Demo Partner'),'all view');
    check(!str_contains(c2_projects_page($rows,'active','2026-12-28'),'DEMO-03'),'active filter');
    t2_toggle_account('coordinator@example.invalid',false);
    check(t2_session_identity($session)===null,'disabled session revoked');
    check(!t2_coordinator_active(t2_read(),'coordinator@example.invalid'),'disabled role denied');
    echo 'Passed '.$count." assertions\n";
} finally { foreach(glob(C2_TEST_DIR.'/*')?:[] as $f)unlink($f); rmdir(C2_TEST_DIR); }
