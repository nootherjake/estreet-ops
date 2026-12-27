<?php
/**
 * eStreet! partner portal (work orders v2).
 *  - Job page: opened from the signed link in each email. Accept / decline, checklist photos, expenses.
 *  - Portal: sign in with an emailed link (no password). Jobs, payouts, statements, bank details.
 */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/workorders/lib2.php';
require_once dirname(__DIR__, 2) . '/workorders/tasks2.php';
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
$C = w2_cfg();
if (isset($_GET['slots']) && function_exists('av_public')) {
    // Public: open times only (no names, no counts) for the booking form.
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: public, max-age=300');
    $o = $_SERVER['HTTP_ORIGIN'] ?? ''; if (preg_match('~^https://(www\.)?estreet\.jp$~', $o)) header('Access-Control-Allow-Origin: ' . $o);
    echo json_encode(['updated' => date('c'), 'open' => (object)av_public()]); exit;
}
$self = strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '/hooks/portal.php';

const REASONS2 = [
    'unavailable' => ['Not available that day or time', 'その日時は都合が合わない'],
    'distance'    => ['Too far for me', '場所が遠い'],
    'job_type'    => ['Not a project I can do', '対応できない作業'],
    'pay'         => ['The pay does not work for me', '報酬が合わない'],
    'short'       => ['Not enough notice', '急すぎる'],
    'other'       => ['Other', 'その他'],
];
const STATUS2 = [
    'draft' => ['Not sent yet', '未送信', C_GREY], 'open' => ['Waiting for a partner', '募集中', C_BLUE], 'assigned' => ['Booked', '確定', C_GREEN],
    'in_progress' => ['In progress', '作業中', C_BLUE], 'submitted' => ['Photos sent, being checked', '確認中', C_AMBER], 'approved' => ['Approved, payment due', '承認済み・支払待ち', C_GREEN],
    'paid' => ['Paid', '支払済み', C_GREY], 'paused' => ['On hold', '保留', C_AMBER], 'cancelled' => ['Cancelled', 'キャンセル', C_RED],
];

function css2(): string { return ui_css(); }
/** Page frame. $tab: which tab is active in the bottom bar (null = no tab bar). */
function shell2(string $inner, string $title = 'eStreet! partner portal', ?string $tab = null): never {
    global $self;
    $em = me(); $P = $em ? p2_get($em) : null;
    if ($P && !viewing_as() && function_exists('pf_terms_banner')) $inner = pf_terms_banner($P) . $inner;
    if ($P && !viewing_as() && function_exists('rc_banner')) $inner = rc_banner($P) . $inner;
    $ini = $P ? strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim(preg_replace('/\(.*?\)/', '', $P['name']))), 0, 2)))) : '';
    $vb = viewing_as() ? '<div class="callout t-amber" style="margin:0;border-radius:0;justify-content:center"><span>Viewing as <b>' . e(p2_name(viewing_as())) . '</b> (read only, what they see) · <a href="' . e($self . '?endview') . '">Stop viewing</a></span></div>' : '';
    $bar = $vb . '<header class="appbar partner-appbar notranslate" translate="no"><meta charset="utf-8"><div class="in">' . ui_brand('Partner') . '<span class="sp"></span>'
        . ($P ? '<a class="ab" href="' . e($self . '?tab=profile') . '" title="My details / マイ情報"><span class="av">' . e($ini) . '</span></a>' : '') . '</div></header>';
    $tabs = '';
    if ($P && $tab !== null) {
        $t = fn($k, $ic, $l, $ja) => '<a class="' . ($tab === $k ? 'on' : '') . '"' . ($tab === $k ? ' aria-current="page"' : '') . ' href="' . e($self . '?tab=' . $k) . '">' . ui_i($ic, 20) . '<span lang="en">' . e($l) . '</span><small lang="ja">' . e($ja) . '</small></a>';
        $tabs = '<nav class="tabbar partner-tabs noprint notranslate" aria-label="Partner navigation / パートナーメニュー" translate="no">' . $t('jobs', 'briefcase', 'Projects', '案件') . $t('tasks', 'list', 'Tasks', 'タスク') . $t('avail', 'calendar', 'Slots', '空き枠') . $t('pay', 'wallet', 'Payouts', '支払') . $t('profile', 'user', 'Profile', '設定') . $t('support', 'phone', 'Support', 'サポート') . '</nav>';
    }
    $navCss = <<<'CSS'
.partner-tabs{box-sizing:border-box;display:grid;grid-template-columns:repeat(6,minmax(0,1fr));width:min(560px,calc(100% - 20px));max-width:none;gap:3px;padding:5px;border-radius:20px;background:rgba(255,255,255,.98)}
.partner-tabs a{min-width:0;min-height:54px;padding:7px 1px 6px;gap:3px;justify-content:center;border-radius:13px;font-size:11px;font-weight:700;line-height:1.1;color:#475569;overflow:hidden}
.partner-tabs a svg{width:20px;height:20px;flex:none;stroke-width:1.8}
.partner-tabs a span,.partner-tabs a small{display:block;max-width:100%;white-space:nowrap;text-align:center;line-height:1.1}
.partner-tabs a small{font-size:9.5px;font-weight:500;opacity:1;color:#64748b}
.partner-tabs a.on{background:#E8F0FE;color:#1D4ED8}.partner-tabs a.on small{color:#1D4ED8}
.partner-tabs a:focus-visible{outline:2px solid #1D4ED8;outline-offset:-2px}
@media(max-width:360px){.partner-tabs{width:calc(100% - 12px);gap:2px;padding:4px}.partner-tabs a{font-size:10px;gap:2px;padding:6px 0 5px}.partner-tabs a small{font-size:9px}}
CSS;
    echo ui_head($title, $navCss) . '<body>' . $bar . '<main class="wrap fade-in">' . $inner . '</main>' . $tabs . upload_js() . '</body></html>';
    exit;
}
function j2_any_photos(array $j): int { return array_sum(array_map(fn($t) => count($t['before'] ?? []) + count($t['after'] ?? []), $j['checklist'] ?? [])); }
/** Status chip. A project recorded as done with no photos is not "approved": nobody checked any photos. */
function pill2(string $s, ?array $j = null): string {
    [$en, $ja, $c] = STATUS2[$s] ?? [$s, '', C_GREY];
    if ($s === 'approved' && $j !== null && j2_any_photos($j) === 0 && empty($j['approved_override'])) [$en, $ja, $c] = ['Recorded as done, payment due', '完了として記録・支払待ち', C_BLUE];
    return ui_chip($en . ' · ' . $ja, ui_tone($c));
}
function flash(string $m, bool $err = false): string { return $m === '' ? '' : '<div class="flash' . ($err ? ' err' : '') . '">' . ui_i($err ? 'alert' : 'checkc', 20) . '<div>' . $m . '</div></div>'; }
/** Phones send big photos; shrink them in the browser before upload so they fit the server limit. */
function upload_js(): string {
    return <<<'JS'
<script>
document.querySelectorAll('input[type=file][data-auto]').forEach(function(inp){
  inp.addEventListener('change', async function(){
    var f = inp.form, files = Array.from(inp.files || []); if (!files.length) return;
    var lab = inp.closest('label'); if (lab) lab.firstChild.textContent = 'Uploading… アップロード中… ';
    var errs = [];
    for (const file of files) {
      var blob = file; var taken = await exifDate(file);
      try {
        var bmp = await createImageBitmap(file); var s = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
        var c = document.createElement('canvas'); c.width = Math.round(bmp.width * s); c.height = Math.round(bmp.height * s);
        c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
        blob = await new Promise(function(r){ c.toBlob(r, 'image/jpeg', 0.82); }) || file;
      } catch (e) {}
      var fd = new FormData(f); fd.delete(inp.name); fd.append(inp.name.replace('[]',''), blob, 'photo.jpg');
      fd.append('taken', taken);
      try { var res = await fetch(f.action, {method: 'POST', body: fd, credentials: 'same-origin'}); var txt = (await res.text()).trim(); if (txt !== 'ok') errs.push(txt); } catch (e) { errs.push('net'); }
    }
    if (errs.length) { try { sessionStorage.setItem('upErr', errs.indexOf('need_before') >= 0 ? 'Add the before photo first. 先に作業前の写真を追加してください。' : 'Some photos could not be saved. Please try again, or message us. 一部の写真を保存できませんでした。もう一度お試しいただくか、ご連絡ください。'); } catch (e) {} }
    location.reload();
  });
});
async function exifDate(file){try{var b=new DataView(await file.slice(0,131072).arrayBuffer());if(b.getUint16(0)!==0xFFD8)return '';var o=2;while(o<b.byteLength-4){var m=b.getUint16(o),l=b.getUint16(o+2);if(m===0xFFE1&&b.getUint32(o+4)===0x45786966){var t=o+10,le=b.getUint16(t)===0x4949;var u16=function(p){return b.getUint16(p,le);},u32=function(p){return b.getUint32(p,le);};var best='';var scan=function(p,d){if(d>2)return;var n=u16(p);for(var i=0;i<n;i++){var e=p+2+i*12,tag=u16(e);if(tag===0x8769){scan(t+u32(e+8),d+1);}else if(tag===0x9003||tag===0x0132){var off=t+u32(e+8),s='';for(var k=0;k<19;k++)s+=String.fromCharCode(b.getUint8(off+k));if(tag===0x9003||!best)best=s;}}};scan(t+u32(t+4),0);return /^\d{4}:\d{2}:\d{2} \d{2}:\d{2}/.test(best)?best.replace(/^(\d{4}):(\d{2}):(\d{2}) /,'$1-$2-$3 '):'';}if((m&0xFF00)!==0xFF00)break;o+=2+l;}}catch(e){}return '';}
try { var em = sessionStorage.getItem('upErr'); if (em) { sessionStorage.removeItem('upErr'); var d = document.createElement('div'); d.className = 'callout t-amber'; d.style.margin = '12px 0'; d.textContent = em; var mm = document.querySelector('main') || document.body; mm.insertBefore(d, mm.firstChild); } } catch (e) {}
</script>
JS;
}
function same_origin(): bool {
    $o = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
    return $o === '' || parse_url($o, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? '');
}

/* ======================= session (email-link sign in) ======================= */
function viewing_as(): ?string {
    static $v = false;
    if ($v !== false) return $v;
    $c = explode('|', (string)($_COOKIE['w2v'] ?? '')); $v = null;
    if (count($c) === 3 && (int)$c[1] > time() && hash_equals(viewas_sig($c[0], (int)$c[1]), $c[2]) && p2_get($c[0])) $v = strtolower($c[0]);
    return $v;
}
function me(): ?string {
    if (viewing_as()) return viewing_as();
    static $who = false;
    if ($who !== false) return $who;
    $t = (string)($_COOKIE['w2p'] ?? '');
    $who = $t !== '' ? p2_token_use('sess', $t, false) : null;
    // Stay signed in: each visit pushes the session out to 90 days again.
    if ($who) {
        $f = 'tokens/' . hash('sha256', $t) . '.json'; $r = w2_read($f, null);
        if ($r && $r['exp'] < time() + 86400 * 80) { $r['exp'] = time() + SESS_DAYS * 86400; w2_write($f, $r); cookie2($t, $r['exp']); }
    }
    return $who;
}
const SESS_DAYS = 90;
function sign_in_as(string $em): void { cookie2(p2_token_new('sess', $em, 86400 * SESS_DAYS), time() + 86400 * SESS_DAYS); }
function csrf2(): string { return substr(hash_hmac('sha256', 'csrf|' . ($_COOKIE['w2p'] ?? ''), wo_key()), 0, 32); }
function cookie2(string $v, int $exp): void { setcookie('w2p', $v, ['expires' => $exp, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']); }

/* Task-only sessions use separate tokens and are dispatched before ANY
 * delivery-partner route (including signed job links, uploads and applications).
 * They cannot fall through to the regular partner action handlers. */
if (isset($_GET['tk'])) {
    header('Cache-Control: no-store');
    try { $session = t2_consume_link(t2_text($_GET['tk'], 64)); }
    catch (Throwable $err) { $session = null; }
    if ($session === null) shell2('<div class="card p"><h2>Task sign-in link expired or invalid</h2><a href="' . e($self) . '">Request a new link</a></div>');
    // Do not retain a prior delivery-partner identity on this browser.
    cookie2('', time() - 3600);
    setcookie('w2v', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    t2_cookie($session, time() + 7 * 86400);
    header('Location: ' . $self . '?tab=tasks'); exit;
}
if (isset($_COOKIE[T2_COOKIE])) {
    header('Cache-Control: no-store');
    $token = t2_text($_COOKIE[T2_COOKIE], 64);
    if (isset($_GET['logout'])) {
        try { t2_revoke($token); } catch (Throwable $err) {}
        t2_cookie('', time() - 3600); header('Location: ' . $self); exit;
    }
    try { $taskEmail = t2_session_identity($token); }
    catch (Throwable $err) { http_response_code(503); exit('Tasks temporarily unavailable.'); }
    if ($taskEmail === null) { t2_cookie('', time() - 3600); header('Location: ' . $self); exit; }
    $msg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!same_origin() || !hash_equals(t2_csrf($token), t2_text($_POST['csrf'] ?? '', 64))) {
            http_response_code(403); exit('Invalid task request.');
        }
        $act = $_POST['act'] ?? '';
        if ($act === 'support_duty') {
            if (!s2_is_operator($taskEmail)) { http_response_code(403); exit('Invalid support request.'); }
            $result = s2_duty($taskEmail, (string)($_POST['hours'] ?? ''));
            $msg = flash(e($result), $result !== 'Support duty updated.');
        } elseif ($act === 'task_update') {
            try { $ok = t2_worker_save($taskEmail, true, $_POST); }
            catch (Throwable $err) { $ok = false; }
            $msg = flash($ok ? 'Saved. 保存しました。' : 'Unable to save this task. Reload or check its status and result.', !$ok);
        } else { http_response_code(403); exit('Invalid task request.'); }
    }
    try { $page = t2_worker_page($taskEmail, true, t2_csrf($token), $self . '?tab=tasks'); }
    catch (Throwable $err) { http_response_code(503); exit('Tasks temporarily unavailable.'); }
    echo ui_head('Tasks · eStreet!') . '<body><header class="appbar"><div class="in">' . ui_brand('Tasks · タスク') . '<span class="sp"></span><a class="ab" href="' . e($self . '?logout') . '">' . ui_i('logout', 20) . ' Sign out</a></div></header><main class="wrap fade-in">' . $msg . s2_operator_card($taskEmail, $self . '?tab=tasks', t2_csrf($token)) . $page . '</main></body></html>';
    exit;
}

/* Admin view-as: opened from the Partners page, read only, ends after 30 minutes. */
if (isset($_GET['as'], $_GET['x'], $_GET['s'])) {
    $em = strtolower((string)$_GET['as']); $x = (int)$_GET['x'];
    if ($x > time() && hash_equals(viewas_sig($em, $x), (string)$_GET['s']) && p2_get($em))
        setcookie('w2v', "$em|$x|" . viewas_sig($em, $x), ['expires' => $x, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    header('Location: ' . $self); exit;
}
if (isset($_GET['endview'])) { setcookie('w2v', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']); header('Location: ' . $self); exit; }
if (viewing_as() && $_SERVER['REQUEST_METHOD'] === 'POST') shell2('<div class="card p"><h2>Read only</h2><p class="muted">You are viewing as ' . e(p2_name(viewing_as())) . '. Nothing was changed.</p><a class="b k" href="' . e($self) . '">Back</a></div>');
if (isset($_GET['k'])) {
    $em = p2_token_use('login', (string)$_GET['k'], true);
    if (!$em || !p2_get($em)) shell2('<div class="card p"><h2>This sign-in link has expired</h2><p class="muted">ログインリンクの有効期限が切れています。</p><a class="b k" href="' . e($self) . '">Get a new link · 新しいリンクを送る</a></div>');
    sign_in_as($em);
    header('Location: ' . $self); exit;
}
if (isset($_GET['logout'])) { $t = (string)($_COOKIE['w2p'] ?? ''); if (preg_match('/^[a-f0-9]{48}$/', $t)) @unlink(w2_data('tokens/' . hash('sha256', $t) . '.json')); cookie2('', time() - 3600); header('Location: ' . $self); exit; }

/* ======================= job page (signed link) ======================= */
if (isset($_GET['j'], $_GET['e'], $_GET['t'])) {
    $code = (string)$_GET['j']; $em = strtolower((string)$_GET['e']);
    if (!j2_link_ok($code, $em, (string)$_GET['t'])) shell2('<div class="card p"><h2>Link not valid</h2><p class="muted">このリンクは無効です。</p></div>');
    $j = j2_load($code);
    if (!$j || $j['status'] === 'draft') shell2('<div class="card p"><h2>Project not found</h2><p class="muted">見つかりません。</p></div>');
    $base = j2_link($code, $em);
    $mine = $j['assigned'] === $em;

    if (isset($_GET['img'])) {
        $f = basename((string)$_GET['img']);
        $isCust = str_starts_with($f, 'cust_');
        if (($isCust && ($j['assigned'] && !$mine)) || (!$isCust && !$mine)) { http_response_code(404); exit; }
        img_send(j2_dir($code) . '/' . $f);
    }

    if (isset($_GET['sheet'])) { if (!$mine || $j['status'] === 'open') { http_response_code(404); shell2('<div class="card p">Not found.</div>'); } echo project_sheet_page($j); exit; }
    $msg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && same_origin()) {
        $act = (string)($_POST['act'] ?? '');
        $name = p2_name($em);
        // Acting from the emailed job link signs the partner in to the portal on this browser.
        if ($act !== '' && me() !== $em) sign_in_as($em);
        if ($act === 'accept' || $act === 'decline') {
            $reason = (string)($_POST['reason'] ?? ''); $note = trim(mb_substr((string)($_POST['note'] ?? ''), 0, 500));
            $res = j2_locked($code, function (&$j) use ($act, $em, $reason, $note, $name) {
                if ($act === 'accept') {
                    if ($j['status'] !== 'open' || $j['assigned']) return $j['assigned'] === $em ? 'mine' : 'gone';
                    $j['assigned'] = $em; $j['status'] = 'assigned'; $j['accepted_at'] = date('c');
                    $j['responses'][] = ['email' => $em, 'action' => 'accept', 'reason' => '', 'note' => '', 'at' => date('c')];
                    j2_note($j, "$name accepted"); return 'accepted';
                }
                if (!isset(REASONS2[$reason])) return 'need_reason';
                $was = $j['assigned'] === $em;
                if ($was && !in_array($j['status'], ['assigned', 'paused'], true)) return 'too_late';
                $j['responses'][] = ['email' => $em, 'action' => 'decline', 'reason' => $reason, 'note' => $note, 'at' => date('c')];
                if ($was) { $j['assigned'] = null; $j['accepted_at'] = null; if ($j['status'] === 'assigned') $j['status'] = 'open'; j2_note($j, "$name dropped the project ($reason)"); return 'dropped'; }
                j2_note($j, "$name declined ($reason)"); return 'declined';
            });
            $j = j2_load($code);
            $when = $j['day'] ? day_short($j['day']) . ' ' . $j['time'] : '';
            if ($res === 'accepted') {
                try { if (function_exists('bc_customer_sync')) bc_customer_sync($code); } catch (Throwable $e) { w2_log('staffing update pending: ' . $code); }
                j2_email($j, 'confirmed', $em);
                w2_alert("Accepted: {$j['code']} $when", "$name accepted {$j['code']} ($when, {$j['name']}).", false, $j['code']);
                $msg = flash('<b>Booked! This project is yours.</b><br><span class="muted">この案件はあなたに決まりました。発注内容をメールでお送りしました。</span><br><a class="b k sm" style="margin-top:10px;display:inline-flex" href="' . e($self) . '">Go to my projects · 自分の案件へ</a>');
            } elseif ($res === 'gone') $msg = flash('<b>Sorry, another partner took this project.</b><br><span class="muted">他のパートナーに決まりました。</span>', true);
            elseif ($res === 'declined' || $res === 'dropped') {
                w2_alert(($res === 'dropped' ? 'Partner dropped' : 'Declined') . ": {$j['code']} $when", "$name " . ($res === 'dropped' ? 'dropped' : 'declined') . " {$j['code']}.\nReason: " . REASONS2[$reason][0] . ($note !== '' ? "\nNote: $note" : '') . ($res === 'dropped' ? "\n\nThe project is open again and has been re-sent to the other partners." : ''), $res === 'dropped', $j['code']);
                if ($res === 'dropped') {
                    try { if (function_exists('bc_customer_sync')) bc_customer_sync($code); } catch (Throwable $e) { w2_log('staffing update pending: ' . $code); }
                    foreach (j2_to_offer($j) as $p) if ($p !== $em) j2_email($j, 'offer', $p);
                }
                $msg = flash('<b>Thanks, noted.</b> <span class="muted">承知しました。</span>');
            } elseif ($res === 'need_reason') { $msg = flash('Please choose a reason. 理由を選んでください。', true); $_GET['do'] = 'decline'; }
            elseif ($res === 'too_late') $msg = flash('You have already started this project. Message us instead. · 作業開始後は連絡でお知らせください。', true);
        }
        if ($mine && in_array($j['status'], ['assigned', 'in_progress', 'paused'], true) && $act === 'photo' && isset($_FILES['photo'])) {
            $tid = (string)($_POST['task'] ?? ''); $side = ($_POST['side'] ?? '') === 'after' ? 'after' : 'before';
            $taken = preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', (string)($_POST['taken'] ?? '')) ? substr((string)$_POST['taken'], 0, 19) : '';
            $up = $_FILES['photo']; $tmp = is_array($up['tmp_name']) ? $up['tmp_name'][0] : $up['tmp_name'];
            $fname = $side . '_' . preg_replace('/[^a-f0-9]/', '', $tid) . '_' . bin2hex(random_bytes(4)) . '.jpg';
            $okUp = $tmp && is_uploaded_file($tmp) && img_store($tmp, j2_dir($code) . '/' . $fname);
            $r = $okUp ? j2_locked($code, function (&$j) use ($tid, $side, $fname, $taken) {
                foreach ($j['checklist'] as &$t) if ($t['id'] === $tid) {
                    if ($side === 'after' && empty($t['before'])) return 'need_before';
                    $t[$side][] = ['f' => $fname, 'at' => date('c')] + ($taken !== '' ? ['taken' => $taken, 'offday' => (!empty($j['day']) && substr($taken, 0, 10) !== $j['day'])] : []);
                    if (!$j['checkin_at']) { $j['checkin_at'] = date('c'); $j['status'] = 'in_progress'; j2_note($j, 'Started (first before photo)'); }
                    return 'ok';
                }
                return 'no task';
            }) : 'bad file';
            if ($r !== 'ok') @unlink(j2_dir($code) . '/' . $fname);
            if (!empty($_SERVER['HTTP_SEC_FETCH_MODE']) && $_SERVER['HTTP_SEC_FETCH_MODE'] === 'cors') { header('Content-Type: text/plain'); echo $r; exit; }
            $msg = $r === 'ok' ? flash('Photo saved. 写真を保存しました。') : flash($r === 'need_before' ? 'Add the before photo first. 先に作業前の写真を追加してください。' : 'That file could not be saved. Please try a photo. 保存できませんでした。', true);
            $j = j2_load($code);
        }
        if ($mine && $act === 'delphoto' && in_array($j['status'], ['assigned', 'in_progress'], true)) {
            $f = basename((string)($_POST['f'] ?? ''));
            j2_locked($code, function (&$j) use ($f) { foreach ($j['checklist'] as &$t) foreach (['before', 'after'] as $s) $t[$s] = array_values(array_filter($t[$s], fn($p) => $p['f'] !== $f)); });
            @unlink(j2_dir($code) . '/' . $f); $j = j2_load($code); $msg = flash('Photo removed. 写真を削除しました。');
        }
        if ($mine && $act === 'submit' && $j['status'] === 'in_progress') {
            [$a, $n] = j2_photo_count($j, 'after'); [$b] = j2_photo_count($j, 'before');
            $fare = isset($_POST['fare']) ? max(0, (int)$_POST['fare']) : null;
            if ($a < $n || $b < $n) $msg = flash('Every item needs a before and an after photo. 全項目に作業前・作業後の写真が必要です。', true);
            elseif (($j['travel']['mode'] ?? '') === 'actual' && $fare === null) $msg = flash('Enter your train or bus fare. 交通費を入力してください。', true);
            else {
                j2_locked($code, function (&$j) use ($fare) { $j['status'] = 'submitted'; $j['submitted_at'] = date('c'); if ($fare !== null) $j['fare'] = $fare; j2_note($j, 'Completion photos sent' . ($fare !== null ? ", fare ¥$fare" : '')); });
                $j = j2_load($code);
                w2_alert("Check photos: {$j['code']}", p2_name($em) . " finished {$j['code']} ({$j['name']}) and sent the completion photos.\nPlease check and approve within " . $C['review_days'] . " days.\n\n" . $C['admin_url'] . '?admin&job=' . rawurlencode($j['code']), false, $j['code']);
                $msg = flash('<b>Sent. Thank you!</b> We will check your photos and confirm your payment date.<br><span class="muted">送信しました。写真を確認のうえ、支払日をお知らせします。</span>');
            }
        }
        // Team lead lists who is coming. eStreet sets each person's pay.
        if ($mine && $act === 'crew_add' && j2_headcount($j) > 1 && !in_array($j['status'], ['paid', 'cancelled', 'approved'], true)) {
            $nm = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 80)); $ph = trim(mb_substr((string)($_POST['phone'] ?? ''), 0, 30));
            if ($nm !== '') {
                j2_locked($code, function (&$j) use ($nm, $ph, $name) {
                    $j['crew'][] = ['id' => bin2hex(random_bytes(4)), 'name' => $nm, 'email' => '', 'phone' => $ph, 'source' => 'via ' . $name, 'pay' => null, 'via' => 'lead', 'pay_method' => 'bank_transfer', 'paid_on' => null, 'added' => date('c'), 'by' => 'lead'];
                    j2_note($j, "$name added $nm to the team");
                });
                $j = j2_load($code);
                w2_alert("Team member added: {$j['code']}", "$name added $nm to the team for {$j['code']}. Set their pay in the admin page.\n\n" . $C['admin_url'] . '?admin&job=' . rawurlencode($j['code']), false, $j['code']);
                $msg = flash('Added ' . e($nm) . '. 追加しました。');
            }
        }
        if ($mine && $act === 'adj_reply') {
            $aid = (string)($_POST['aid'] ?? ''); $txt = trim(mb_substr((string)($_POST['text'] ?? ''), 0, 1500)); $agree = ($_POST['agree'] ?? '') === '1';
            if (!$agree && $txt === '') $msg = flash('Please write your reply. ご返信を入力してください。', true);
            else {
                $ok = j2_locked($code, function (&$j) use ($aid, $txt, $agree) { foreach ($j['adjust'] ?? [] as $i => $a) if ($a['id'] === $aid && in_array($a['status'], ['proposed', 'acknowledged', 'disputed'], true)) {
                    $j['adjust'][$i]['replies'][] = ['at' => date('c'), 'text' => $txt, 'agree' => $agree]; $j['adjust'][$i]['status'] = $agree ? 'acknowledged' : 'disputed'; j2_note($j, 'Partner ' . ($agree ? 'agreed to' : 'replied to') . ' an adjustment'); return true; } return false; });
                if ($ok) { w2_alert('Reply on a pay adjustment: ' . $code, p2_name($em) . ($agree ? ' agreed' : ' replied') . ($txt !== '' ? ': ' . $txt : '.') . "\n\n" . $C['admin_url'] . '?admin&job=' . rawurlencode($code), true, $code); $msg = flash('Thank you, we have your reply. ありがとうございます。返信を受け付けました。'); }
            }
            $j = j2_load($code);
        }
        if ($mine && $act === 'expense' && !in_array($j['status'], ['paid', 'cancelled'], true)) {
            $what = trim(mb_substr((string)($_POST['what'] ?? ''), 0, 120)); $amt = (int)($_POST['amount'] ?? 0);
            $up = $_FILES['receipt'] ?? null; $tmp = $up ? (is_array($up['tmp_name']) ? $up['tmp_name'][0] : $up['tmp_name']) : '';
            $fname = 'receipt_' . bin2hex(random_bytes(5)) . '.jpg';
            if ($what === '' || $amt <= 0) $msg = flash('Enter what you bought and the amount. 品目と金額を入力してください。', true);
            elseif (!$tmp || !is_uploaded_file($tmp) || !img_store($tmp, j2_dir($code) . '/' . $fname)) $msg = flash('Please add a photo of the receipt. 領収書の写真を添付してください。', true);
            else {
                j2_locked($code, function (&$j) use ($what, $amt, $fname) { $j['expenses'][] = ['id' => bin2hex(random_bytes(4)), 'what' => $what, 'amount' => $amt, 'receipt' => $fname, 'status' => 'pending', 'at' => date('c'), 'note' => '']; j2_note($j, "Expense claimed: $what ¥$amt"); });
                $j = j2_load($code);
                w2_alert("Expense to approve: {$j['code']} ¥$amt", p2_name($em) . " claimed ¥$amt for \"$what\" on {$j['code']}.\n\n" . $C['admin_url'] . '?admin&job=' . rawurlencode($j['code']), false, $j['code']);
                $msg = flash('Expense sent for approval. 立替経費を申請しました。');
            }
        }
        if ($mine && $act === 'issue' && !in_array($j['status'], ['paid', 'cancelled'], true)) {
            $kind = isset(ISSUE_KINDS[$_POST['kind'] ?? '']) ? (string)$_POST['kind'] : 'other';
            $what = trim(mb_substr((string)($_POST['what'] ?? ''), 0, 800));
            $up = $_FILES['photo'] ?? null; $tmp = $up ? (is_array($up['tmp_name']) ? $up['tmp_name'][0] : $up['tmp_name']) : '';
            $fname = '';
            if ($tmp && is_uploaded_file($tmp)) { $fname = 'issue_' . bin2hex(random_bytes(5)) . '.jpg'; if (!img_store($tmp, j2_dir($code) . '/' . $fname)) $fname = ''; }
            if ($what === '') $msg = flash('Tell us what happened. 内容を入力してください。', true);
            else {
                j2_locked($code, function (&$j) use ($kind, $what, $fname, $em) { $j['issues'][] = ['id' => bin2hex(random_bytes(4)), 'kind' => $kind, 'what' => $what, 'photo' => $fname, 'by' => $em, 'at' => date('c'), 'resolved' => false]; j2_note($j, 'Issue reported: ' . ISSUE_KINDS[$kind][0]); });
                $j = j2_load($code);
                w2_alert("Issue on {$j['code']}: " . ISSUE_KINDS[$kind][0], p2_name($em) . " reported a problem on {$j['code']} ({$j['name']}).\n\n" . ISSUE_KINDS[$kind][0] . "\n$what" . ($fname ? "\n\n(Photo attached on the project page.)" : '') . "\n\n" . $C['admin_url'] . '?admin&job=' . rawurlencode($j['code']), true, $j['code']);
                $msg = flash('<b>Sent. We will get back to you straight away.</b><br><span class="muted">送信しました。すぐにご連絡します。</span>');
            }
        }
        $mine = $j['assigned'] === $em;
    }

    $declined = (bool)array_filter($j['responses'], fn($r) => $r['email'] === $em && $r['action'] === 'decline');
    $out = '<a href="' . e($self) . '" style="display:inline-flex;align-items:center;gap:6px;margin:0 0 12px;font-weight:600;text-decoration:none">' . ui_i('back', 18) . 'My projects · 自分の案件</a>'
        . $msg . '<section class="hero"><div class="row">' . ui_dt((string)$j['day'], 'lg') . '<div class="grow"><span class="code">' . e($j['code']) . '</span>'
        . (($hn = j2_cust_name($j, $mine)) !== ''
            ? '<h1 style="margin-top:8px">' . e($hn) . '</h1><div class="sub">' . e($j['day'] ? day_en($j['day']) . ' · ' . day_ja($j['day']) : 'Date to be confirmed · 日程調整中') . ($j['time'] ? ' · Start 開始 ' . e($j['time']) : '') . '</div></div></div>'
            : '<h1 style="margin-top:8px">' . e($j['day'] ? day_en($j['day']) : 'Date to be confirmed') . '</h1><div class="sub">' . e($j['day'] ? day_ja($j['day']) : '') . ($j['time'] ? ' · Start 開始 ' . e($j['time']) : '') . '</div></div></div>')
        . '<div class="meta">' . pill2($j['status'], $j) . '<span class="mt">' . ui_i('briefcase', 15) . e(type_name($j)) . '</span><span class="mt">' . ui_i('yen', 15) . e(yen($j['pay'])) . '</span></div></section>';
    $showAddr = $mine;
    $st = j2_station($j); $mp = j2_maps($j, $showAddr);
    $stl = $st !== '' ? '<div class="note" style="margin-top:12px;display:flex;gap:10px;align-items:center">' . ui_i('train', 18) . '<div><span class="muted">Nearest station · 最寄駅</span><br><b>' . e($st) . '</b></div></div>' : '';
    $cn = j2_cust_name($j, $showAddr); $cl = $cn !== '' ? '<div class="note" style="margin-top:12px;display:flex;gap:10px;align-items:center">' . ui_i('user', 18) . '<div><span class="muted">Customer · お客様</span><br><b>' . e($cn) . '</b></div></div>' : '';
    $stl = $cl . $stl;
    if ($showAddr) {
        $wb = '<div style="font-size:17px;font-weight:650;line-height:1.5">' . nl2br(e(j2_full_addr($j) ?: '—')) . '</div>' . $stl
            . (trim($j['access'] ?? '') !== '' ? '<div class="note" style="margin-top:10px"><b>Getting in · 入館方法</b><br>' . nl2br(e(trim($j['access']))) . '</div>' : '')
            . ($mp ? '<a class="b w" style="margin-top:12px" href="' . e($mp) . '">' . ui_i('map', 18) . 'Open in Google Maps · 地図を開く</a>' : '');
    } else {
        $wb = '<div style="font-size:17px;font-weight:650">' . e(j2_area($j) ?: 'Tokyo area · 東京都内') . '</div>' . $stl
            . '<div class="muted" style="margin-top:10px;display:flex;gap:8px">' . ui_i('shield', 16) . '<span>The full address, room number and entry details appear here when you accept. · 住所・部屋番号・入館方法は、受けた後に表示されます。</span></div>'
            . ($mp ? '<a class="b w" style="margin-top:12px" href="' . e($mp) . '">' . ui_i('train', 18) . 'Station on the map · 駅を地図で見る</a>' : '');
    }
    if ($mine) $wb .= '<a class="b w noprint" style="margin-top:10px" href="' . e($base . '&sheet=1') . '" target="_blank">' . ui_i('file', 18) . 'Project sheet: print or save as PDF · 案件書（印刷・PDF）</a>';
    $out .= ui_card('pin', 'Where', '場所', $wb, 'c-blue');
    $dr = j2_detail_rows($j);
    if ($dr) $out .= ui_card('list', 'About the project', '案件の詳細', terms_html($dr));
    [$ten, $tja] = travel_txt($j);
    if (j2_headcount($j) > 1) {
        [$te, $tj] = j2_team_txt($j);
        $list = ''; foreach (j2_crew($j) as $c) $list .= '<li><b>' . e($c['name']) . '</b>' . ($mine && ($c['via'] ?? 'lead') === 'lead' && $c['pay'] !== null ? ' · ' . yen((int)$c['pay']) . ' <span class="muted">(paid to you to pass on · あなた経由)</span>' : '') . '</li>';
        $canAdd = $mine && !in_array($j['status'], ['paid', 'cancelled', 'approved'], true);
        $out .= ui_card('users', 'Team', 'チーム · ' . j2_headcount($j) . '名', '<p style="margin:0 0 8px"><b>' . e($te) . '</b><br><span class="muted">' . e($tj) . '</span></p>'
            . ($list !== '' ? '<ul style="margin:6px 0 10px;padding-left:18px;line-height:1.8">' . $list . '</ul>' : '')
            . ($canAdd ? '<details><summary>Add who is coming · メンバーを追加</summary><form method="post" action="' . e($base) . '" style="margin-top:8px"><input type="hidden" name="act" value="crew_add"><input type="text" name="name" placeholder="Name · 氏名" required><input type="tel" name="phone" placeholder="Phone (optional) · 電話（任意）"><button class="k">Add · 追加</button></form></details>' : ''), 'c-violet');
    }
    $out .= ui_card('wallet', 'Pay', '報酬', '<div class="big-money">' . yen($j['pay']) . '</div>' . ($mine && j2_crew_lead($j) ? '<div class="muted" style="margin-top:4px">+ ' . yen(j2_crew_lead($j)) . ' for your team (to pass on) · チーム分 = <b>' . yen((int)$j['pay'] + j2_crew_lead($j)) . '</b></div>' : '') . '<div class="muted" style="margin-top:6px">' . e($ten) . ' · ' . e($tja) . '</div>'
        . ($j['partner_note'] !== '' ? '<div class="note" style="margin-top:12px"><b>Note from eStreet!</b><br>' . nl2br(e($j['partner_note'])) . '</div>' : ''), 'c-green');

    // accept / decline
    if ($j['status'] === 'open' && !$j['assigned']) {
        if (($_GET['do'] ?? '') === 'decline' && !$declined) {
            $o = ''; foreach (REASONS2 as $k => [$en, $ja]) $o .= '<label class="opt"><input type="radio" name="reason" value="' . $k . '"> ' . e($en) . '<small>' . e($ja) . '</small></label>';
            $out .= ui_card('flag', 'Why can\'t you take it?', '理由を選んでください。', '<form method="post" action="' . e($base) . '"><input type="hidden" name="act" value="decline">' . $o . '<textarea name="note" rows="2" placeholder="Anything else? (optional) 補足（任意）"></textarea><button class="k">Send · 送信</button></form>'
                . '<form method="post" action="' . e($base) . '"><input type="hidden" name="act" value="accept"><button class="g">' . ui_i('check', 18) . 'Accept instead · 受ける</button></form>');
        } else {
            $out .= '<div class="sticky-cta"><div style="display:flex;justify-content:space-between;align-items:baseline;gap:10px;padding:2px 4px 6px"><h2>' . ($declined ? 'You declined this project' : 'Can you do this project?') . '</h2><b style="font-size:18px">' . yen($j['pay']) . '</b></div><p class="muted" style="margin:0 4px 8px">' . ($declined ? '辞退済みです。気が変わった場合は受けられます。' : 'この案件を受けられますか？ 先に受けた方に決まります。断っても問題ありません。') . '</p>'
                . '<div class="btn-row"><form method="post" action="' . e($base) . '" style="flex:2"><input type="hidden" name="act" value="accept"><button class="g">' . ui_i('check', 18) . 'Accept · 受ける</button></form>'
                . ($declined ? '' : '<a class="b w" style="flex:1" href="' . e($base . '&do=decline') . '">Decline · 断る</a>') . '</div></div>';
        }
    } elseif ($j['assigned'] && !$mine) {
        shell2($out . '<div class="callout t-blue"><span class="ib">' . ui_i('users', 18) . '</span><div><b>Another partner has this project</b><div class="muted">他のパートナーに決まりました。</div></div></div>', 'Project ' . $j['code'], me() ? 'jobs' : null);
    }

    // job content
    $cust = '';
    foreach ($j['cust_photos'] as $p) $cust .= '<a href="' . e($base . '&img=' . rawurlencode($p)) . '"><img src="' . e($base . '&img=' . rawurlencode($p)) . '" alt=""></a>';
    if ($cust) $out .= ui_card('image', 'Photos from the customer', 'お客様からの写真', '<div class="thumbs">' . $cust . '</div>');

    if ($mine) {
        $canEdit = in_array($j['status'], ['assigned', 'in_progress'], true);
        [$bd, $n] = j2_photo_count($j, 'before'); [$ad] = j2_photo_count($j, 'after');
        $tasks = '';
        foreach ($j['checklist'] as $t) {
            $ok = $t['before'] && $t['after'];
            $th = function (string $side) use ($t, $base, $canEdit) {
                $h = '';
                foreach ($t[$side] as $p) $h .= '<span style="display:inline-block;position:relative"><a href="' . e($base . '&img=' . rawurlencode($p['f'])) . '"><img src="' . e($base . '&img=' . rawurlencode($p['f'])) . '" alt=""></a>'
                    . ($canEdit ? '<form method="post" action="' . e($base) . '" style="display:inline"><input type="hidden" name="act" value="delphoto"><input type="hidden" name="f" value="' . e($p['f']) . '"><button title="Remove" style="position:absolute;top:2px;right:4px;width:22px;height:22px;padding:0;margin:0;border-radius:11px;background:rgba(0,0,0,.6);color:#fff;font-size:13px">×</button></form>' : '') . '</span>';
                return $h;
            };
            $upl = fn(string $side, string $lab) => $canEdit ? '<form method="post" action="' . e($base) . '" enctype="multipart/form-data" style="display:inline-block;margin-right:6px"><input type="hidden" name="act" value="photo"><input type="hidden" name="task" value="' . e($t['id']) . '"><input type="hidden" name="side" value="' . $side . '"><label class="up">' . $lab . ' <input type="file" name="photo[]" accept="image/*" multiple data-auto onchange="if(!window.fetch)this.form.submit()"></label><noscript><button class="sm k">Upload</button></noscript></form>' : '';
            $tasks .= '<div class="task' . ($ok ? ' ok' : '') . '"><div class="tt"><span class="tick">' . ui_i('check', 14) . '</span><div>' . e($t['en']) . ($t['ja'] !== '' ? '<div class="muted" style="font-weight:500">' . e($t['ja']) . '</div>' : '') . '</div></div>'
                . '<div class="side"><div><div class="sl">Before · 作業前</div><div class="thumbs">' . $th('before') . '</div>' . $upl('before', ui_i('camera', 15) . ' Add before photos · 作業前の写真を追加')
                . '</div><div><div class="sl">After · 作業後</div><div class="thumbs">' . $th('after') . '</div>' . ($t['before'] ? $upl('after', ui_i('camera', 15) . ' Add after photos · 作業後の写真を追加') : ($canEdit ? '<div class="muted" style="margin-top:6px">Add the before photo first. 先に作業前の写真を追加してください。</div>' : '')) . '</div></div></div>';
        }
        $submit = '';
        if ($j['status'] === 'in_progress') {
            $ready = $ad >= $n && $bd >= $n;
            $fare = ($j['travel']['mode'] ?? '') === 'actual' ? '<input type="number" name="fare" min="0" placeholder="Train or bus fare, round trip (¥) · 往復交通費（円）" required>' : '';
            $submit = '<form method="post" action="' . e($base) . '"><input type="hidden" name="act" value="submit">' . $fare . '<button class="g"' . ($ready ? '' : ' disabled') . '>' . ui_i('send', 18) . 'Finish and send photos · 完了報告を送信</button></form>'
                . ($ready ? '' : '<p class="muted">Every item needs a before and an after photo. · 全項目に作業前・作業後の写真が必要です。</p>');
        }
        $pct = $n ? (int)round(($bd + $ad) / (2 * $n) * 100) : 0;
        $out .= ui_card('camera', 'Checklist', 'チェックリスト · Before photos ' . $bd . '/' . $n . ' · After photos ' . $ad . '/' . $n,
            '<div class="prog"><i style="width:' . $pct . '%"></i></div>'
            . ($j['status'] === 'assigned' ? '<div class="callout t-blue" style="margin:14px 0 0"><span class="ib">' . ui_i('camera', 16) . '</span><div>Add a <b>before</b> photo of each item when you arrive, from your camera or photo library. That starts the project.<div class="muted">到着したら各項目の作業前の写真を追加してください（撮影または写真ライブラリから）。これで作業開始となります。</div></div></div>' : '')
            . $tasks . $submit, 'c-blue', '<b style="font-size:20px;letter-spacing:-.02em">' . $pct . '%</b>');
        if (in_array($j['status'], ['submitted', 'approved', 'paid'], true)) $out .= '<div class="callout t-green"><span class="ib">' . ui_i('wallet', 18) . '</span><div>' . pill2($j['status'], $j) . ($j['pay_due'] ? '<div style="margin-top:6px">Payment due by <b>' . e($j['pay_due']) . '</b> · 支払期日 ' . e($j['pay_due']) . '</div>' : '') . ($j['paid_on'] ? '<div>Paid on ' . e($j['paid_on']) . ' (' . e(pay_method_txt($j, true)) . ') · ' . e($j['paid_on']) . '支払済み</div>' : '') . '</div></div>';

        if (function_exists('adj_partner_card')) $out .= adj_partner_card($j, $base);
        // expenses
        $ex = '';
        foreach ($j['expenses'] as $x) $ex .= '<tr><td>' . e($x['what']) . '<br><a class="muted" href="' . e($base . '&img=' . rawurlencode($x['receipt'])) . '">receipt</a></td><td>' . yen((int)$x['amount']) . '</td><td>' . e(['pending' => 'Waiting · 承認待ち', 'approved' => 'Approved · 承認', 'rejected' => 'Not approved · 否認'][$x['status']]) . ($x['note'] ? '<br><span class="muted">' . e($x['note']) . '</span>' : '') . '</td></tr>';
        $out .= ui_card('receipt', 'Expenses and problems', '立替経費・問題の報告', '<p class="muted" style="margin:0 0 6px">Materials, supplies or other costs you paid for this project need a receipt photo. · 立替経費（資材・用品など）は領収書の写真が必要です。</p>' . ($ex ? '<table class="l">' . $ex . '</table>' : '')
            . (!in_array($j['status'], ['paid', 'cancelled'], true) ? '<details style="margin-top:8px"><summary>Report a problem · 問題を報告</summary><form method="post" action="' . e($base) . '" enctype="multipart/form-data" style="margin-top:8px"><input type="hidden" name="act" value="issue"><select name="kind">' . implode('', array_map(fn($k) => '<option value="' . $k . '">' . e(ISSUE_KINDS[$k][0] . ' · ' . ISSUE_KINDS[$k][1]) . '</option>', array_keys(ISSUE_KINDS))) . '</select><textarea name="what" rows="3" placeholder="What happened? · 何がありましたか？" required></textarea><label class="opt">Photo (optional) · 写真（任意）<input type="file" name="photo" accept="image/*"></label><button class="r">Send now · すぐに送信</button></form></details>' . '<details style="margin-top:8px"><summary>Claim an expense · 経費を申請</summary><form method="post" action="' . e($base) . '" enctype="multipart/form-data" style="margin-top:8px"><input type="hidden" name="act" value="expense"><input type="text" name="what" placeholder="What you paid for · 内容" required><input type="number" name="amount" min="1" placeholder="Amount (¥) · 金額（円）" required><label class="opt">Receipt photo · 領収書の写真<input type="file" name="receipt" accept="image/*" required></label><button class="k">Send for approval · 申請する</button></form></details>' : ''), 'c-amber');

        $out .= ui_card('file', 'Terms of this order', '取引条件（フリーランス法に基づく明示）', terms_html(j2_terms($j, $em)));

        if (in_array($j['status'], ['assigned', 'paused'], true)) {
            $o = ''; foreach (REASONS2 as $k => [$en, $ja]) $o .= '<label class="opt"><input type="radio" name="reason" value="' . $k . '"> ' . e($en) . '<small>' . e($ja) . '</small></label>';
            $out .= '<div class="noprint"><details><summary class="muted">I can no longer do this project · この案件を担当できなくなった</summary><form method="post" action="' . e($base) . '" style="margin-top:8px"><input type="hidden" name="act" value="decline">' . $o . '<textarea name="note" rows="2" placeholder="What happened? · 理由"></textarea><button class="r">Give up this project · 担当を辞退する</button></form></details></div>';
        }
    } elseif ($j['status'] === 'open') {
        $out .= ui_card('checkc', 'Checklist', 'チェックリスト（各項目の作業前・作業後の写真が必要です）', '<div class="jl">' . implode('', array_map(fn($t) => '<div class="task" style="margin:0"><div class="tt"><span class="tick" style="color:#94A3B8">' . ui_i('camera', 13) . '</span><div>' . e($t['en']) . ($t['ja'] ? '<div class="muted" style="font-weight:500">' . e($t['ja']) . '</div>' : '') . '</div></div></div>', $j['checklist'])) . '</div>');
    }
    if (($j['business'] ?? 'estreet') === 'estreet') $out .= '<div class="noprint"><a class="b w" href="' . e(S2_PAGE) . '" rel="noreferrer noopener">' . ui_i('phone', 18) . ' Contact eStreet Support · サポートへ連絡</a></div>';
    $out .= '<div class="noprint" style="text-align:center;margin-top:8px"><a class="b w sm" href="' . e($self) . '">' . ui_i('home', 16) . 'My portal · マイポータル</a></div>';
    shell2($out, 'Project ' . $j['code'], me() ? 'jobs' : null);
}

/* ======================= partner application (public, at /partners/apply/) ======================= */
if (isset($_GET['apply'])) {
    if (isset($_GET['terms'])) shell2('<div class="card p">' . pf_terms_html() . '</div>', 'Partner agreement · eStreet!');
    $prof = []; $errs = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!same_origin() || pf_str($_POST, 'website2') !== '') shell2('<div class="card p">Sorry, that did not go through. Please try again. · 送信できませんでした。もう一度お試しください。</div>');
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $rl = array_filter(w2_read('apply_rate.json', []), fn($t) => $t > time() - 3600);
        if (count(array_filter(array_keys($rl), fn($k) => str_starts_with((string)$k, $ip . '|'))) >= 5) shell2('<div class="card p">Too many tries. Please wait an hour. · 送信回数が多すぎます。1時間後にお試しください。</div>');
        [$prof, $errs] = pf_parse($_POST, true);
        if (function_exists('rc_from_request')) rc_from_request($prof['email'], $prof, $errs, (string)$prof['kind']);
        pf_cert_from_request($prof['email'], $prof, $errs);
        $errs = array_merge($errs, pf_ins_errors($prof));
        if (!$errs && p2_get($prof['email'])) $errs[] = 'This email is already a partner. Please sign in instead. · このメールアドレスは登録済みです。ログインしてください。';
        if (!$errs) {
            $rl[$ip . '|' . microtime(true)] = time(); w2_write('apply_rate.json', $rl);
            $em = $prof['email']; $dir = pf_photo_dir($em); $photos = [];
            foreach (array_slice((array)($_FILES['photos']['tmp_name'] ?? []), 0, 6) as $i => $tmp) if (is_string($tmp) && is_uploaded_file($tmp) && img_store($tmp, "$dir/p$i.jpg")) $photos[] = "p$i.jpg";
            p2_update($em, function (&$p) use ($prof, $photos) {
                $p = array_merge($p, ['name' => $prof['company'] . ' (' . $prof['contact'] . ')', 'added' => true, 'active' => false, 'status' => 'applied', 'applied_at' => date('c'), 'profile' => $prof, 'invoice_no' => $prof['invoice_no'], 'terms' => ['v' => PF_TERMS_V, 'at' => date('c')]]);
                if ($photos) $p['photos'] = $photos;
            });
            pf_mail_received($prof);
            $rates = []; foreach ($prof['rates'] as $k => $r) $rates[] = PF_SVC[$k][0] . ': ' . implode(', ', array_map(fn($s, $v) => ($s === 'all' ? '' : "$s ") . yen((int)$v), array_keys($r), $r));
            w2_alert('New partner application: ' . $prof['company'], "{$prof['company']} ({$prof['contact']})\n{$prof['email']} · {$prof['phone']}\nWork: " . implode(', ', array_map(fn($t) => PF_TRADES[$t][0], $prof['trades'])) . "\nAreas: " . implode(', ', array_map(fn($a) => PF_AREAS[$a], $prof['areas'])) . "\nNotice: " . PF_LEAD[$prof['lead']][0] . ' · Staff: ' . $prof['staff'] . ' · Insurance: ' . ($prof['insurance'] ? 'yes' : 'no') . "\n" . implode("\n", $rates) . "\n\nReview and approve: " . w2_cfg()['admin_url'] . '?admin&tab=partners', true);
            shell2('<section class="hero" style="padding:28px 24px"><div class="eyebrow">Partner application · 協力会社登録</div><h1 style="margin-top:8px">Thank you. We received your application.</h1><div class="sub">申請を受け付けました。ありがとうございます。</div></section>'
                . ui_card('checkc', 'What happens next', '今後の流れ', '<p style="margin:0">We check your areas, prices and work. If they match our projects, we email you a sign-in link to our partner app. Project offers that fit your rates arrive there and by email. A copy of this was sent to ' . e($em) . '.</p><p class="muted">対応エリア・単価・実績を確認し、当社の案件に合う場合はパートナーアプリのログインリンクをメールでお送りします。単価に合う案件はアプリとメールでご案内します。</p>', 'c-green'), 'Application received · eStreet!');
        }
    }
    $js = <<<'JS'
<script>
if (0) document.getElementById('pfa').addEventListener('submit', async function (ev) {
  var f = this, inp = f.querySelector('input[type=file]'), files = Array.from((inp && inp.files) || []);
  if (!files.length || !f.checkValidity()) return;
  ev.preventDefault(); var bt = f.querySelector('button[type=submit]'); bt.disabled = true; bt.textContent = 'Sending… 送信中…';
  var fd = new FormData(f); fd.delete('photos[]');
  for (const file of files.slice(0, 6)) {
    var blob = file;
    try { var bmp = await createImageBitmap(file), s = Math.min(1, 1600 / Math.max(bmp.width, bmp.height)), c = document.createElement('canvas');
      c.width = Math.round(bmp.width * s); c.height = Math.round(bmp.height * s); c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
      blob = await new Promise(function (r) { c.toBlob(r, 'image/jpeg', 0.82); }) || file; } catch (e) {}
    fd.append('photos[]', blob, 'photo.jpg');
  }
  var html = await fetch(f.action || location.href, {method: 'POST', body: fd, credentials: 'same-origin'}).then(function (r) { return r.text(); });
  document.open(); document.write(html); document.close(); window.scrollTo(0, 0);
});
</script>
JS;
    shell2('<section class="hero" style="padding:28px 24px"><div class="eyebrow">Partner application · 協力会社登録</div><h1 style="margin-top:8px">Partner with eStreet!</h1><div class="sub">Open to people who live in Japan and companies based in Japan. Companies and freelancers in AI and digital transformation, information security, IT and engineering, professional services, supply chain and logistics, and property and facilities: tell us what you do, where, and your rates. We match you with projects that fit, with a payment statement for every project.<br>日本国内在住の方・日本国内に事業所のある会社が対象です。AI・DX推進、情報セキュリティ、IT・エンジニアリング、専門サービス、サプライチェーン・物流、不動産・施設管理の会社・個人事業主の方へ。対応業務・エリア・単価をご登録ください。条件に合う案件をご案内し、案件ごとに支払通知書をお送りします。</div></section>'
        . ($errs ? '<div class="flash err">' . ui_i('alert', 20) . '<div>Please check: · ご確認ください：<br>' . implode('<br>', array_map('e', $errs)) . '</div></div>' : '')
        . '<div class="card p"><form method="post" enctype="multipart/form-data" id="pfa">' . str_replace('<!--pf-submit-->', '<button class="k" type="submit" style="width:100%">Send application · 申請する</button>', pf_form($prof, true)) . '</form></div>'
        . '<p class="muted" style="text-align:center">Already a partner? <a href="' . e(w2_cfg()['portal_url']) . '">Sign in · ログイン</a></p>' . $js, 'Partner application · eStreet!');
}

/* ======================= portal (signed in) ======================= */
$em = me();
if (!$em || !p2_get($em)) {
    $sent = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && same_origin()) {
        $try = strtolower(trim((string)($_POST['email'] ?? '')));
        $rl = w2_read('login_rate.json', []); $rl = array_filter($rl, fn($t) => $t > time() - 3600);
        if (count(array_filter($rl, fn($t, $k) => str_starts_with((string)$k, $try . '|'), ARRAY_FILTER_USE_BOTH)) < 5) {
            $rl[$try . '|' . microtime(true)] = time(); w2_write('login_rate.json', $rl);
            if ($key = p2_by_login($try)) p2_login_email($key, w2_cfg()['portal_url'] . '?k=' . p2_token_new('login', $key, 1800));
            else { try { t2_send_login($try); } catch (Throwable $err) {} }
        }
        $sent = flash('If that email is registered, a sign-in link is on its way. Check your inbox.<br><span class="muted">登録済みのメールアドレスであれば、ログインリンクをお送りしました。</span>');
    }
    shell2($sent . '<section class="hero" style="padding:28px 24px"><div class="eyebrow">Partner app · パートナーアプリ</div><h1 style="margin-top:8px">Your projects, deliverables and pay in one place.</h1><div class="sub">案件・成果物・報酬をひとつの場所で。</div>'
        . '<div class="kpis"><div class="kp"><b>' . ui_i('briefcase', 22) . '</b><span>Accept projects<br>案件を受ける</span></div><div class="kp"><b>' . ui_i('file', 22) . '</b><span>Submit deliverables<br>成果物を提出する</span></div><div class="kp"><b>' . ui_i('wallet', 22) . '</b><span>Pay &amp; statements<br>報酬・支払通知書</span></div></div></section>'
        . ui_card('mail', 'Sign in', 'No password needed · パスワード不要', '<p class="muted" style="margin:0 0 6px">Enter your registered work or tasks email. We will email you a sign-in link.<br>作業指示書を受け取っているメールアドレスを入力してください。ログインリンクをお送りします。</p>'
        . '<form method="post"><input type="email" name="email" placeholder="you@example.com" required autocomplete="email"><button class="k">' . ui_i('send', 18) . 'Email me a sign-in link · ログインリンクを送る</button></form>', 'c-ink')
        . ui_card('users', 'New partner company?', '協力会社として登録', '<p class="muted" style="margin:0 0 8px">Companies and freelancers in AI and digital transformation, information security, IT and engineering, professional services, supply chain and logistics, and property and facilities: tell us what you do and your rates, and we match you with projects that fit.<br>AI・DX推進、情報セキュリティ、IT・エンジニアリング、専門サービス、サプライチェーン・物流、不動産・施設管理の会社・個人事業主の方へ。対応業務と単価をご登録いただくと、条件に合う案件をご案内します。</p><a class="b w" href="/partners/apply/">Apply · 登録申請 &#8594;</a>'));
}

$P = p2_get($em);
$tab = (string)($_GET['tab'] ?? 'jobs');
if ($tab === 'support' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Cache-Control: no-store');
    shell2(s2_contact_card(), 'Support · eStreet!', 'support');
}
if ($tab === 'tasks' || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'task_update')) {
    header('Cache-Control: no-store');
    $msg = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!same_origin() || !hash_equals(csrf2(), t2_text($_POST['csrf'] ?? '', 32)) || ($_POST['act'] ?? '') !== 'task_update' || viewing_as()) {
            http_response_code(403); exit('Invalid task request.');
        }
        try { $ok = t2_worker_save($em, false, $_POST); }
        catch (Throwable $err) { $ok = false; }
        $msg = flash($ok ? 'Saved. 保存しました。' : 'Unable to save this task. Reload or check its status and result.', !$ok);
    }
    try { $page = t2_worker_page($em, false, csrf2(), $self . '?tab=tasks', viewing_as() !== null); }
    catch (Throwable $err) { $page = '<div class="card p">Tasks are temporarily unavailable.</div>'; }
    shell2($msg . $page, 'Tasks · eStreet!', 'tasks');
}
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!same_origin() || !hash_equals(csrf2(), (string)($_POST['csrf'] ?? ''))) shell2('<div class="card p">Session expired. <a href="' . e($self) . '">Reload</a></div>');
    $act = (string)($_POST['act'] ?? '');
    if ($act === 'profile') {
        $inv = strtoupper(preg_replace('/\s+/', '', (string)($_POST['invoice_no'] ?? '')));
        if ($inv !== '' && !preg_match('/^T\d{13}$/', $inv)) $msg = flash('Invoice registration numbers look like T1234567890123. 登録番号は「T＋13桁」です。', true);
        else { p2_update($em, function (&$p) use ($inv) { $p['invoice_no'] = $inv; }); $msg = flash('Saved. 保存しました。'); }
        $tab = 'profile';
    }
    if ($act === 'avail_week' && function_exists('av_week_save')) { av_week_save($em, $_POST); $msg = flash('Saved your usual week. · いつもの稼働日時を保存しました。'); $tab = 'avail'; }
    if ($act === 'avail_away' && function_exists('av_block_add')) { $err = av_block_add($em, (string)($_POST['from'] ?? ''), (string)($_POST['to'] ?? ''), (string)($_POST['note'] ?? '')); $msg = $err !== '' ? flash($err, true) : flash('Saved. We will not offer you projects on those days. · 保存しました。その期間は案件をご案内しません。'); $tab = 'avail'; }
    if ($act === 'avail_away_del' && function_exists('av_block_del')) { av_block_del($em, (string)($_POST['id'] ?? '')); $msg = flash('Removed. · 削除しました。'); $tab = 'avail'; }
    if ($act === 'avail_save' && function_exists('av_save')) {
        $n = av_save($em, $_POST); $msg = flash('Saved ' . $n . ' days. · ' . $n . '日分を保存しました。'); $tab = 'avail';
    }
    if ($act === 'exp_claim') {
        $what = trim(mb_substr((string)($_POST['what'] ?? ''), 0, 200)); $amt = (int)($_POST['amount'] ?? 0); $cat = isset(EX_CATS[$_POST['cat'] ?? '']) && $_POST['cat'] !== 'platform' ? (string)$_POST['cat'] : 'other';
        $up = $_FILES['receipt'] ?? null; $tmp = ($up && ($up['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file($up['tmp_name'])) ? $up['tmp_name'] : '';
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['day'] ?? '')) ? (string)$_POST['day'] : w2_now()->format('Y-m-d');
        if ($what === '' || $amt <= 0) $msg = flash('Enter what it was for and the amount. 内容と金額を入力してください。', true);
        elseif ($tmp === '' || ex_add(['kind' => 'claim', 'cat' => $cat, 'what' => $what, 'amount' => $amt, 'day' => $day, 'job' => trim(mb_substr((string)($_POST['job'] ?? ''), 0, 40)), 'status' => 'pending', 'by' => $em], $tmp) === '') $msg = flash('Please add a photo of the receipt. 領収書の写真を添付してください。', true);
        else { w2_alert('Expense to approve: ¥' . $amt, p2_name($em) . " claimed ¥$amt for \"$what\" (outside a project).\n\n" . w2_cfg()['admin_url'] . '?admin&tab=expenses'); $msg = flash('Sent for approval. 申請しました。'); }
        $tab = 'pay';
    }
    if ($act === 'terms_accept') { p2_update($em, function (&$p) { $p['terms'] = ['v' => PF_TERMS_V, 'at' => date('c')]; }); $msg = flash('Thank you, the agreement is accepted. · ご同意いただきありがとうございます。'); }
    if ($act === 'rates') {
        [$prof, $errs] = pf_parse($_POST, false);
        $oldCert = (string)($P['profile']['ins_cert'] ?? ''); pf_cert_from_request($em, $prof, $errs, $oldCert);
        if (function_exists('rc_from_request')) rc_from_request($em, $prof, $errs, (string)($P['profile']['kind'] ?? 'corp'), (array)($P['profile'] ?? []));
        $errs = array_merge($errs, pf_ins_errors($prof));
        if (!$errs && $prof['ins_cert'] !== '' && $prof['ins_cert'] !== $oldCert) w2_alert('New insurance certificate: ' . p2_name($em), p2_name($em) . ' uploaded an insurance certificate (ends ' . $prof['ins_expiry'] . '). Check it under Partners.');
        if ($errs) $msg = flash(implode('<br>', array_map('e', $errs)), true);
        else {
            $old = $P['profile'] ?? []; foreach (['company', 'contact', 'phone', 'web', 'kind', 'invoice_no'] as $k) $prof[$k] = $old[$k] ?? ''; $prof['email'] = $em;
            p2_update($em, function (&$p) use ($prof) { $p['profile'] = $prof; });
            $newT = isset($P['trades_ok']) ? array_values(array_diff($prof['trades'], $P['trades_ok'])) : [];
            if ($newT) w2_alert('Partner wants a new service approved: ' . p2_name($em), p2_name($em) . ' added: ' . implode(', ', array_map(fn($t) => PF_TRADES[$t][0], $newT)) . '. Tick it under Partners to start offers.', true);
            $msg = flash('Saved. Project offers now follow these areas and prices. · 保存しました。今後の案件はこの条件でご案内します。');
        }
        $tab = 'profile';
    }
    if ($act === 'bank') {
        $b = ['bank' => trim((string)($_POST['bank'] ?? '')), 'branch' => trim((string)($_POST['branch'] ?? '')), 'type' => (string)($_POST['type'] ?? ''),
              'number' => preg_replace('/\D/', '', mb_convert_kana((string)($_POST['number'] ?? ''), 'n')), 'holder' => trim(mb_convert_kana((string)($_POST['holder'] ?? ''), 'KVC'))];
        if ($b['bank'] === '' || $b['branch'] === '' || !isset(BANK_TYPES[$b['type']]) || !preg_match('/^\d{6,8}$/', $b['number']) || !preg_match('/^[ァ-ヶー・\s　（）()．.]+$/u', $b['holder']))
            $msg = flash('Please fill in every field. The account holder must be in katakana, exactly as on your bankbook.<br><span class="muted">全項目を入力してください。口座名義は通帳どおりカタカナで入力してください。</span>', true);
        else {
            p2_update($em, function (&$p) use ($b) { $p['bank_pending'] = bank_seal($b); $p['bank_pending_at'] = date('c'); });
            $note = "Bank details " . (!empty($P['bank']) ? 'CHANGED' : 'added') . " for " . p2_name($em) . " ($em).\nNew: " . bank_mask($b) . "\n\nThey are NOT used until you approve them in the admin page. If " . p2_name($em) . " did not make this change, do not approve it and call them.\n\n" . w2_cfg()['admin_url'] . '?admin&tab=partners';
            w2_alert('Approve bank details: ' . p2_name($em), $note, true);
            w2_mail($em, 'Bank details received / 口座情報を受け付けました', m_simple('Bank details received', 'We received new bank details for your account: <b>' . e(bank_mask($b)) . '</b>. We will check them before your next payment.<br><span style="color:#64748B">新しい口座情報を受け付けました。次回のお支払い前に確認します。</span><br><br>&#128274; If you did not do this, contact us straight away. · 心当たりがない場合はすぐにご連絡ください。'), "We received new bank details: " . bank_mask($b) . ". If you did not do this, contact us straight away.");
            $msg = flash('Received. We will check and approve them before your next payment. · 受け付けました。次回のお支払い前に確認します。');
        }
        $tab = 'profile';
    }
    $P = p2_get($em);
}

$nav = '';
$hr = (int)w2_now()->format('G'); $greet = $hr < 12 ? 'Good morning · おはようございます' : ($hr < 18 ? 'Good afternoon · こんにちは' : 'Good evening · こんばんは');
$hello = 'Hello, <b>' . e($P['name']) . '</b>';
/** One job as a tappable card row. */
function jrow2(array $j, string $em, string $href = ''): string {
    $mine = $j['assigned'] === $em;
    $place = j2_area($j) ?: ($mine ? mb_strimwidth($j['where'], 0, 28, '…') : 'Tokyo area');
    $who = j2_cust_name($j, $mine);
    $title = ($who !== '' ? $who . ' · ' : '') . (w2_cfg()['types'][$j['type']]['en'] ?? $j['type']);
    return '<a class="jrow" href="' . e($href ?: j2_link($j['code'], $em)) . '">' . ui_dt((string)$j['day']) . '<div class="jm"><div class="jt">' . e($title) . '</div><div class="js">'
        . ($place !== '' ? '<span>' . ui_i('pin', 13) . e($place) . '</span>' : '') . ($j['time'] ? '<span>' . ui_i('clock', 13) . e($j['time']) . '</span>' : '') . (trim($j['station'] ?? '') !== '' ? '<span>' . ui_i('train', 13) . e(trim($j['station'])) . '</span>' : '') . '</div><div style="margin-top:6px">' . pill2($j['status'], $j) . '</div></div>'
        . '<div class="jr"><div class="jp">' . yen($j['pay']) . '</div><span class="go">' . ui_i('chev', 18) . '</span></div></a>';
}
$all = j2_list();
$mineJobs = array_values(array_filter($all, fn($j) => $j['assigned'] === $em));

if ($tab === 'jobs') {
    $offers = array_filter($all, fn($j) => $j['status'] === 'open' && !$j['assigned'] && in_array($em, j2_to_offer($j), true));
    $up = array_filter($mineJobs, fn($j) => in_array($j['status'], ['assigned', 'in_progress', 'paused', 'submitted'], true));
    $done = array_filter($mineJobs, fn($j) => in_array($j['status'], ['approved', 'paid'], true));
    $dueAmt = array_sum(array_map('j2_total', array_filter($mineJobs, fn($j) => $j['status'] === 'approved')));
    $list = fn($js) => '<div class="jl">' . implode('', array_map(fn($j) => jrow2($j, $em), $js)) . '</div>';
    shell2($msg
        . '<section class="hero"><div class="eyebrow">' . e($greet) . '</div><h1 style="margin-top:6px">' . $hello . '</h1><div class="sub">Here is what is on your plate. · 今の状況です。</div>'
        . '<div class="kpis"><div class="kp"><b>' . count($offers) . '</b><span>New offers<br>募集中</span></div><div class="kp"><b>' . count($up) . '</b><span>Upcoming<br>予定</span></div><a class="kp" href="' . e($self . '?tab=pay') . '" style="text-decoration:none;color:inherit"><b>' . yen($dueAmt) . '</b><span>Coming to you ›<br>支払予定（内訳）</span></a></div></section>'
        . ui_card('spark', 'Projects you can take', '受けられる案件', $offers ? $list($offers) : ui_empty('briefcase', 'None right now. We will email you when one comes in.', '現在ありません。新しい案件はメールでお知らせします。'), 'c-blue', $offers ? ui_chip(count($offers) . ' new', 'blue') : '')
        . ui_card('calendar', 'Your upcoming projects', '予定の案件', $up ? $list(array_reverse($up)) : ui_empty('calendar', 'None. · ありません。'), 'c-green')
        . ui_card('checkc', 'Finished projects', '完了した案件', $done ? $list($done) : ui_empty('checkc', 'None yet. · まだありません。')), 'eStreet! partner', 'jobs');
}

if ($tab === 'avail' && function_exists('av_portal_page')) {
    shell2($msg . '<section class="hero" style="padding:22px 24px"><div class="eyebrow">Free times · 空き時間</div><h1 style="margin-top:6px">Set your hours once</h1><div class="sub">It repeats every week. · 毎週くり返されます。</div></section>' . av_portal_page($em, csrf2(), $self), 'eStreet! partner', 'avail');
}

if ($tab === 'pay') {
    if (isset($_GET['exrc'])) { $x = ex_all()[(string)$_GET['exrc']] ?? null; if ($x && ($x['by'] ?? '') === $em && $x['receipt'] !== '') img_send(ex_dir() . '/' . basename($x['receipt'])); http_response_code(404); exit; }
    if (isset($_GET['statement'])) {
        $j = j2_load((string)$_GET['statement']);
        if (!$j || $j['assigned'] !== $em || !in_array($j['status'], ['approved', 'paid'], true)) shell2('<div class="card p">Not found.</div>');
        echo statement_page($j, $P); exit;
    }
    if (isset($_GET['month'])) { echo month_page((string)$_GET['month'], $mineJobs, $P); exit; }
    $due = array_filter($mineJobs, fn($j) => $j['status'] === 'approved');
    $wait = array_filter($mineJobs, fn($j) => $j['status'] === 'submitted');
    $paid = array_filter($mineJobs, fn($j) => $j['status'] === 'paid');
    $mon = w2_now()->format('Y-m');
    $thisMonth = array_sum(array_map('j2_total', array_filter($paid, fn($j) => str_starts_with((string)$j['paid_on'], $mon))));
    $brk = function ($j) { $p = ['Pay 報酬 ' . yen((int)$j['pay'])]; if (j2_travel($j)) $p[] = 'Travel 交通費 ' . yen(j2_travel($j)); if (j2_expenses_ok($j)) $p[] = 'Expenses 経費 ' . yen(j2_expenses_ok($j)); if (j2_crew_lead($j)) $p[] = 'Team チーム分 ' . yen(j2_crew_lead($j)); return implode(' + ', $p); };
    $r = fn($j, $col) => '<div class="jrow">' . ui_dt((string)$j['day']) . '<div class="jm"><div class="jt">' . e(trim(($j['name'] ?? '') . ' · ' . type_name($j), ' ·')) . '</div><div class="js"><span>' . e($j['code'] . ' · ' . biz($j)) . '</span></div><div class="js" style="margin-top:2px"><span>' . e($brk($j)) . '</span></div><div style="margin-top:6px;display:flex;flex-wrap:wrap;gap:6px;align-items:center;font-size:13px">' . $col . '</div></div><div class="jr"><div class="jp">' . e(yen(j2_total($j))) . '</div></div></div>';
    $months = array_unique(array_map(fn($j) => substr((string)$j['paid_on'], 0, 7), $paid)); rsort($months);
    $all2 = array_sum(array_map('j2_total', $paid));
    $st = fn($j) => '<a href="' . e($self . '?tab=pay&statement=' . rawurlencode($j['code'])) . '" style="display:inline-flex;align-items:center;gap:4px;font-weight:650">' . ui_i('file', 14) . 'Statement · 支払通知書</a>';
    shell2($msg . '<section class="hero"><div class="eyebrow">Payouts · 支払</div><div class="sub" style="margin-top:10px">Paid this month · 今月の支払額</div><div class="big" style="margin-top:4px">' . yen($thisMonth) . '</div>'
        . '<div class="kpis"><div class="kp"><b>' . yen(array_sum(array_map('j2_total', $due))) . '</b><span>Due<br>支払予定</span></div><div class="kp"><b>' . count($wait) . '</b><span>Being checked<br>確認中</span></div><div class="kp"><b>' . yen($all2) . '</b><span>Paid in total<br>累計</span></div></div></section>'
        . ui_card('clock', 'Coming payments', '支払予定', ($due || $wait) ? '<div class="jl">' . implode('', array_map(fn($j) => $r($j, ui_chip('Due by ' . $j['pay_due'], 'blue') . $st($j)), $due)) . implode('', array_map(fn($j) => $r($j, ui_chip('Photos being checked · 確認中', 'amber')), $wait)) . '</div>' : ui_empty('wallet', 'Nothing due. · ありません。'), 'c-amber')
        . ui_card('wallet', 'Paid', '支払済み · Tap a statement to print or save as PDF. 支払通知書は印刷・PDF保存できます。', $paid ? '<div class="jl">' . implode('', array_map(fn($j) => $r($j, ui_chip('Paid ' . $j['paid_on'], 'green') . $st($j)), $paid)) . '</div>' : ui_empty('wallet', 'Nothing yet. · まだありません。'), 'c-green')
        . ($months ? ui_card('file', 'Monthly statements', '月次明細', '<div class="btn-row">' . implode('', array_map(fn($m) => '<a class="b w sm" href="' . e($self . '?tab=pay&month=' . $m) . '">' . ui_i('print', 15) . e($m) . '</a>', $months)) . '</div>') : '') . ex_portal_card($self, csrf2(), $em), 'Payouts', 'pay');
}

// profile
$bankNow = bank_open($P['bank'] ?? null); $bankPend = bank_open($P['bank_pending'] ?? null);
$c = csrf2();
$types = ''; foreach (BANK_TYPES as $k => $l) $types .= '<option value="' . e($k) . '">' . e($l) . '</option>';
$ini = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim(preg_replace('/\(.*?\)/', '', $P['name']))), 0, 2))));
shell2($msg
    . '<section class="hero"><div class="row"><span class="av" style="width:64px;height:64px;font-size:22px">' . e($ini) . '</span><div class="grow"><div class="eyebrow">My details · 登録情報</div><h1 style="margin-top:4px">' . e($P['name']) . '</h1><div class="sub">' . e($em) . '</div></div></div></section>'
    . ui_card('file', 'Invoice registration number', '適格請求書発行事業者の登録番号（お持ちの場合）', '<form method="post"><input type="hidden" name="csrf" value="' . $c . '"><input type="hidden" name="act" value="profile"><input type="text" name="invoice_no" value="' . e($P['invoice_no'] ?? '') . '" placeholder="T1234567890123"><button class="w">Save · 保存</button></form>')
    . ui_card('map', 'Your services, rates and insurance', '対応業務・単価・保険', '<p class="muted" style="margin:0 0 6px">We only offer you projects in your areas that pay at least your price. · 対応エリア内で、単価以上の案件のみご案内します。</p>' . (!empty($P['profile']) && in_array(pf_ins_status($P['profile']), ['soon', 'expired', 'none'], true) && in_array('clean', $P['profile']['trades'] ?? [], true) ? '<div class="callout t-amber" style="margin:0 0 8px"><div>' . (pf_ins_status($P['profile']) === 'soon' ? 'Your insurance ends on ' . e($P['profile']['ins_expiry']) . '. Upload your renewed certificate below. · 保険期間が ' . e($P['profile']['ins_expiry']) . ' に満了します。更新後の保険証券をアップロードしてください。' : 'Cleaning offers are paused: please upload a valid insurance certificate below. · 清掃案件のご案内を停止中です。有効な保険証券をアップロードしてください。') . '</div></div>' : '') . '<details' . (empty($P['profile']) ? ' open' : '') . '><summary>' . (empty($P['profile']) ? 'Add your areas and prices · 登録する' : 'Edit · 編集') . '</summary><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . $c . '"><input type="hidden" name="act" value="rates">' . str_replace('<!--pf-submit-->', '<button class="k" type="submit">Save · 保存</button>', pf_form($P['profile'] ?? [], false)) . '</form></details>', 'c-blue')
    . ui_card('bank', 'Bank account', '振込先口座', '<div style="font-size:17px;font-weight:700">' . e(bank_mask($bankNow)) . '</div>' . ($bankPend ? '<div class="callout t-amber" style="margin:12px 0 0"><span class="ib">' . ui_i('clock', 16) . '</span><div>New details waiting for approval: <b>' . e(bank_mask($bankPend)) . '</b><div class="muted">承認待ちの新しい口座があります。</div></div></div>' : '')
    . '<details' . ($bankNow ? '' : ' open') . '><summary>' . ($bankNow ? 'Change bank account · 口座を変更' : 'Add your bank account · 口座を登録') . '</summary><form method="post" autocomplete="off"><input type="hidden" name="csrf" value="' . $c . '"><input type="hidden" name="act" value="bank">'
    . '<div class="muted">Bank · 銀行名</div><input type="text" name="bank" placeholder="e.g. 三井住友銀行" required><div class="muted">Branch · 支店名</div><input type="text" name="branch" placeholder="e.g. 渋谷支店" required><div class="muted">Account type · 種別</div><select name="type">' . $types . '</select>'
    . '<div class="muted">Account number · 口座番号</div><input type="text" name="number" inputmode="numeric" placeholder="1234567" required><div class="muted">Account holder in katakana, exactly as on your bankbook · 口座名義（カタカナ、通帳どおり）</div><input type="text" name="holder" placeholder="ヤマダ タロウ" required>'
    . '<p class="muted">' . ui_i('shield', 15) . ' For your safety, changes are checked by us before they are used, and we email you when they change. A wrong katakana name makes transfers bounce.<br>安全のため、変更内容は当社で確認してから使用し、変更時はメールでお知らせします。名義が違うと振込が戻ってしまいます。</p><button class="k">Save · 保存</button></form></details>', 'c-green')
    . '<a class="b w noprint" href="' . e($self . '?logout') . '">' . ui_i('logout', 18) . 'Sign out · ログアウト</a>', 'My details', 'profile');

/* ---------- statements ---------- */
function statement_page(array $j, array $P): string {
    $b = bank_open($P['bank'] ?? null);
    $rows = '<tr><td>Fee · 報酬（' . e(type_name($j)) . '）</td><td style="text-align:right">' . yen((int)$j['pay']) . '</td></tr>';
    if (j2_travel($j)) $rows .= '<tr><td>Travel · 交通費</td><td style="text-align:right">' . yen(j2_travel($j)) . '</td></tr>';
    foreach ($j['expenses'] as $x) if ($x['status'] === 'approved') $rows .= '<tr><td>Expense · 立替経費: ' . e($x['what']) . '</td><td style="text-align:right">' . yen((int)$x['amount']) . '</td></tr>';
    foreach ($j['adjust'] ?? [] as $a) if (($a['status'] ?? '') === 'applied' && (int)$a['amount'] > 0) $rows .= '<tr><td>Adjustment · 調整: ' . e($a['reason_en']) . ($a['reason_ja'] !== '' ? '<br>' . e($a['reason_ja']) : '') . '</td><td style="text-align:right">-' . yen((int)$a['amount']) . '</td></tr>';
    foreach (j2_crew($j) as $c) if (($c['via'] ?? 'lead') === 'lead' && (int)($c['pay'] ?? 0)) $rows .= '<tr><td>Team · チーム分（お渡し用）: ' . e($c['name']) . '</td><td style="text-align:right">' . yen((int)$c['pay']) . '</td></tr>';
    $rows .= '<tr><th>Total · 合計</th><th style="text-align:right">' . yen(j2_total($j)) . '</th></tr>';
    return '<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><title>支払通知書 ' . e($j['code']) . '</title><style>' . css2() . '</style></head><body><div class="wrap"><div class="card p">'
        . '<div style="display:flex;justify-content:space-between"><h1>支払通知書 · Payment statement</h1><button class="sm w noprint" onclick="print()">Print / PDF</button></div>'
        . '<p class="muted">No. ' . e($j['code']) . ' · Issued ' . e(w2_now()->format('Y-m-d')) . '</p>'
        . '<table class="l"><tr><td>From · 発行者</td><td>' . e(biz($j, 'ja')) . '</td></tr><tr><td>To · 宛先</td><td>' . e($P['name']) . ' 様' . (!empty($P['invoice_no']) ? '<br>登録番号 ' . e($P['invoice_no']) : '') . '</td></tr>'
        . '<tr><td>Work · 業務内容</td><td>' . e(type_name($j)) . '<br>' . e($j['day'] ? day_ja($j['day']) : '') . ' ' . e(j2_full_addr($j)) . '</td></tr>'
        . '<tr><td>Payment · 支払</td><td>' . ($j['paid_on'] ? 'Paid ' . e($j['paid_on']) . ' 支払済み' : 'Due by ' . e($j['pay_due']) . ' 支払予定') . '<br>' . e(pay_method_txt($j, (bool)$j['paid_on'])) . (pay_method($j, (bool)$j['paid_on']) === 'bank_transfer' ? ' ' . e($b ? $b['bank'] . ' ****' . substr($b['number'], -3) : '') : '') . '</td></tr></table>'
        . '<table class="l" style="margin-top:16px">' . $rows . '</table>'
        . '<p class="muted" style="margin-top:16px">業務委託契約に基づく支払です。This payment is under a subcontract (業務委託) agreement.</p></div></div></body></html>';
}
function month_page(string $m, array $jobs, array $P): string {
    if (!preg_match('/^\d{4}-\d{2}$/', $m)) return 'Not found';
    $paid = array_filter($jobs, fn($j) => $j['status'] === 'paid' && str_starts_with((string)$j['paid_on'], $m));
    $rows = ''; $tot = 0;
    foreach ($paid as $j) { $tot += j2_total($j); $rows .= '<tr><td>' . e($j['paid_on']) . '</td><td>' . e($j['code']) . '<br><span class="muted">' . e(biz($j)) . '</span></td><td>' . e(type_name($j)) . '</td><td style="text-align:right">' . yen(j2_total($j)) . '</td></tr>'; }
    return '<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><title>月次支払明細 ' . e($m) . '</title><style>' . css2() . '</style></head><body><div class="wrap"><div class="card p">'
        . '<div style="display:flex;justify-content:space-between"><h1>月次支払明細 · Monthly statement</h1><button class="sm w noprint" onclick="print()">Print / PDF</button></div><p>' . e($m) . ' · ' . e($P['name']) . ' 様' . (!empty($P['invoice_no']) ? ' · 登録番号 ' . e($P['invoice_no']) : '') . '</p>'
        . '<table class="l"><tr><th>Paid · 支払日</th><th>Project · 番号</th><th>Work · 業務</th><th style="text-align:right">Amount · 金額</th></tr>' . $rows . '<tr><th colspan="3">Total · 合計</th><th style="text-align:right">' . yen($tot) . '</th></tr></table></div></div></body></html>';
}
