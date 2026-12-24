<?php
/**
 * Referral rewards.
 *  - Anyone joins at /refer/ and gets a short link: estreet.jp/r/CODE.
 *  - The link sets a cookie; book-now sends the code with the booking (Stripe metadata "ref_by").
 *  - The first paid job of a NEW customer who came through a link binds that customer to the referrer.
 *  - Or the referrer introduces someone with the form; that person's first paid job binds them too.
 *  - Cleaning: 20% of the amount paid on the customer's first job and 10% on every later job.
 *  - Business projects (AI & DX, IT/security, operations): 10% of the first invoice, 5% after; Jake adjusts per project scope.
 *  - A reward is payable 7 days after the job is approved as done; Jake pays weekly and marks it paid.
 */

const RF_FIRST = 20, RF_REPEAT = 10, RF_HOLD_DAYS = 7, RF_MIN_PAYOUT = 1000;
/** Business projects (anything that is not cleaning): 10% of the first invoice, 5% after. The exact reward depends on scope; Jake can cancel or adjust per project. */
const RF_BIZ_FIRST = 10, RF_BIZ_REPEAT = 5;
function rf_cat(array $j): string { return ($j['type'] ?? 'CL') === 'CL' ? 'clean' : 'biz'; }

function rf_db(): array { return w2_read('referrals.json', ['refs' => [], 'bind' => [], 'rewards' => [], 'intros' => []]) + ['refs' => [], 'bind' => [], 'rewards' => [], 'intros' => []]; }
function rf_save(array $d): void { w2_write('referrals.json', $d); }
/** Short code from the email, stable for the same person. */
function rf_code_for(string $em): string {
    $al = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; $h = hash_hmac('sha256', strtolower($em), 'ref|' . wo_sig('ref', 'x')); $c = '';
    for ($i = 0; $i < 6; $i++) $c .= $al[hexdec(substr($h, $i * 2, 2)) % 32];
    return $c;
}
function rf_by_email(array $d, string $em): ?string { foreach ($d['refs'] as $c => $r) if ($r['email'] === strtolower($em)) return $c; return null; }
function rf_join(string $em, string $name, string $lang): string {
    $d = rf_db(); $em = strtolower($em);
    if ($c = rf_by_email($d, $em)) return $c;
    $c = rf_code_for($em); while (isset($d['refs'][$c])) $c = rf_code_for($em . random_int(0, 99999));
    $d['refs'][$c] = ['email' => $em, 'name' => $name, 'lang' => $lang, 'joined' => date('c'), 'payout' => ['method' => '', 'paypal' => '', 'bank' => []]];
    rf_save($d); return $c;
}
function rf_link(string $c): string { return 'https://estreet.jp/r/' . $c; }
function rf_ok_job(array $j): bool { return in_array($j['status'], ['approved', 'paid'], true); }
function rf_job_time(array $j): int { return strtotime((string)($j['paid_at'] ?? '')) ?: (strtotime((string)($j['created'] ?? '')) ?: time()); }

/** Bind new customers, create and update rewards. Safe to run often. Returns new rewards [code => [rows]] for emails. */
function rf_sync(bool $notify = true): array {
    $d = rf_db(); $jobs = j2_list(); $new = [];
    usort($jobs, fn($a, $b) => rf_job_time($a) <=> rf_job_time($b));
    // first paid job per customer email (to tell new customers from existing ones)
    $first = [];
    foreach ($jobs as $j) { $em = strtolower((string)($j['cust_email'] ?? '')); if ($em !== '' && !empty($j['invoice_id']) && !isset($first[$em])) $first[$em] = $j['code']; }
    $byCode = []; foreach ($jobs as $j) $byCode[$j['code']] = $j;
    rf_bind_intros($d, $first, $byCode);
    foreach ($jobs as $j) {
        $em = strtolower((string)($j['cust_email'] ?? '')); $code = strtoupper((string)($j['ref_by'] ?? ''));
        if ($em === '' || $code === '' || isset($d['bind'][$em]) || !isset($d['refs'][$code])) continue;
        if ($d['refs'][$code]['email'] === $em) continue;            // no self-referral
        if (($first[$em] ?? '') !== $j['code']) continue;            // only brand-new customers
        $d['bind'][$em] = ['code' => $code, 'at' => date('c', rf_job_time($j)), 'job' => $j['code'], 'how' => 'link'];
    }
    foreach ($jobs as $j) {
        $em = strtolower((string)($j['cust_email'] ?? '')); $b = $d['bind'][$em] ?? null;
        if (!$b || empty($j['invoice_id']) || (int)($j['amount_paid'] ?? 0) <= 0) continue;
        if (rf_job_time($j) < strtotime($b['at']) - 86400 * 2 && $j['code'] !== $b['job']) continue; // jobs before the customer was referred
        $k = $j['code']; $r = $d['rewards'][$k] ?? null;
        if (!$r) {
            $cat = rf_cat($j);
            $isFirst = !array_filter($d['rewards'], fn($x) => $x['cust'] === $em && $x['status'] !== 'void' && ($x['cat'] ?? 'clean') === $cat);
            $pct = $cat === 'clean' ? ($isFirst ? RF_FIRST : RF_REPEAT) : ($isFirst ? RF_BIZ_FIRST : RF_BIZ_REPEAT); $amt = intdiv((int)$j['amount_paid'] * $pct, 100);
            $r = ['cat' => $cat, 'code' => $b['code'], 'cust' => $em, 'cust_name' => (string)$j['name'], 'job' => $k, 'day' => (string)($j['day'] ?? ''), 'paid' => (int)$j['amount_paid'],
                  'pct' => $pct, 'amount' => $amt, 'status' => 'pending', 'created' => date('c'), 'ready_on' => '', 'paid_on' => '', 'paid_ref' => ''];
            $new[$b['code']][] = $r;
        }
        if ($r['status'] === 'pending' || $r['status'] === 'ready') {
            if ($j['status'] === 'cancelled') { $r['status'] = 'void'; }
            elseif (rf_ok_job($j)) {
                $base = max(strtotime(($j['day'] ?: substr((string)$j['paid_at'], 0, 10)) . ' 00:00:00 Asia/Tokyo') ?: 0, strtotime((string)($j['done_at'] ?? '')) ?: 0);
                $on = date('Y-m-d', ($base ?: time()) + 86400 * RF_HOLD_DAYS);
                $r['ready_on'] = $on; $r['status'] = $on <= w2_now()->format('Y-m-d') ? 'ready' : 'pending';
            }
        }
        $d['rewards'][$k] = $r;
    }
    rf_save($d);
    if ($notify) foreach ($new as $c => $rows) {
        $ref = $d['refs'][$c]; $ja = ($ref['lang'] ?? '') === 'ja'; $sum = array_sum(array_column($rows, 'amount'));
        $html = m_simple($ja ? '紹介報酬が発生しました' : 'You earned a referral reward',
            ($ja ? 'ご紹介いただいたお客様のお支払いにより、<b>' . yen($sum) . '</b> の紹介報酬が発生しました。完了から7日後にお支払い可能となり、毎週お支払いします。'
                 : 'Someone you introduced paid us, so you earned <b>' . yen($sum) . '</b>. It becomes payable 7 days after the work is done, and we pay out every week.')
            . '<br><br>' . m_btn('https://estreet.jp/refer/', $ja ? 'ダッシュボードを見る &#8594;' : 'See your dashboard &#8594;', 'green'));
        w2_mail($ref['email'], $ja ? '紹介報酬が発生しました' : 'You earned a referral reward', $html, ($ja ? '紹介報酬: ' : 'Referral reward: ') . yen($sum) . "\nhttps://estreet.jp/refer/", [], '', 'eStreet!');
    }
    return $new;
}
/** Ready rewards grouped by referrer, only where the total reaches the minimum. */
function rf_payable(array $d): array {
    $g = [];
    foreach ($d['rewards'] as $k => $r) if ($r['status'] === 'ready') { $g[$r['code']]['rows'][$k] = $r; $g[$r['code']]['total'] = ($g[$r['code']]['total'] ?? 0) + $r['amount']; }
    return array_filter($g, fn($x) => $x['total'] >= RF_MIN_PAYOUT);
}
function rf_mark_paid(string $code, string $method, string $ref): int {
    $d = rf_db(); $tot = 0; $today = w2_now()->format('Y-m-d');
    foreach ($d['rewards'] as $k => $r) if ($r['code'] === $code && $r['status'] === 'ready') { $d['rewards'][$k]['status'] = 'paid'; $d['rewards'][$k]['paid_on'] = $today; $d['rewards'][$k]['paid_ref'] = trim("$method $ref"); $tot += $r['amount']; }
    rf_save($d);
    if ($tot > 0 && isset($d['refs'][$code])) {
        $ja = ($d['refs'][$code]['lang'] ?? '') === 'ja';
        $html = m_simple($ja ? '紹介報酬をお支払いしました' : 'Your referral reward is on its way',
            ($ja ? '<b>' . yen($tot) . '</b> をお支払いしました（' . e($method) . '）。ご紹介ありがとうございます。' : 'We sent you <b>' . yen($tot) . '</b> by ' . e($method) . '. Thank you for spreading the word.')
            . '<br><br>' . m_btn('https://estreet.jp/refer/', $ja ? 'ダッシュボード &#8594;' : 'Your dashboard &#8594;', 'green'));
        w2_mail($d['refs'][$code]['email'], $ja ? '紹介報酬をお支払いしました' : 'Your referral reward is on its way', $html, yen($tot) . " · $method", [], '', 'eStreet!');
    }
    return $tot;
}
/** Run from the daily summary job: update rewards, and on Mondays tell Jake who to pay. */
function rf_daily(): void {
    rf_sync(true);
    if (w2_now()->format('N') !== '1') return;
    $p = rf_payable(rf_db()); if (!$p) return;
    $d = rf_db(); $lines = [];
    foreach ($p as $c => $x) { $r = $d['refs'][$c]; $lines[] = ($r['name'] ?: $r['email']) . ': ' . yen($x['total']) . ' by ' . ($r['payout']['method'] ?: 'no payout method yet'); }
    w2_alert('Referral payouts this week: ' . yen(array_sum(array_column($p, 'total'))), implode("\n", $lines) . "\n\nPay them, then mark paid: " . w2_cfg()['admin_url'] . '?admin&tab=refer', true);
}
function rf_mask(string $name): string { $n = trim($name); if ($n === '') return '—'; $p = preg_split('/\s+/u', $n); return mb_substr($p[0], 0, 1) . '***' . (isset($p[1]) ? ' ' . mb_substr($p[1], 0, 1) . '.' : ''); }

/* ---------- introductions (refer by form, not only by link) ---------- */
const RF_NEEDS = [
    'clean' => ['Cleaning', '清掃'],
    'ai'    => ['AI and digital transformation', 'AI・DX'],
    'sec'   => ['Cybersecurity and IT', 'サイバーセキュリティ・IT'],
    'ops'   => ['Business operations and supply chain', '業務運用・サプライチェーン'],
    'other' => ['Not sure yet', 'まだ分からない'],
];
const RF_ISTAT = [
    'new'       => ['Received', '受付済み'],
    'contacted' => ['We are in touch', 'ご連絡済み'],
    'meeting'   => ['Meeting arranged', '打ち合わせ予定'],
    'won'       => ['Became a customer', 'ご成約'],
    'nofit'     => ['Not a fit this time', '今回は見送り'],
];
/** Save an introduction. Returns the new id. Flags duplicates and existing customers for the admin only. */
function rf_intro_add(string $code, array $x): string {
    $d = rf_db(); $d['intros'] = $d['intros'] ?? [];
    $em = strtolower($x['email']); $co = mb_strtolower(trim($x['company']));
    $flag = '';
    foreach ($d['intros'] as $o) {
        if (($o['status'] ?? '') === 'nofit') continue;
        if (($em !== '' && $o['email'] === $em) || ($co !== '' && mb_strtolower($o['company']) === $co)) { $flag = 'Already introduced by ' . ($d['refs'][$o['code']]['email'] ?? $o['code']) . ' on ' . substr($o['created'], 0, 10); break; }
    }
    if ($flag === '' && $em !== '') foreach (j2_list() as $j) if (strtolower((string)($j['cust_email'] ?? '')) === $em) { $flag = 'Already a customer (' . $j['code'] . ')'; break; }
    if ($em !== '' && ($d['refs'][$code]['email'] ?? '') === $em) $flag = 'Introduced themselves';
    $id = 'I' . date('ymd') . strtoupper(bin2hex(random_bytes(2)));
    $d['intros'][$id] = ['code' => $code, 'name' => $x['name'], 'company' => $x['company'], 'email' => $em, 'phone' => $x['phone'], 'need' => $x['need'], 'details' => $x['details'],
        'how' => $x['how'], 'join' => !empty($x['join']), 'status' => 'new', 'note' => '', 'flag' => $flag, 'created' => date('c'), 'updated' => date('c')];
    rf_save($d);
    $r = $d['refs'][$code];
    w2_alert('New introduction: ' . $x['name'] . ($x['company'] !== '' ? ' (' . $x['company'] . ')' : '') . ' · ' . RF_NEEDS[$x['need']][0],
        'From: ' . ($r['name'] ?: '') . ' <' . $r['email'] . ">\n"
        . 'Who: ' . $x['name'] . ($x['company'] !== '' ? ', ' . $x['company'] : '') . "\nEmail: " . ($em ?: '-') . "\nPhone: " . ($x['phone'] ?: '-') . "\nNeeds: " . RF_NEEDS[$x['need']][0]
        . "\nDetails: " . ($x['details'] ?: '-') . "\nHow they know them: " . ($x['how'] ?: '-') . "\nWants to join the first meeting: " . (!empty($x['join']) ? 'yes' : 'no')
        . ($flag !== '' ? "\n\nCHECK: $flag" : '') . "\n\nOpen: " . w2_cfg()['admin_url'] . '?admin&tab=refer', true);
    return $id;
}
/** Bind a new customer to the person who introduced them (earliest introduction wins). */
function rf_bind_intros(array &$d, array $first, array $jobsByCode): void {
    $in = $d['intros'] ?? []; uasort($in, fn($a, $b) => strcmp($a['created'], $b['created']));
    foreach ($in as $i) {
        $em = $i['email']; if ($em === '' || isset($d['bind'][$em]) || ($i['status'] ?? '') === 'nofit' || !isset($d['refs'][$i['code']])) continue;
        if ($d['refs'][$i['code']]['email'] === $em || !isset($first[$em])) continue;
        $j = $jobsByCode[$first[$em]] ?? null; if (!$j) continue;
        if (rf_job_time($j) < strtotime($i['created']) - 86400 * 2) continue;   // was already a customer before the introduction
        $d['bind'][$em] = ['code' => $i['code'], 'at' => $i['created'], 'job' => $j['code'], 'how' => 'intro'];
    }
}
