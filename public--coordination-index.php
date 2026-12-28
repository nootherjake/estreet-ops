<?php
/** eStreet independent operations coordination portal. Access is explicitly granted per account. */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/workorders/lib2.php';
require_once dirname(__DIR__, 2) . '/workorders/tasks2.php';
require_once dirname(__DIR__, 2) . '/workorders/coordination2.php';
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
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
function co2_frame(string $body, ?string $em = null, string $csrf = '', string $tab = ''): never {
    $bar = '<header class="appbar"><div class="in">' . ui_brand('Coordinator') . '<span class="sp"></span>';
    if ($em !== null) $bar .= '<form method="post" action="/coordination/" style="margin:0"><input type="hidden" name="act" value="logout"><input type="hidden" name="csrf" value="' . e($csrf) . '"><button class="b">Sign out</button></form>';
    $bar .= '</div></header>';
    $nav = '';
    if ($em !== null) foreach (['projects'=>'Projects', 'tasks'=>'My tasks', 'support'=>'Support'] as $k=>$title) $nav .= '<a class="b' . ($tab === $k ? ' k' : '') . '" href="/coordination/?tab=' . $k . '"' . ($tab === $k ? ' aria-current="page"' : '') . '>' . e($title) . '</a> ';
    echo ui_head('eStreet! Coordinator Portal') . '<body>' . $bar . '<main class="wrap fade-in">' . ($nav === '' ? '' : '<nav aria-label="Coordinator navigation" style="display:flex;gap:8px;flex-wrap:wrap;margin:16px 0">' . $nav . '</nav>') . $body . '</main></body></html>'; exit;
}
function co2_login_message(string $note = ''): never {
    co2_frame('<section class="hero"><div class="eyebrow">Independent service coordination</div><h1>Coordinator Portal</h1><div class="sub">Projects, assigned partners, tasks and customer support.</div></section>'
      . ($note === '' ? '' : '<p class="callout">' . e($note) . '</p>')
      . ui_card('mail','Sign in','Secure email link · パスワード不要','<form method="post" action="/coordination/"><input type="hidden" name="act" value="login"><label>Registered email<input type="email" name="email" required maxlength="254" autocomplete="email"></label><button class="k" type="submit">Email me a sign-in link</button></form>'));
}
try {
    if (isset($_GET['tk'])) {
        $session = t2_consume_link(t2_text($_GET['tk'], 64), true);
        if ($session === null) co2_login_message('The sign-in link expired or is invalid. Request a fresh one.');
        // Prevent overlapping delivery-partner/admin view identities within this portal session.
        setcookie('w2p','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
        setcookie('w2v','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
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
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!co2_origin_ok() || !hash_equals($csrf,t2_text($_POST['csrf'] ?? '',64))) { http_response_code(403); exit('Invalid request.'); }
        $act = $_POST['act'] ?? '';
        if ($act === 'logout') { t2_revoke($token); t2_cookie('',time()-3600); co2_redirect(); }
        if ($act === 'task_update') {
            $note = t2_worker_save($em,true,$_POST) ? 'Task updated.' : 'Unable to update this task. Please reload.';
        } elseif ($act === 'project_note') {
            $note = co2_project_note_save($em,$_POST,w2_cfg()['businesses']??[]) ? 'Coordination note saved.' : 'Unable to record note.';
        } elseif ($act === 'support_duty' && s2_is_operator($em)) {
            $note = s2_duty($em,(string)($_POST['hours'] ?? ''));
        } else { http_response_code(403); exit('Invalid request.'); }
    }
    $tab = $_GET['tab'] ?? 'projects';
    if (!is_string($tab) || !in_array($tab,['projects','tasks','support'],true)) $tab='projects';
    $body = $note === '' ? '' : '<p class="callout">' . e($note) . '</p>';
    if ($tab === 'tasks') $body .= t2_worker_page($em,true,$csrf,CO2_URL.'?tab=tasks');
    elseif ($tab === 'support') $body .= '<section class="hero"><h1>Customer support</h1><p>Use the approved eStreet channels to coordinate requests. Do not promise availability until an assigned partner confirms.</p></section>' . s2_operator_card($em,CO2_URL.'?tab=support',$csrf);
    else {
        $filter = $_GET['filter'] ?? 'active';
        if (!is_string($filter) || !in_array($filter,['active','today','all'],true)) $filter='active';
        $body .= co2_projects_page(co2_project_rows(j2_list(),w2_cfg()['businesses'] ?? []),$filter,date('Y-m-d'),$csrf,t2_read());
    }
    co2_frame($body,$em,$csrf,$tab);
} catch (Throwable $err) { http_response_code(503); exit('Coordinator Portal temporarily unavailable.'); }
