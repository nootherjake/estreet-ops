<?php
/** eStreet independent operations coordination portal. Access is explicitly granted per account. */
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/workorders/lib2.php';
require_once dirname(__DIR__, 2) . '/workorders/tasks2.php';
require_once dirname(__DIR__, 2) . '/workorders/coordination2.php';
require_once dirname(__DIR__, 2) . '/workorders/chatbridge2.php';
require_once dirname(__DIR__, 2) . '/workorders/chatbridgeui2.php';
header('X-Robots-Tag: noindex, nofollow');
// Keep origin-only referrers for same-origin POST verification; no token path/query is disclosed.
header('Referrer-Policy: strict-origin');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store, private');
header('Content-Security-Policy: frame-ancestors \'none\'; form-action \'self\'; base-uri \'none\'');
const CO2_URL = '/coordination/';
function co2_redirect(string $url = CO2_URL): never { header('Location: ' . $url, true, 303); exit; }
function co2_origin_ok(): bool {
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '') return $origin === 'https://estreet.jp';
    $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
    return parse_url($ref, PHP_URL_SCHEME) === 'https' && parse_url($ref, PHP_URL_HOST) === 'estreet.jp';
}
function co2_frame(string $body, ?string $em = null, string $csrf = '', string $tab = '', ?array $preview = null): never {
    $bar = '<header class="appbar"><div class="in">' . ui_brand('Coordinator') . '<span class="sp"></span>';
    if ($preview !== null) $bar .= '<a class="b" href="' . e($preview['exit']) . '">Exit preview</a>';
    elseif ($em !== null) $bar .= '<form method="post" action="/coordination/" style="margin:0"><input type="hidden" name="act" value="logout"><input type="hidden" name="csrf" value="' . e($csrf) . '"><button class="b">Sign out</button></form>';
    $bar .= '</div></header>';
    $nav = '';
    if ($em !== null) foreach (['projects'=>'Projects', 'tasks'=>'My tasks', 'conversations'=>'Conversations', 'support'=>'Support'] as $k=>$title) $nav .= '<a class="b' . ($tab === $k ? ' k' : '') . '" href="/coordination/?tab=' . $k . '"' . ($tab === $k ? ' aria-current="page"' : '') . '>' . e($title) . '</a> ';
    if ($preview !== null) {
        $nav = co2_preview_html($nav,$preview['base']);
        $body = '<p class="callout" role="status" style="background:#FEF3C7;color:#92400E;padding:12px;border-radius:12px"><b>Viewing as '.e($preview['name']).'</b> · Read-only admin preview. No updates, messages or calls can be made here.</p>' . co2_preview_html($body,$preview['base']);
    }
    $css = $tab === 'projects' ? <<<'CSS'
.co2-projects-wrap{max-width:1440px}
.co2-project-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;align-items:start}
.co2-project-grid .card{min-width:0;margin:0;overflow-wrap:anywhere}
.co2-project-grid .card-h{padding:14px 14px 0;align-items:flex-start}
.co2-project-grid .card-b{padding:10px 14px 14px}
.co2-project-grid .card-b p{margin:8px 0}
.co2-project-grid .card-b details summary{cursor:pointer;font-weight:650;margin:10px 0}
.co2-project-range{margin:8px 0 12px;scroll-margin-top:86px}
.co2-pagination{display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;margin:22px 0}
.co2-projects-wrap>nav .b{width:auto;flex:0 1 auto;margin:0}
@media(max-width:1100px){.co2-project-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:850px){.co2-project-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.co2-project-grid{grid-template-columns:minmax(0,1fr)}}
CSS
    : '';
    echo ui_head('eStreet! Coordinator Portal',$css) . '<body>' . $bar . '<main class="wrap fade-in'.($tab==='projects'?' co2-projects-wrap':'').'">' . ($nav === '' ? '' : '<nav aria-label="Coordinator navigation" style="display:flex;gap:8px;flex-wrap:wrap;margin:16px 0">' . $nav . '</nav>') . $body . '</main></body></html>'; exit;
}
function co2_login_message(string $note = ''): never {
    co2_frame('<section class="hero"><div class="eyebrow">Independent service coordination</div><h1>Coordinator Portal</h1><div class="sub">Projects, assigned partners, tasks and customer support.</div></section>'
      . ($note === '' ? '' : '<p class="callout">' . e($note) . '</p>')
      . ui_card('mail','Sign in','Secure email link · パスワード不要','<form method="post" action="/coordination/"><input type="hidden" name="act" value="login"><label>Registered email<input type="email" name="email" required maxlength="254" autocomplete="email"></label><button class="k" type="submit">Email me a sign-in link</button></form>'));
}
function co2_render(string $em,string $csrf,string $note='',?array $preview=null): never {
    $tab = $_GET['tab'] ?? 'projects';
    if (!is_string($tab) || !in_array($tab,['projects','tasks','support','conversations'],true)) $tab='projects';
    $body = $note === '' ? '' : '<p class="callout">' . e($note) . '</p>';
    if ($tab === 'tasks') {
        $scope=t2_text($_GET['scope']??'today',16);
        if (!in_array($scope,['today','upcoming','history'],true)) $scope='today';
        $body .= t2_worker_page($em,true,$csrf,CO2_URL.'?tab=tasks',false,true,t2_text($_GET['task']??'',32),$scope);
    }
    elseif ($tab === 'conversations') $body .= hc2_inbox_page($em,$csrf,t2_text($_GET['conversation']??'',32));
    elseif ($tab === 'support') $body .= '<section class="hero"><h1>Customer support</h1><p>Use the approved eStreet channels to coordinate requests. Do not promise availability until an assigned partner confirms.</p></section>' . s2_operator_card($em,CO2_URL.'?tab=support',$csrf);
    else {
        $filter = $_GET['filter'] ?? 'active';
        if (!is_string($filter) || !in_array($filter,['active','today','all'],true)) $filter='active';
        $requestedPage=filter_var($_GET['page']??'1',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $body .= co2_projects_page(co2_project_rows(j2_list(),w2_cfg()['businesses'] ?? []),$filter,date('Y-m-d'),$csrf,t2_read(),$requestedPage===false?1:$requestedPage);
    }
    co2_frame($body,$em,$csrf,$tab,$preview);
}
/* Called only by the existing authenticated admin entry point, never by a public query. */
if (isset($co2AdminPreview)) {
    if (!is_array($co2AdminPreview) || session_status() !== PHP_SESSION_ACTIVE || session_name() !== 'wo2_admin' || empty($_SESSION['ok']) || ($_SERVER['REQUEST_METHOD']??'GET') !== 'GET') {
        http_response_code(403); exit('Invalid preview request.');
    }
    header("Content-Security-Policy: frame-ancestors 'none'; form-action 'none'; script-src 'none'; base-uri 'none'");
    try {
        $d=t2_read(); $em=$co2AdminPreview['email'];
        if (!t2_coordinator_active($d,$em)) {http_response_code(404);exit('Coordinator unavailable.');}
        // Never create, consume, revoke or use the coordinator session. No actual CSRF token is rendered.
        co2_render($em,'preview-disabled','',$co2AdminPreview);
    } catch (Throwable $err) {http_response_code(503);exit('Coordinator preview temporarily unavailable.');}
}
try {
    if (isset($_GET['tk'])) {
        $session = t2_consume_link(t2_text($_GET['tk'], 64), true);
        if ($session === null) co2_login_message('The sign-in link expired or is invalid. Request a fresh one.');
        // Prevent overlapping delivery-partner/admin view identities within this portal session.
        setcookie('w2p','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
        setcookie('w2v','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
        header('Referrer-Policy: no-referrer');
        t2_cookie($session, time()+7*86400); co2_redirect();
    }
    $token = t2_text($_COOKIE[T2_COOKIE] ?? '',64);
    $em = $token === '' ? null : t2_session_identity($token);
    if ($em === null || !t2_coordinator_active(t2_read(),$em)) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!co2_origin_ok() || ($_POST['act'] ?? '') !== 'login') { http_response_code(403); exit('Invalid request.'); }
            $try = t2_email($_POST['email'] ?? '');
            if (filter_var($try,FILTER_VALIDATE_EMAIL) && co2_allow_login($try)) t2_send_login($try);
            co2_login_message('If this email is registered for coordination, a sign-in link is on its way.');
        }
        co2_login_message();
    }
    $csrf = t2_csrf($token); $note = '';
    if (($_SERVER['REQUEST_METHOD']??'GET')==='GET' && ($_GET['tab']??'')==='conversations' && ($_GET['poll']??'')==='1') {
        header('Content-Type: application/json; charset=utf-8');
        $id=t2_text($_GET['conversation']??'',32);$d=hc2_valid_id($id)?hc2_read($id):null;
        if(!$d){http_response_code(404);echo '{"ok":false}';exit;}
        $messages=array_map(fn($m)=>['role'=>$m['role']==='visitor'?'Customer':($m['role']==='human'?'eStreet team':'AI assistant'),'text'=>$m['text'],'time'=>date('m/d H:i',(int)$m['at']),'email_state'=>$m['email_state']??''], $d['messages']);
        echo json_encode(['ok'=>true,'messages'=>$messages],JSON_UNESCAPED_UNICODE);exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!co2_origin_ok() || !hash_equals($csrf,t2_text($_POST['csrf'] ?? '',64))) { http_response_code(403); exit('Invalid request.'); }
        $act = $_POST['act'] ?? '';
        if ($act === 'logout') { t2_revoke($token); t2_cookie('',time()-3600); co2_redirect(); }
        if ($act === 'task_update') {
            $note = t2_worker_save($em,true,$_POST) ? 'Task updated.' : 'Unable to update this task. Please reload.';
        } elseif (in_array($act,['chat_claim','chat_reply','chat_close'],true)) {
            $id=t2_text($_POST['conversation']??'',32);
            if(!hc2_valid_id($id)||!t2_coordinator_active(t2_read(),$em)){http_response_code(403);exit('Invalid request.');}
            if($act==='chat_claim')$note=hc2_claim($id,$em)?'You are now handling this conversation.':'Unable to claim this conversation.';
            elseif($act==='chat_close')$note=hc2_close($id,$em)?'Conversation closed.':'Unable to close this conversation.';
            else{
                $result=hc2_reply($id,$em,t2_text($_POST['key']??'',32),t2_text($_POST['text']??'',2000),($_POST['email_fallback']??'')==='1');
                if($result===null)$note='Unable to send reply.';
                elseif($result['duplicate'])$note='Reply already saved.';
                else{
                    $note='Reply saved for the visitor.';
                    if($result['email']){
                        $ok=hc2_send_email_copy($result['to'],$result['reference'],$result['text']);
                        hc2_email_state($id,$em,$result['seq'],$ok);$note.=$ok?' Email copy accepted by mail system.':' Email copy failed; check the address before retrying.';
                    }elseif(($_POST['email_fallback']??'')==='1')$note.=' Email not sent: visitor recently active or address invalid.';
                }
            }
        } elseif ($act === 'project_note') {
            $note = co2_project_note_save($em,$_POST,w2_cfg()['businesses']??[]) ? 'Coordination note saved.' : 'Unable to record note.';
        } elseif ($act === 'support_duty' && s2_is_operator($em)) {
            $note = s2_duty($em,(string)($_POST['hours'] ?? ''));
        } else { http_response_code(403); exit('Invalid request.'); }
    }
    co2_render($em,$csrf,$note);
} catch (Throwable $err) { http_response_code(503); exit('Coordinator Portal temporarily unavailable.'); }
