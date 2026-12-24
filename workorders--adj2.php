<?php
/**
 * eStreet! Ops: customer feedback and pay adjustments (deductions) on a project (Dec 2026).
 * Nothing is silent: an adjustment starts as a draft only Jake sees. When Jake sends it, the partner gets an email and sees it on
 * their project page with the reason, can accept it or reply with their side, and Jake then applies or drops it.
 * Only applied adjustments change the partner total and appear on the payment statement.
 * Stored in $j['adjust'] (list). Statuses: draft, proposed, acknowledged, disputed, applied, dropped.
 */
declare(strict_types=1);

const ADJ_CATS = ['customer' => ['Customer feedback', 'お客様からのご指摘'], 'scope' => ['Part of the scope not done', '作業の一部が未実施'], 'damage' => ['Damage or loss', '破損・損失'], 'other' => ['Other', 'その他']];
const ADJ_ST = ['draft' => ['Draft, only you see it', '下書き', 'grey'], 'proposed' => ['Sent, waiting for the partner', '送信済み・返信待ち', 'amber'], 'acknowledged' => ['Partner agrees', 'パートナー同意', 'blue'],
    'disputed' => ['Partner has replied', 'パートナー返信あり', 'amber'], 'applied' => ['Applied to pay', '報酬に反映済み', 'green'], 'dropped' => ['Dropped', '取り下げ', 'grey']];

function adj_list(array $j): array { return array_values($j['adjust'] ?? []); }
function adj_chip(string $s): string { [$en, $ja, $t] = ADJ_ST[$s] ?? [$s, '', 'grey']; return ui_chip($en . ' · ' . $ja, $t); }

function adj_email(array $j, array $a): void {
    $em = (string)($j['assigned'] ?? ''); if ($em === '') return;
    $cat = ADJ_CATS[$a['cat']] ?? ['Other', 'その他'];
    $en = '<p>Hi ' . e(p2_name($em)) . ',</p><p>We need to talk to you about ' . e($j['code']) . '. ' . nl2br(e($a['reason_en'])) . '</p><p>Proposed change to your pay: <b>-' . yen((int)$a['amount']) . '</b>.</p>'
        . ($a['customer_msg'] !== '' ? '<p>What the customer wrote (translated or in their words):<br><i>' . nl2br(e($a['customer_msg'])) . '</i></p>' : '')
        . '<p>Nothing is final yet. Please open the project and tell us if you agree, or tell us what happened from your side.</p>';
    $ja = '<p>' . e(p2_name($em)) . ' 様</p><p>案件 ' . e($j['code']) . ' についてご相談です。' . nl2br(e($a['reason_ja'] !== '' ? $a['reason_ja'] : $a['reason_en'])) . '</p><p>報酬の調整案：<b>-' . yen((int)$a['amount']) . '</b></p><p>まだ確定ではありません。案件ページで、ご同意いただけるか、または状況をお知らせください。</p>';
    $body = $en . '<hr>' . $ja . m_btn(j2_link($j['code'], $em), 'Open the project · 案件を開く', 'ink');
    $subj = "[{$j['code']}] A note about your pay · 報酬についてのご連絡";
    w2_mail($em, $subj, m_simple($subj, $body, 'Please read and reply'), strip_tags(str_replace(['<br>', '</p>', '<hr>'], "\n", $en . $ja)), [], '', 'eStreet! Ops');
}

/** Admin card on the project page. */
function adj_admin_card(array $j, string $code): string {
    $rows = '';
    foreach (adj_list($j) as $a) {
        $f = fn(string $act, string $label, string $cls = 'g') => '<form method="post" class="inline">' . hid(['act' => $act, 'code' => $code, 'aid' => $a['id']]) . '<button class="sm ' . $cls . '">' . $label . '</button></form> ';
        $btn = '';
        if ($a['status'] === 'draft') $btn = $f('adj_send', 'Send to partner') . $f('adj_drop', 'Delete', 'w');
        elseif (in_array($a['status'], ['proposed', 'acknowledged', 'disputed'], true)) $btn = $f('adj_apply', 'Apply to pay') . $f('adj_drop', 'Drop', 'w');
        $rows .= '<div style="border:1px solid #E5E7EB;border-radius:12px;padding:12px;margin:8px 0"><div><b>-' . yen((int)$a['amount']) . '</b> · ' . e(ADJ_CATS[$a['cat']][0] ?? '') . ' · ' . adj_chip($a['status']) . '</div>'
            . '<div style="margin-top:6px">' . nl2br(e($a['reason_en'])) . '</div>' . ($a['reason_ja'] !== '' ? '<div class="muted">' . nl2br(e($a['reason_ja'])) . '</div>' : '')
            . ($a['customer_msg'] !== '' ? '<div class="muted" style="margin-top:6px">Customer: ' . nl2br(e($a['customer_msg'])) . '</div>' : '')
            . ((int)$a['credit'] > 0 ? '<div class="muted">Credit given to the customer: ' . yen((int)$a['credit']) . ($a['status'] === 'applied' ? ' · recovered from the partner ' . yen((int)$a['amount']) . ' · eStreet absorbs ' . yen(max(0, (int)$a['credit'] - (int)$a['amount'])) : '') . '</div>' : '')
            . (!empty($a['replies']) ? '<div style="margin-top:6px;background:#F8FAFC;border-radius:10px;padding:8px">' . implode('<br>', array_map(fn($r) => '<b>' . e(substr($r['at'], 0, 10)) . ' · ' . ($r['agree'] ? 'Agrees' : 'Reply') . ':</b> ' . e($r['text']), $a['replies'])) . '</div>' : '')
            . '<div style="margin-top:8px">' . $btn . '</div></div>';
    }
    $cats = ''; foreach (ADJ_CATS as $k => [$en, $ja]) $cats .= '<option value="' . $k . '">' . e($en) . '</option>';
    $form = '<details style="margin-top:10px"' . ($rows === '' ? ' open' : '') . '><summary>Add an adjustment or customer feedback</summary><form method="post" style="margin-top:8px">' . hid(['act' => 'adj_add', 'code' => $code])
        . '<div class="grid"><div><div class="muted">Why</div><select name="cat">' . $cats . '</select></div><div><div class="muted">Amount to take off the partner (¥), 0 if only feedback</div><input type="number" name="amount" min="0" value="0"></div>'
        . '<div><div class="muted">Credit you gave the customer (¥, optional, for your margin view)</div><input type="number" name="credit" min="0" value="0"></div></div>'
        . '<div class="muted">What happened, in English (the partner sees this)</div><textarea name="reason_en" rows="3" required></textarea>'
        . '<div class="muted">Same in Japanese (optional but better for the partner)</div><textarea name="reason_ja" rows="3"></textarea>'
        . '<div class="muted">Customer message, in their words (optional, the partner sees this)</div><textarea name="customer_msg" rows="3"></textarea>'
        . '<button class="k">Save as draft</button></form><p class="muted">A draft is private. Nothing reaches the partner until you press Send to partner.</p></details>';
    return ui_card('alert', 'Customer feedback and pay adjustments', 'The partner always sees the reason and can reply before anything is applied', ($rows ?: '<p class="muted">None.</p>') . $form, 'c-amber');
}

/** Partner card on the project page (signed-link page). $base is the page URL. */
function adj_partner_card(array $j, string $base): string {
    $list = array_filter(adj_list($j), fn($a) => in_array($a['status'], ['proposed', 'acknowledged', 'disputed', 'applied'], true));
    if (!$list) return '';
    $h = '';
    foreach ($list as $a) {
        $h .= '<div style="border:1px solid #E5E7EB;border-radius:12px;padding:12px;margin:8px 0"><div><b>' . ($a['amount'] > 0 ? 'Pay change · 報酬の調整 -' . yen((int)$a['amount']) : 'Note · ご連絡') . '</b> ' . adj_chip($a['status']) . '</div>'
            . '<div style="margin-top:6px">' . nl2br(e($a['reason_en'])) . '</div>' . ($a['reason_ja'] !== '' ? '<div class="muted">' . nl2br(e($a['reason_ja'])) . '</div>' : '')
            . ($a['customer_msg'] !== '' ? '<div class="muted" style="margin-top:6px">お客様のメッセージ · Customer: ' . nl2br(e($a['customer_msg'])) . '</div>' : '');
        foreach ($a['replies'] ?? [] as $r) $h .= '<div class="muted" style="margin-top:6px">' . e(substr($r['at'], 0, 10)) . ' · ' . ($r['agree'] ? 'You agreed · 同意' : 'Your reply · ご返信') . ': ' . e($r['text']) . '</div>';
        if ($a['status'] !== 'applied') $h .= '<form method="post" action="' . e($base) . '" style="margin-top:8px"><input type="hidden" name="act" value="adj_reply"><input type="hidden" name="aid" value="' . e($a['id']) . '">'
            . '<textarea name="text" rows="3" placeholder="What happened from your side? · 状況をお知らせください"></textarea><div class="btn-row"><button class="k" name="agree" value="1">I agree · 同意する</button> <button class="w" name="agree" value="0">Send my reply · 返信する</button></div></form>';
        $h .= '</div>';
    }
    return ui_card('alert', 'A note about your pay', '報酬についてのご連絡', $h, 'c-amber');
}

/** Admin actions. Returns [redirect message] or null when $act is not ours. */
function adj_admin_act(string $act, string $code): ?string {
    if (!in_array($act, ['adj_add', 'adj_send', 'adj_apply', 'adj_drop'], true)) return null;
    $j = j2_load($code); if (!$j) return 'Project not found.';
    $aid = (string)($_POST['aid'] ?? '');
    if ($act === 'adj_add') {
        $re = trim(mb_substr((string)($_POST['reason_en'] ?? ''), 0, 1500)); if ($re === '') return 'Write what happened.';
        $a = ['id' => bin2hex(random_bytes(4)), 'cat' => isset(ADJ_CATS[$_POST['cat'] ?? '']) ? (string)$_POST['cat'] : 'other', 'amount' => max(0, (int)($_POST['amount'] ?? 0)), 'credit' => max(0, (int)($_POST['credit'] ?? 0)),
            'reason_en' => $re, 'reason_ja' => trim(mb_substr((string)($_POST['reason_ja'] ?? ''), 0, 1500)), 'customer_msg' => trim(mb_substr((string)($_POST['customer_msg'] ?? ''), 0, 2000)), 'status' => 'draft', 'replies' => [], 'at' => date('c')];
        j2_locked($code, function (&$j) use ($a) { $j['adjust'][] = $a; j2_note($j, 'Adjustment drafted: -¥' . $a['amount']); });
        return 'Saved as a draft. The partner has not been told.';
    }
    $idx = null; foreach ($j['adjust'] ?? [] as $i => $a) if ($a['id'] === $aid) $idx = $i;
    if ($idx === null) return 'Not found.';
    $a = $j['adjust'][$idx];
    if ($act === 'adj_send') {
        if ($a['status'] !== 'draft') return 'Already sent.';
        if (($j['assigned'] ?? '') === '') return 'Book a partner on this project first.';
        j2_locked($code, function (&$j) use ($idx) { $j['adjust'][$idx]['status'] = 'proposed'; $j['adjust'][$idx]['sent_at'] = date('c'); j2_note($j, 'Adjustment sent to ' . p2_name((string)$j['assigned'])); });
        adj_email($j, $a); return 'Sent to ' . p2_name((string)$j['assigned']) . '. They can agree or reply.';
    }
    if ($act === 'adj_apply') {
        if (!in_array($a['status'], ['proposed', 'acknowledged', 'disputed'], true)) return 'Send it to the partner first.';
        if ($j['status'] === 'paid') return 'This project is already paid, so pay cannot change. Settle it by hand.';
        j2_locked($code, function (&$j) use ($idx) { $j['adjust'][$idx]['status'] = 'applied'; j2_note($j, 'Adjustment applied: -¥' . $j['adjust'][$idx]['amount']); });
        return 'Applied. The partner total and statement now show -' . yen((int)$a['amount']) . '.';
    }
    j2_locked($code, function (&$j) use ($idx) { $j['adjust'][$idx]['status'] = 'dropped'; j2_note($j, 'Adjustment dropped'); });
    return 'Dropped.';
}
