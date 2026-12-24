<?php
/**
 * eStreet! Ops: expenses ledger (Dec 2026).
 * Works for any project (cleaning, warehouse and logistics, IT, consulting). Two kinds of entries, kept apart from Stripe (Stripe records income only):
 *  - 'platform': money Jake pays out on hiring platforms (CrowdWorks, Lancers, ...)
 *  - 'claim':    receipts that cleaners and partners send for things outside a project's scope
 *                (parking, cleaning supplies, commute, ...). Jake approves, then pays them back.
 * Data lives in data/v2/expenses.json; receipt photos in data/v2/expenses/<id>.jpg
 */
declare(strict_types=1);

const EX_CATS = ['platform' => ['Platform hire', 'プラットフォーム外注費'], 'labour' => ['Labour or subcontractor', '外注費・人件費'], 'materials' => ['Materials and equipment', '資材・機材'],
    'supplies' => ['Supplies and consumables', '消耗品・用品'], 'tools' => ['Tools, software and subscriptions', 'ツール・ソフトウェア'], 'vehicle' => ['Vehicle hire, fuel and tolls', '車両・燃料・高速料金'],
    'parking' => ['Parking', '駐車場代'], 'transport' => ['Travel and transport', '交通費'], 'waste' => ['Waste disposal', '廃棄物処理'], 'printing' => ['Printing, postage and shipping', '印刷・郵送・配送'],
    'other' => ['Other', 'その他']];
const EX_STATUS = ['pending' => ['Waiting for approval', '承認待ち', 'amber'], 'approved' => ['Approved, to pay back', '承認済み・精算待ち', 'blue'], 'reimbursed' => ['Paid back', '精算済み', 'green'],
    'rejected' => ['Not approved', '否認', 'grey'], 'paid' => ['Paid', '支払済み', 'green']];

function ex_dir(): string { $d = w2_data('expenses'); if (!is_dir($d)) @mkdir($d, 0700, true); return $d; }
function ex_all(): array {
    $a = w2_read('expenses.json', null);
    if ($a === null) {
        // First entry: the CrowdWorks advance payment for the bilingual support job (21-27 Dec 2026).
        $a = ['seed-nehema-1221' => ['id' => 'seed-nehema-1221', 'kind' => 'platform', 'cat' => 'platform', 'platform' => 'CrowdWorks', 'who' => 'nehema001', 'what' => 'Bilingual support job (job 13671940), 21 to 27 Dec 2026. Advance payment; final amount after the timesheet is approved.',
            'amount' => 11000, 'day' => '2026-12-24', 'link' => '', 'receipt' => '', 'status' => 'paid', 'by' => 'jake', 'job' => '', 'note' => '', 'at' => date('c')]];
        w2_write('expenses.json', $a);
    }
    return $a;
}
function ex_locked(callable $fn) {
    $h = fopen(w2_data('expenses.json.lock'), 'c'); flock($h, LOCK_EX);
    try { $a = ex_all(); $r = $fn($a); w2_write('expenses.json', $a); return $r; } finally { flock($h, LOCK_UN); fclose($h); }
}
/** Adds an entry. $tmp is an uploaded receipt photo path or ''. Returns the new id, or '' if the photo was refused. */
function ex_add(array $e, string $tmp = ''): string {
    $id = bin2hex(random_bytes(5)); $file = '';
    if ($tmp !== '') { $file = $id . '.jpg'; if (!img_store($tmp, ex_dir() . '/' . $file)) return ''; }
    $e = array_merge(['kind' => 'claim', 'cat' => 'other', 'platform' => '', 'who' => '', 'what' => '', 'amount' => 0, 'day' => w2_now()->format('Y-m-d'), 'link' => '', 'status' => 'pending', 'by' => '', 'job' => '', 'note' => ''], $e, ['id' => $id, 'receipt' => $file, 'at' => date('c')]);
    ex_locked(function (&$a) use ($e, $id) { $a[$id] = $e; });
    return $id;
}
function ex_set(string $id, array $patch): void { ex_locked(function (&$a) use ($id, $patch) { if (isset($a[$id])) $a[$id] = array_merge($a[$id], $patch); }); }
function ex_pending_count(): int { return count(array_filter(ex_all(), fn($x) => $x['status'] === 'pending')); }
function ex_mine(string $em): array {
    $o = array_filter(ex_all(), fn($x) => ($x['by'] ?? '') === $em); usort($o, fn($a, $b) => strcmp($b['at'], $a['at'])); return $o;
}
function ex_chip(string $s): string { [$en, $ja, $tone] = EX_STATUS[$s] ?? [$s, '', 'grey']; return ui_chip($en . ($ja !== '' ? ' · ' . $ja : ''), $tone); }
function ex_csv(string $month): never {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="estreet-expenses' . ($month !== '' ? '-' . preg_replace('/[^0-9-]/', '', $month) : '') . '.csv"');
    echo "\xEF\xBB\xBF" . "Date,Kind,Category,Platform,Who,What,Amount JPY,Status,Project,Receipt link\n";
    $rows = array_values(ex_all()); usort($rows, fn($a, $b) => strcmp($a['day'], $b['day']));
    foreach ($rows as $x) {
        if ($month !== '' && !str_starts_with($x['day'], $month)) continue;
        $who = $x['kind'] === 'claim' ? p2_name((string)$x['by']) : $x['who'];
        echo implode(',', array_map(fn($v) => '"' . str_replace('"', '""', (string)$v) . '"', [$x['day'], $x['kind'], EX_CATS[$x['cat']][0] ?? $x['cat'], $x['platform'], $who, $x['what'], $x['amount'], EX_STATUS[$x['status']][0] ?? $x['status'], $x['job'], $x['link']])) . "\n";
    }
    exit;
}
/** Admin page body (tab=expenses). */
function ex_admin_page(string $u): string {
    $all = array_values(ex_all()); usort($all, fn($a, $b) => strcmp($b['day'] . $b['at'], $a['day'] . $a['at']));
    $proj = trim((string)($_GET['proj'] ?? '')); $allEntries = $all;
    if ($proj !== '') $all = array_values(array_filter($all, fn($x) => ($proj === '-' ? trim((string)$x['job']) === '' : strcasecmp(trim((string)$x['job']), $proj) === 0)));
    $mon = w2_now()->format('Y-m'); $monthSum = 0; $owed = 0; $rows = ''; $owedRows = '';
    foreach ($all as $x) {
        $counts = !in_array($x['status'], ['rejected'], true);
        if ($counts && str_starts_with($x['day'], $mon)) $monthSum += (int)$x['amount'];
        $who = $x['kind'] === 'claim' ? p2_name((string)$x['by']) : trim($x['platform'] . ' · ' . $x['who'], ' ·');
        $rc = $x['receipt'] !== '' ? '<a href="' . e($u . '&eximg=' . $x['id']) . '" target="_blank">receipt photo</a>' : ($x['link'] !== '' ? '<a href="' . e($x['link']) . '" target="_blank" rel="noopener">receipt link</a>' : '<span class="muted">no receipt</span>');
        $act = '';
        if ($x['status'] === 'pending') $act = '<form method="post" class="inline">' . hid(['act' => 'ex_decide', 'id' => $x['id'], 'decision' => 'approve']) . '<button class="sm g">Approve</button></form> <form method="post" class="inline">' . hid(['act' => 'ex_decide', 'id' => $x['id'], 'decision' => 'reject']) . '<input type="text" name="note" placeholder="Why (they see this)" style="width:150px"><button class="sm w">Reject</button></form>';
        if ($x['status'] === 'approved') { $owed += (int)$x['amount'];
            $owedRows .= '<tr><td>' . e($x['day']) . '</td><td><b>' . e($who) . '</b><br><span class="muted">' . e($x['what']) . '</span></td><td><b>' . yen((int)$x['amount']) . '</b></td><td>' . $rc . '</td><td><form method="post" class="inline">' . hid(['act' => 'ex_decide', 'id' => $x['id'], 'decision' => 'reimbursed']) . '<button class="sm g">Mark paid back</button></form></td></tr>'; }
        $rows .= '<tr><td>' . e($x['day']) . '</td><td><b>' . e($who) . '</b><br><span class="muted">' . e($x['what']) . ($x['job'] !== '' ? ' · ' . e($x['job']) : '') . ($x['note'] !== '' ? '<br>' . e($x['note']) : '') . '</span></td><td>' . e(EX_CATS[$x['cat']][0] ?? $x['cat']) . '</td><td><b>' . yen((int)$x['amount']) . '</b></td><td>' . $rc . '</td><td>' . ex_chip($x['status']) . ($act !== '' ? '<div style="margin-top:6px">' . $act . '</div>' : '') . '</td></tr>';
    }
    $cats = ''; foreach (EX_CATS as $k => [$en, $ja]) $cats .= '<option value="' . $k . '">' . e($en) . '</option>';
    $add = '<form method="post" enctype="multipart/form-data" class="grid">' . hid(['act' => 'ex_add']) . '<div><div class="muted">Type</div><select name="cat">' . $cats . '</select></div>'
        . '<div><div class="muted">Platform (for platform hires)</div><select name="platform"><option>CrowdWorks</option><option>Lancers</option><option>Craigslist</option><option>Other</option><option value="">None</option></select></div>'
        . '<div><div class="muted">Who was paid (handle or name)</div><input type="text" name="who" placeholder="e.g. nehema001"></div>'
        . '<div><div class="muted">What for</div><input type="text" name="what" required placeholder="Job or item"></div>'
        . '<div><div class="muted">Amount (¥)</div><input type="number" name="amount" min="1" required></div>'
        . '<div><div class="muted">Date</div><input type="date" name="day" value="' . e(w2_now()->format('Y-m-d')) . '"></div>'
        . '<div><div class="muted">Project or client (optional)</div><input type="text" name="job" placeholder="e.g. ES-1228-CL, JAP-111, Shakti Noda"></div>'
        . '<div><div class="muted">Receipt photo (optional)</div><input type="file" name="receipt" accept="image/*"></div>'
        . '<div><div class="muted">Or receipt link (optional)</div><input type="url" name="link" placeholder="https://..."></div><div><button class="k">Add expense</button></div></form>';
    $byProj = []; foreach ($allEntries as $x) if ($x['status'] !== 'rejected') { $k = trim((string)$x['job']) !== '' ? trim((string)$x['job']) : '-'; $byProj[$k][0] = ($byProj[$k][0] ?? 0) + (int)$x['amount']; $byProj[$k][1] = ($byProj[$k][1] ?? 0) + 1; }
    uasort($byProj, fn($a, $b) => $b[0] <=> $a[0]); $pr = '';
    foreach ($byProj as $k => [$sum, $cnt]) $pr .= '<tr><td><a href="' . e($u . '&tab=expenses&proj=' . rawurlencode((string)$k)) . '"><b>' . e($k === '-' ? 'No project' : (string)$k) . '</b></a></td><td>' . $cnt . '</td><td><b>' . yen($sum) . '</b></td></tr>';
    $projCard = $pr !== '' ? ui_card('list', 'By project or client', ($proj !== '' ? 'Showing ' . e($proj === '-' ? 'no project' : $proj) . ' · ' : '') . 'all time, not counting rejected', '<table class="l"><tr><th>Project or client</th><th>Entries</th><th>Total</th></tr>' . $pr . '</table>' . ($proj !== '' ? '<p><a href="' . e($u . '&tab=expenses') . '">Show all expenses</a></p>' : '')) : '';
    $byCat = []; foreach ($all as $x) if ($x['status'] !== 'rejected' && str_starts_with($x['day'], $mon)) $byCat[$x['cat']] = ($byCat[$x['cat']] ?? 0) + (int)$x['amount'];
    $catTxt = $byCat ? implode(' · ', array_map(fn($k, $v) => e(EX_CATS[$k][0] ?? $k) . ' ' . yen($v), array_keys($byCat), $byCat)) : 'Nothing yet this month.';
    return ph3('Money out', 'Expenses', 'What you pay out on any project: hiring platforms, materials, equipment, vehicles, tools and travel, plus receipts your partners send in. Stripe stays income only.', '<a class="b w sm" href="' . e($u . '&tab=expenses&csv=1') . '">Download CSV</a>')
        . ui_card('wallet', 'This month', yen($monthSum) . ' · ' . e($mon), '<div class="muted">' . $catTxt . '</div>', 'c-ink')
        . ($owedRows !== '' ? ui_card('clock', 'To pay back', yen($owed) . ' owed to your team', '<table class="l"><tr><th>Date</th><th>Who and what</th><th>Amount</th><th>Receipt</th><th></th></tr>' . $owedRows . '</table><p class="muted">Pay back by bank transfer or cash, then mark it paid back.</p>', 'c-amber') : '')
        . $projCard
        . ui_card('receipt', 'All expenses', count($all) . ' entries', $rows ? '<table class="l"><tr><th>Date</th><th>Who and what</th><th>Type</th><th>Amount</th><th>Receipt</th><th>Status</th></tr>' . $rows . '</table>' : ui_empty('receipt', 'None yet.'))
        . ui_card('plus', 'Add an expense', 'For platform payments and anything you paid yourself', $add);
}
/** Partner portal card: claim form and the partner's own claims. */
function ex_portal_card(string $self, string $csrf, string $em): string {
    $cats = ''; foreach (EX_CATS as $k => [$en, $ja]) if ($k !== 'platform') $cats .= '<option value="' . $k . '">' . e($en . ' · ' . $ja) . '</option>';
    $form = '<form method="post" enctype="multipart/form-data" action="' . e($self . '?tab=pay') . '"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="act" value="exp_claim">'
        . '<select name="cat">' . $cats . '</select><input type="text" name="what" placeholder="What it was for · 内容" required><input type="number" name="amount" min="1" placeholder="Amount (¥) · 金額（円）" required>'
        . '<input type="date" name="day" value="' . e(w2_now()->format('Y-m-d')) . '"><input type="text" name="job" placeholder="Project or client, if any · 案件名・コード（あれば）">'
        . '<label class="opt">Receipt photo · 領収書の写真<input type="file" name="receipt" accept="image/*" required></label><button class="k">Send for approval · 申請する</button></form>';
    $rows = ''; foreach (ex_mine($em) as $x) $rows .= '<div class="jrow"><div class="jm"><div class="jt">' . e($x['what']) . ' · ' . yen((int)$x['amount']) . '</div><div class="js"><span>' . e($x['day'] . ' · ' . (EX_CATS[$x['cat']][0] ?? '')) . '</span></div><div style="margin-top:6px">' . ex_chip($x['status']) . ($x['note'] !== '' ? ' <span class="muted">' . e($x['note']) . '</span>' : '') . '</div></div></div>';
    return ui_card('receipt', 'Expenses you paid', '立替経費', '<p class="muted" style="margin:0 0 6px">Parking, materials, tools, fuel and tolls, travel or anything else you paid for a project and that is not already in your fee. A receipt photo is needed. We pay it back once approved. · 案件のために立て替えた駐車場代・資材費・工具・燃料・高速料金・交通費など（報酬に含まれないもの）。領収書の写真が必要です。承認後に精算します。</p>' . $form . ($rows ? '<div class="jl" style="margin-top:10px">' . $rows . '</div>' : ''), 'c-amber');
}
