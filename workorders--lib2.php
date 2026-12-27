<?php
/**
 * eStreet! work orders v2 — partner portal, pay, completion photos, statements.
 * Builds on lib.php (same look, same mail sender, same signed links) and keeps its
 * own data in data/v2/, so the live v1 system is never touched.
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require_once __DIR__ . '/lib.php';

/* ---------- settings and storage ---------- */
function w2_cfg(): array {
    static $c = null;
    if ($c === null) $c = require (getenv('WO_CONFIG2') ?: __DIR__ . '/config2.php');
    return $c;
}
function w2_data(string $f = ''): string {
    $d = wo_data('v2');
    if (!is_dir($d)) { @mkdir($d . '/jobs', 0700, true); @mkdir($d . '/outbox', 0700, true); @mkdir($d . '/tokens', 0700, true); }
    return $d . ($f !== '' ? '/' . $f : '');
}
function w2_log(string $m): void { @file_put_contents(w2_data('v2.log'), date('c') . " $m\n", FILE_APPEND | LOCK_EX); }
function w2_read(string $f, $default) { $p = w2_data($f); return is_file($p) ? (json_decode((string)file_get_contents($p), true) ?? $default) : $default; }
function w2_write(string $f, $v): void { $p = w2_data($f); file_put_contents($p, json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX); @chmod($p, 0600); }
function w2_now(): DateTime { return new DateTime('now', new DateTimeZone('Asia/Tokyo')); }
function yen(?int $n): string { return $n === null ? '—' : '¥' . number_format($n); }

/* ---------- jobs ---------- */
function j2_id(string $code): string { return preg_replace('/[^A-Za-z0-9-]/', '', $code); }
function j2_file(string $code): string { return w2_data('jobs/' . j2_id($code) . '.json'); }
function j2_dir(string $code): string { $d = w2_data('jobs/' . j2_id($code)); if (!is_dir($d)) @mkdir($d, 0700, true); return $d; }
function j2_load(string $code): ?array { $f = j2_file($code); return is_file($f) ? json_decode((string)file_get_contents($f), true) : null; }
function j2_save(array $j): void { file_put_contents(j2_file($j['code']), json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX); }
function j2_locked(string $code, callable $fn) {
    $h = fopen(j2_file($code) . '.lock', 'c'); flock($h, LOCK_EX);
    try { $j = j2_load($code); $r = $fn($j); if (is_array($j)) j2_save($j); return $r; }
    finally { flock($h, LOCK_UN); fclose($h); }
}
function j2_list(): array {
    $o = [];
    foreach (glob(w2_data('jobs/*.json')) ?: [] as $f) if ($j = json_decode((string)file_get_contents($f), true)) $o[] = $j;
    usort($o, fn($a, $b) => strcmp(($b['day'] ?: '0000') . $b['code'], ($a['day'] ?: '0000') . $a['code']));
    return $o;
}
function j2_by_invoice(string $inv): ?array { foreach (j2_list() as $j) if (($j['invoice_id'] ?? '') === $inv) return $j; return null; }
function j2_note(array &$j, string $t): void { $j['log'][] = [date('c'), $t]; }

/** Short job number that is easy to say: ES-MMDD-TYPE, with a letter added if the day already has one. */
function j2_new_code(string $day, string $type): string {
    $md = $day ? (new DateTime($day))->format('md') : w2_now()->format('md');
    $base = "ES-$md-$type"; $code = $base; $n = 1;
    while (is_file(j2_file($code))) $code = $base . chr(65 + $n++);
    return $code;
}

function j2_guess_type(string $text): string {
    if (preg_match('/clean|クリーニング|清掃|ハウスキーピング|housekeeping|turnover/iu', $text)) return 'CL';
    if (preg_match('/warehouse|pallet|inspection|QC|repack|kitting|倉庫|検品|梱包|パレット/iu', $text)) return 'WH';
    if (preg_match('/logistic|delivery|shipping|transport|物流|配送|輸送/iu', $text)) return 'LG';
    if (preg_match('/penetration|pentest|vulnerability|ISMS|ISO ?27001|GRC|cyber|security (audit|assessment|review)|セキュリティ診断|脆弱性/iu', $text)) return 'IT';
    if (preg_match('/\bAI\b|\bDX\b|automation|生成AI|自動化|DX推進/u', $text)) return 'AI';
    return 'OT';
}

/** Inspection and sampling jobs (warehouse, lot acceptance, condition survey). */
function j2_inspection_text(string $type, string $text): bool {
    return $type === 'WH' && (bool)preg_match('/inspect|QC|survey|sampling|carton|lot accept|検品|検査|サンプリング|ロット/iu', $text);
}
function j2_is_inspection(array $j): bool {
    return j2_inspection_text((string)($j['type'] ?? ''), implode(' ', (array)($j['items'] ?? [])) . ' ' . ($j['det_en'] ?? '') . ' ' . ($j['name'] ?? '') . ' ' . ($j['partner_note'] ?? ''));
}
function j2_inspection_tasks(): array {
    return [
        ['Check in with the warehouse contact and confirm the PO and carton labels match the packing list', '倉庫の担当者に到着を伝え、発注番号と段ボールのラベルが梱包明細と一致することを確認'],
        ['Pick the sample cartons from different pallets and positions', '抽出する段ボールを、異なるパレット・位置から選ぶ'],
        ['Photograph each carton label before opening, then the contents as found', '開封前に各段ボールのラベルを撮影し、中身を現状のまま撮影'],
        ['Close-up photos, with a scale, of any stain, damage or other concern', '汚れ・破損など気になる点は、スケールを添えて接写'],
        ['Record each carton: ID, count against the packing list, and condition', '段ボールごとに、番号・梱包明細との数量差・状態を記録'],
        ['Reseal, mark as inspected and restack', '再梱包し、検査済みの印を付けて積み直し'],
        ['Send the photos and the record sheet the same day', '当日中に写真と記録表を送信'],
    ];
}
function j2_inspection_rules(): array {
    return ['Inspection rules', '検査時の注意', "Report only what you can see. For stains, write \"visible signs consistent with mould\" and never name a cause.\nDo not move or throw out stock beyond the plan.\nFindings go to eStreet only. Do not discuss them with the client or anyone at the site.\n目視で確認できたことのみ報告してください。汚れは「カビと思われる目視上の兆候」と記載し、原因は断定しないでください。\n計画以外の在庫の移動・廃棄はしないでください。\n結果は当社にのみ報告し、お客様や現場の方とは共有しないでください。"];
}
/** Admin only: indicative pay for inspection days (internal guide, not a promise to partners). */
function j2_pay_guide_html(array $j): string {
    if (!j2_is_inspection($j)) return '';
    return '<div class="muted" style="margin:4px 0 10px">Pay guide for inspection days (only you see this): inspector ¥13,000 a day, lead inspector ¥16,000 a day, half day ¥7,500, commute included. About 13 cartons per person per day.</div>';
}

/** Starting checklist: the invoice's own lines and scope first, then the template for the project type. */
function j2_tasks(string $type, array $items, string $detEn): array {
    $t = [];
    foreach ($items as $it) { [$en, $ja] = array_map('trim', array_pad(explode(' / ', $it, 2), 2, '')); $t[] = [$en, $ja]; }
    if ($detEn !== '') foreach (preg_split('/(?<=[.;])\s+|;\s*|:\s+|\n+/u', $detEn) as $s) { $s = trim($s, " .;\t"); if (mb_strlen($s) > 3 && !j2_is_access_note($s)) $t[] = [$s, '']; }
    $insp = j2_inspection_text($type, implode(' ', $items) . ' ' . $detEn);
    foreach ($insp ? j2_inspection_tasks() : (w2_cfg()['types'][$type]['tasks'] ?? []) as $x) $t[] = $x;
    return j2_checklist(array_map(fn($x) => $x[0] . ($x[1] !== '' ? ' / ' . $x[1] : ''), $t));
}
/** Entry and access notes (buzzer, door code, key box, parking...) are details for the partner, not tasks to photograph. */
function j2_is_access_note(string $s): bool {
    return (bool)preg_match('/\\b(buzz(er)?|intercom|door ?code|entry code|pin code|gate code|key ?box|lock ?box|concierge|reception|lobby|parking|park (at|in|on)|entrance|building \\d+|room \\d+|flat \\d+|apt\\.? ?\\d+|\\d+(st|nd|rd|th) floor|floor \\d+|call (me|us) (when|on)|(customer|guest|tenant|owner) will be (home|there|in))\\b|インターホン|オートロック|暗証番号|キーボックス|入口|在宅|駐車|部屋番号|号室/iu', $s);
}
function j2_checklist(array $lines): array {
    $o = []; $seen = [];
    foreach ($lines as $l) {
        $l = trim((string)$l); if ($l === '' || isset($seen[mb_strtolower($l)])) continue; $seen[mb_strtolower($l)] = 1;
        [$en, $ja] = array_map('trim', array_pad(explode(' / ', $l, 2), 2, ''));
        $o[] = ['id' => substr(md5($l), 0, 8), 'en' => $en, 'ja' => $ja, 'before' => [], 'after' => []];
    }
    return $o;
}

function j2_blank(): array {
    return [
        'code' => '', 'invoice_id' => '', 'invoice_number' => '', 'business' => w2_cfg()['default_business'], 'type' => 'OT',
        'name' => '', 'where' => '', 'day' => '', 'time' => '', 'items' => [], 'det_en' => '', 'det_ja' => '', 'flags' => [],
        'cust_photos' => [], 'checklist' => [], 'pay' => null, 'travel' => ['mode' => 'none', 'amount' => 0], 'fare' => null,
        'partner_note' => '', 'status' => 'draft', 'assigned' => null, 'responses' => [], 'expenses' => [],
        'offered_at' => null, 'accepted_at' => null, 'checkin_at' => null, 'submitted_at' => null, 'approved_at' => null,
        'room' => '', 'station' => '', 'walk' => '', 'access' => '', 'property' => '', 'duration' => '', 'bring' => '',
        'pay_due' => null, 'headcount' => 1, 'crew' => [], 'pay_method' => 'bank_transfer', 'issues' => [], 'cust_email' => '', 'cust_phone' => '', 'cust_mail' => [], 'paid_on' => null, 'paid_method' => null, 'paid_ref' => '', 'historical' => false,
        'created' => date('c'), 'log' => [],
    ];
}

/** A paid Stripe invoice becomes a draft job. It is only sent to partners once you set the pay. */
function j2_from_invoice(array $inv): array {
    $v1 = job_from_invoice($inv);
    $text = implode(' ', $v1['items']) . ' ' . $v1['memo_en'];
    $type = j2_guess_type($text);
    // The customer's Stripe address is the most complete; keep the invoice text's place as a check for Jake.
    $a = $inv['customer_address'] ?? [];
    $addr = trim(implode(' ', array_filter([isset($a['postal_code']) && $a['postal_code'] !== '' ? '〒' . $a['postal_code'] : '', $a['state'] ?? '', $a['city'] ?? '', $a['line1'] ?? ''])));
    $room = trim((string)($a['line2'] ?? ''));
    $flags = $v1['flags'];
    if (!empty($a['line1']) && $v1['where'] !== '' && $v1['where'] !== trim($addr . ' ' . $room)) $flags[] = 'place:' . $v1['where'];
    $det = ($v1['day'] && $v1['det_en'] !== $v1['memo_en']) ? $v1['det_en'] : '';
    $j = array_merge(j2_blank(), [
        'invoice_id' => $v1['id'], 'invoice_number' => $v1['number'], 'type' => $type,
        'name' => $v1['name'], 'where' => !empty($a['line1']) ? $addr : $v1['where'], 'room' => !empty($a['line1']) ? $room : '', 'day' => $v1['day'], 'time' => $v1['time'],
        'items' => $v1['items'], 'det_en' => $det, 'det_ja' => $v1['det_ja'], 'flags' => $flags,
        'paid_at' => $v1['paid_at'], 'amount_paid' => (int)($inv['amount_paid'] ?? 0), 'ref_by' => strtoupper(substr((string)($inv['metadata']['ref_by'] ?? ''), 0, 6)), 'cust_email' => strtolower(trim((string)($inv['customer_email'] ?? ''))), 'cust_phone' => trim((string)($inv['customer_phone'] ?? '')),
    ]);
    $j['code'] = j2_new_code($j['day'], $type);
    $j['checklist'] = j2_tasks($type, $j['items'], $j['det_en']);
    return $j;
}

/* ---------- money and dates ---------- */
function j2_travel(array $j): int {
    $t = $j['travel'] ?? ['mode' => 'none'];
    if ($t['mode'] === 'fixed') return (int)$t['amount'];
    if ($t['mode'] === 'actual') return (int)($j['fare'] ?? 0);
    return 0;
}
function j2_expenses_ok(array $j): int { return array_sum(array_map(fn($x) => $x['status'] === 'approved' ? (int)$x['amount'] : 0, $j['expenses'] ?? [])); }
/* ---------- team jobs: one lead partner plus people they bring ----------
 * headcount = people needed in total (lead included). Each crew line has its own pay, because
 * people come through different referrals and deals. via 'lead': paid to the lead to pass on
 * (added to the lead's total). via 'direct': eStreet pays that person separately.
 */
function j2_headcount(array $j): int { return max(1, (int)($j['headcount'] ?? 1)); }
function j2_crew(array $j): array { return array_values($j['crew'] ?? []); }
function j2_crew_lead(array $j): int { return array_sum(array_map(fn($c) => ($c['via'] ?? 'lead') === 'lead' ? (int)($c['pay'] ?? 0) : 0, j2_crew($j))); }
function j2_crew_direct(array $j): array { return array_values(array_filter(j2_crew($j), fn($c) => ($c['via'] ?? 'lead') === 'direct')); }
function j2_team_txt(array $j): array {
    $n = j2_headcount($j);
    return $n < 2 ? ['', ''] : ["Team of $n people (you + " . ($n - 1) . "). As team lead you bring and look after your team.", "{$n}名体制（あなた＋" . ($n - 1) . "名）。チームの手配と管理はリーダーのあなたが行います。"];
}
function j2_adj_ok(array $j): int { return array_sum(array_map(fn($a) => ($a['status'] ?? '') === 'applied' ? (int)$a['amount'] : 0, $j['adjust'] ?? [])); }
function j2_total(array $j): int { return max(0, (int)($j['pay'] ?? 0) + j2_travel($j) + j2_expenses_ok($j) + j2_crew_lead($j) - j2_adj_ok($j)); }
function j2_cap_date(array $j): ?string { return $j['day'] ? (new DateTime($j['day']))->modify('+' . w2_cfg()['pay_cap_days'] . ' days')->format('Y-m-d') : null; }
/** Pay date: one week after the job day, once the checklist photos are approved (if approved later, pay on the approval day). Never later than the cap date. Admin can override per job. */
function j2_due_from_approval(array $j, DateTime $approved): string {
    $appr = (clone $approved)->setTime(0, 0);
    $due = !empty($j['day']) ? (new DateTime($j['day']))->modify('+7 days') : (clone $appr)->modify('+7 days');
    if ($due < $appr) $due = clone $appr;
    $due = $due->format('Y-m-d');
    $cap = j2_cap_date($j);
    return ($cap && $cap < $due) ? $cap : $due;
}
function travel_txt(array $j): array {
    $t = $j['travel'] ?? ['mode' => 'none'];
    return match ($t['mode']) {
        'fixed'  => ['Travel: ' . yen((int)$t['amount']) . ' fixed', '交通費：' . yen((int)$t['amount']) . '（定額）'],
        'actual' => ['Travel: actual train or bus fare, entered when you finish', '交通費：実費（完了報告時に入力）'],
        default  => ['Travel: included in the fee', '交通費：報酬に含む'],
    };
}
function biz(array $j, string $l = 'en'): string { $b = w2_cfg()['businesses'][$j['business']] ?? reset(w2_cfg()['businesses']); return $b[$l]; }
function type_name(array $j): string { $t = w2_cfg()['types'][$j['type']] ?? ['en' => $j['type'], 'ja' => '']; return $t['en'] . ' · ' . $t['ja']; }

/* ---------- partners ---------- */
/** Partners come from config.php; v2 keeps extra details (bank, invoice number) in partners.json. */
function p2_all(): array {
    $extra = w2_read('partners.json', []);
    $o = [];
    foreach (wo_cfg()['partners'] as $em => $name) $o[$em] = array_merge(['email' => $em, 'name' => $name, 'active' => true], $extra[$em] ?? []);
    foreach ($extra as $em => $p) if (!isset($o[$em]) && !empty($p['added']) && !in_array($p['status'] ?? '', ['applied', 'declined'], true)) $o[$em] = array_merge(['email' => $em, 'active' => true], $p);
    return $o;
}
function p2_get(string $em): ?array { return p2_all()[strtolower($em)] ?? null; }
/** A partner can have a real mailbox (login_email) while the record keeps its original key, so old jobs and payouts stay linked. */
function p2_mail_alias(string $em): string { $p = p2_get($em); $a = strtolower(trim((string)($p['login_email'] ?? ''))); return $a !== '' ? $a : $em; }
/** Which partner key does this typed sign-in email belong to? */
function p2_by_login(string $try): ?string {
    $try = strtolower(trim($try)); if ($try === '') return null;
    if (p2_get($try)) return $try;
    foreach (p2_all() as $k => $p) if (strtolower(trim((string)($p['login_email'] ?? ''))) === $try) return (string)$k;
    return null;
}
function p2_name(string $em): string { return p2_get($em)['name'] ?? $em; }
function p2_update(string $em, callable $fn): void {
    $em = strtolower($em);
    $h = fopen(w2_data('partners.json.lock'), 'c'); flock($h, LOCK_EX);
    try { $all = w2_read('partners.json', []); $p = $all[$em] ?? []; $fn($p); $all[$em] = $p; w2_write('partners.json', $all); }
    finally { flock($h, LOCK_UN); fclose($h); }
}
/** Partners who were actually sent the offer for this job (so only they hear it was taken). */
function j2_offered(string $code): array {
    $f = j2_dir($code) . '/offered.txt';
    return is_file($f) ? array_values(array_unique(array_filter(array_map('trim', file($f))))) : [];
}
function p2_active(): array { return array_keys(array_filter(p2_all(), fn($p) => !empty($p['active']))); }
function j2_to_offer(array $j): array {
    $declined = array_map('strtolower', array_column(array_filter($j['responses'] ?? [], fn($r) => $r['action'] === 'decline'), 'email'));
    return array_values(array_filter(array_diff(p2_active(), $declined), fn($em) => pf_fit(p2_get($em) ?? [], $j)[0]));
}

/* ---------- bank details (encrypted at rest) ---------- */
function bank_key(): string {
    $f = w2_data('bank.key');
    if (!is_file($f)) { file_put_contents($f, bin2hex(random_bytes(32))); @chmod($f, 0600); }
    return hex2bin(trim((string)file_get_contents($f)));
}
function bank_seal(array $b): string {
    $plain = json_encode($b, JSON_UNESCAPED_UNICODE);
    if (function_exists('sodium_crypto_secretbox')) { $n = random_bytes(24); return 's:' . base64_encode($n . sodium_crypto_secretbox($plain, $n, bank_key())); }
    $iv = random_bytes(12); $ct = openssl_encrypt($plain, 'aes-256-gcm', bank_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return 'o:' . base64_encode($iv . $tag . $ct);
}
function bank_open(?string $s): ?array {
    if (!$s) return null; $raw = base64_decode(substr($s, 2), true); if ($raw === false) return null;
    if ($s[0] === 's') { $p = sodium_crypto_secretbox_open(substr($raw, 24), substr($raw, 0, 24), bank_key()); }
    else { $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', bank_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16)); }
    return $p === false ? null : json_decode($p, true);
}
function bank_mask(?array $b): string {
    if (!$b) return 'Not set';
    return $b['bank'] . ' ' . $b['branch'] . ' · ' . $b['type'] . ' ****' . substr($b['number'], -3) . ' · ' . $b['holder'];
}
const PAY_METHODS = ['bank_transfer' => ['Bank transfer', '銀行振込'], 'cash' => ['Cash', '現金']];
function pay_method(array $j, bool $paid = false): string { $m = $paid ? ($j['paid_method'] ?: ($j['pay_method'] ?? 'bank_transfer')) : ($j['pay_method'] ?? 'bank_transfer'); return isset(PAY_METHODS[$m]) ? $m : 'bank_transfer'; }
function pay_method_txt(array $j, bool $paid = false): string { [$en, $ja] = PAY_METHODS[pay_method($j, $paid)]; return "$en · $ja"; }
function pm_select(string $name, string $sel): string { $o = ''; foreach (PAY_METHODS as $k => [$en, $ja]) $o .= '<option value="' . $k . '"' . ($k === $sel ? ' selected' : '') . '>' . e("$en · $ja") . '</option>'; return '<select name="' . e($name) . '">' . $o . '</select>'; }
const ISSUE_KINDS = ['damage' => ['Something got damaged', '破損が発生した'], 'found' => ['Damage or problem found on arrival', '到着時に破損・問題を発見'], 'access' => ['Cannot get in', '入室できない'], 'cannot' => ['Cannot finish part of the project', '作業の一部ができない'], 'left' => ['Items left behind', '残置物がある'], 'late' => ['Running late', '遅れている'], 'other' => ['Other', 'その他']];
const BANK_TYPES = ['普通' => 'Ordinary · 普通', '当座' => 'Current · 当座', '貯蓄' => 'Savings · 貯蓄'];

/* ---------- partner login (email link, no passwords) ---------- */
function p2_token_new(string $kind, string $em, int $ttl): string {
    $t = bin2hex(random_bytes(24));
    w2_write('tokens/' . hash('sha256', $t) . '.json', ['kind' => $kind, 'email' => strtolower($em), 'exp' => time() + $ttl]);
    return $t;
}
function p2_token_use(string $kind, string $t, bool $consume): ?string {
    if (!preg_match('/^[a-f0-9]{48}$/', $t)) return null;
    $f = 'tokens/' . hash('sha256', $t) . '.json'; $r = w2_read($f, null);
    if (!$r || $r['kind'] !== $kind || $r['exp'] < time()) { if ($r) @unlink(w2_data($f)); return null; }
    if ($consume) @unlink(w2_data($f));
    return $r['email'];
}

/* ---------- signed partner links to one job ---------- */
function j2_link(string $code, string $em, string $do = ''): string {
    return w2_cfg()['portal_url'] . '?j=' . rawurlencode($code) . '&e=' . rawurlencode(strtolower($em)) . '&t=' . wo_sig('v2|' . $code, $em) . ($do ? '&do=' . $do : '');
}
function j2_link_ok(string $code, string $em, string $t): bool { return p2_get($em) !== null && hash_equals(wo_sig('v2|' . $code, $em), $t); }

/* ---------- photos ---------- */
function img_store(string $tmp, string $dest): bool {
    $data = (string)@file_get_contents($tmp);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($data) ?: '';
    if (!preg_match('#^image/(jpeg|png|webp|gif|heic|heif)$#', $mime) || strlen($data) < 500) return false;
    if (function_exists('imagecreatefromstring') && strlen($data) > 700000 && ($im = @imagecreatefromstring($data))) {
        $w = imagesx($im); $h = imagesy($im); $s = min(1, 1600 / max($w, $h));
        $o = imagecreatetruecolor((int)($w * $s), (int)($h * $s));
        imagecopyresampled($o, $im, 0, 0, 0, 0, (int)($w * $s), (int)($h * $s), $w, $h);
        ob_start(); imagejpeg($o, null, 82); $data = (string)ob_get_clean();
    }
    return file_put_contents($dest, $data) !== false;
}
function img_send(string $file): never {
    if (!is_file($file)) { http_response_code(404); exit; }
    header('Content-Type: ' . ((new finfo(FILEINFO_MIME_TYPE))->file($file) ?: 'image/jpeg'));
    header('Cache-Control: private, max-age=3600'); readfile($file); exit;
}
function j2_photo_count(array $j, string $side): array {
    $done = 0; foreach ($j['checklist'] as $t) if (!empty($t[$side])) $done++;
    return [$done, count($j['checklist'])];
}

/* ---------- the Freelance Act terms (取引条件の明示) ---------- */
/** Rows of [label en, label ja, value]. Sent in writing when a partner takes a job, and shown on the job page. */
function j2_terms(array $j, string $em): array {
    $c = w2_cfg();
    [$ten, $tja] = travel_txt($j);
    $ordered = $j['accepted_at'] ? (new DateTime($j['accepted_at']))->setTimezone(new DateTimeZone('Asia/Tokyo'))->format('Y-m-d') : '—';
    $cap = j2_cap_date($j);
    $scope = implode("\n", array_map(fn($t) => '• ' . $t['en'] . ($t['ja'] !== '' ? ' / ' . $t['ja'] : ''), $j['checklist']));
    return [
        ['Ordering business', '委託事業者', biz($j, 'en') . "\n" . biz($j, 'ja')],
        ['Contractor', '受託者', p2_name($em)],
        ['Date of this order', '業務委託をした日', $ordered],
        ['Work', '業務の内容', type_name($j) . "\n" . $scope . (j2_headcount($j) > 1 ? "\n" . implode("\n", j2_team_txt($j)) : '')],
        ['Date and place of the work', '役務の提供を受ける日・場所', ($j['day'] ? day_en($j['day']) . ' / ' . day_ja($j['day']) : 'To be confirmed / 調整中') . ($j['time'] ? ' ' . $j['time'] : '') . "\n" . j2_full_addr($j)],
        ['Fee', '報酬の額', yen($j['pay']) . (j2_crew_lead($j) ? "\nPlus " . yen(j2_crew_lead($j)) . " for your team, paid to you to pass on: " . implode(', ', array_map(fn($c) => $c['name'] . ' ' . yen((int)$c['pay']), array_filter(j2_crew($j), fn($c) => ($c['via'] ?? 'lead') === 'lead' && (int)($c['pay'] ?? 0)))) . "\nチーム分 " . yen(j2_crew_lead($j)) . " をあなたにお支払いし、メンバーへお渡しいただきます。" : '') . "\n$ten\n$tja\nApproved expenses with receipts are added. / 領収書のある承認済み立替経費を加算します。"],
        ['Inspection', '検査完了日', 'We check your completion photos within ' . $c['review_days'] . ' days of you sending them.' . "\n完了写真の送信から" . $c['review_days'] . '日以内に検査を完了します。'],
        ['Payment date', '支払期日', 'One week after the job date, once we have approved your completion photos' . ($cap ? ", and no later than $cap" : '') . ".\n作業日の1週間後（完了写真の承認後）" . ($cap ? "（遅くとも{$cap}まで）" : '') . '。'],
        ['Payment method', '支払方法', pay_method($j) === 'cash' ? "Cash, handed to you with a payment statement.\n現金でお支払いし、支払通知書をお渡しします。" : "Bank transfer to the account in your portal.\nポータルに登録された口座へ銀行振込。"],
        ['Type of contract', '契約の種類', "Subcontract (業務委託), not employment. You choose which projects to take. You handle your own tax filing.\n業務委託契約であり、雇用契約ではありません。案件を受けるかどうかはご自身で決められます。税務申告はご自身で行ってください。"],
    ];
}
function terms_html(array $rows): string {
    $h = '';
    foreach ($rows as $i => [$en, $ja, $v]) $h .= '<tr><td valign="top" style="' . UI_FONT . 'padding:11px 14px 11px 0;font-size:12px;font-weight:650;color:#64748B;width:36%;line-height:1.4' . ($i ? ';border-top:1px solid #EEF2F7' : '') . '">' . e($en) . '<br><span style="font-weight:400;color:#94A3B8">' . e($ja) . '</span></td><td valign="top" style="' . UI_FONT . 'padding:11px 0;font-size:14.5px;color:#0B1220;line-height:1.55' . ($i ? ';border-top:1px solid #EEF2F7' : '') . '">' . nl2br(e($v)) . '</td></tr>';
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse">' . $h . '</table>';
}
function terms_text(array $rows): string { return implode("\n\n", array_map(fn($r) => "{$r[0]} / {$r[1]}:\n{$r[2]}", $rows)); }

/* ---------- emails ---------- */
/** Thread key: every email about one job to one person lands in the same Gmail conversation. */
function w2_thread(string $code, string $to): string { return $code === '' ? '' : 'job-' . preg_replace('/[^A-Za-z0-9-]/', '', $code) . '-' . substr(md5(strtolower($to)), 0, 8) . '@estreet.jp'; }
function w2_thread_headers(string $thread): string {
    if ($thread === '') return '';
    return "\r\nMessage-ID: <" . bin2hex(random_bytes(8)) . '.' . $thread . ">\r\nIn-Reply-To: <$thread>\r\nReferences: <$thread>";
}
function w2_mail(string $to, string $subject, string $html, string $text, array $photos = [], string $thread = '', string $fromName = 'eStreet! Work Orders'): bool {
    if (function_exists('p2_mail_alias')) $to = p2_mail_alias($to);
    if (!empty(w2_cfg()['test_mode'])) {
        file_put_contents(w2_data('outbox/' . sprintf('%.6f', microtime(true)) . '-' . substr(md5($to . $subject), 0, 6) . '.html'),
            '<!-- To: ' . e($to) . ' | Subject: ' . e($subject) . ($thread !== '' ? ' | Thread: ' . e($thread) : '') . " -->\n" . $html);
        w2_log("TEST mail to $to: $subject");
        return true;
    }
    $cfg = wo_cfg();
    $b1 = 'w2_' . bin2hex(random_bytes(8)); $b2 = 'alt_' . bin2hex(random_bytes(8));
    $msg = "--$b1\r\nContent-Type: multipart/alternative; boundary=\"$b2\"\r\n\r\n"
        . "--$b2\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
        . "--$b2\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b2--\r\n";
    foreach ($photos as $i => [$fn, $data]) {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$fn) ?: "photo$i.jpg";
        $msg .= "--$b1\r\nContent-Type: image/jpeg; name=\"$safe\"\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <photo$i@estreet>\r\nContent-Disposition: inline; filename=\"$safe\"\r\n\r\n" . chunk_split(base64_encode($data));
    }
    $msg .= "--$b1--\r\n";
    $headers = 'From: =?UTF-8?B?' . base64_encode($fromName) . "?= <{$cfg['from']}>\r\nReply-To: {$cfg['reply_to']}\r\nMIME-Version: 1.0\r\nContent-Type: multipart/related; type=\"multipart/alternative\"; boundary=\"$b1\"" . w2_thread_headers($thread);
    $ok = mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $msg, $headers, '-f' . $cfg['from']);
    if (!$ok) w2_log("mail failed to $to: $subject");
    return $ok;
}
/**
 * Messages to Jake. $now = true only when he must act or something is urgent
 * (set the pay, a problem report, a partner dropping a job). Everything else
 * waits for the one daily summary sent by digest2.php.
 */
function w2_alert(string $subject, string $body, bool $now = false, string $code = ''): void {
    if (!$now) {
        file_put_contents(w2_data('digest.jsonl'), json_encode(['at' => date('c'), 'code' => $code, 'subject' => $subject, 'body' => $body], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
        return;
    }
    $subj = $code !== '' ? "[$code] $subject" : $subject;
    foreach (wo_cfg()['notify'] as $to) w2_mail($to, $subj, m_simple($subject, nl2br(e($body)), $subject), $body, [], '', 'eStreet! Ops');
}
/** Sends the daily summary (if anything happened) and starts a fresh list. Returns how many updates it held. */
function w2_digest_send(): int {
    if (function_exists('pf_ins_watch')) pf_ins_watch();
    if (function_exists('rc_watch')) rc_watch();
    if (function_exists('rf_daily')) rf_daily();
    $f = w2_data('digest.jsonl');
    if (!is_file($f)) return 0;
    $h = fopen($f, 'c+'); flock($h, LOCK_EX);
    $raw = stream_get_contents($h); ftruncate($h, 0); flock($h, LOCK_UN); fclose($h);
    $items = array_values(array_filter(array_map(fn($l) => json_decode($l, true), preg_split('/\n/', trim((string)$raw)))));
    if (!$items) return 0;
    $n = count($items); $day = date('D j M');
    $rows = ''; $text = '';
    foreach ($items as $it) {
        $t = date('H:i', strtotime($it['at']));
        $link = $it['code'] !== '' ? ' <a href="' . e(w2_cfg()['admin_url'] . '?admin&job=' . rawurlencode($it['code'])) . '" style="color:#2563EB;font-weight:600;text-decoration:none">Open</a>' : '';
        $rows .= '<tr><td style="padding:12px 0;border-bottom:1px solid #EEF2F7;font:500 13px/1.5 Inter,Arial,sans-serif;color:#94A3B8;width:48px;vertical-align:top">' . $t . '</td><td style="padding:12px 0;border-bottom:1px solid #EEF2F7;font:14px/1.5 Inter,Arial,sans-serif;color:#0B1220"><b>' . e($it['subject']) . '</b>' . $link . '<br><span style="color:#64748B">' . nl2br(e(mb_strimwidth($it['body'], 0, 400, '…'))) . '</span></td></tr>';
        $text .= "$t  {$it['subject']}\n" . $it['body'] . "\n\n";
    }
    $subject = "Daily summary · $day · $n update" . ($n === 1 ? '' : 's');
    $html = m_page(m_hero(['eyebrow' => 'Daily summary · 本日のまとめ', 'title' => "$n update" . ($n === 1 ? '' : 's') . ' today', 'sub' => $day])
        . '<tr><td style="padding:8px 28px 4px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table></td></tr>'
        . '<tr><td style="padding:18px 28px 0">' . m_btn(w2_cfg()['admin_url'], 'Open the dashboard &#8594;', 'ink') . '</td></tr>' . m_end());
    foreach (wo_cfg()['notify'] as $to) w2_mail($to, $subject, $html, $text, [], '', 'eStreet! Ops');
    return $n;
}

/* ---------- customer phone: text by WhatsApp or iMessage/SMS (admin only, never shown to partners) ---------- */
/** Japanese numbers like 090-1234-5678 become +819012345678; numbers with + keep their country code. */
function j2_phone_e164(string $p): string {
    $p = trim(mb_convert_kana($p, 'n'));
    $plus = str_starts_with($p, '+') || str_starts_with($p, '00');
    $d = preg_replace('/\D/', '', $p);
    if ($d === '') return '';
    if (str_starts_with($p, '00')) $d = substr($d, 2);
    if (!$plus && str_starts_with($d, '0')) $d = '81' . substr($d, 1);
    return '+' . $d;
}
function j2_text_buttons(string $phone): string {
    $n = j2_phone_e164($phone); if (strlen($n) < 9) return '';
    return '<div style="margin:6px 0 10px;display:flex;gap:8px;flex-wrap:wrap">'
        . '<a style="display:inline-block;text-decoration:none;font-size:14px;font-weight:700;border-radius:8px;padding:9px 14px; background:#25D366;color:#fff" href="https://wa.me/' . e(substr($n, 1)) . '" target="_blank" rel="noopener">WhatsApp</a>'
        . '<a style="display:inline-block;text-decoration:none;font-size:14px;font-weight:700;border-radius:8px;padding:9px 14px; background:#0A84FF;color:#fff" href="sms:' . e($n) . '">iMessage / SMS</a>'
        . '<a style="display:inline-block;text-decoration:none;font-size:14px;font-weight:700;border-radius:8px;padding:9px 14px; background:#fff;color:#111;border:1px solid #ddd" href="tel:' . e($n) . '">Call</a></div>';
}

/* ---------- address and job details ---------- */
/** Ward or city only, in romaji first (e.g. "Bunkyo-ku, Tokyo"), for titles and for partners who have not accepted yet. */
const J2_WARDS = ['千代田区' => 'Chiyoda', '中央区' => 'Chuo', '港区' => 'Minato', '新宿区' => 'Shinjuku', '文京区' => 'Bunkyo', '台東区' => 'Taito', '墨田区' => 'Sumida', '江東区' => 'Koto',
    '品川区' => 'Shinagawa', '目黒区' => 'Meguro', '大田区' => 'Ota', '世田谷区' => 'Setagaya', '渋谷区' => 'Shibuya', '中野区' => 'Nakano', '杉並区' => 'Suginami', '豊島区' => 'Toshima',
    '北区' => 'Kita', '荒川区' => 'Arakawa', '板橋区' => 'Itabashi', '練馬区' => 'Nerima', '足立区' => 'Adachi', '葛飾区' => 'Katsushika', '江戸川区' => 'Edogawa'];
const J2_PREFS = ['東京' => 'Tokyo', '千葉' => 'Chiba', '神奈川' => 'Kanagawa', '埼玉' => 'Saitama', '茨城' => 'Ibaraki', '栃木' => 'Tochigi', '群馬' => 'Gunma', '大阪' => 'Osaka', '京都' => 'Kyoto', '秋田' => 'Akita'];
const J2_CITIES = ['野田' => 'Noda', '柏' => 'Kashiwa', '船橋' => 'Funabashi', '市川' => 'Ichikawa', '松戸' => 'Matsudo', '千葉' => 'Chiba', '浦安' => 'Urayasu', '習志野' => 'Narashino', '流山' => 'Nagareyama',
    '横浜' => 'Yokohama', '川崎' => 'Kawasaki', '相模原' => 'Sagamihara', '藤沢' => 'Fujisawa', 'さいたま' => 'Saitama', '川口' => 'Kawaguchi', '所沢' => 'Tokorozawa', '越谷' => 'Koshigaya', '草加' => 'Soka', '戸田' => 'Toda',
    '武蔵野' => 'Musashino', '三鷹' => 'Mitaka', '調布' => 'Chofu', '府中' => 'Fuchu', '八王子' => 'Hachioji', '町田' => 'Machida', '立川' => 'Tachikawa', '西東京' => 'Nishitokyo', '小金井' => 'Koganei', '国分寺' => 'Kokubunji', '狛江' => 'Komae', '多摩' => 'Tama', '日野' => 'Hino', '秋田' => 'Akita'];
/** First three digits of a Tokyo 23-ward postcode → ward. */
const J2_ZIP = ['100' => 'Chiyoda', '101' => 'Chiyoda', '102' => 'Chiyoda', '103' => 'Chuo', '104' => 'Chuo', '105' => 'Minato', '106' => 'Minato', '107' => 'Minato', '108' => 'Minato',
    '110' => 'Taito', '111' => 'Taito', '112' => 'Bunkyo', '113' => 'Bunkyo', '114' => 'Kita', '115' => 'Kita', '116' => 'Arakawa', '120' => 'Adachi', '121' => 'Adachi', '123' => 'Adachi',
    '124' => 'Katsushika', '125' => 'Katsushika', '130' => 'Sumida', '131' => 'Sumida', '132' => 'Edogawa', '133' => 'Edogawa', '134' => 'Edogawa', '135' => 'Koto', '136' => 'Koto',
    '140' => 'Shinagawa', '141' => 'Shinagawa', '142' => 'Shinagawa', '143' => 'Ota', '144' => 'Ota', '145' => 'Ota', '146' => 'Ota', '150' => 'Shibuya', '151' => 'Shibuya', '152' => 'Meguro', '153' => 'Meguro',
    '154' => 'Setagaya', '155' => 'Setagaya', '156' => 'Setagaya', '157' => 'Setagaya', '158' => 'Setagaya', '160' => 'Shinjuku', '161' => 'Shinjuku', '162' => 'Shinjuku', '169' => 'Shinjuku',
    '164' => 'Nakano', '165' => 'Nakano', '166' => 'Suginami', '167' => 'Suginami', '168' => 'Suginami', '170' => 'Toshima', '171' => 'Toshima', '173' => 'Itabashi', '174' => 'Itabashi', '175' => 'Itabashi',
    '176' => 'Nerima', '177' => 'Nerima', '178' => 'Nerima', '179' => 'Nerima'];
/** Well-known Tokyo neighbourhoods written without a ward. */
const J2_HOODS = ['hiroo' => 'Shibuya', 'ebisu' => 'Shibuya', 'daikanyama' => 'Shibuya', 'jingumae' => 'Shibuya', 'harajuku' => 'Shibuya', 'omotesando' => 'Shibuya', 'yoyogi' => 'Shibuya', 'sendagaya' => 'Shibuya',
    'toranomon' => 'Minato', 'roppongi' => 'Minato', 'azabu' => 'Minato', 'akasaka' => 'Minato', 'aoyama' => 'Minato', 'shirokane' => 'Minato', 'shibaura' => 'Minato', 'odaiba' => 'Minato', 'takanawa' => 'Minato', 'shimbashi' => 'Minato',
    'ginza' => 'Chuo', 'nihonbashi' => 'Chuo', 'tsukishima' => 'Chuo', 'kachidoki' => 'Chuo', 'harumi' => 'Chuo', 'tsukiji' => 'Chuo', 'marunouchi' => 'Chiyoda', 'otemachi' => 'Chiyoda', 'akihabara' => 'Chiyoda', 'kudan' => 'Chiyoda',
    'nakameguro' => 'Meguro', 'gohongi' => 'Meguro', 'jiyugaoka' => 'Meguro', 'toyosu' => 'Koto', 'ariake' => 'Koto', 'kiyosumi' => 'Koto', 'ikebukuro' => 'Toshima', 'ueno' => 'Taito', 'asakusa' => 'Taito',
    'shimokitazawa' => 'Setagaya', 'sangenjaya' => 'Setagaya', 'futakotamagawa' => 'Setagaya', 'korakuen' => 'Bunkyo', 'kagurazaka' => 'Shinjuku', 'nishikasai' => 'Edogawa', 'kasai' => 'Edogawa'];
function j2_area(array $j): string {
    $w = (string)($j['where'] ?? ''); if (trim($w) === '') return '';
    $ward = fn($r) => "$r-ku, Tokyo";
    // 1. Japanese ward or city name
    foreach (J2_WARDS as $k => $r) if (mb_strpos($w, $k) !== false && !($k === '北区' && preg_match('/[^\s都]北区/u', $w))) return $ward($r);
    $pref = ''; foreach (J2_PREFS as $k => $r) if (mb_strpos($w, $k) !== false || stripos($w, $r) !== false) { $pref = $r; break; }
    if (preg_match('/(?:[都道府県]|\s|^)(府中|[^\s都道府県〒0-9\-、,]{1,5}?)(市|町|村)/u', $w, $m) && !preg_match('/^(港|中央|東京)$/u', $m[1])) {
        $r = J2_CITIES[$m[1]] ?? null;
        $sfx = ['市' => 'shi', '町' => 'machi', '村' => 'mura'][$m[2]];
        return ($r ? "$r-$sfx" : $m[1] . $m[2]) . ($pref !== '' && $pref !== ($r ?? '') ? ", $pref" : '');
    }
    // 2. Romaji ward or city ("Chuo-ku", "Meguro City", "Kashiwa")
    if (preg_match('/\b([A-Z][a-z]+)(?:-ku|-Ku| ku| Ku| ward| Ward)\b/', $w, $m)) return $ward(ucfirst(strtolower($m[1])));
    if (preg_match('/\b([A-Z][a-z]+)[- ](City|city|shi|Shi)\b/', $w, $m)) {
        $n = ucfirst(strtolower($m[1]));
        return in_array($n, J2_WARDS, true) ? $ward($n) : "$n-shi" . ($pref !== '' && $pref !== $n ? ", $pref" : '');
    }
    if ($pref === '' || $pref === 'Tokyo') foreach (J2_WARDS as $r) if (preg_match('/\b' . $r . '\b/i', $w)) return $ward($r);
    // 3. Tokyo postcode
    if (preg_match('/〒?\s*(1[0-7]\d)-?\d{4}/u', $w, $m) && isset(J2_ZIP[$m[1]])) return $ward(J2_ZIP[$m[1]]);
    // 4. Known neighbourhood
    $flat = strtolower(preg_replace('/[^a-z]/i', '', $w));
    foreach (J2_HOODS as $k => $r) if (str_contains($flat, $k)) return $ward($r);
    foreach (J2_CITIES as $k => $r) if (preg_match('/\b' . $r . '\b/i', $w)) return "$r-shi" . ($pref !== '' && $pref !== $r ? ", $pref" : '');
    return $pref !== '' ? $pref : '';
}
function j2_station(array $j): string {
    $s = trim($j['station'] ?? ''); if ($s === '') return '';
    $w = trim((string)($j['walk'] ?? ''));
    return $s . ($w !== '' ? " · {$w} min walk · 徒歩{$w}分" : '');
}
/** Full address, building and room: only for the booked partner and for Jake. */
function j2_full_addr(array $j): string { return trim($j['where'] . (trim($j['room'] ?? '') !== '' ? "\n" . trim($j['room']) : '')); }
function j2_maps(array $j, bool $full): string {
    $q = $full ? $j['where'] : (trim($j['station'] ?? '') !== '' ? trim($j['station']) : j2_area($j));
    return $q === '' ? '' : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($q);
}
/** Standing checklist for a property: plain text kept in /workorders (edit in File Manager). A job's own 'checklist' field wins. */
function j2_property_checklist(array $j): string {
    if (is_string($j['checklist'] ?? null) && trim($j['checklist']) !== '') return trim($j['checklist']);
    $hay = strtolower(($j['property'] ?? '') . ' ' . ($j['where'] ?? '') . ' ' . ($j['room'] ?? ''));
    $map = ['raifuku' => 'checklist-raifuku-fuchu.txt', '来福' => 'checklist-raifuku-fuchu.txt', 'raffine' => 'checklist-raifuku-fuchu.txt'];
    foreach ($map as $k => $f) {
        if (strpos($hay, $k) !== false) {
            $p = __DIR__ . '/' . $f;
            return is_file($p) ? trim((string)file_get_contents($p)) : '';
        }
    }
    return '';
}
/** Rows of job details shown to partners: [en label, ja label, value]. */
function j2_detail_rows(array $j): array {
    $r = [];
    if (!empty($j['items'])) $r[] = ['Booked service', 'ご予約内容', implode("\n", $j['items'])];
    if (trim($j['property'] ?? '') !== '') $r[] = ['Property', '物件', trim($j['property'])];
    if (trim($j['duration'] ?? '') !== '') $r[] = ['Expected time on site', '作業時間の目安', trim($j['duration'])];
    $req = trim(trim($j['det_en'] ?? '') . (trim($j['det_ja'] ?? '') !== '' ? "\n" . trim($j['det_ja']) : ''));
    if ($req !== '') $r[] = ['Customer requests', 'お客様のご要望', $req];
    if (trim($j['bring'] ?? '') !== '') $r[] = ['What to bring', '持ち物', trim($j['bring'])];
    if (j2_is_inspection($j)) $r[] = j2_inspection_rules();
    return $r;
}
/* Admin "view as partner": a short-lived signed link, read only in the portal. */
function viewas_sig(string $em, int $exp): string { return hash_hmac('sha256', 'viewas|' . strtolower($em) . '|' . $exp, wo_key()); }
function viewas_link(string $em, int $mins = 30): string { $x = time() + 60 * $mins; return w2_cfg()['portal_url'] . '?as=' . rawurlencode(strtolower($em)) . '&x=' . $x . '&s=' . viewas_sig($em, $x); }
/* Customer name for partners: full name once booked, first name in the offer. */
/** Customer name with the romaji first: "頓所 彩 (Aya Tonsho)" -> "Aya Tonsho (頓所 彩)". */
function j2_name_lead(array $j): string {
    $n = trim((string)($j['name'] ?? '')); if ($n === '') return '';
    if (preg_match('/^(.*?)\s*[(（]\s*([A-Za-z][A-Za-z .\'-]+)\s*[)）]\s*$/u', $n, $m) && preg_match('/[^\x00-\x7F]/u', $m[1])) return trim($m[2]) . ' (' . trim($m[1]) . ')';
    return $n;
}
function j2_cust_name(array $j, bool $full): string {
    $n = j2_name_lead($j); if ($n === '') return '';
    return $full ? $n : (preg_split('/\s+/u', $n)[0] ?? $n);
}
function j2_where_html(array $j, bool $full): string {
    $st = j2_station($j);
    $big = fn($t) => '<div style="' . m_t('font-size:17px;font-weight:700;color:#0B1220;line-height:1.45') . '">' . $t . '</div>';
    $line = fn($emo, $lab, $val) => '<div style="' . m_t('margin-top:10px;font-size:14.5px;color:#0B1220') . '">' . $emo . '&nbsp; <span style="color:#64748B">' . e($lab) . '</span> <b>' . e($val) . '</b></div>';
    if ($full) {
        $h = $big(nl2br(e(j2_full_addr($j))));
        if (j2_cust_name($j, true) !== '') $h .= $line('&#128100;', 'Customer · お客様', j2_cust_name($j, true));
        if ($st !== '') $h .= $line('&#128649;', 'Nearest station · 最寄駅', $st);
        if (trim($j['access'] ?? '') !== '') $h .= '<div style="margin-top:12px">' . m_note('<b>&#128273;&nbsp; Getting in · 入館方法</b><br>' . nl2br(e(trim($j['access'])))) . '</div>';
    } else {
        $area = j2_area($j);
        $h = $big(e($area !== '' ? $area : 'Tokyo area · 東京都内'));
        if (j2_cust_name($j, false) !== '') $h .= $line('&#128100;', 'Customer · お客様', j2_cust_name($j, false));
        if ($st !== '') $h .= $line('&#128649;', 'Nearest station · 最寄駅', $st);
        $h .= '<div style="' . m_t('margin-top:10px;font-size:13px;color:#64748B') . '">&#128274;&nbsp; The full address, room number and entry details are sent when you accept. · 住所・部屋番号・入館方法は、受けた後にお知らせします。</div>';
    }
    $m = j2_maps($j, $full);
    return $h . ($m !== '' ? '<div style="margin-top:14px">' . m_btn($m, $full ? '&#128506;&nbsp; Open in Google Maps · 地図を開く' : '&#128649;&nbsp; Station on the map · 駅を地図で見る', 'white') . '</div>' : '');
}
function j2_where_text(array $j, bool $full): string {
    $st = j2_station($j);
    return ($full ? j2_full_addr($j) : (j2_area($j) ?: 'Tokyo area')) . (j2_cust_name($j, $full) !== '' ? "\nCustomer / お客様: " . j2_cust_name($j, $full) : '') . ($st !== '' ? "\nNearest station / 最寄駅: $st" : '') . ($full && trim($j['access'] ?? '') !== '' ? "\nGetting in / 入館方法: " . trim($j['access']) : '') . (!$full ? "\n(Full address after you accept / 住所は受けた後にお知らせします)" : '');
}

function job_card(array $j, bool $full, bool $addr = true): string {
    [$ten, $tja] = travel_txt($j);
    $pm = PAY_METHODS[pay_method($j)];
    $area = $addr ? (j2_area($j) ?: 'Tokyo') : (j2_area($j) ?: 'Tokyo area');
    $r = m_facts([['&#128467;', 'When · 日時', e($j['day'] ? day_short($j['day']) : 'TBC') . ($j['time'] ? '<br><span style="font-size:13px;font-weight:600;color:#64748B">' . e($j['time']) . '</span>' : '')],
                  ['&#128205;', 'Area · エリア', e($area) . (trim($j['station'] ?? '') !== '' ? '<br><span style="font-size:13px;font-weight:600;color:#64748B">&#128649; ' . e(trim($j['station'])) . '</span>' : '')],
                  ['&#128180;', 'Pay · 報酬', '<span style="color:#059669">' . yen($j['pay']) . '</span>']]);
    if ($j['where'] !== '' || trim($j['station'] ?? '') !== '') $r .= m_sec('&#128205;', 'Where', '場所', j2_where_html($j, $addr), true);
    $dr = j2_detail_rows($j);
    if ($full && ($cl = j2_property_checklist($j)) !== '') $dr[] = ['Checklist', 'チェックリスト', $cl];
    if ($dr) $r .= m_sec('&#128203;', 'About the project', '案件の詳細', terms_html($dr));
    if (j2_headcount($j) > 1) { [$te, $tj] = j2_team_txt($j); $r .= m_sec('&#128101;', 'Team', 'チーム', m_note('<b>' . e($te) . '</b><br><span style="color:#64748B">' . e($tj) . '</span>')); }
    $r .= m_sec('&#9989;', type_name($j), 'チェックリスト', '<div style="' . m_t('font-size:12.5px;color:#64748B;margin:0 0 6px') . '">A before and an after photo for each item · 各項目の作業前・作業後の写真</div>'
        . m_list(array_map(fn($t) => [$t['en'], $t['ja']], $j['checklist']))
        . ($j['partner_note'] !== '' ? '<div style="margin-top:14px">' . m_note('<b>&#128172;&nbsp; Note from eStreet!</b><br>' . nl2br(e($j['partner_note']))) . '</div>' : ''));
    $r .= m_sec('&#128180;', 'Pay', '報酬', '<div style="' . m_t('font-size:34px;font-weight:800;letter-spacing:-1px;color:#0B1220;line-height:1') . '">' . yen($j['pay']) . '</div>'
        . '<div style="' . m_t('font-size:13.5px;color:#64748B;margin-top:8px;line-height:1.55') . '">' . e($ten) . ' · ' . e($tja) . '<br>Paid by ' . e(strtolower($pm[0])) . ' one week after the job date, once we approve your completion photos. · 作業日の1週間後（完了写真の承認後）に' . e($pm[1]) . 'でお支払い。</div>');
    if ($full) $r .= m_sec('&#128248;', 'On the day', '当日の流れ', m_steps([
        ['Arrive and take a before photo of each item', '到着したら各項目の作業前の写真を撮影'],
        ['Do the work on the checklist', 'チェックリストの作業を行う'],
        ['Take an after photo of each item and press Finish', '各項目の作業後の写真を撮影し「完了報告」を押す'],
        ['Get paid one week after the job, once the photos are approved', '作業日の1週間後（写真の承認後）にお支払い'],
    ]));
    return $r;
}

/**
 * kind: offer, confirmed, taken, update, paused, resumed, cancelled, released, changes, approved, paid
 */
function j2_email(array $j, string $kind, string $to, string $note = ''): bool {
    $isPartner = p2_get($to) !== null;
    $when = $j['day'] ? day_short($j['day']) . ($j['time'] ? ' ' . $j['time'] : '') : 'date TBC';
    $link = $isPartner ? j2_link($j['code'], $to) : w2_cfg()['admin_url'] . '?admin&job=' . rawurlencode($j['code']);
    $noteH = $note !== '' ? '<div style="margin-top:12px">' . m_note(nl2br(e($note))) . '</div>' : '';
    $open = '<div style="margin-top:14px">' . m_btn($link, 'Open project · 作業ページを開く &#8594;', 'ink') . '</div>';
    $tot = yen(j2_total($j));
    $offerP = $kind === 'offer' && $isPartner;
    $full = true; $extra = '';
    // [subject, eyebrow, title, sub, callout row]
    [$subject, $eye, $t, $tja, $top] = match ($kind) {
        'offer' => ["New project / 新しい案件: $when · " . yen($j['pay']) . " [{$j['code']}]", 'New project · 新しい案件', 'Can you do this project?', 'この案件を受けられますか？',
            $isPartner ? '<tr><td style="padding:22px 28px 0">' . m_btn2(m_btn(j2_link($j['code'], $to, 'accept'), '&#10003;&nbsp; Accept · 受ける', 'green'), m_btn(j2_link($j['code'], $to, 'decline'), 'Decline · 断る', 'white'))
                . '<div style="' . m_t('font-size:12.5px;color:#64748B;margin-top:8px;text-align:center') . '">&#9889; First to accept gets the project. You are free to decline. · 先に受けた方に決まります。断っても問題ありません。</div></td></tr>'
                       : m_callout('grey', '&#128196;', 'Copy: sent to partners', '確認用コピー')],
        'confirmed' => ["Booked / 確定: $when [{$j['code']}]", 'Booked · 確定', 'This project is yours', 'この案件が確定しました', m_callout('green', '&#127881;', 'Booked! The terms below are our written order to you.', 'この案件はあなたに決まりました。以下が発注内容（取引条件）です。', $open)],
        'taken' => ["Taken / 受付終了: $when [{$j['code']}]", 'Project taken · 受付終了', 'Another partner has this one', '他のパートナーに決まりました', m_callout('grey', '&#128075;', 'Another partner has taken this project. No action needed.', '他のパートナーに決まりました。対応は不要です。')],
        'update' => ["Changed / 変更: $when [{$j['code']}]", 'Project changed · 内容変更', 'This project has changed', '内容が変更されました', m_callout('blue', '&#9998;', 'This project has changed. Please check.', '内容が変更されました。ご確認ください。', $noteH . $open)],
        'paused' => ["On hold / 保留: $when [{$j['code']}]", 'On hold · 保留', 'Please hold', '保留中です', m_callout('amber', '&#9208;', 'On hold. Do not go until we confirm.', '保留中です。確認の連絡があるまで訪問しないでください。', $noteH)],
        'resumed' => ["Back on / 再開: $when [{$j['code']}]", 'Back on · 再開', 'This project is back on', '作業が再開されました', m_callout('green', '&#9654;', 'This project is back on.', '作業が再開されました。', $noteH . $open)],
        'cancelled' => ["Cancelled / キャンセル: $when [{$j['code']}]", 'Cancelled · キャンセル', 'This project is cancelled', 'キャンセルになりました', m_callout('red', '&#10005;', 'Cancelled. Do not go.', 'キャンセルになりました。訪問しないでください。', $noteH)],
        'released' => ["Released / 解除: $when [{$j['code']}]", 'Released · 担当解除', 'You are off this project', '担当が解除されました', m_callout('grey', '&#8617;', 'You are no longer booked for this project.', 'この案件の担当は解除されました。', $noteH)],
        'changes' => ["Photos needed / 写真の追加: [{$j['code']}]", 'Photos needed · 写真の追加', 'A few more photos, please', '写真の追加をお願いします', m_callout('amber', '&#128247;', 'Please add or retake some photos, then send again.', '写真を追加・撮り直しのうえ、再送信してください。', $noteH . $open)],
        'approved' => ["Approved / 承認: [{$j['code']}] · $tot due {$j['pay_due']}", 'Approved · 完了承認', 'Great work. Approved.', 'ありがとうございました', m_callout('green', '&#11088;', "Your payment of $tot is due by {$j['pay_due']}.", "{$tot}を{$j['pay_due']}までにお支払いします。", $open)],
        'paid' => ["Paid / 支払完了: [{$j['code']}] · $tot", 'Payment sent · 支払完了', "You've been paid $tot", 'お支払いが完了しました', m_callout('green', '&#128176;', (pay_method($j, true) === 'cash' ? "We paid $tot in cash on {$j['paid_on']}." : "We sent $tot by bank transfer on {$j['paid_on']}.") . ' Your payment statement is in your portal.', "{$tot}を{$j['paid_on']}に" . (pay_method($j, true) === 'cash' ? '現金でお支払いしました。' : '振り込みました。') . '支払通知書はポータルでご覧いただけます。', '<div style="margin-top:14px">' . m_btn(w2_cfg()['portal_url'], 'Open my portal · ポータルを開く &#8594;', 'ink') . '</div>')],
        default => [null, '', '', '', ''],
    };
    if ($subject === null) return false;
    if (in_array($kind, ['taken', 'paused', 'cancelled', 'released', 'approved', 'paid', 'changes'], true)) $full = false;
    if (in_array($kind, ['approved', 'paid'], true)) {
        $jl = [];
        if (j2_cust_name($j, true) !== '') $jl[] = 'Customer · お客様: <b>' . e(j2_cust_name($j, true)) . '</b>';
        $jl[] = 'Date · 日付: <b>' . e($when) . '</b>';
        $ad = trim((string)j2_full_addr($j)); if ($ad !== '') $jl[] = 'Address · 住所: <b>' . e($ad) . '</b>';
        $jl[] = 'Service · 内容: <b>' . e(type_name($j)) . '</b>';
        $extra = '<tr><td style="padding:16px 28px 0">' . m_note('<b>&#128203;&nbsp; Job · 案件</b><br>' . implode('<br>', $jl)) . '</td></tr>';
    }
    if ($kind === 'confirmed' && $isPartner) $extra = m_sec('&#128221;', 'Terms of this order', '取引条件', terms_html(j2_terms($j, $to)));
    $chips = (!empty($j['invoice_id']) ? m_chip('Customer paid · 入金確認済み', '#34D399') : '') . m_chip(type_name($j), '#93C5FD');
    $hero = m_hero(['code' => $j['code'], 'eyebrow' => $eye, 'title' => $t, 'sub' => $tja, 'day' => (string)$j['day'], 'time' => $j['time'], 'chips' => $chips]);
    $card = $full ? job_card($j, !$offerP, !$offerP) : '';
    $html = m_page($hero . $top . $card . $extra . ($offerP ? '<tr><td style="padding:22px 28px 0">' . m_btn(j2_link($j['code'], $to, 'accept'), '&#10003;&nbsp; Accept this project · 受ける', 'green') . '</td></tr>' : '') . m_end() . m_foot_partner(),
        $offerP ? yen($j['pay']) . ' · ' . $when . ' · ' . (j2_area($j) ?: 'Tokyo') : $t . ' · ' . $j['code']);
    $text = "$subject\n\n" . ($j['day'] ? day_en($j['day']) . ' / ' . day_ja($j['day']) : '') . ($j['time'] ? " {$j['time']}" : '') . "\n" . j2_where_text($j, !$offerP) . "\n"
        . ($full ? implode('', array_map(fn($d) => "\n{$d[0]} / {$d[1]}:\n{$d[2]}\n", j2_detail_rows($j))) : '')
        . ($note !== '' ? "\n$note\n" : '')
        . ($offerP ? "\nPay / 報酬: " . yen($j['pay']) . "\nAccept / 受ける: " . j2_link($j['code'], $to, 'accept') . "\nDecline / 断る: " . j2_link($j['code'], $to, 'decline') . "\n" : '')
        . ($kind === 'confirmed' && $isPartner ? "\n" . terms_text(j2_terms($j, $to)) . "\n" : '')
        . "\nJob page / 作業ページ: $link\n\nQuestions / ご不明点: LINE @globalaccess · WhatsApp +1 469-607-0030\n";
    // One subject per job, so every update for this job stacks in one conversation; the event shows in the email itself.
    $ok = w2_mail($to, "{$j['code']} · $when · " . ($isPartner ? 'Project / 案件' : 'Project update'), $html, $text, [], w2_thread($j['code'], $to));
    if ($ok && $kind === 'offer' && $isPartner) @file_put_contents(j2_dir($j['code']) . '/offered.txt', strtolower($to) . "\n", FILE_APPEND | LOCK_EX);
    return $ok;
}
function j2_broadcast(array $j, string $kind, string $note = ''): void {
    foreach ($j['assigned'] ? [$j['assigned']] : j2_to_offer($j) as $p) j2_email($j, $kind, $p, $note);
}
function p2_login_email(string $em, string $link): void {
    $html = m_page(m_hero(['eyebrow' => 'Partner app · パートナーアプリ', 'title' => 'Your sign-in link', 'sub' => 'ログインリンク'])
        . '<tr><td style="padding:26px 28px 0">' . m_p('Tap the button to sign in. The link works once, for 30 minutes.<br><span style="font-size:13px;color:#64748B">ボタンを押してログインしてください。リンクは30分間、1回のみ有効です。</span>') . '<div style="margin-top:18px">' . m_btn($link, 'Sign in · ログイン &#8594;', 'green') . '</div>'
        . '<div style="' . m_t('font-size:12.5px;color:#94A3B8;margin-top:12px') . '">&#128274; Didn’t ask for this? Ignore this email. · 心当たりがない場合は無視してください。</div></td></tr>' . m_end(), 'Sign in to eStreet! · ログイン');
    w2_mail($em, 'Sign in to eStreet! partner portal / ログイン', $html, "Sign in / ログイン:\n$link\n\nWorks once, for 30 minutes. / 30分間、1回のみ有効です。");
}

require_once __DIR__ . '/ui2.php';
require_once __DIR__ . '/support2.php';
if (is_file(__DIR__ . '/bookcomm2.php')) require_once __DIR__ . '/bookcomm2.php';
require_once __DIR__ . '/cust2.php';
require_once __DIR__ . '/pf2.php';
require_once __DIR__ . '/rf2.php';
if (is_file(__DIR__ . '/ex2.php')) require_once __DIR__ . '/ex2.php';
if (is_file(__DIR__ . '/adj2.php')) require_once __DIR__ . '/adj2.php';
if (is_file(__DIR__ . '/av2.php')) require_once __DIR__ . '/av2.php';
if (is_file(__DIR__ . '/rc2.php')) require_once __DIR__ . '/rc2.php';
if (is_file(__DIR__ . '/pe2.php')) require_once __DIR__ . '/pe2.php';

/* ---------- printable project sheet (案件書): full address, for the booked partner and for admins ---------- */
function project_sheet_page(array $j): string {
    $addr = nl2br(e(j2_full_addr($j) ?: '—'));
    $st = j2_station($j); $cn = j2_cust_name($j, true); $mp = j2_maps($j, true);
    $rows = [];
    $rows[] = ['Date', '日付', ($j['day'] ? day_en($j['day']) . ' / ' . day_ja($j['day']) : 'To be confirmed / 調整中') . ($j['time'] ? "\nStart 開始 " . $j['time'] : '')];
    $rows[] = ['Work', '業務内容', type_name($j)];
    if ($cn !== '') $rows[] = ['Customer', 'お客様', $cn];
    $rows[] = ['Address', '住所', trim(j2_full_addr($j)) ?: '—'];
    if ($st !== '') $rows[] = ['Nearest station', '最寄駅', $st];
    if (trim($j['access'] ?? '') !== '') $rows[] = ['Getting in', '入館方法', trim($j['access'])];
    foreach (j2_detail_rows($j) as $r) $rows[] = $r;
    if (j2_headcount($j) > 1) { [$te, $tj] = j2_team_txt($j); $names = implode(', ', array_map(fn($c) => $c['name'], j2_crew($j))); $rows[] = ['Team', 'チーム', $te . ' / ' . $tj . ($names !== '' ? "\n" . $names : '')]; }
    if (trim($j['partner_note'] ?? '') !== '') $rows[] = ['Note from eStreet!', '当社より', trim($j['partner_note'])];
    $tasks = '';
    foreach ($j['checklist'] ?? [] as $t) $tasks .= '<li>' . e($t['en']) . ($t['ja'] !== '' ? ' <span class="muted">· ' . e($t['ja']) . '</span>' : '') . '</li>';
    $pc = j2_property_checklist($j);
    $h = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>案件書 ' . e($j['code']) . '</title><style>' . ui_css() . '
.sheet{max-width:820px;margin:0 auto;padding:20px}.sheet h1{margin:0 0 4px}.addr{font-size:22px;font-weight:700;line-height:1.5;padding:16px 18px;border:2px solid #0F172A;border-radius:12px;margin:14px 0}
.sheet table{width:100%;border-collapse:collapse}.sheet td{padding:10px 12px 10px 0;vertical-align:top;border-top:1px solid #E2E8F0;font-size:14px;line-height:1.55}.sheet td:first-child{width:30%;font-size:12px;font-weight:650;color:#64748B}
.sheet ul{margin:8px 0 0;padding-left:20px;line-height:1.8}@media print{body{background:#fff}.sheet{padding:0}}</style></head><body><div class="sheet">'
        . '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px"><div><h1>案件書 · Project sheet</h1><div class="muted">' . e($j['code']) . ' · ' . e(biz($j)) . ' · Printed ' . e(w2_now()->format('Y-m-d H:i')) . '</div></div>'
        . '<button class="sm w noprint" onclick="print()">Print / PDF</button></div>'
        . '<div class="addr">&#128205; ' . $addr . '</div>'
        . ($mp ? '<div class="muted" style="font-size:12px;word-break:break-all">Map · 地図: ' . e($mp) . '</div>' : '')
        . '<table style="margin-top:14px">';
    foreach ($rows as [$en, $ja, $v]) $h .= '<tr><td>' . e($en) . '<br><span style="font-weight:400">' . e($ja) . '</span></td><td>' . nl2br(e($v)) . '</td></tr>';
    $h .= '</table>';
    if ($tasks !== '') $h .= '<h3 style="margin:22px 0 0">Tasks · 作業内容</h3><ul>' . $tasks . '</ul>';
    if ($pc !== '') $h .= '<h3 style="margin:22px 0 0">Property checklist · 物件チェックリスト</h3><div style="margin-top:8px;line-height:1.7">' . nl2br(e($pc)) . '</div>';
    $h .= '<p class="muted" style="margin-top:26px;font-size:12px">Confidential. The address and entry details are for the person doing this project only. Please do not share this sheet or leave it at the property. · 機密：住所・入館情報は担当者のみが使用し、第三者への共有や現場への放置はしないでください。</p></div></body></html>';
    return $h;
}
