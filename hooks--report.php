<?php
/**
 * eStreet! customer photo report. Private link per job (signed), opened from the "job complete" email.
 * Shows before/after photos for every area, start and finish times, and lets the customer report a problem for 24 hours.
 */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/workorders/lib2.php';
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');

function flash(string $m, bool $err = false): string { return '<div class="flash' . ($err ? ' err' : '') . '">' . ui_i($err ? 'alert' : 'checkc', 20) . '<div>' . $m . '</div></div>'; }
$code = (string)($_GET['c'] ?? ''); $t = (string)($_GET['t'] ?? '');
$j = ($code !== '' && c2_ok($code, $t)) ? j2_load($code) : null;
function page(string $title, string $body): never {
    $css = '.pair{display:grid;grid-template-columns:1fr 1fr;gap:12px}.pair img{width:100%;border-radius:16px;display:block;aspect-ratio:4/3;object-fit:cover;border:1px solid var(--line)}.tag{display:inline-block;font-size:11px;font-weight:800;letter-spacing:.1em;padding:3px 10px;border-radius:999px;margin-bottom:8px}.tb{background:#F1F5F9;color:#475569}.ta{background:#ECFDF5;color:#047857}'
        . '.wrap{max-width:820px;padding-bottom:60px}@media print{.pair img{max-height:300px}}';
    echo ui_head($title, $css) . '<body><header class="appbar"><meta charset="utf-8"><div class="in" style="max-width:820px">' . ($GLOBALS['BRAND'] ?? ui_brand()) . '<span class="sp"></span><span class="ab" style="cursor:default">' . ui_i('shield', 16) . 'Private report</span></div></header><main class="wrap fade-in">' . $body . '</main></body></html>';
    exit;
}
if (!$j || !c2_report_ready($j)) { http_response_code(404); page('Report not available', ui_card('alert', 'This report is not available.', 'このレポートは表示できません。リンクをご確認ください。', '')); }
$BRAND = c2_brand($j) === 'eStreet!' ? ui_brand() : '<span class="brand">' . e(c2_brand($j)) . '</span>';
$self = c2_report_link($j);

// a photo from this job's checklist only
if (isset($_GET['f'])) {
    $f = basename((string)$_GET['f']); $okf = false;
    foreach ($j['checklist'] as $x) foreach (['before', 'after'] as $s) foreach ($x[$s] as $p) if ($p['f'] === $f) $okf = true;
    if (!$okf) { http_response_code(404); exit; }
    img_send(j2_dir($code) . '/' . $f);
}

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'problem') {
    $what = trim(mb_substr((string)($_POST['what'] ?? ''), 0, 1500));
    if (!c2_problem_open($j)) $msg = flash('The 24 hours for reporting have passed. Please reply to our email instead.<br><span class="muted">報告期限（24時間）を過ぎています。メールにご返信ください。</span>', true);
    elseif ($what === '') $msg = flash('Please tell us what is wrong. · 内容を入力してください。', true);
    elseif (count(array_filter($j['issues'] ?? [], fn($x) => ($x['by'] ?? '') === 'customer')) >= 5) $msg = flash('We have your reports. We will be in touch. · ご報告を受け付けています。');
    else {
        $up = $_FILES['photo'] ?? null; $tmp = $up ? (is_array($up['tmp_name']) ? $up['tmp_name'][0] : $up['tmp_name']) : ''; $fname = '';
        if ($tmp && is_uploaded_file($tmp)) { $fname = 'cust_' . bin2hex(random_bytes(5)) . '.jpg'; if (!img_store($tmp, j2_dir($code) . '/' . $fname)) $fname = ''; }
        j2_locked($code, function (&$j) use ($what, $fname) { $j['issues'][] = ['id' => bin2hex(random_bytes(4)), 'kind' => 'customer', 'what' => $what, 'photo' => $fname, 'by' => 'customer', 'at' => date('c'), 'resolved' => false]; j2_note($j, 'Customer reported a problem from the photo report'); });
        $j = j2_load($code);
        w2_alert("Customer problem on {$j['code']}", "{$j['name']} reported a problem from their photo report on {$j['code']}.\n\n$what" . ($fname ? "\n\n(Photo on the job page.)" : '') . "\n\n" . w2_cfg()['admin_url'] . '?admin&job=' . rawurlencode($j['code']), true, $j['code']);
        $msg = flash('<b>Thank you. We have your report and will contact you shortly.</b><br><span class="muted">ご報告ありがとうございます。担当よりすぐにご連絡します。</span>');
    }
}

$tm = fn($iso) => $iso ? (new DateTime($iso))->setTimezone(new DateTimeZone('Asia/Tokyo'))->format('H:i') : '—';
$areas = '';
foreach ($j['checklist'] as $x) {
    if (empty($x['before']) && empty($x['after'])) continue;
    $col = function (array $ps, string $en, string $ja) use ($self) {
        $h = '<div><span class="tag ' . ($en === 'After' ? 'ta' : 'tb') . '">' . strtoupper($en) . ' · ' . $ja . '</span>';
        foreach ($ps as $p) $h .= '<a href="' . e($self . '&f=' . rawurlencode($p['f'])) . '" target="_blank"><img loading="lazy" src="' . e($self . '&f=' . rawurlencode($p['f'])) . '" alt="' . e($en) . '"></a><div style="height:6px"></div>';
        return $h . '</div>';
    };
    $areas .= ui_card('checkc', $x['en'], e($x['ja']), '<div class="pair">' . $col($x['before'], 'Before', '作業前') . $col($x['after'], 'After', '作業後') . '</div>', 'c-green');
}
$logo = c2_brand($j) === 'eStreet!' ? 'eStreet<span style="color:' . C_RED . ';font-family:Georgia,serif;font-style:italic">!</span>' : e(c2_brand($j));
$prob = c2_problem_open($j) && c2_is_cleaning($j)
    ? '<div class="noprint">' . ui_card('flag', 'Something not right? · 問題を報告', '', '<p class="muted" style="margin-top:0">Tell us within 24 hours of receiving this report and we will come back free of charge.<br>このレポート受信から24時間以内にご連絡いただければ、無料で再清掃します。</p><form method="post" action="' . e($self) . '" enctype="multipart/form-data"><input type="hidden" name="act" value="problem"><textarea name="what" rows="3" placeholder="What needs another look? · 再確認が必要な箇所" required></textarea><label class="opt">Photo (optional) · 写真（任意） <input type="file" name="photo" accept="image/*"></label><button class="r">Report a problem · 問題を報告</button></form>', 'c-red') . '</div>'
    : (c2_problem_open($j) ? '<div class="noprint">' . ui_card('flag', 'Something not right? · 問題を報告', '', '<form method="post" action="' . e($self) . '" enctype="multipart/form-data"><input type="hidden" name="act" value="problem"><textarea name="what" rows="3" placeholder="What is wrong? · 内容" required></textarea><label class="opt">Photo (optional) · 写真（任意） <input type="file" name="photo" accept="image/*"></label><button class="r">Report a problem · 問題を報告</button></form>', 'c-red') . '</div>' : '');

$nAreas = count(array_filter($j['checklist'], fn($x) => !empty($x['after'])));
page('Photo report ' . $j['code'], $msg
    . '<section class="hero"><div class="row">' . ui_dt((string)$j['day'], 'lg') . '<div class="grow"><div class="eyebrow">Photo report · 作業写真レポート</div><h1 style="margin-top:6px">All done. Here’s your before and after.</h1><div class="sub">' . e($j['day'] ? day_en($j['day']) : '') . ' · ' . e(type_name($j)) . '</div></div></div>'
    . '<div class="kpis"><div class="kp"><b>' . e($tm($j['checkin_at'])) . '</b><span>Started<br>開始</span></div><div class="kp"><b>' . e($tm($j['submitted_at'])) . '</b><span>Finished<br>完了</span></div><div class="kp"><b>' . $nAreas . '</b><span>Areas photographed<br>撮影箇所</span></div></div>'
    . '<div class="meta">' . ui_chip('Completed and checked · 完了・確認済み', 'green') . '<span class="mt">' . ui_i('pin', 15) . e($j['where']) . '</span>' . ($j['name'] !== '' ? '<span class="mt">' . ui_i('user', 15) . e($j['name']) . '</span>' : '') . '</div></section>'
    . '<div class="noprint" style="margin-bottom:16px"><button class="k" onclick="window.print()">' . ui_i('print', 18) . 'Save as PDF / print · PDF保存・印刷</button></div>'
    . ($areas !== '' ? $areas : ui_empty('image', 'No photos. · 写真はありません。'))
    . $prob
    . (c2_brand($j) === 'eStreet!' ? '<div class="noprint"><a class="b w" rel="noreferrer noopener" href="' . e(S2_PAGE) . '">Contact eStreet Support · サポートへ連絡</a></div>' : '')
    . '<p class="muted" style="text-align:center">' . e(c2_brand($j)) . ' · Questions? Reply to our email. · ご不明点はメールにご返信ください。</p>');
