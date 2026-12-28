<?php
/**
 * eStreet! work orders v2 — Jake's admin page.
 * Same password as the v1 admin page. Set pay, send jobs, check photos, approve, record payments,
 * approve bank details, manage partners, add past jobs.
 */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/workorders/lib2.php';
require_once dirname(__DIR__, 2) . '/workorders/cs2.php';
require_once dirname(__DIR__, 2) . '/workorders/tasks2.php';
if (is_file(dirname(__DIR__, 2) . '/workorders/coordination2.php')) require_once dirname(__DIR__, 2) . '/workorders/coordination2.php';
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
$C = w2_cfg();
$self = strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '/hooks/wo2.php';
$u = $self . '?admin';

function css3(): string {
    return <<<'CSS'
.adm{display:grid;grid-template-columns:264px minmax(0,1fr);min-height:100vh;background:linear-gradient(90deg,#0B1220 264px,transparent 264px)}
.snav{position:sticky;top:0;height:100vh;background:var(--night);color:#fff;padding:24px 16px 20px;display:flex;flex-direction:column;gap:4px;overflow-x:hidden;overflow-y:auto}
.snav .logo{padding:2px 10px 22px;display:flex;align-items:center;gap:10px}.snav .logo .brand{font-size:23px}
.snav .lbl{font-size:10.5px;font-weight:800;letter-spacing:.14em;color:#64748B;text-transform:uppercase;padding:14px 12px 6px}
.snav a{display:flex;gap:12px;align-items:center;color:#CBD5E1;padding:11px 12px;border-radius:13px;font-weight:600;font-size:14.5px;text-decoration:none}
.snav a:hover{background:rgba(255,255,255,.07);color:#fff}.snav a.on{background:rgba(255,255,255,.13);color:#fff;box-shadow:inset 0 0 0 1px rgba(255,255,255,.12)}
.snav .cnt{margin-left:auto;background:#F43F5E;color:#fff;font-size:11px;font-weight:800;padding:2px 8px;border-radius:999px}.snav .cnt.soft{background:rgba(255,255,255,.16)}
.snav .grow{flex:1}.snav .me{display:flex;gap:10px;align-items:center;padding:12px;border-radius:16px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.08)}
.snav .me b{display:block;font-size:14px}.snav .me span{font-size:12px;color:#94A3B8}
.mainc{min-width:0}.mainc .wrap{max-width:1180px;padding:28px 34px 64px}
.ph{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:22px}.ph .eyebrow{font-size:11.5px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:var(--blue)}.ph h1{margin-top:4px}
.cols{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:20px;align-items:start}.aside{position:sticky;top:22px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}
h3.sec{font-size:11.5px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--muted);margin:24px 0 10px;padding-top:20px;border-top:1px solid var(--line2);display:flex;align-items:center;gap:8px}h3.sec.first{margin-top:4px;padding-top:0;border-top:0}
.savebar{position:sticky;bottom:0;z-index:5;background:rgba(255,255,255,.94);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);margin:20px -20px -20px;padding:14px 20px;border-top:1px solid var(--line);display:flex;gap:10px;flex-wrap:wrap}.savebar button{width:auto;margin:0;padding:12px 20px}
form.inline{display:inline-flex;gap:6px;align-items:center;flex-wrap:wrap;margin:2px 4px 2px 0}form.inline input,form.inline select{width:auto;margin:0}form.inline button{margin:0;width:auto}.acts{display:flex;flex-direction:column;gap:10px}.acts form{display:flex!important;gap:10px;align-items:center;flex-wrap:wrap}.acts form input{flex:1;min-width:200px;margin:0}.acts form button{margin:0;width:auto}
.warn{display:block;background:#FFFBEB;border:1px solid #FDE68A;color:#78350F;border-radius:16px;padding:14px 16px;margin:0 0 16px;font-size:14.5px}.warn form{margin-top:10px}.warn button{width:auto}
.card-b form button,.p form button{width:auto;padding:11px 18px}.card-b form .g,.card-b form .k{min-width:160px}
.testbar{background:linear-gradient(90deg,#FEF3C7,#FDE68A);color:#78350F;text-align:center;font-size:12.5px;font-weight:700;padding:7px;letter-spacing:.02em}
.code{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12.5px;background:#F1F5F9;color:#334155;padding:3px 9px;border-radius:8px}
.th img{width:112px;height:112px}
.sum dl{display:grid;grid-template-columns:auto 1fr;gap:10px 14px;margin:0;font-size:14.5px}.sum dt{color:var(--muted);font-size:13px}.sum dd{margin:0;text-align:right;font-weight:650}.sum .tot{font-size:30px;font-weight:800;letter-spacing:-.04em}
.hist div{position:relative;padding:0 0 12px 18px;font-size:13px;color:var(--ink2)}.hist div:before{content:"";position:absolute;left:3px;top:6px;width:7px;height:7px;border-radius:50%;background:#CBD5E1}.hist div:after{content:"";position:absolute;left:6px;top:15px;bottom:0;width:1px;background:var(--line)}.hist div:last-child:after{display:none}.hist span{color:var(--muted);font-size:12px;display:block}
.mob{display:none}
@media (max-width:980px){.adm{grid-template-columns:1fr;background:none}.snav{display:none}.mob{display:block}.tabbar.mob{display:flex;max-width:calc(100% - 16px);overflow-x:auto;justify-content:flex-start}.tabbar.mob a{flex-shrink:0}.hero .row{flex-wrap:wrap}.hero .row>div:last-child{text-align:left!important;flex-basis:100%}.mainc .wrap{padding:18px 14px 120px}.cols{grid-template-columns:1fr}.aside{position:static}.kpis{grid-template-columns:1fr 1fr}}
@media (max-width:720px){.grid{grid-template-columns:1fr}.savebar{margin:20px -20px -20px}}
CSS;
}
/** Page frame: sidebar on desktop, app bar + tab bar on phones. */
function shell3(string $inner, string $title = 'eStreet! Work orders'): never {
    global $u, $C;
    $chrome = !empty($GLOBALS['ADM_IN']);
    $body = $inner;
    if ($chrome) {
        $all = j2_list(); $tab = isset($_GET['job']) ? '' : (string)($_GET['tab'] ?? 'jobs');
        $need = count(array_filter($all, fn($j) => in_array($j['status'], ['draft', 'submitted', 'approved'], true)));
        $topay = count(array_filter($all, fn($j) => $j['status'] === 'approved'));
        $items = [['jobs', 'home', 'Dashboard', $need ? '<span class="cnt">' . $need . '</span>' : ''], ['pay', 'wallet', 'To pay', $topay ? '<span class="cnt">' . $topay . '</span>' : ''], ['partners', 'users', 'Partners', pf_applicants() ? '<span class="cnt">' . count(pf_applicants()) . ' new</span>' : '<span class="cnt soft">' . count(p2_all()) . '</span>'], ['tasks', 'list', 'Tasks', ''], ['support', 'phone', 'Support', ''], ['schedule', 'calendar', 'Schedule', ''], ['refer', 'spark', 'Referrals', ''], ['expenses', 'receipt', 'Expenses', function_exists('ex_pending_count') && ex_pending_count() ? '<span class="cnt">' . ex_pending_count() . '</span>' : ''], ['add', 'plus', 'Add project', '']];
        $side = '<aside class="snav"><div class="logo">' . ui_brand() . '<span class="chip t-blue" style="background:rgba(59,130,246,.2);color:#BFDBFE">Ops</span></div><div class="lbl">Work orders</div>'
            . implode('', array_map(fn($i) => '<a class="' . ($tab === $i[0] ? 'on' : '') . '" href="' . e($u . '&tab=' . $i[0]) . '">' . ui_i($i[1], 19) . $i[2] . $i[3] . '</a>', $items))
            . '<div class="lbl">Links</div><a href="' . e($C['portal_url']) . '" target="_blank">' . ui_i('briefcase', 19) . 'Partner app</a><a href="https://dashboard.stripe.com" target="_blank" rel="noopener">' . ui_i('receipt', 19) . 'Stripe</a><a href="/admin/calendar.php">' . ui_i('spark', 19) . 'Check-outs</a><a href="/coordination/" target="_blank" rel="noopener">' . ui_i('users', 19) . 'Coordinator Portal</a>'
            . '<div class="grow"></div><div class="me"><span class="av">J</span><div><b>Jake Adebayo</b><span>eStreet! · Global Access</span></div></div><a href="' . e($u . '&logout') . '">' . ui_i('logout', 19) . 'Sign out</a></aside>';
        $bar = '<header class="appbar mob"><meta charset="utf-8"><div class="in">' . ui_brand('Ops') . '<span class="sp"></span><a class="ab" href="' . e($u . '&logout') . '">' . ui_i('logout', 18) . '</a></div></header>';
        $tabs = '<nav class="tabbar mob noprint">' . implode('', array_map(fn($i) => '<a class="' . ($tab === $i[0] ? 'on' : '') . '" href="' . e($u . '&tab=' . $i[0]) . '">' . ui_i($i[1], 20) . '<span>' . $i[2] . '</span></a>', $items)) . '</nav>';
        $test = !empty($C['test_mode']) ? '<div class="testbar">TEST MODE: emails are saved, not sent</div>' : '';
        $body = '<div class="adm">' . $side . '<div class="mainc">' . $bar . $test . '<main class="wrap fade-in">' . $inner . '</main></div></div>' . $tabs;
    } else $body = '<main class="wrap fade-in" style="max-width:460px;padding-top:9vh">' . $inner . '</main>';
    echo ui_head($title, css3()) . '<body>' . $body . '</body></html>';
    exit;
}
function ph3(string $eye, string $title, string $sub = '', string $right = ''): string {
    return '<div class="ph"><div><div class="eyebrow">' . e($eye) . '</div><h1>' . $title . '</h1>' . ($sub !== '' ? '<div class="muted" style="margin-top:4px">' . $sub . '</div>' : '') . '</div>' . $right . '</div>';
}
const ST = ['draft' => ['Needs pay', C_AMBER], 'open' => ['Offered', C_BLUE], 'assigned' => ['Booked', C_GREEN], 'in_progress' => ['In progress', C_BLUE], 'submitted' => ['Check photos', C_AMBER],
    'approved' => ['To pay', C_RED], 'paid' => ['Paid', C_GREY], 'paused' => ['On hold', C_AMBER], 'cancelled' => ['Cancelled', C_GREY]];
function pill3(string $s): string { [$t, $c] = ST[$s] ?? [$s, C_GREY]; return ui_chip($t, ui_tone($c)); }

/* ---------- sign in: same password as the v1 admin page ---------- */
session_name('wo2_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => $self, 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
session_start();
$admin = is_file(wo_data('admin.json')) ? json_decode((string)file_get_contents(wo_data('admin.json')), true) : null;
if (!$admin) shell3('<div class="card p">Set your admin password on the v1 page first: <a href="/hooks/wo.php?admin">wo.php?admin</a></div>');
if (isset($_GET['logout'])) { $_SESSION = []; session_destroy(); header('Location: ' . $u); exit; }
if (empty($_SESSION['ok'])) {
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pw'])) {
        $fails = wo_data('login_fails.json'); $fl = is_file($fails) ? json_decode((string)file_get_contents($fails), true) : ['n' => 0, 't' => 0];
        if (($fl['n'] ?? 0) >= 5 && time() - ($fl['t'] ?? 0) < 900) $err = 'Too many tries. Wait 15 minutes.';
        elseif (password_verify((string)$_POST['pw'], $admin['hash'])) { @unlink($fails); session_regenerate_id(true); $_SESSION['ok'] = 1; header('Location: ' . $u . (isset($_GET['job']) ? '&job=' . rawurlencode((string)$_GET['job']) : '')); exit; }
        else { sleep(2); file_put_contents($fails, json_encode(['n' => ($fl['n'] ?? 0) + 1, 't' => time()])); $err = 'Wrong password.'; }
    }
    shell3('<section class="hero" style="text-align:center;padding:30px 24px"><img src="' . UI_BRAND_PATH . 'icon-192.png" alt="" width="72" height="72" style="display:inline-block;border-radius:20px;box-shadow:0 10px 30px -10px rgba(0,0,0,.6);border:1px solid rgba(255,255,255,.12)"><h1 style="margin-top:14px">eStreet Ops</h1><div class="sub">Work orders, partners and payouts</div></section>'
        . ui_card('shield', 'Sign in', 'Same password as your current work-orders admin page.', ($err ? '<div class="flash err">' . ui_i('alert', 18) . '<div>' . e($err) . '</div></div>' : '') . '<form method="post"><input type="password" name="pw" placeholder="Password" autocomplete="current-password" autofocus><button class="k" style="width:100%">Sign in</button></form>', 'c-ink'), 'Sign in · eStreet! Ops');
}
function csrf3(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function hid(array $kv): string { $h = '<input type="hidden" name="csrf" value="' . csrf3() . '">'; foreach ($kv as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">'; return $h; }
function go(string $to, string $flash): never { $_SESSION['flash'] = $flash; header('Location: ' . $to); exit; }

/* ---------- owner/admin read-only view as coordinator ---------- */
if (isset($_GET['view_as'])) {
    header('Cache-Control: no-store, private');
    if (($_SERVER['REQUEST_METHOD']??'GET') !== 'GET') {http_response_code(405);exit('Coordinator preview is read-only.');}
    try {
        $d=t2_read();
        $email=co2_preview_account($d,$_GET['view_as']);
        if ($email===null) {http_response_code(404);exit('Coordinator unavailable.');}
        $co2AdminPreview=['email'=>$email,'name'=>$d['accounts'][$email]['name']??'Coordinator',
          'base'=>$u.'&view_as='.hash('sha256',$email),'exit'=>$u.'&tab=tasks'];
        require dirname(__DIR__).'/coordination/index.php';
        exit;
    } catch (Throwable $err) {http_response_code(503);exit('Coordinator preview temporarily unavailable.');}
}

/* ---------- images for admin ---------- */
if (isset($_GET['img'], $_GET['job'])) img_send(j2_dir((string)$_GET['job']) . '/' . basename((string)$_GET['img']));
if (isset($_GET['eximg']) && function_exists('ex_all')) { $x = ex_all()[(string)$_GET['eximg']] ?? null; if ($x && $x['receipt'] !== '') img_send(ex_dir() . '/' . basename($x['receipt'])); http_response_code(404); exit; }
if (isset($_GET['apimg'], $_GET['f'])) img_send(pf_photo_dir((string)$_GET['apimg']) . '/' . basename((string)$_GET['f']));
if (isset($_GET['csprev'])) { $c = cs_db()[(string)$_GET['csprev']] ?? null; if (!$c) { http_response_code(404); exit('No case study.'); }
    header('Content-Type: text/html; charset=utf-8');
    echo str_replace('<body>', '<body><div style="background:#FEF3C7;color:#92400E;padding:10px 16px;font:600 14px sans-serif;text-align:center">Preview only. Not public until you click Publish.</div>', cs_html($c, ($_GET['l'] ?? '') === 'ja' ? 'ja' : 'en', $u . '&job=' . rawurlencode($c['code']) . '&img=')); exit; }

/* ---------- actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(csrf3(), (string)($_POST['csrf'] ?? ''))) shell3('<div class="card p">Session expired. <a href="' . e($u) . '">Reload</a></div>');
    $act = (string)($_POST['act'] ?? ''); $code = (string)($_POST['code'] ?? ''); $note = trim(mb_substr((string)($_POST['note'] ?? ''), 0, 800));
    $back = $u . '&job=' . rawurlencode($code);

    if ($act === 'support_save') {
        header('Cache-Control: no-store');
        $result = s2_save((string)($_POST['line_call_url'] ?? ''), (string)($_POST['hours'] ?? ''), ($_POST['confirmed'] ?? '') === '1', (string)($_POST['operator'] ?? ''));
        go($u . '&tab=support', $result);
    }
    if (str_starts_with($act, 'task_')) {
        header('Cache-Control: no-store');
        $email = t2_email($_POST['email'] ?? '');
        try {
            $r = match ($act) {
                'task_dispatch_save' => t2_dispatch_save($_POST),
                'task_account_create' => t2_add_account($email, t2_text($_POST['name'] ?? '', 120), t2_text($_POST['role'] ?? 'task', 20)),
                'task_account_toggle' => t2_toggle_account($email, ($_POST['active'] ?? '') === '1'),
                'task_admin_save' => t2_admin_save($_POST),
                'task_admin_status' => t2_admin_status(t2_text($_POST['id'] ?? '', 32), t2_text($_POST['rev'] ?? '', 20), t2_text($_POST['status'] ?? '', 20)),
                default => 'Unknown task action.',
            };
        } catch (Throwable $err) { $r = 'Tasks could not be saved. Please try again.'; }
        go($u . '&tab=tasks', $r);
    }

    if (function_exists('pe_admin_act') && ($r = pe_admin_act($act)) !== null) go($u . '&tab=partners', $r);
    if (function_exists('av_admin_act') && ($r = av_admin_act($act)) !== null) go($u . '&tab=schedule', $r);
    if (function_exists('adj_admin_act') && ($r = adj_admin_act($act, $code)) !== null) go($back, $r);
    if ($act === 'ex_add') {
        $amt = (int)($_POST['amount'] ?? 0); $what = trim(mb_substr((string)($_POST['what'] ?? ''), 0, 200)); $cat = isset(EX_CATS[$_POST['cat'] ?? '']) ? (string)$_POST['cat'] : 'other';
        if ($amt <= 0 || $what === '') go($u . '&tab=expenses', 'Enter what it was for and the amount.');
        $up = $_FILES['receipt'] ?? null; $tmp = ($up && ($up['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file($up['tmp_name'])) ? $up['tmp_name'] : '';
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['day'] ?? '')) ? (string)$_POST['day'] : w2_now()->format('Y-m-d');
        $id = ex_add(['kind' => $cat === 'platform' ? 'platform' : 'own', 'cat' => $cat, 'platform' => trim(mb_substr((string)($_POST['platform'] ?? ''), 0, 40)), 'who' => trim(mb_substr((string)($_POST['who'] ?? ''), 0, 80)), 'what' => $what, 'amount' => $amt, 'day' => $day,
            'job' => trim(mb_substr((string)($_POST['job'] ?? ''), 0, 40)), 'link' => filter_var((string)($_POST['link'] ?? ''), FILTER_VALIDATE_URL) ? (string)$_POST['link'] : '', 'status' => 'paid', 'by' => 'jake'], $tmp);
        go($u . '&tab=expenses', $id === '' ? 'That receipt photo could not be read. Try a JPG or PNG.' : 'Added ' . yen($amt) . '.');
    }
    if ($act === 'ex_decide') {
        $x = ex_all()[(string)($_POST['id'] ?? '')] ?? null; $d = (string)($_POST['decision'] ?? '');
        if (!$x || $x['kind'] !== 'claim') go($u . '&tab=expenses', 'Not found.');
        $to = ['approve' => 'approved', 'reject' => 'rejected', 'reimbursed' => 'reimbursed'][$d] ?? '';
        if ($to === '' || ($to === 'reimbursed' && $x['status'] !== 'approved') || ($to !== 'reimbursed' && $x['status'] !== 'pending')) go($u . '&tab=expenses', 'Nothing changed.');
        ex_set($x['id'], ['status' => $to, 'note' => $d === 'reject' ? $note : $x['note']]);
        go($u . '&tab=expenses', ['approved' => 'Approved. It now shows under To pay back.', 'rejected' => 'Not approved.', 'reimbursed' => 'Marked paid back.'][$to]);
    }

    // A paid Stripe invoice from before the automatic link existed: add it as a draft by hand (no emails sent).
    if ($act === 'import_invoice') {
        $inv = json_decode((string)($_POST['inv'] ?? ''), true);
        if (!is_array($inv) || !preg_match('/^in_[A-Za-z0-9]+$/', (string)($inv['id'] ?? '')) || ($inv['status'] ?? '') !== 'paid') go($u, 'That is not a paid Stripe invoice.');
        if ($have = j2_by_invoice($inv['id'])) go($u . '&job=' . rawurlencode($have['code']), 'Already added as ' . $have['code'] . '.');
        $job = j2_from_invoice($inv);
        j2_note($job, 'Added from paid invoice ' . $job['invoice_number'] . ' (paid before the automatic link)');
        j2_save($job);
        go($u . '&job=' . rawurlencode($job['code']), 'Added ' . $job['code'] . ' from invoice ' . $job['invoice_number'] . '. Set the pay when ready.');
    }

    if ($act === 'save' || $act === 'save_send') {
        $before = j2_load($code); if (!$before) go($u, 'Project not found.');
        $pay = trim((string)($_POST['pay'] ?? '')) === '' ? null : max(0, (int)$_POST['pay']);
        $pm = isset(PAY_METHODS[$_POST['pay_method'] ?? '']) ? (string)$_POST['pay_method'] : null;
        if ($act === 'save_send' && !$pay) go($back, 'Set the pay before sending.');
        if (!p2_active() && $act === 'save_send') go($back, 'No active partners to send to.');
        $res = j2_locked($code, function (&$j) use ($pay, $act, $note, $pm) {
            $was = [$j['day'], $j['time'], $j['where'], $j['room'] ?? '', $j['station'] ?? '', $j['walk'] ?? '', $j['access'] ?? '', $j['property'] ?? '', $j['duration'] ?? '', $j['bring'] ?? '', $j['det_en'] ?? '', $j['det_ja'] ?? '', $j['pay'], json_encode($j['travel']), json_encode(array_column($j['checklist'], 'en')), $j['pay_method'] ?? 'bank_transfer'];
            foreach (['name', 'where', 'time', 'partner_note', 'room', 'station', 'walk', 'access', 'property', 'duration', 'bring', 'det_en', 'det_ja'] as $k) $j[$k] = trim(mb_substr((string)($_POST[$k] ?? ($j[$k] ?? '')), 0, 1500));
            $j['walk'] = preg_replace('/\D/', '', $j['walk']);
            if (isset($_POST['cust_phone'])) $j['cust_phone'] = trim(mb_substr((string)$_POST['cust_phone'], 0, 30));
            if (isset($_POST['cust_email'])) { $ce = strtolower(trim((string)$_POST['cust_email'])); $j['cust_email'] = ($ce === '' || c2_email_ok($ce)) ? $ce : ($j['cust_email'] ?? ''); }
            $d = (string)($_POST['day'] ?? ''); if ($d === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) $j['day'] = $d;
            if (isset(w2_cfg()['businesses'][$_POST['business'] ?? ''])) $j['business'] = $_POST['business'];
            if (isset(w2_cfg()['types'][$_POST['type'] ?? ''])) $j['type'] = $_POST['type'];
            if (isset(PF_ENG[$_POST['eng'] ?? ''])) $j['eng'] = $_POST['eng'];
            $j['pay'] = $pay;
            $j['pay_method'] = $pm ?? ($j['pay_method'] ?? 'bank_transfer');
            $mode = in_array($_POST['travel_mode'] ?? '', ['none', 'fixed', 'actual'], true) ? $_POST['travel_mode'] : 'none';
            $j['travel'] = ['mode' => $mode, 'amount' => $mode === 'fixed' ? max(0, (int)($_POST['travel_amount'] ?? 0)) : 0];
            $lines = preg_split('/\r?\n/', (string)($_POST['checklist'] ?? ''));
            $keep = []; foreach ($j['checklist'] as $t) $keep[$t['en'] . ($t['ja'] !== '' ? ' / ' . $t['ja'] : '')] = $t;
            $new = [];
            foreach (j2_checklist($lines) as $t) { $k = $t['en'] . ($t['ja'] !== '' ? ' / ' . $t['ja'] : ''); $new[] = $keep[$k] ?? $t; }
            $j['checklist'] = $new;
            $now = [$j['day'], $j['time'], $j['where'], $j['room'], $j['station'], $j['walk'], $j['access'], $j['property'], $j['duration'], $j['bring'], $j['det_en'], $j['det_ja'], $j['pay'], json_encode($j['travel']), json_encode(array_column($j['checklist'], 'en')), $j['pay_method']];
            $changed = $was !== $now;
            // Imported jobs that were already booked: the partner gets the written terms once the pay is set.
            if ($was[12] === null && $j['pay'] && $j['assigned'] && in_array($j['status'], ['assigned', 'in_progress', 'paused'], true)) { j2_note($j, 'Pay set to ¥' . $j['pay'] . '; terms sent to ' . p2_name($j['assigned'])); return 'confirm'; }
            if ($act === 'save_send' && $j['status'] === 'draft') { $j['status'] = 'open'; $j['offered_at'] = date('c'); j2_note($j, 'Pay set to ¥' . $j['pay'] . ' and sent to partners'); return 'sent'; }
            if ($changed) { j2_note($j, 'Details changed' . ($note ? " — $note" : '')); return in_array($j['status'], ['open', 'assigned', 'in_progress', 'paused'], true) ? 'notify' : 'saved'; }
            return 'saved';
        });
        $j = j2_load($code);
        if ($res === 'sent') {
            if (!j2_to_offer($j)) { j2_locked($j['code'], function (&$x) { $x['status'] = 'draft'; $x['offered_at'] = null; j2_note($x, 'Not sent: no partner fits'); return 'x'; }); go($back, 'Saved, but not sent: no partner fits this project (area, notice, day or price). See "Who gets this offer" on the project.'); }
            foreach (j2_to_offer($j) as $p) j2_email($j, 'offer', $p);
            $cm = '';
            if (!empty($_POST['notify_customer']) && !c2_sent($j, 'booked')) { $r = c2_send($j['code'], 'booked', true); $cm = $r === '' ? ' Booking confirmation emailed to the customer.' : " Customer not emailed: $r"; }
            go($back, 'Sent to ' . implode(', ', array_map('p2_name', j2_to_offer($j))) . '.' . $cm);
        }
        if ($res === 'confirm') { j2_email($j, 'confirmed', $j['assigned']); go($back, 'Saved. ' . p2_name($j['assigned']) . ' was sent the project with its pay and terms.'); }
        if ($res === 'notify') { j2_broadcast($j, 'update', $note); go($back, 'Saved and sent the change to ' . ($j['assigned'] ? p2_name($j['assigned']) : 'partners') . '.'); }
        go($back, 'Saved.');
    }
    if (in_array($act, ['pause', 'resume', 'cancel', 'reopen', 'dismiss'], true)) {
        $j0 = j2_load($code); $prev = $j0['assigned'] ?? null;
        $r = j2_locked($code, function (&$j) use ($act, $note) {
            switch ($act) {
                case 'pause': if (!in_array($j['status'], ['open', 'assigned'], true)) return 'skip'; $j['pre_pause'] = $j['status']; $j['status'] = 'paused'; break;
                case 'resume': if ($j['status'] !== 'paused') return 'skip'; $j['status'] = $j['pre_pause'] ?? ($j['assigned'] ? 'assigned' : 'open'); break;
                case 'cancel': case 'dismiss': if (in_array($j['status'], ['paid', 'cancelled'], true)) return 'skip'; $j['status'] = 'cancelled'; break;
                case 'reopen': if (!in_array($j['status'], ['assigned', 'open', 'paused'], true)) return 'skip'; $j['assigned'] = null; $j['accepted_at'] = null; $j['status'] = 'open'; break;
            }
            j2_note($j, ucfirst($act) . ($note ? " — $note" : '')); return $act;
        });
        $j = j2_load($code);
        if ($r === 'skip') go($back, 'Nothing changed.');
        if ($r === 'dismiss') go($u, 'Removed from the list.');
        if ($r === 'reopen') { try { if (function_exists('bc_customer_sync')) bc_customer_sync($code); } catch (Throwable $e) { w2_log('staffing update pending: ' . $code); } if ($prev) j2_email($j, 'released', $prev, $note); foreach (j2_to_offer($j) as $p) if ($p !== $prev) j2_email($j, 'offer', $p); go($back, 'Re-offered to partners.'); }
        if ($j0['status'] !== 'draft') { if ($r === 'cancel' && $prev) j2_email($j, 'cancelled', $prev, $note); elseif ($r !== 'cancel') j2_broadcast($j, $r === 'pause' ? 'paused' : 'resumed', $note); elseif (!$prev) foreach (j2_to_offer($j) as $p) j2_email($j, 'cancelled', $p, $note); }
        go($back, 'Done and sent.');
    }
    // A job that was already done outside the app (e.g. before the new system): record who did it, start the payout clock, send nothing.
    // Admin override of the payout date on an approved project (e.g. pay a batch on a chosen day).
    if ($act === 'set_due') {
        $d = (string)($_POST['due'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4))) go($back, 'Pick a valid date.');
        $r = j2_locked($code, function (&$j) use ($d) { if ($j['status'] !== 'approved') return 'skip'; $j['pay_due'] = $d; j2_note($j, 'Pay date set to ' . $d . ' by admin'); return 'ok'; });
        go($back, $r === 'ok' ? 'Pay date is now ' . $d . '. No emails were sent.' : 'Only approved projects waiting for payment can change pay date.');
    }
    // Admin says this project counts as approved even though it has no photos (so partners see "Approved", not "Recorded as done").
    if ($act === 'approve_override') {
        $r = j2_locked($code, function (&$j) { if ($j['status'] !== 'approved' && $j['status'] !== 'paid') return 'skip'; $j['approved_override'] = true; j2_note($j, 'Marked as approved by admin (no photos needed)'); return 'ok'; });
        go($back, $r === 'ok' ? 'Shown to the partner as approved. No emails were sent.' : 'Only approved projects can be overridden.');
    }
    if ($act === 'record_done') {
        $who = strtolower((string)($_POST['partner'] ?? ''));
        if (!p2_get($who)) go($back, 'Choose who did the project.');
        $r = j2_locked($code, function (&$j) use ($who, $note) {
            if (!in_array($j['status'], ['draft', 'open', 'assigned', 'in_progress', 'paused'], true)) return 'skip';
            if (!$j['pay']) return 'nopay';
            $j['assigned'] = $who; $j['accepted_at'] = $j['accepted_at'] ?? date('c');
            $j['status'] = 'approved'; $j['approved_at'] = date('c'); $j['pay_due'] = j2_due_from_approval($j, w2_now());
            j2_note($j, 'Recorded as done by ' . p2_name($who) . ' (finished outside the app), pay due ' . $j['pay_due'] . ($note ? " — $note" : ''));
            return 'ok';
        });
        if ($r === 'nopay') go($back, 'Set the pay and press Save first.');
        if ($r === 'ok') { $j = j2_load($code); go($back, 'Recorded as done by ' . p2_name($who) . '. Pay ' . yen(j2_total($j)) . ' by ' . $j['pay_due'] . '. No emails were sent.'); }
        go($back, 'Nothing changed.');
    }
    // Team jobs: how many people, and who (each with their own pay). No emails are sent from here.
    if (in_array($act, ['crew_head', 'crew_add', 'crew_edit', 'crew_del', 'crew_paid'], true)) {
        $r = j2_locked($code, function (&$j) use ($act) {
            $j['crew'] = array_values($j['crew'] ?? []);
            $find = function (string $id) use (&$j) { foreach ($j['crew'] as $i => $c) if ($c['id'] === $id) return $i; return null; };
            switch ($act) {
                case 'crew_head': $j['headcount'] = max(1, min(50, (int)($_POST['headcount'] ?? 1))); j2_note($j, 'Team size set to ' . $j['headcount']); return 'Team size saved.';
                case 'crew_add':
                    $name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 80)); if ($name === '') return 'Enter a name.';
                    $c = ['id' => bin2hex(random_bytes(4)), 'name' => $name, 'email' => strtolower(trim(mb_substr((string)($_POST['email'] ?? ''), 0, 120))), 'phone' => trim(mb_substr((string)($_POST['phone'] ?? ''), 0, 30)),
                          'source' => trim(mb_substr((string)($_POST['source'] ?? ''), 0, 120)), 'pay' => trim((string)($_POST['pay'] ?? '')) === '' ? null : max(0, (int)$_POST['pay']),
                          'via' => ($_POST['via'] ?? '') === 'direct' ? 'direct' : 'lead', 'pay_method' => isset(PAY_METHODS[$_POST['pay_method'] ?? '']) ? $_POST['pay_method'] : 'bank_transfer', 'paid_on' => null, 'added' => date('c'), 'by' => 'admin'];
                    $j['crew'][] = $c; if (count($j['crew']) + 1 > j2_headcount($j)) $j['headcount'] = count($j['crew']) + 1;
                    j2_note($j, 'Team member added: ' . $name . ($c['pay'] !== null ? ' (' . yen($c['pay']) . ', ' . ($c['via'] === 'direct' ? 'paid directly' : 'via lead') . ')' : '')); return 'Added ' . $name . '.';
                case 'crew_edit':
                    $i = $find((string)($_POST['cid'] ?? '')); if ($i === null) return 'Not found.';
                    if (!empty($j['crew'][$i]['paid_on'])) return 'Already paid, so the amount is locked.';
                    $j['crew'][$i]['pay'] = trim((string)($_POST['pay'] ?? '')) === '' ? null : max(0, (int)$_POST['pay']);
                    $j['crew'][$i]['via'] = ($_POST['via'] ?? '') === 'direct' ? 'direct' : 'lead';
                    foreach (['source', 'phone', 'email'] as $k) if (isset($_POST[$k])) $j['crew'][$i][$k] = trim(mb_substr((string)$_POST[$k], 0, 120));
                    j2_note($j, 'Team pay changed: ' . $j['crew'][$i]['name'] . ' ' . yen((int)$j['crew'][$i]['pay']) . ' (' . ($j['crew'][$i]['via'] === 'direct' ? 'paid directly' : 'via lead') . ')'); return 'Saved.';
                case 'crew_del':
                    $i = $find((string)($_POST['cid'] ?? '')); if ($i === null) return 'Not found.';
                    if (!empty($j['crew'][$i]['paid_on'])) return 'Already paid, so it cannot be removed.';
                    j2_note($j, 'Team member removed: ' . $j['crew'][$i]['name']); array_splice($j['crew'], $i, 1); return 'Removed.';
                case 'crew_paid':
                    $i = $find((string)($_POST['cid'] ?? '')); if ($i === null) return 'Not found.';
                    $d = (string)($_POST['paid_on'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return 'Enter the date you paid.';
                    $j['crew'][$i]['paid_on'] = $d; if (isset(PAY_METHODS[$_POST['method'] ?? ''])) $j['crew'][$i]['pay_method'] = $_POST['method'];
                    j2_note($j, 'Paid ' . $j['crew'][$i]['name'] . ' ' . yen((int)$j['crew'][$i]['pay']) . " on $d"); return 'Marked ' . $j['crew'][$i]['name'] . ' as paid.';
            }
            return 'Nothing changed.';
        });
        go($_POST['back'] ?? $back, (string)$r);
    }
    if ($act === 'approve' || $act === 'changes') {
        $r = j2_locked($code, function (&$j) use ($act, $note) {
            if ($j['status'] !== 'submitted') return 'skip';
            foreach ($j['expenses'] as $x) if ($x['status'] === 'pending' && $act === 'approve') return 'expenses';
            if ($act === 'approve') { $now = w2_now(); $j['status'] = 'approved'; $j['approved_at'] = date('c'); $j['pay_due'] = j2_due_from_approval($j, $now); j2_note($j, 'Approved, pay due ' . $j['pay_due']); }
            else { $j['status'] = 'in_progress'; j2_note($j, 'Asked for more photos' . ($note ? " — $note" : '')); }
            return $act;
        });
        $j = j2_load($code);
        if ($r === 'expenses') go($back, 'Approve or reject the pending expenses first, so the total is final.');
        if ($r === 'approve') { go($back, 'Approved. Pay ' . yen(j2_total($j)) . ' by ' . $j['pay_due'] . '.'); }
        if ($r === 'changes') { j2_email($j, 'changes', $j['assigned'], $note); go($back, 'Sent back for more photos.'); }
        go($back, 'Nothing changed.');
    }
    if ($act === 'expense') {
        $xid = (string)($_POST['xid'] ?? ''); $ok = ($_POST['decision'] ?? '') === 'approved' ? 'approved' : 'rejected';
        j2_locked($code, function (&$j) use ($xid, $ok, $note) { foreach ($j['expenses'] as &$x) if ($x['id'] === $xid) { $x['status'] = $ok; $x['note'] = $note; j2_note($j, "Expense {$x['what']} ¥{$x['amount']} $ok"); } });
        go($back, 'Expense ' . $ok . '.');
    }
    // Jake adds an expense he has already agreed (e.g. supplies bought for the job). Approved straight away, no emails.
    if ($act === 'expense_add') {
        $what = trim(mb_substr((string)($_POST['what'] ?? ''), 0, 80)) ?: 'Supplies'; $amt = max(0, (int)($_POST['amount'] ?? 0));
        if ($amt < 1) go($back, 'Enter the amount.');
        j2_locked($code, function (&$j) use ($what, $amt) { $j['expenses'][] = ['id' => bin2hex(random_bytes(4)), 'what' => $what, 'amount' => $amt, 'receipt' => '', 'status' => 'approved', 'at' => date('c'), 'note' => 'Added by eStreet']; j2_note($j, "Expense added: $what ¥$amt"); });
        go($back, 'Added ' . $what . ' ' . yen($amt) . '. It is included in the partner total.');
    }
    if ($act === 'cust_send') {
        $kind = in_array($_POST['kind'] ?? '', ['booked', 'reminder', 'report', 'review'], true) ? (string)$_POST['kind'] : '';
        $r = $kind === '' ? 'Unknown email.' : c2_send($code, $kind);
        if ($r === '' && $kind === 'report' && cs_draft($code) === '' && isset(cs_db()[$code])) go($back, 'Photo report emailed to the customer. A case study draft is ready: check it in the Case study box and publish it.');
        go($back, $r === '' ? ['booked' => 'Booking confirmation', 'reminder' => 'Reminder', 'report' => 'Photo report', 'review' => 'Review request'][$kind] . ' emailed to the customer.' : $r);
    }
    if (in_array($act, ['cs_make', 'cs_save', 'cs_pub', 'cs_unpub'], true)) {
        if ($act === 'cs_make') { $r = cs_draft($code, true); go($back, $r === '' ? 'Case study draft made.' : $r); }
        if ($act === 'cs_unpub') { $r = cs_unpublish($code); go($back, $r === '' ? 'Case study taken down.' : $r); }
        $d = cs_db();
        if (isset($d[$code])) {
            foreach (['title_en' => 140, 'title_ja' => 140, 'intro_en' => 800, 'intro_ja' => 800] as $k => $n) { $v = trim(mb_substr((string)($_POST[$k] ?? ''), 0, $n)); if ($v !== '') $d[$code][$k] = $v; }
            $keep = array_map('intval', (array)($_POST['keep'] ?? [])); $d[$code]['skip'] = array_values(array_diff(array_keys($d[$code]['pairs']), $keep)); $d[$code]['updated'] = date('c'); cs_save($d);
        }
        if ($act === 'cs_save') go($back, 'Case study saved.' . ((cs_db()[$code]['status'] ?? '') === 'published' ? ' Click Publish again to update the live page.' : ''));
        $r = cs_publish($code); $c = cs_db()[$code] ?? ['slug' => ''];
        go($back, $r === '' ? 'Case study published: estreet.jp/cleaning/en/case-studies/' . $c['slug'] . '/' : $r);
    }
    if ($act === 'issue_done') {
        $xid = (string)($_POST['xid'] ?? '');
        j2_locked($code, function (&$j) use ($xid) { foreach ($j['issues'] as &$x) if ($x['id'] === $xid && !$x['resolved']) { $x['resolved'] = true; j2_note($j, 'Problem marked resolved: ' . (ISSUE_KINDS[$x['kind']][0] ?? $x['kind'])); } });
        go($back, 'Marked resolved.');
    }
    if ($act === 'paid') {
        $d = (string)($_POST['paid_on'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) go($back, 'Enter the date you paid.');
        $m = isset(PAY_METHODS[$_POST['method'] ?? '']) ? (string)$_POST['method'] : null;
        $r = j2_locked($code, function (&$j) use ($d, $m) { if ($j['status'] !== 'approved') return 'skip'; $j['status'] = 'paid'; $j['paid_on'] = $d; $j['paid_method'] = $m ?? pay_method($j); $j['paid_ref'] = trim((string)($_POST['ref'] ?? '')); j2_note($j, 'Paid by ' . strtolower(PAY_METHODS[$j['paid_method']][0]) . " on $d"); return 'ok'; });
        $j = j2_load($code);
        if ($r === 'ok') { j2_email($j, 'paid', $j['assigned']); go($_POST['back'] ?? $back, 'Marked paid and ' . p2_name($j['assigned']) . ' was told.'); }
        go($back, 'Nothing changed.');
    }
    if ($act === 'bank') {
        $em = strtolower((string)($_POST['email'] ?? '')); $ok = ($_POST['decision'] ?? '') === 'approve';
        p2_update($em, function (&$p) use ($ok) { if ($ok && !empty($p['bank_pending'])) { $p['bank'] = $p['bank_pending']; $p['bank_set_at'] = date('c'); } unset($p['bank_pending'], $p['bank_pending_at']); });
        w2_log(($ok ? 'approved' : 'rejected') . " bank details for $em");
        go($u . '&tab=partners', $ok ? 'Bank details approved.' : 'Bank details rejected.');
    }
    if ($act === 'partner_add') {
        $em = strtolower(trim((string)($_POST['email'] ?? ''))); $name = trim((string)($_POST['name'] ?? ''));
        if (!filter_var($em, FILTER_VALIDATE_EMAIL) || $name === '') go($u . '&tab=partners', 'Enter a name and email.');
        p2_update($em, function (&$p) use ($name) { $p['name'] = $name; $p['added'] = true; $p['active'] = true; });
        go($u . '&tab=partners', "$name added. They can sign in to the portal with $em.");
    }
    if ($act === 'rf_paid') { $tot = rf_mark_paid((string)($_POST['code'] ?? ''), (string)($_POST['method'] ?? ''), trim((string)($_POST['ref'] ?? ''))); go($u . '&tab=refer', $tot ? 'Marked ' . yen($tot) . ' as paid. They were emailed.' : 'Nothing to mark.'); }
    if ($act === 'rf_amt') {
        $d = rf_db(); $k = (string)($_POST['job'] ?? ''); $a = (int)preg_replace('/\D/', '', (string)($_POST['amount'] ?? ''));
        if (isset($d['rewards'][$k]) && in_array($d['rewards'][$k]['status'], ['pending', 'ready'], true) && $a > 0 && $a <= (int)$d['rewards'][$k]['paid']) {
            $old = $d['rewards'][$k]['amount']; $d['rewards'][$k]['amount'] = $a; $d['rewards'][$k]['adjusted'] = ['from' => $old, 'at' => date('c'), 'note' => trim(mb_substr((string)($_POST['note'] ?? ''), 0, 200))]; rf_save($d);
            go($u . '&tab=refer', 'Reward for ' . $k . ' changed from ' . yen($old) . ' to ' . yen($a) . '.');
        }
        go($u . '&tab=refer', 'Not changed. The amount must be more than ¥0 and no more than what the customer paid, and the reward must not be paid or cancelled yet.');
    }
    if ($act === 'rf_void') { $d = rf_db(); $k = (string)($_POST['job'] ?? ''); if (isset($d['rewards'][$k]) && in_array($d['rewards'][$k]['status'], ['pending', 'ready'], true)) { $d['rewards'][$k]['status'] = 'void'; rf_save($d); } go($u . '&tab=refer', 'Reward cancelled.'); }
    if ($act === 'rf_intro') {
        $d = rf_db(); $k = (string)($_POST['id'] ?? ''); $st = (string)($_POST['status'] ?? '');
        if (isset($d['intros'][$k]) && isset(RF_ISTAT[$st])) {
            $was = $d['intros'][$k]['status']; $d['intros'][$k]['status'] = $st; $d['intros'][$k]['note'] = trim(mb_substr((string)($_POST['note'] ?? ''), 0, 500)); $d['intros'][$k]['updated'] = date('c'); rf_save($d);
            $i = $d['intros'][$k]; $r = $d['refs'][$i['code']] ?? null;
            if ($r && $was !== $st && $st !== 'new') {
                $ja = ($r['lang'] ?? '') === 'ja'; $lab = RF_ISTAT[$st][$ja ? 1 : 0];
                $html = m_simple($ja ? 'ご紹介の進み具合' : 'An update on your introduction', ($ja ? '<b>' . e($i['name']) . '</b>様のご紹介：<b>' . e($lab) . '</b>。ご紹介ありがとうございます。' : 'Your introduction of <b>' . e($i['name']) . '</b>: <b>' . e($lab) . '</b>. Thank you for the introduction.') . '<br><br>' . m_btn('https://estreet.jp/refer/', $ja ? 'ダッシュボード &#8594;' : 'Your dashboard &#8594;', 'green'));
                w2_mail($r['email'], $ja ? 'ご紹介の進み具合' : 'An update on your introduction', $html, $i['name'] . ': ' . $lab . "\nhttps://estreet.jp/refer/", [], '', 'eStreet!');
            }
        }
        go($u . '&tab=refer', 'Introduction updated. The referrer was told.');
    }
    if ($act === 'rf_bind') {
        $d = rf_db(); $cust = strtolower(trim((string)($_POST['cust'] ?? ''))); $by = trim((string)($_POST['by'] ?? ''));
        $code = isset($d['refs'][strtoupper($by)]) ? strtoupper($by) : rf_by_email($d, $by);
        if (!$code) go($u . '&tab=refer', 'No referrer with that email or code. Ask them to join at estreet.jp/refer/ first.');
        if (!filter_var($cust, FILTER_VALIDATE_EMAIL) || isset($d['bind'][$cust]) || $d['refs'][$code]['email'] === $cust) go($u . '&tab=refer', 'Not linked: the email is not valid, the customer is already linked, or it is the referrer themself.');
        $jc = strtoupper(trim((string)($_POST['job'] ?? ''))); $jj = $jc !== '' ? j2_load($jc) : null;
        $d['bind'][$cust] = ['code' => $code, 'at' => $jj ? date('c', rf_job_time($jj)) : date('c'), 'job' => $jj['code'] ?? '', 'how' => 'manual']; rf_save($d); rf_sync(true);
        go($u . '&tab=refer', 'Linked ' . $cust . ' to ' . ($d['refs'][$code]['name'] ?: $d['refs'][$code]['email']) . '.');
    }
    if ($act === 'pf_approve' || $act === 'pf_decline') {
        $em = strtolower((string)($_POST['email'] ?? '')); $raw = w2_read('partners.json', [])[$em] ?? null;
        if (!$raw || ($raw['status'] ?? '') !== 'applied') go($u . '&tab=partners', 'That application was not found.');
        if ($act === 'pf_decline') { p2_update($em, function (&$p) { $p['status'] = 'declined'; $p['active'] = false; $p['decided_at'] = date('c'); }); go($u . '&tab=partners', 'Declined. No email was sent.'); }
        if (function_exists('rc_approve_block') && ($rb = rc_approve_block($raw)) !== '') go($u . '&tab=partners', $rb);
        $ok = array_values(array_intersect($raw['profile']['trades'] ?? [], (array)($_POST['trades_ok'] ?? [])));
        if (!$ok) go($u . '&tab=partners', 'Tick at least one kind of work to approve them for.');
        p2_update($em, function (&$p) use ($ok) { $p['status'] = 'approved'; $p['active'] = true; $p['trades_ok'] = $ok; $p['decided_at'] = date('c'); });
        pf_mail_approved($em, (string)($raw['profile']['contact'] ?? $raw['name'] ?? ''));
        go($u . '&tab=partners', p2_name($em) . ' approved and emailed a sign-in link. Offers that fit their areas and prices go to them from now on.');
    }
    if ($act === 'pf_trades') {
        $em = strtolower((string)($_POST['email'] ?? '')); $P0 = p2_get($em); if (!$P0 || empty($P0['profile'])) go($u . '&tab=partners', 'Not found.');
        $ok = array_values(array_intersect($P0['profile']['trades'] ?? [], (array)($_POST['trades_ok'] ?? [])));
        p2_update($em, function (&$p) use ($ok) { $p['trades_ok'] = $ok; });
        go($u . '&tab=partners', p2_name($em) . ' now gets offers for: ' . ($ok ? implode(', ', array_map(fn($t) => PF_TRADES[$t][0], $ok)) : 'nothing') . '.');
    }
    if ($act === 'partner_active') {
        $em = strtolower((string)($_POST['email'] ?? '')); $on = ($_POST['on'] ?? '') === '1';
        p2_update($em, function (&$p) use ($on) { $p['active'] = $on; });
        go($u . '&tab=partners', $on ? 'Partner will get new projects.' : 'Partner will not get new projects.');
    }
    if ($act === 'new_job' || $act === 'past_job') {
        $day = (string)($_POST['day'] ?? ''); if ($day !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) go($u . '&tab=add', 'Date is not valid.');
        $type = isset($C['types'][$_POST['type'] ?? '']) ? $_POST['type'] : 'OT';
        $j = array_merge(j2_blank(), ['type' => $type, 'day' => $day, 'time' => trim((string)($_POST['time'] ?? '')), 'where' => trim((string)($_POST['where'] ?? '')), 'name' => trim((string)($_POST['name'] ?? '')),
            'business' => isset($C['businesses'][$_POST['business'] ?? '']) ? $_POST['business'] : $C['default_business']]);
        $j['eng'] = isset(PF_ENG[$_POST['eng'] ?? '']) ? $_POST['eng'] : 'job';
        $j['code'] = j2_new_code($day, $type);
        $j['checklist'] = j2_checklist(preg_split('/\r?\n/', (string)($_POST['checklist'] ?? '')) ?: []);
        if (!$j['checklist']) $j['checklist'] = j2_tasks($type, [], '');
        if ($act === 'past_job') {
            $em = strtolower((string)($_POST['partner'] ?? '')); $paid = (string)($_POST['paid_on'] ?? '');
            if (!p2_get($em) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $paid) || $day === '') go($u . '&tab=add', 'Past projects need a partner, a project date and a paid date.');
            $j = array_merge($j, ['historical' => true, 'status' => 'paid', 'assigned' => $em, 'pay' => max(0, (int)($_POST['pay'] ?? 0)), 'paid_on' => $paid, 'pay_method' => isset(PAY_METHODS[$_POST['method'] ?? '']) ? (string)$_POST['method'] : 'bank_transfer', 'paid_method' => isset(PAY_METHODS[$_POST['method'] ?? '']) ? (string)$_POST['method'] : 'bank_transfer',
                'travel' => ['mode' => ((int)($_POST['travel_amount'] ?? 0)) > 0 ? 'fixed' : 'none', 'amount' => max(0, (int)($_POST['travel_amount'] ?? 0))], 'accepted_at' => $day . 'T00:00:00+09:00', 'approved_at' => $paid . 'T00:00:00+09:00', 'pay_due' => $paid]);
            if ((int)($_POST['expense'] ?? 0) > 0) $j['expenses'][] = ['id' => bin2hex(random_bytes(4)), 'what' => trim((string)($_POST['expense_what'] ?? 'Supplies')) ?: 'Supplies', 'amount' => (int)$_POST['expense'], 'receipt' => '', 'status' => 'approved', 'at' => date('c'), 'note' => 'Entered by admin'];
            j2_note($j, 'Past project entered by admin');
        } else j2_note($j, 'Created by admin');
        j2_save($j);
        go($u . '&job=' . rawurlencode($j['code']), "Created {$j['code']}." . ($act === 'new_job' ? ' Set the pay and send it.' : ''));
    }
    if ($act === 'import_v1') {
        $n = 0;
        foreach (job_list() as $v1) {
            if (j2_by_invoice($v1['id']) || in_array($v1['status'], ['cancelled'], true)) continue;
            $j = array_merge(j2_blank(), ['invoice_id' => $v1['id'], 'invoice_number' => $v1['number'], 'paid_at' => $v1['paid_at'], 'name' => $v1['name'], 'where' => $v1['where'], 'day' => $v1['day'], 'time' => $v1['time'],
                'items' => $v1['items'], 'det_en' => $v1['det_en'] ?? '', 'det_ja' => $v1['det_ja'] ?? '', 'flags' => $v1['flags'] ?? [], 'type' => j2_guess_type(implode(' ', $v1['items']) . ' ' . ($v1['memo_en'] ?? ''))]);
            $j['code'] = j2_new_code($j['day'], $j['type']);
            $j['checklist'] = j2_tasks($j['type'], $j['items'], $j['det_en']);
            $j['responses'] = $v1['responses'] ?? [];
            if ($v1['assigned'] && p2_get($v1['assigned'])) {
                $acc = array_values(array_filter($j['responses'], fn($r) => $r['email'] === $v1['assigned'] && $r['action'] === 'accept'));
                $j['assigned'] = $v1['assigned']; $j['accepted_at'] = $acc ? end($acc)['at'] : date('c');
                $j['status'] = $v1['status'] === 'done' ? 'submitted' : 'assigned';
            }
            $k = 0; foreach (job_photos($v1) as [$fn, $data]) { $nm = 'cust_' . (++$k) . '.jpg'; file_put_contents(j2_dir($j['code']) . "/$nm", $data); $j['cust_photos'][] = $nm; }
            j2_note($j, 'Imported from v1 (' . $v1['status'] . '). Set the pay.');
            j2_save($j); $n++;
        }
        go($u, "Imported $n job(s) from the current system. Each one needs its pay set.");
    }
    go($u, 'Unknown action.');
}

$flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
$tab = (string)($_GET['tab'] ?? 'jobs');
$nav = '';
$ADM_IN = true;
$fl = $flash ? '<div class="flash">' . ui_i('checkc', 20) . '<div>' . e($flash) . '</div></div>' : '';

if ($tab === 'support') {
    header('Cache-Control: no-store');
    shell3($fl . s2_admin_page($u . '&tab=support', csrf3()), 'Support · eStreet! Ops');
}
if ($tab === 'tasks') {
    header('Cache-Control: no-store');
    try { $page = t2_admin_page($u . '&tab=tasks', csrf3()); }
    catch (Throwable $err) { $page = '<div class="card p">Tasks are temporarily unavailable.</div>'; }
    shell3($fl . $page, 'Tasks · eStreet! Ops');
}

if (isset($_GET['sheet']) && ($sj = j2_load((string)$_GET['sheet']))) { echo project_sheet_page($sj); exit; }
/* ---------- one job ---------- */
if (isset($_GET['job']) && ($j = j2_load((string)$_GET['job']))) {
    $code = $j['code']; $img = fn($f) => $u . '&job=' . rawurlencode($code) . '&img=' . rawurlencode($f);
    $f = fn($act, $label, $cls, $extra = '', $confirm = '') => '<form method="post" style="display:inline-block"' . ($confirm ? ' onsubmit="return confirm(\'' . e($confirm) . '\')"' : '') . '>' . hid(['act' => $act, 'code' => $code]) . $extra . '<button class="' . $cls . '">' . $label . '</button></form>';
    $bopt = ''; foreach ($C['businesses'] as $k => $b) $bopt .= '<option value="' . e($k) . '"' . ($j['business'] === $k ? ' selected' : '') . '>' . e($b['en']) . '</option>';
    $topt = ''; foreach ($C['types'] as $k => $t) $topt .= '<option value="' . e($k) . '"' . ($j['type'] === $k ? ' selected' : '') . '>' . e("$k · {$t['en']}") . '</option>';
    $tm = $j['travel']['mode'] ?? 'none';
    $lines = implode("\n", array_map(fn($t) => $t['en'] . ($t['ja'] !== '' ? ' / ' . $t['ja'] : ''), $j['checklist']));
    $locked = in_array($j['status'], ['submitted', 'approved', 'paid'], true);
    $warn = '<div style="margin:0 0 12px"><a class="b w" href="' . e($u . '&sheet=' . rawurlencode($code)) . '" target="_blank">Project sheet: print or save as PDF · 案件書</a></div>';
    if (in_array('weekday', $j['flags'], true)) $warn .= '<div class="warn">The weekday on the invoice does not match the date. Check the day.</div>';
    if (in_array('address', $j['flags'], true) || $j['where'] === '') $warn .= '<div class="warn">Full address missing. Add it before sending.</div>';
    foreach ($j['flags'] as $fl2) if (str_starts_with($fl2, 'place:')) $warn .= '<div class="warn">The invoice text gives the place as “' . e(substr($fl2, 6)) . '”. The address below is from the customer’s Stripe record. Check they match.</div>';
    if (in_array('chlorine', $j['flags'], true)) $warn .= '<div class="warn">Customer asked for no chlorine products. Put it in the checklist or partner note.</div>';
    $form = '<form method="post">' . hid(['code' => $code]) . $warn . pf_admin_fit($j)
        . '<h3 class="sec first">Basics</h3><div class="grid"><div><div class="muted">Business (who gives the project)</div><select name="business">' . $bopt . '</select></div><div><div class="muted">Project type</div><select name="type">' . $topt . '</select></div>' . '<div><div class="muted">Engagement</div><select name="eng">' . implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . ($k === ($j['eng'] ?? 'job') ? ' selected' : '') . '>' . $l . '</option>', ['job', 'proj', 'ret'], ['Single project (dated)', 'Fixed-term project', 'Monthly retainer'])) . '</select></div>'
        . '<div><div class="muted">Date</div><input type="date" name="day" value="' . e($j['day']) . '"></div><div><div class="muted">Start time</div><input type="text" name="time" value="' . e($j['time']) . '" placeholder="10:00 or 12:00–17:00"></div></div>'
        . '<h3 class="sec">Customer and place</h3><div class="muted">Customer or client</div><input type="text" name="name" value="' . e($j['name']) . '"><div class="muted">Address (〒, ward, street; the booked partner sees this)</div><input type="text" name="where" value="' . e($j['where']) . '">'
        . '<div class="grid"><div><div class="muted">Building and room</div><input type="text" name="room" value="' . e($j['room'] ?? '') . '" placeholder="e.g. Imperial Otowa 504"></div><div><div class="muted">Nearest station</div><input type="text" name="station" value="' . e($j['station'] ?? '') . '" placeholder="e.g. Gokokuji Sta. (Yurakucho Line)"></div>'
        . '<div><div class="muted">Walk from station (minutes)</div><input type="number" name="walk" min="0" value="' . e($j['walk'] ?? '') . '" placeholder="e.g. 5"></div><div><div class="muted">Property (layout, size)</div><input type="text" name="property" value="' . e($j['property'] ?? '') . '" placeholder="e.g. 1LDK, about 40㎡, empty"></div></div>'
        . '<div class="muted">Getting in: auto-lock, key, intercom, parking, who meets them (booked partner only)</div><textarea name="access" rows="2" placeholder="e.g. Key in lockbox by door, code given on the day. No parking; coin parking 2 min away.">' . e($j['access'] ?? '') . '</textarea>'
        . '<div class="muted">Partners who have not accepted only see the ward and the station.</div>'
        . '<h3 class="sec">About the project</h3><div class="grid"><div><div class="muted">Expected time on site (partners only)</div><input type="text" name="duration" value="' . e($j['duration'] ?? '') . '" placeholder="e.g. About 4 hours, 2 people"></div><div><div class="muted">What to bring</div><input type="text" name="bring" value="' . e($j['bring'] ?? '') . '" placeholder="e.g. Own vacuum, no chlorine products"></div></div>'
        . '<div class="muted">Customer requests (English), from the invoice</div><textarea name="det_en" rows="2">' . e($j['det_en'] ?? '') . '</textarea><div class="muted">Customer requests (日本語)</div><textarea name="det_ja" rows="2">' . e($j['det_ja'] ?? '') . '</textarea>'
        . '<h3 class="sec">Checklist</h3><div class="muted">Checklist: one item per line, "English / 日本語". Each item needs a before and an after photo. Built from the invoice; edit freely.</div><textarea name="checklist" rows="' . max(5, count($j['checklist']) + 1) . '"' . ($locked ? ' readonly' : '') . '>' . e($lines) . '</textarea>'
        . '<h3 class="sec">Pay</h3>' . j2_pay_guide_html($j) . '<div class="grid"><div><div class="muted">Pay for this project (¥)</div><input type="number" name="pay" min="0" value="' . e($j['pay'] ?? '') . '" placeholder="e.g. 12000"' . ($locked ? ' readonly' : '') . '><div class="muted">Paid by</div>' . pm_select('pay_method', pay_method($j)) . '</div>'
        . '<div><div class="muted">Travel</div><select name="travel_mode"><option value="none"' . ($tm === 'none' ? ' selected' : '') . '>Included in the pay</option><option value="fixed"' . ($tm === 'fixed' ? ' selected' : '') . '>Fixed amount</option><option value="actual"' . ($tm === 'actual' ? ' selected' : '') . '>Actual fare (they enter it)</option></select><div class="muted">Fixed travel amount (¥), if fixed</div><input type="number" name="travel_amount" min="0" value="' . e((string)($j['travel']['amount'] ?? 0)) . '" placeholder="Fixed amount (¥)"></div></div>'
        . '<h3 class="sec">Notes and customer contact</h3><div class="muted">Note to the partner (optional)</div><textarea name="partner_note" rows="2">' . e($j['partner_note']) . '</textarea>'
        . '<div class="muted">Customer email (for booking confirmation, reminder and photo report)</div><input type="email" name="cust_email" value="' . e($j['cust_email'] ?? '') . '" placeholder="customer@example.com">'
        . '<div class="muted">Customer phone (owner and authorized live-project coordinators only)</div><input type="tel" name="cust_phone" value="' . e($j['cust_phone'] ?? '') . '" placeholder="090-1234-5678">' . j2_text_buttons($j['cust_phone'] ?? '')
        . ($j['status'] === 'draft' ? '<label style="display:block;margin:8px 0"><input type="checkbox" name="notify_customer" value="1"' . (c2_sent($j, 'booked') ? '' : ' checked') . '> Also email the customer a booking confirmation</label>' : '')
        . (in_array($j['status'], ['open', 'assigned', 'in_progress', 'paused'], true) ? '<div class="muted">Message about this change (sent with the update)</div><textarea name="note" rows="2"></textarea>' : '')
        . '<div class="savebar">' . ($j['status'] === 'draft' ? '<button class="g" name="act" value="save_send">Save and send to partners</button>' : '') . '<button class="k" name="act" value="save">Save' . (in_array($j['status'], ['open', 'assigned', 'in_progress', 'paused'], true) ? ' (and notify if changed)' : '') . '</button></div></form>';

    $acts = '';
    if (in_array($j['status'], ['draft', 'open', 'assigned', 'in_progress', 'paused'], true)) {
        $opts = ''; foreach (p2_all() as $em => $p) $opts .= '<option value="' . e($em) . '"' . ($j['assigned'] === $em ? ' selected' : '') . '>' . e($p['name']) . '</option>';
        $acts .= $f('record_done', 'Already done: record it', 'g', '<select name="partner" required><option value="">Who did it?</option>' . $opts . '</select>', 'Record this project as already done? The payout clock starts now and no emails are sent.');
    }
    if ($j['status'] === 'draft') $acts .= $f('dismiss', 'Not a project: remove', 'w', '', 'Remove this from the project list?');
    if (in_array($j['status'], ['open', 'assigned'], true)) $acts .= $f('pause', 'Put on hold', 'a', '<input type="text" name="note" placeholder="Message (optional)">');
    if ($j['status'] === 'paused') $acts .= $f('resume', 'Back on', 'g', '<input type="text" name="note" placeholder="Message (optional)">');
    if (in_array($j['status'], ['assigned', 'paused'], true) && $j['assigned']) $acts .= $f('reopen', 'Take off ' . e(p2_name($j['assigned'])) . ' and re-offer', 'w', '', 'Remove the booked partner and offer the project again?');
    if (in_array($j['status'], ['open', 'assigned', 'paused', 'in_progress'], true)) $acts .= $f('cancel', 'Cancel project', 'r', '<input type="text" name="note" placeholder="Reason (sent to partner)">', 'Cancel this project?');

    $photos = '';
    foreach ($j['checklist'] as $t) {
        $th = fn($s) => implode('', array_map(fn($p) => '<a href="' . e($img($p['f'])) . '" target="_blank"><img src="' . e($img($p['f'])) . '" alt="" title="' . e(date('j M H:i', strtotime($p['at'])) . (!empty($p['taken']) ? ' · taken ' . $p['taken'] : '')) . '"' . (!empty($p['offday']) ? ' style="outline:3px solid #F59E0B;outline-offset:-3px"' : '') . '></a>' . (!empty($p['offday']) ? '<span style="display:block;font-size:11px;color:#B45309">Not taken on project day</span>' : ''), $t[$s]));
        $photos .= '<tr><td style="width:30%"><b>' . e($t['en']) . '</b><br><span class="muted">' . e($t['ja']) . '</span></td><td class="th"><div class="muted">Before</div>' . ($th('before') ?: '<span class="muted">—</span>') . '</td><td class="th"><div class="muted">After</div>' . ($th('after') ?: '<span class="muted">—</span>') . '</td></tr>';
    }
    $review = '';
    if ($j['status'] === 'submitted') $review = '<div class="warn"><b>' . e(p2_name($j['assigned'])) . ' sent the completion photos' . ($j['submitted_at'] ? ' on ' . e(date('j M H:i', strtotime($j['submitted_at']))) : '') . '.</b> Check them within ' . $C['review_days'] . ' days. Approving sets the pay date to ' . e(j2_due_from_approval($j, w2_now())) . '.'
        . ($j['fare'] !== null ? '<br>Fare entered: ' . yen((int)$j['fare']) : '') . '<div style="margin-top:8px">' . $f('approve', 'Approve: pay ' . yen(j2_total($j)), 'g') . ' ' . $f('changes', 'Ask for more photos', 'a', '<input type="text" name="note" placeholder="What is missing?" required>') . '</div></div>';
    if ($j['status'] === 'approved') {
        $b = bank_open(p2_get((string)$j['assigned'])['bank'] ?? null);
        $review = '<div class="warn"><b>Pay ' . yen(j2_total($j)) . ' to ' . e(p2_name($j['assigned'])) . ' by ' . e($j['pay_due']) . '.</b> <span class="muted">(' . e(date('D', strtotime($j['pay_due']))) . ')</span><div style="margin:6px 0">' . $f('set_due', 'Change pay date', 'w', '<input type="date" name="due" value="' . e($j['pay_due']) . '" required>') . (empty($j['approved_override']) ? ' ' . $f('approve_override', 'Show as approved (no photos needed)', 'w', '', 'Show this project to the partner as approved, without photos?') : ' <span class="muted">Shown as approved.</span>') . '</div>' . ($b ? 'Bank: ' . e("{$b['bank']} {$b['branch']} {$b['type']} {$b['number']} {$b['holder']}") : '<span style="color:' . C_RED . '">No approved bank details yet.</span>')
            . '<form method="post" style="margin-top:8px">' . hid(['act' => 'paid', 'code' => $code]) . '<div class="grid"><input type="date" name="paid_on" value="' . e(w2_now()->format('Y-m-d')) . '" required>' . pm_select('method', pay_method($j)) . '<input type="text" name="ref" placeholder="Transfer reference or note (optional)"></div><button class="g">I paid: mark paid</button></form></div>';
    }
    $ex = '';
    foreach ($j['expenses'] as $x) $ex .= '<tr><td>' . e($x['what']) . ($x['receipt'] ? '<br><a href="' . e($img($x['receipt'])) . '" target="_blank">receipt</a>' : '') . '</td><td>' . yen((int)$x['amount']) . '</td><td>' . e($x['status']) . ($x['note'] ? '<br><span class="muted">' . e($x['note']) . '</span>' : '') . '</td><td>'
        . ($x['status'] === 'pending' ? $f('expense', 'Approve', 'g', '<input type="hidden" name="xid" value="' . e($x['id']) . '"><input type="hidden" name="decision" value="approved">') . $f('expense', 'Reject', 'w', '<input type="hidden" name="xid" value="' . e($x['id']) . '"><input type="hidden" name="decision" value="rejected"><input type="text" name="note" placeholder="Why?">') : '') . '</td></tr>';
    $sentTxt = fn($k) => c2_sent($j, $k) ? 'sent ' . e(date('j M H:i', strtotime(c2_sent($j, $k)))) : 'not sent';
    $rvRow = '';
    if ((C2_REVIEW[$j['business'] ?? 'estreet'] ?? '') !== '') {
        $rvRow = '<tr><td>' . ($j['historical'] ? '' : '4. ') . 'Google review request</td><td class="muted">' . (c2_sent($j, 'review') ? $sentTxt('review') : (c2_sent($j, 'report') ? 'asked in the photo report' : 'not sent')) . '</td><td>'
            . (c2_sent($j, 'review') || c2_sent($j, 'report') ? '' : (c2_review_ok($j) ? $f('cust_send', 'Ask for a review', 'w', '<input type="hidden" name="kind" value="review">', 'Email the customer a short thank-you and Google review request?') . ($j['historical'] ? '' : '<div class="muted" style="font-size:12px;margin-top:4px">Or send the photo report, which asks too.</div>') : '<span class="muted">After the job is finished</span>')) . '</td></tr>';
    }
    $custCard = $j['historical'] ? ($rvRow === '' ? '' : (c2_email_ok((string)($j['cust_email'] ?? '')) ? ui_card('mail', 'Customer emails', 'To ' . e($j['cust_email']), '<table class="l">' . $rvRow . '</table>', 'c-violet') : ui_card('mail', 'Customer emails', '<span style="color:' . C_RED . '">No customer email yet. Add it in the project details to ask for a Google review.</span>', '', 'c-violet'))) : ui_card('mail', 'Customer emails', (c2_email_ok((string)($j['cust_email'] ?? '')) ? 'To ' . e($j['cust_email']) : '<span style="color:' . C_RED . '">No customer email yet. Add it in the project details.</span>'), ''
        . '<table class="l"><tr><td>1. Booking confirmation</td><td class="muted">' . $sentTxt('booked') . '</td><td>' . (in_array($j['status'], ['open', 'assigned', 'in_progress', 'paused'], true) ? $f('cust_send', c2_sent($j, 'booked') ? 'Send again' : 'Send', 'w', '<input type="hidden" name="kind" value="booked">') : '') . '</td></tr>'
        . '<tr><td>2. Day-before reminder</td><td class="muted">' . $sentTxt('reminder') . '</td><td class="muted">Sent automatically the evening before</td></tr>'
        . '<tr><td>3. Photo report (within 24 hours)</td><td class="muted">' . $sentTxt('report') . '</td><td>' . (c2_report_ready($j) ? '<a href="' . e(c2_report_link($j)) . '" target="_blank">Preview</a> ' . $f('cust_send', c2_sent($j, 'report') ? 'Send again' : 'Send report to customer', 'g', '<input type="hidden" name="kind" value="report">', 'Email the photo report to the customer now?') : '<span class="muted">After you approve the photos</span>') . '</td></tr>' . $rvRow . '</table>', 'c-violet');
    $iss = '';
    foreach ($j['issues'] ?? [] as $x) $iss .= '<tr><td><b' . ($x['resolved'] ? '' : ' style="color:' . C_RED . '"') . '>' . e($x['kind'] === 'customer' ? 'Customer reported a problem' : (ISSUE_KINDS[$x['kind']][0] ?? $x['kind'])) . '</b><br>' . nl2br(e($x['what'])) . ($x['photo'] ? '<br><a href="' . e($img($x['photo'])) . '" target="_blank">photo</a>' : '') . '</td><td class="muted">' . e($x['by'] === 'customer' ? 'Customer' : p2_name($x['by'])) . '<br>' . e(date('j M H:i', strtotime($x['at']))) . '</td><td>'
        . ($x['resolved'] ? 'Resolved' : $f('issue_done', 'Mark resolved', 'w', '<input type="hidden" name="xid" value="' . e($x['id']) . '">')) . '</td></tr>';
    $resp = '';
    foreach ($j['responses'] as $r) $resp .= '<tr><td>' . e(p2_name($r['email'])) . '</td><td>' . e($r['action']) . ($r['reason'] ? ' · ' . e($r['reason']) : '') . ($r['note'] ? '<br><span class="muted">' . e($r['note']) . '</span>' : '') . '</td><td class="muted">' . e(date('j M H:i', strtotime($r['at']))) . '</td></tr>';
    $hist = implode('', array_map(fn($l) => '<div class="muted">' . e(date('j M H:i', strtotime($l[0]))) . ' — ' . e($l[1]) . '</div>', array_reverse($j['log'])));
    $cust = implode('', array_map(fn($p) => '<a href="' . e($img($p)) . '" target="_blank"><img src="' . e($img($p)) . '" alt=""></a>', $j['cust_photos']));
    $preview = $j['assigned'] ? '<a href="' . e(j2_link($code, $j['assigned'])) . '" target="_blank">Open ' . e(p2_name($j['assigned'])) . '’s project page</a>' : '';

    [$ten] = travel_txt($j);
    $head = '<section class="hero"><div class="row">' . ui_dt((string)$j['day'], 'lg') . '<div class="grow"><span class="code" style="background:rgba(255,255,255,.1);color:#CBD5E1">' . e($code) . '</span>' . ($j['invoice_number'] ? ' <span class="muted" style="color:#94A3B8">invoice ' . e($j['invoice_number']) . '</span>' : '') . ($j['historical'] ? ' <span class="muted" style="color:#94A3B8">· past project</span>' : '')
        . '<h1 style="margin-top:8px">' . e(j2_name_lead($j) ?: 'Project') . '</h1><div class="sub">' . e($j['day'] ? day_en($j['day']) : 'No date') . ($j['time'] ? ' · ' . e($j['time']) : '') . ' · ' . e(biz($j)) . '</div></div>'
        . '<div style="text-align:right"><div class="sub" style="margin:0">Total</div><div class="big">' . yen($j['pay'] === null ? null : j2_total($j)) . '</div></div></div>'
        . '<div class="meta">' . pill3($j['status']) . '<span class="mt">' . ui_i('briefcase', 15) . e(type_name($j)) . '</span>' . ($j['assigned'] ? '<span class="mt">' . ui_i('user', 15) . e(p2_name($j['assigned'])) . '</span>' : '')
        . ($preview ? '<a class="mt" style="text-decoration:none" href="' . e(j2_link($code, $j['assigned'])) . '" target="_blank">' . ui_i('eye', 15) . 'Open ' . e(p2_name($j['assigned'])) . '’s project page</a><a class="mt" style="text-decoration:none;cursor:pointer" data-u="' . e(j2_link($code, $j['assigned'])) . '" onclick="var a=this;navigator.clipboard.writeText(a.dataset.u).then(function(){a.querySelector(\'span\').textContent=\'Copied ✓ · コピーしました\'});return false">' . ui_i('send', 15) . '<span>Copy ' . e(p2_name($j['assigned'])) . '’s link · リンクをコピー</span></a>' : '') . '</div></section>';
    $ph = trim((string)($j['cust_phone'] ?? ''));
    $aside = ui_card('wallet', 'Summary', e($code), '<div class="sum"><dl><dt>Status</dt><dd>' . pill3($j['status']) . '</dd><dt>Partner</dt><dd>' . e($j['assigned'] ? p2_name($j['assigned']) : '—') . '</dd><dt>Pay</dt><dd>' . yen($j['pay']) . '</dd><dt>Travel</dt><dd>' . e(preg_replace('/^Travel:\s*/', '', $ten)) . '</dd>'
            . (j2_expenses_ok($j) ? '<dt>Expenses</dt><dd>' . yen(j2_expenses_ok($j)) . '</dd>' : '') . ($j['pay_due'] ? '<dt>Pay due</dt><dd>' . e($j['pay_due']) . '</dd>' : '') . ($j['paid_on'] ? '<dt>Paid</dt><dd>' . e($j['paid_on']) . '</dd>' : '') . '</dl><div class="sep"></div><div class="muted">Total to partner</div><div class="tot">' . yen($j['pay'] === null ? null : j2_total($j)) . '</div></div>', 'c-green')
        . ui_card('phone', 'Customer', e($j['name'] ?: '—'), (c2_email_ok((string)($j['cust_email'] ?? '')) ? '<div style="display:flex;gap:8px;align-items:center;font-size:14px">' . ui_i('mail', 16) . '<a href="mailto:' . e($j['cust_email']) . '">' . e($j['cust_email']) . '</a></div>' : '<div class="muted">No email yet.</div>')
            . ($ph !== '' ? '<div style="display:flex;gap:8px;align-items:center;font-size:14px;margin-top:8px">' . ui_i('phone', 16) . e($ph) . '</div>' . j2_text_buttons($ph) : '<div class="muted" style="margin-top:6px">No phone yet.</div>'), 'c-blue')
        . ui_card('history', 'History', '', '<div class="hist">' . implode('', array_map(fn($l) => '<div>' . e($l[1]) . '<span>' . e(date('j M H:i', strtotime($l[0]))) . '</span></div>', array_reverse($j['log']))) . '</div>');
    /* team card */
    $crew = j2_crew($j); $hc = j2_headcount($j); $locked = in_array($j['status'], ['paid', 'cancelled'], true);
    $trows = '<tr><td><b>' . e($j['assigned'] ? p2_name($j['assigned']) : 'Lead: not booked yet') . '</b><br><span class="muted">Team lead · ' . ($j['pay'] !== null ? yen((int)$j['pay']) : 'pay not set') . '</span></td><td></td><td></td></tr>';
    foreach ($crew as $c) {
        $paidTxt = !empty($c['paid_on']) ? '<br>' . ui_chip('Paid ' . $c['paid_on'], 'green') : '';
        $edit = (!$locked && empty($c['paid_on'])) ? '<form method="post" class="inline">' . hid(['act' => 'crew_edit', 'code' => $code, 'cid' => $c['id']]) . '<input type="number" name="pay" min="0" step="100" value="' . e((string)($c['pay'] ?? '')) . '" placeholder="Pay ¥" style="width:110px"><select name="via"><option value="lead"' . (($c['via'] ?? 'lead') === 'lead' ? ' selected' : '') . '>Pay via lead</option><option value="direct"' . (($c['via'] ?? '') === 'direct' ? ' selected' : '') . '>Pay them directly</option></select><button class="sm k">Save</button></form>'
            . '<form method="post" class="inline" onsubmit="return confirm(\'Remove ' . e($c['name']) . '?\')">' . hid(['act' => 'crew_del', 'code' => $code, 'cid' => $c['id']]) . '<button class="sm w">Remove</button></form>' : '';
        $trows .= '<tr><td><b>' . e($c['name']) . '</b><br><span class="muted">' . e(implode(' · ', array_filter([$c['source'] ?? '', $c['phone'] ?? '', $c['email'] ?? '', ($c['by'] ?? '') === 'lead' ? 'added by the lead' : '']))) . '</span>' . $paidTxt . '</td>'
            . '<td>' . ($c['pay'] !== null ? '<b>' . yen((int)$c['pay']) . '</b><br><span class="muted">' . (($c['via'] ?? 'lead') === 'direct' ? 'paid directly' : 'via lead') . '</span>' : '<span class="muted">pay not set</span>') . '</td><td>' . $edit . '</td></tr>';
    }
    $teamForms = $locked ? '' : '<form method="post" class="inline" style="margin-bottom:10px">' . hid(['act' => 'crew_head', 'code' => $code]) . '<span class="muted">People needed in total (lead included)</span> <input type="number" name="headcount" min="1" max="50" value="' . $hc . '" style="width:80px"><button class="sm k">Save</button></form>'
        . '<details style="margin-top:10px"><summary>Add a team member</summary><form method="post" style="margin-top:8px">' . hid(['act' => 'crew_add', 'code' => $code])
        . '<input type="text" name="name" placeholder="Name" required><input type="text" name="source" placeholder="Where they came from (referral, deal…) — only you see this"><input type="tel" name="phone" placeholder="Phone (optional)"><input type="email" name="email" placeholder="Email (optional)">'
        . '<input type="number" name="pay" min="0" step="100" placeholder="Their pay ¥ (can set later)"><select name="via"><option value="lead">Pay via the lead (added to the lead\'s payout)</option><option value="direct">I pay them directly</option></select>' . pm_select('pay_method', 'bank_transfer') . '<button class="k">Add</button></form></details>';
    $teamTotal = (int)($j['pay'] ?? 0) + array_sum(array_map(fn($c) => (int)($c['pay'] ?? 0), $crew));
    $teamCard = ($hc > 1 || $crew || !$locked) ? ui_card('users', 'Team', $hc > 1 ? "$hc people · " . (count($crew) + 1) . ' named · ' . yen($teamTotal) . ' pay in total' : 'One person. Raise the number for team projects.', $teamForms . '<table class="l">' . $trows . '</table>', 'c-violet') : '';
    $main = $review . ui_card('file', 'Project details', 'Edit, then save. Partners are told about changes.', $form . ($acts ? '<h3 class="sec">Other actions</h3><div class="acts">' . $acts . '</div>' : ''))
        . ($cust ? ui_card('image', 'Customer photos', '', '<div class="th">' . $cust . '</div>') : '')
        . (in_array($j['status'], ['in_progress', 'submitted', 'approved', 'paid'], true) ? ui_card('camera', 'Completion photos', 'Before and after, per checklist item', '<table class="l">' . $photos . '</table>', 'c-blue') : '')
        . $custCard . cs_card($j, $u, $code, $f)
        . ($iss !== '' ? ui_card('alert', 'Problems reported', '', '<table class="l">' . $iss . '</table>', 'c-red') : '')
        . $teamCard
        . ui_card('receipt', 'Expenses', '', ($ex ? '<table class="l">' . $ex . '</table>' : ui_empty('receipt', 'None.')) . (!in_array($j['status'], ['paid', 'cancelled'], true) ? '<details style="margin-top:10px"><summary>Add an expense (approved)</summary><form method="post" class="inline" style="margin-top:8px">' . hid(['act' => 'expense_add', 'code' => $code]) . '<input type="text" name="what" placeholder="Supplies" style="width:160px"><input type="number" name="amount" min="1" placeholder="¥" style="width:110px"><button class="sm k">Add</button></form></details>' : ''), 'c-amber')
        . (function_exists('adj_admin_card') ? adj_admin_card($j, $code) : '')
        . (function_exists('co2_project_notes') ? ui_card('list','Coordinator field notes','',co2_project_notes(t2_read(),$code)) : '')
         . ui_card('chat', 'Partner replies', '', $resp ? '<table class="l">' . $resp . '</table>' : ui_empty('chat', 'None yet.'));
    shell3($fl . $head . '<div class="cols"><div>' . $main . '</div><div class="aside">' . $aside . '</div></div>', 'Project ' . $code);
}

/* ---------- lists ---------- */
$all = j2_list();
if ($tab === 'schedule' && function_exists('av_admin_page')) shell3($fl . av_admin_page($u), 'Schedule · eStreet! Ops');
if ($tab === 'expenses') {
    if (isset($_GET['csv'])) ex_csv((string)($_GET['month'] ?? ''));
    shell3($fl . ex_admin_page($u), 'Expenses · eStreet! Ops');
}
if ($tab === 'pay') {
    $due = array_filter($all, fn($j) => $j['status'] === 'approved'); usort($due, fn($a, $b) => strcmp($a['pay_due'], $b['pay_due']));
    $rows = '';
    foreach ($due as $j) {
        $b = bank_open(p2_get((string)$j['assigned'])['bank'] ?? null);
        $late = $j['pay_due'] < w2_now()->format('Y-m-d');
        $rows .= '<tr><td><b style="color:' . ($late ? C_RED : C_INK) . '">' . e($j['pay_due']) . '</b>' . ($late ? '<br><span style="color:' . C_RED . '">late</span>' : '') . '</td><td><a href="' . e($u . '&job=' . rawurlencode($j['code'])) . '"><b>' . e($j['name'] ?: $j['code']) . '</b></a><br><span class="muted">' . e(($j['day'] ? date('D j M', strtotime($j['day'])) . ' · ' : '') . $j['code']) . '</span>' . (array_sum(array_map(fn($t) => count($t['before']) + count($t['after']), $j['checklist'])) === 0 ? '<br><span style="color:' . C_RED . ';font-weight:600">No photos</span>' : '') . '</td><td>' . e(p2_name($j['assigned'])) . '<br><span class="muted">' . e($b ? "{$b['bank']} {$b['branch']} {$b['type']} {$b['number']} {$b['holder']}" : 'No bank details') . '</span></td><td><b>' . yen(j2_total($j)) . '</b></td>'
            . '<td><form method="post">' . hid(['act' => 'paid', 'code' => $j['code'], 'back' => $u . '&tab=pay']) . '<input type="date" name="paid_on" value="' . e(w2_now()->format('Y-m-d')) . '">' . pm_select('method', pay_method($j)) . '<button class="g">Mark paid</button></form></td></tr>';
    }
    $crewRows = ''; $crewSum = 0;
    foreach ($all as $j) if (in_array($j['status'], ['approved', 'paid'], true)) foreach (j2_crew_direct($j) as $c) {
        if (!empty($c['paid_on']) || !(int)($c['pay'] ?? 0)) continue;
        $crewSum += (int)$c['pay'];
        $crewRows .= '<tr><td><b>' . e((string)$j['pay_due']) . '</b></td><td><a href="' . e($u . '&job=' . rawurlencode($j['code'])) . '">' . e($j['code']) . '</a><br><span class="muted">team member</span></td><td>' . e($c['name']) . '<br><span class="muted">' . e(implode(' · ', array_filter([$c['phone'] ?? '', $c['source'] ?? '']))) . '</span></td><td><b>' . yen((int)$c['pay']) . '</b></td>'
            . '<td><form method="post">' . hid(['act' => 'crew_paid', 'code' => $j['code'], 'cid' => $c['id'], 'back' => $u . '&tab=pay']) . '<input type="date" name="paid_on" value="' . e(w2_now()->format('Y-m-d')) . '">' . pm_select('method', $c['pay_method'] ?? 'bank_transfer') . '<button class="g">Mark paid</button></form></td></tr>';
    }
    if ($crewRows !== '') $rows .= $crewRows;
    shell3($fl . ph3('Payouts', 'To pay', 'Approved projects, oldest due date first. Pay by bank transfer or cash, then mark it paid. The partner is told and their statement updates.')
        . ui_card('wallet', 'Approved and waiting', yen(array_sum(array_map('j2_total', $due)) + $crewSum) . ' in total', $rows ? '<table class="l"><tr><th>Due</th><th>Project</th><th>Partner and bank</th><th>Total</th><th></th></tr>' . $rows . '</table>' : ui_empty('wallet', 'Nothing to pay.'), 'c-amber'), 'To pay · eStreet! Ops');
}
if ($tab === 'refer') {
    rf_sync(true); $d = rf_db(); $pay = rf_payable($d);
    $rows = '';
    foreach ($pay as $c => $x) {
        $r = $d['refs'][$c]; $pm = $r['payout']; $bk = $pm['bank'] ?: [];
        $how = $pm['method'] === 'paypal' ? 'PayPal: ' . $pm['paypal'] : ($pm['method'] === 'bank' ? 'Bank: ' . implode(' ', array_filter([$bk['bank'] ?? '', $bk['branch'] ?? '', $bk['type'] ?? '', $bk['number'] ?? '', $bk['holder'] ?? ''])) : 'No payout method yet: ask them to add one at estreet.jp/refer/');
        $rows .= '<tr><td><b>' . e($r['name'] ?: $r['email']) . '</b><br><span class="muted">' . e($r['email']) . ' · ' . e($c) . '</span></td><td>' . e($how) . '</td><td><b>' . yen($x['total']) . '</b><br><span class="muted">' . count($x['rows']) . ' job(s)</span></td>'
            . '<td><form method="post">' . hid(['act' => 'rf_paid', 'code' => $c]) . '<select name="method"><option' . ($pm['method'] === 'paypal' ? ' selected' : '') . '>PayPal</option><option' . ($pm['method'] === 'bank' ? ' selected' : '') . '>Bank transfer</option></select><input name="ref" placeholder="Reference (optional)"><button class="g">Mark paid</button></form></td></tr>';
    }
    $rw = $d['rewards']; uasort($rw, fn($a, $b) => strcmp($b['created'], $a['created'])); $all = '';
    foreach (array_slice($rw, 0, 200, true) as $k => $r) {
        $who = $d['refs'][$r['code']] ?? ['name' => '', 'email' => $r['code']];
        $all .= '<tr><td>' . e($r['day'] ?: substr($r['created'], 0, 10)) . '</td><td><a href="' . e($u . '&job=' . rawurlencode($r['job'])) . '">' . e($r['job']) . '</a><br><span class="muted">' . e($r['cust_name'] . ' · ' . $r['cust']) . '</span></td><td>' . e($who['name'] ?: $who['email']) . '</td>'
            . '<td>' . (isset($r['adjusted']) ? 'Changed from ' . yen($r['adjusted']['from']) . ($r['adjusted']['note'] !== '' ? ': ' . e($r['adjusted']['note']) : '') : $r['pct'] . '% of ' . yen($r['paid'])) . '<br><b>' . yen($r['amount']) . '</b>'
            . (in_array($r['status'], ['pending', 'ready'], true) ? '<details style="margin-top:4px"><summary class="muted" style="cursor:pointer">Change amount</summary><form method="post" style="margin-top:6px">' . hid(['act' => 'rf_amt', 'job' => $k]) . '<input name="amount" inputmode="numeric" value="' . (int)$r['amount'] . '" style="width:110px"> <input name="note" placeholder="Why (only you see this)"> <button class="g">Save</button></form></details>' : '') . '</td><td>' . e($r['status']) . ($r['status'] === 'pending' && $r['ready_on'] ? '<br><span class="muted">payable ' . e($r['ready_on']) . '</span>' : '') . ($r['paid_on'] ? '<br><span class="muted">' . e($r['paid_on'] . ' ' . $r['paid_ref']) . '</span>' : '') . '</td>'
            . '<td>' . (in_array($r['status'], ['pending', 'ready'], true) ? '<form method="post" onsubmit="return confirm(\'Cancel this reward?\')">' . hid(['act' => 'rf_void', 'job' => $k]) . '<button class="w">Cancel</button></form>' : '') . '</td></tr>';
    }
    $refs = '';
    foreach ($d['refs'] as $c => $r) $refs .= '<tr><td><b>' . e($r['name'] ?: '—') . '</b><br><span class="muted">' . e($r['email']) . '</span></td><td>' . e(rf_link($c)) . '</td><td>' . count(array_filter($d['bind'], fn($b) => $b['code'] === $c)) . '</td><td>' . e($r['payout']['method'] ?: '—') . '</td><td>' . e(substr($r['joined'], 0, 10)) . '</td></tr>';
    $ins = $d['intros'] ?? []; uasort($ins, fn($a, $b) => strcmp($b['created'], $a['created'])); $irows = ''; $inew = 0;
    foreach ($ins as $k => $i) {
        if ($i['status'] === 'new') $inew++;
        $so = ''; foreach (RF_ISTAT as $sk => [$sen]) $so .= '<option value="' . $sk . '"' . ($i['status'] === $sk ? ' selected' : '') . '>' . e($sen) . '</option>';
        $who = $d['refs'][$i['code']] ?? ['name' => '', 'email' => $i['code']];
        $irows .= '<tr><td>' . e(substr($i['created'], 0, 10)) . '</td><td><b>' . e($i['name']) . '</b>' . ($i['company'] !== '' ? ' · ' . e($i['company']) : '') . '<br><span class="muted">' . e(trim($i['email'] . ' ' . $i['phone'])) . '</span>'
            . '<br>' . e(RF_NEEDS[$i['need']][0] ?? '') . ($i['details'] !== '' ? ': <span class="muted">' . e($i['details']) . '</span>' : '') . ($i['flag'] !== '' ? '<br><b style="color:#B91C1C">' . e($i['flag']) . '</b>' : '') . '</td>'
            . '<td>' . e($who['name'] ?: $who['email']) . '<br><span class="muted">' . e($who['email']) . ($i['how'] !== '' ? ' · ' . e($i['how']) : '') . ($i['join'] ? '<br>Wants to join the first meeting' : '') . '</span></td>'
            . '<td><form method="post">' . hid(['act' => 'rf_intro', 'id' => $k]) . '<select name="status">' . $so . '</select><input name="note" placeholder="Note (only you see this)" value="' . e($i['note']) . '"><button class="g">Save</button></form></td></tr>';
    }
    $bind = '<form method="post" class="grid">' . hid(['act' => 'rf_bind']) . '<div><div class="muted">Customer email</div><input type="email" name="cust" required></div><div><div class="muted">Referred by (their email or code)</div><input name="by" required></div><div><div class="muted">Count from project (optional code)</div><input name="project" placeholder="ES-1213-CL"></div><div><button class="g">Link customer</button></div></form>'
        . '<p class="muted">For customers who came by quote, phone or LINE instead of the link. Only for customers not already linked. Their paid projects from now on earn the referrer a reward (cleaning 20%/10%, business 10%/5%); give a project code to count that project too.</p>';
    shell3($fl . ph3('Growth', 'Referrals', 'Cleaning: 20% of a referred customer’s first payment, 10% after. Business projects: 10% of the first invoice, 5% after (cancel and adjust by hand if the scope calls for it). Payable 7 days after the project is approved. Pay weekly, then mark paid. Referrers introduce people by form or share a link at estreet.jp/refer/.')
        . ui_card('users', 'Introductions', $ins ? count($ins) . ' total' . ($inew ? ', ' . $inew . ' new' : '') : 'None yet', $irows ? '<table class="l"><tr><th>Date</th><th>Who and what</th><th>Introduced by</th><th>Status</th></tr>' . $irows . '</table><p class="muted">When you change the status, the person who introduced them gets an email. Cleaning customers they introduce are linked for rewards automatically when they first pay.</p>' : ui_empty('users', 'No introductions yet. People introduce customers at estreet.jp/refer/.'), $inew ? 'c-amber' : '')
        . ui_card('wallet', 'Pay this week', $pay ? yen(array_sum(array_column($pay, 'total'))) . ' to ' . count($pay) . ' people' : 'Nothing to pay', $rows ? '<table class="l"><tr><th>Who</th><th>Pay to</th><th>Amount</th><th></th></tr>' . $rows . '</table>' : ui_empty('wallet', 'No payouts due. Rewards that passed their 7 days and reach ¥1,000 show here.'), 'c-amber')
        . ui_card('list', 'All rewards', count($rw) . ' total', $all ? '<table class="l"><tr><th>Date</th><th>Project and customer</th><th>Referrer</th><th>Reward</th><th>Status</th><th></th></tr>' . $all . '</table>' : ui_empty('list', 'No rewards yet.'))
        . ui_card('users', 'Referrers', count($d['refs']) . ' joined', $refs ? '<table class="l"><tr><th>Who</th><th>Link</th><th>Customers</th><th>Payout</th><th>Joined</th></tr>' . $refs . '</table>' : ui_empty('users', 'Nobody has joined yet. Share estreet.jp/refer/ with customers.'))
        . ui_card('plus', 'Link a customer by hand', '', $bind), 'Referrals · eStreet! Ops');
}
function pf_apps_card(): string {
    global $u; $apps = pf_applicants(); if (!$apps) return '';
    $h = '';
    foreach ($apps as $em => $p) $h .= '<div style="border:1px solid #E5E7EB;border-radius:14px;padding:14px;margin:10px 0"><div style="font-size:16px"><b>' . e($p['name']) . '</b></div><div class="muted">' . e($em) . ' · ' . e($p['profile']['phone'] ?? '') . ' · ' . e(($p['profile']['kind'] ?? '') === 'sole' ? 'Sole trader' : 'Company') . ' · applied ' . e(substr((string)($p['applied_at'] ?? ''), 0, 10)) . '</div><div style="margin-top:8px">' . pf_summary($p, $u . '&apimg=' . rawurlencode($em) . '&f=') . '</div>'
        . '<div style="margin-top:10px"><div class="muted">Approve them for:</div>' . pf_trades_form($em, $p, 'hid', 'pf_approve', 'Approve and email sign-in link') . ' <form method="post" style="display:inline" onsubmit="return confirm(\'Decline this application? No email is sent.\')">' . hid(['act' => 'pf_decline', 'email' => $em]) . '<button class="w">Decline</button></form></div></div>';
    return ui_card('users', 'Partner applications', count($apps) . ' waiting. They get no offers until you approve. Approving emails them a sign-in link.', $h, 'c-amber');
}
if ($tab === 'pedit' && function_exists('pe_page')) shell3($fl . pe_page($u, strtolower((string)($_GET['p'] ?? ''))), 'Edit profile · eStreet! Ops');
if ($tab === 'partners') {
    $rows = '';
    foreach (p2_all() as $em => $p) {
        $b = bank_open($p['bank'] ?? null); $pend = bank_open($p['bank_pending'] ?? null);
        $paidTotal = array_sum(array_map('j2_total', array_filter($all, fn($j) => $j['assigned'] === $em && $j['status'] === 'paid')));
        $rows .= '<tr><td><b>' . e($p['name']) . '</b><br><span class="muted">' . e($em) . (!empty($p['invoice_no']) ? '<br>' . e($p['invoice_no']) : '') . '</span>' . (!empty($p['profile']) ? '<details><summary class="muted">Work, areas and prices</summary>' . pf_summary($p, $u . '&apimg=' . rawurlencode($em) . '&f=') . '<div class="muted" style="margin-top:6px">Gets offers for:</div>' . pf_trades_form($em, $p, 'hid', 'pf_trades', 'Save') . '</details>' : '') . pf_ins_chip($p) . (function_exists('rc_chip') ? rc_chip($p) : '') . '</td><td>' . e(bank_mask($b))
            . ($pend ? '<div class="warn">New details waiting:<br><b>' . e("{$pend['bank']} {$pend['branch']} {$pend['type']} {$pend['number']} {$pend['holder']}") . '</b><br><span class="muted">Check with ' . e($p['name']) . ' before approving.</span><form method="post" style="display:inline">' . hid(['act' => 'bank', 'email' => $em, 'decision' => 'approve']) . '<button class="g">Approve</button></form><form method="post" style="display:inline">' . hid(['act' => 'bank', 'email' => $em, 'decision' => 'reject']) . '<button class="w">Reject</button></form></div>' : '')
            . '</td><td>' . yen($paidTotal) . ' paid</td><td><a class="b k sm" href="' . e($u . '&tab=pedit&p=' . rawurlencode($em)) . '">' . ui_i('file', 15) . 'Edit profile</a> <a class="b w sm" target="_blank" href="' . e(viewas_link($em)) . '">' . ui_i('eye', 15) . 'See what they see</a> <form method="post" style="display:inline">' . hid(['act' => 'partner_active', 'email' => $em, 'on' => empty($p['active']) ? '1' : '0']) . '<button class="w">' . (empty($p['active']) ? 'Turn on' : 'Pause new projects') . '</button></form></td></tr>';
    }
    shell3($fl . ph3('Team', 'Partners', 'Partners sign in at <a href="' . e($C['portal_url']) . '" target="_blank">' . e($C['portal_url']) . '</a> with their email. Bank changes are only used after you approve them here.')
        . pf_apps_card() . ui_card('users', 'Your partners', count(p2_all()) . ' in total · ' . count(p2_active()) . ' active', '<table class="l stack">' . $rows . '</table>', 'c-blue')
        . ui_card('plus', 'Add a partner', '', '<form method="post">' . hid(['act' => 'partner_add']) . '<div class="grid"><input type="text" name="name" placeholder="Name" required><input type="email" name="email" placeholder="Email" required></div><button class="k">Add partner</button></form>'), 'Partners · eStreet! Ops');
}
if ($tab === 'add') {
    $bopt = implode('', array_map(fn($k, $b) => '<option value="' . e($k) . '">' . e($b['en']) . '</option>', array_keys($C['businesses']), $C['businesses']));
    $topt = implode('', array_map(fn($k, $t) => '<option value="' . e($k) . '">' . e("$k · {$t['en']}") . '</option>', array_keys($C['types']), $C['types']));
    $popt = implode('', array_map(fn($em, $p) => '<option value="' . e($em) . '">' . e($p['name']) . '</option>', array_keys(p2_all()), p2_all()));
    $common = '<div class="grid"><div><div class="muted">Business</div><select name="business">' . $bopt . '</select></div><div><div class="muted">Project type</div><select name="type">' . $topt . '</select></div>' . '<div><div class="muted">Engagement</div><select name="eng">' . implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . ($k === 'job' ? ' selected' : '') . '>' . $l . '</option>', ['job', 'proj', 'ret'], ['Single project (dated)', 'Fixed-term project', 'Monthly retainer'])) . '</select></div>' . '<div><div class="muted">Project date</div><input type="date" name="day"></div><div><div class="muted">Client or customer</div><input type="text" name="name"></div></div><div class="muted">Address</div><input type="text" name="where">';
    shell3($fl . ph3('Create', 'Add a project', 'Projects from paid Stripe invoices appear on the dashboard by themselves. Use this for everything else.')
        . '<div class="card p"><h2>New project (not from a Stripe invoice)</h2><form method="post">' . hid(['act' => 'new_job']) . $common . '<div class="muted">Start time</div><input type="text" name="time"><div class="muted">Checklist, one per line (empty = the template for the project type)</div><textarea name="checklist" rows="4"></textarea><button class="k">Create, then set the pay</button></form></div>'
        . '<div class="card p"><h2>Past project (already paid)</h2><p class="muted">For projects you gave partners before, including Global Access projects. They appear in the partner\'s payouts and statements.</p><form method="post">' . hid(['act' => 'past_job']) . $common
        . '<div class="grid"><div><div class="muted">Partner</div><select name="partner">' . $popt . '</select></div><div><div class="muted">Paid on</div><input type="date" name="paid_on" required></div><div><div class="muted">Paid by</div>' . pm_select('method', 'bank_transfer') . '</div><div><div class="muted">Pay (¥)</div><input type="number" name="pay" min="0" required></div><div><div class="muted">Travel paid (¥)</div><div class="muted">Fixed travel amount (¥), if fixed</div><input type="number" name="travel_amount" min="0" value="0"></div><div><div class="muted">Expenses paid (¥)</div><input type="number" name="expense" min="0" value="0"></div><div><div class="muted">Expense was for</div><input type="text" name="expense_what" placeholder="Cleaning supplies"></div></div>'
        . '<div class="muted">What the project was (one per line)</div><textarea name="checklist" rows="3"></textarea><button class="k">Add past project</button></form></div>'
        . '<div class="card p"><h2>Bring in projects from the current system</h2><p class="muted">Copies projects from the current work-order system (Shaun, Kohang and others) into v2 so they get pay, photos and statements. Run once, when you switch over. Nothing is sent.</p><form method="post" onsubmit="return confirm(\'Import current projects into v2?\')">' . hid(['act' => 'import_v1']) . '<button class="w">Import current projects</button></form></div>');
}

$groups = [
    'Needs your action' => ['alert', 'c-red', fn($j) => in_array($j['status'], ['draft', 'submitted', 'approved'], true)],
    'Live' => ['calendar', 'c-blue', fn($j) => in_array($j['status'], ['open', 'assigned', 'in_progress', 'paused'], true)],
    'Finished' => ['checkc', 'c-green', fn($j) => in_array($j['status'], ['paid', 'cancelled'], true)],
];
$row3 = fn($j) => '<a class="jrow' . ($j['status'] === 'cancelled' ? ' dim' : '') . '" href="' . e($u . '&job=' . rawurlencode($j['code'])) . '">' . ui_dt((string)$j['day']) . '<div class="jm"><div class="jt">' . e(j2_name_lead($j) ?: '—') . '</div><div class="js">' . (j2_area($j) !== '' ? '<span>' . ui_i('pin', 13) . e(j2_area($j)) . '</span>' : '') . '<span>' . e($j['code']) . '</span>' . ($j['time'] ? '<span>' . ui_i('clock', 13) . e($j['time']) . '</span>' : '') . '<span>' . e(biz($j)) . '</span>' . ($j['assigned'] ? '<span>' . ui_i('user', 13) . e(p2_name($j['assigned'])) . '</span>' : '') . '</div></div>'
    . '<div class="jr"><div class="jp">' . yen($j['pay'] === null ? null : j2_total($j)) . '</div>' . pill3($j['status']) . '</div><span class="go">' . ui_i('chev', 18) . '</span></a>';
$mon = w2_now()->format('Y-m');
$need = array_filter($all, $groups['Needs your action'][2]); $live = array_filter($all, $groups['Live'][2]);
$toPay = array_filter($all, fn($j) => $j['status'] === 'approved');
$paidMon = array_sum(array_map('j2_total', array_filter($all, fn($j) => $j['status'] === 'paid' && str_starts_with((string)$j['paid_on'], $mon))));
$hr = (int)w2_now()->format('G');
$out = ph3(w2_now()->format('l j F Y'), ($hr < 12 ? 'Good morning' : ($hr < 18 ? 'Good afternoon' : 'Good evening')) . ', Jake', 'Here is your operation at a glance.', '<a class="b k sm" href="' . e($u . '&tab=add') . '">' . ui_i('plus', 16) . 'New project</a>')
    . '<div class="kpis">' . ui_kpi('alert', 'Needs your action', (string)count($need), 'Set pay, check photos, pay out', 'red') . ui_kpi('calendar', 'Live projects', (string)count($live), 'Offered, booked or in progress', 'blue')
    . ui_kpi('wallet', 'To pay', yen(array_sum(array_map('j2_total', $toPay))), count($toPay) . ' approved job(s)', 'amber') . ui_kpi('spark', 'Paid this month', yen($paidMon), w2_now()->format('F Y'), 'green') . '</div>';
foreach ($groups as $title => [$ic, $cls, $fn]) {
    $js = array_filter($all, $fn);
    $out .= ui_card($ic, $title, count($js) . ' job(s)', $js ? '<div class="jl">' . implode('', array_map($row3, $js)) . '</div>' : ui_empty($ic, 'None.'), $cls);
}
shell3($fl . $out, 'Dashboard · eStreet! Ops');
