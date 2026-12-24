<?php
/**
 * Partner availability and reach.
 *  - Partners tick morning / afternoon / evening for the next 14 days (portal tab "Free").
 *  - A day they have saved is a promise: offers only go to partners who are free at the project's start.
 *    Days they have not saved fall back to the days on their profile, as before.
 *  - "Short notice" (project within 2 days): if the partner listed the stations or areas they can reach fast,
 *    the project must be in one of them (or near their home station).
 *  - Admin: Schedule tab (everyone or one partner, who is free for a project).
 *  - Public: open slots only (no names, no counts) for the booking form.
 * Data: data/v2/avail.json  { email: { "YYYY-MM-DD": ["am","pm","ev"] } }  (an empty list means off that day)
 */
declare(strict_types=1);

const AV_SLOTS = ['am' => ['Morning', '午前', '9-12'], 'pm' => ['Afternoon', '午後', '12-17'], 'ev' => ['Evening', '夕方', '17-21']];
const AV_DAYS = 14;

function av_all(): array { return w2_read('avail.json', []); }
function av_tz(): DateTimeZone { return new DateTimeZone('Asia/Tokyo'); }
function av_today(): string { return w2_now()->format('Y-m-d'); }
function av_dates(int $n = AV_DAYS, string $from = ''): array {
    $d = new DateTime($from !== '' ? $from : av_today(), av_tz()); $o = [];
    for ($i = 0; $i < $n; $i++) { $o[] = $d->format('Y-m-d'); $d->modify('+1 day'); }
    return $o;
}
function av_dow(string $day, bool $ja = false): string {
    $n = (int)(new DateTime($day, av_tz()))->format('N'); return PF_DAYS[(string)$n][$ja ? 1 : 0];
}
function av_slot_of(string $time): string {
    if (!preg_match('/^(\d{1,2})/', trim($time), $m)) return 'am';
    $h = (int)$m[1]; return $h < 12 ? 'am' : ($h < 17 ? 'pm' : 'ev');
}
/** The usual week a partner set once: [dow => slots], or null if they have not set it. */
function av_weekly(string $em): ?array {
    $w = av_all()[strtolower($em)]['_weekly'] ?? null; if (!is_array($w)) return null;
    $o = []; foreach (array_keys(PF_DAYS) as $n) $o[(string)$n] = array_values(array_intersect(array_keys(AV_SLOTS), (array)($w[$n] ?? []))); return $o;
}
function av_dow_n(string $day): string { return (string)(new DateTime($day, av_tz()))->format('N'); }
/** Away periods: [{id, from, to, note}]. A day inside one is blocked whatever else is set. */
function av_blocks(string $em): array { $b = av_all()[strtolower($em)]['_blocks'] ?? []; return is_array($b) ? array_values($b) : []; }
function av_blocked(string $em, string $day): ?array { foreach (av_blocks($em) as $b) if ($day >= $b['from'] && $day <= $b['to']) return $b; return null; }
function av_block_add(string $em, string $from, string $to, string $note): string {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) return 'Choose both dates.';
    if ($to < $from) return 'The end date is before the start date.';
    $em = strtolower($em); $h = fopen(w2_data('avail.json.lock'), 'c'); flock($h, LOCK_EX);
    try { $all = w2_read('avail.json', []); $all[$em]['_blocks'][] = ['id' => bin2hex(random_bytes(4)), 'from' => $from, 'to' => $to, 'note' => trim(mb_substr($note, 0, 120))]; w2_write('avail.json', $all); }
    finally { flock($h, LOCK_UN); fclose($h); }
    return '';
}
function av_block_del(string $em, string $id): void {
    $em = strtolower($em); $h = fopen(w2_data('avail.json.lock'), 'c'); flock($h, LOCK_EX);
    try { $all = w2_read('avail.json', []); $all[$em]['_blocks'] = array_values(array_filter($all[$em]['_blocks'] ?? [], fn($b) => $b['id'] !== $id)); w2_write('avail.json', $all); }
    finally { flock($h, LOCK_UN); fclose($h); }
}
function av_block_txt(array $b): string { return $b['from'] . ($b['to'] !== $b['from'] ? ' to ' . $b['to'] : '') . ($b['note'] !== '' ? ' (' . $b['note'] . ')' : ''); }
/** Admin actions from the Schedule tab. Returns a flash message, or null if the action is not ours. */
function av_admin_act(string $act): ?string {
    if ($act === 'av_block_add') {
        $em = strtolower((string)($_POST['who'] ?? '')); if (!p2_get($em)) return 'Choose a partner.';
        $err = av_block_add($em, (string)($_POST['from'] ?? ''), (string)($_POST['to'] ?? ''), (string)($_POST['note'] ?? '')); return $err !== '' ? $err : p2_name($em) . ' is blocked for those dates. No offers go to them.';
    }
    if ($act === 'av_block_del') { av_block_del((string)($_POST['who'] ?? ''), (string)($_POST['id'] ?? '')); return 'Block removed.'; }
    return null;
}
/** Slots for that day: a change they made for that date, else their usual week; null if neither is set. */
function av_state(string $em, string $day): ?array {
    if (av_blocked($em, $day)) return [];
    $a = av_all()[strtolower($em)][$day] ?? null;
    if (is_array($a)) return array_values(array_intersect(array_keys(AV_SLOTS), $a));
    $w = av_weekly($em); return $w === null ? null : $w[av_dow_n($day)];
}
/** What the form starts with: usual week, else the profile's working days (all slots). */
function av_default(array $partner, string $day): array {
    $w = av_weekly((string)($partner['email'] ?? '')); if ($w !== null) return $w[av_dow_n($day)];
    $days = $partner['profile']['days'] ?? array_keys(PF_DAYS);
    return in_array(av_dow_n($day), array_map('strval', $days), true) ? array_keys(AV_SLOTS) : [];
}
function av_week_save(string $em, array $post): void {
    $em = strtolower($em); $w = [];
    foreach (array_keys(PF_DAYS) as $n) $w[(string)$n] = array_values(array_intersect(array_keys(AV_SLOTS), (array)($post['wk'][$n] ?? [])));
    $h = fopen(w2_data('avail.json.lock'), 'c'); flock($h, LOCK_EX);
    try { $all = w2_read('avail.json', []); $all[$em]['_weekly'] = $w; w2_write('avail.json', $all); } finally { flock($h, LOCK_UN); fclose($h); }
}
/** Saves the date rows; a row that matches the usual week is not stored, so later changes to the usual week still apply. */
function av_save(string $em, array $post): int {
    $em = strtolower($em); $dates = av_dates(); $n = 0; $P = p2_get($em) ?? ['email' => $em];
    $h = fopen(w2_data('avail.json.lock'), 'c'); flock($h, LOCK_EX);
    try {
        $all = w2_read('avail.json', []); $mine = $all[$em] ?? [];
        foreach (array_keys($mine) as $d) if ($d[0] !== '_' && $d < av_today()) unset($mine[$d]);
        $weekly = isset($mine['_weekly']) ? av_weekly($em) : null;
        foreach ($dates as $d) {
            if (!isset($post['seen'][$d])) continue;
            $set = array_values(array_intersect(array_keys(AV_SLOTS), (array)($post['slot'][$d] ?? []))); $n++;
            $base = $weekly !== null ? $weekly[av_dow_n($d)] : null;
            if ($base !== null && $base === $set) unset($mine[$d]); else $mine[$d] = $set;
        }
        $keep = array_filter($mine, fn($k) => $k[0] === '_', ARRAY_FILTER_USE_KEY); $mine = array_filter($mine, fn($k) => $k[0] !== '_', ARRAY_FILTER_USE_KEY); ksort($mine); $mine += $keep;
        $all[$em] = $mine; w2_write('avail.json', $all);
    } finally { flock($h, LOCK_UN); fclose($h); }
    return $n;
}
/** Days from today in the next 7 that the partner has not saved. */
function av_unset_days(string $em, int $span = 7, string $from = ''): array {
    return array_values(array_filter(av_dates($span, $from), fn($d) => av_state($em, $d) === null));
}

/** Busy at that slot because of a project already booked. */
function av_busy(string $em, string $day, string $slot, ?array $jobs = null, string $exceptCode = ''): bool {
    foreach ($jobs ?? j2_list() as $j) {
        if (strtolower((string)($j['assigned'] ?? '')) !== strtolower($em) || ($j['day'] ?? '') !== $day || ($j['code'] ?? '') === $exceptCode) continue;
        if (!in_array($j['status'] ?? '', ['assigned', 'in_progress', 'paused', 'submitted'], true)) continue;
        if (av_slot_of((string)($j['time'] ?? '')) === $slot) return true;
    }
    return false;
}

/** Tokens a partner can reach fast: home station plus the list they typed. */
function av_reach_tokens(array $prof): array {
    $raw = trim((string)($prof['station'] ?? '') . ',' . (string)($prof['rush'] ?? ''));
    $t = preg_split('/[,、\n\/・]+/u', $raw) ?: [];
    $o = []; foreach ($t as $x) { $x = trim(preg_replace('/(駅|station)$/iu', '', trim($x))); if (mb_strlen($x) >= 2) $o[] = $x; }
    return array_values(array_unique($o));
}
function av_job_haystack(array $j): string { return ($j['station'] ?? '') . ' ' . ($j['where'] ?? '') . ' ' . (function_exists('j2_area') ? j2_area($j) : ''); }

/** '' if the partner can take it, else the reason (English). Called from pf_fit. */
function av_fit(array $partner, array $j): string {
    $prof = $partner['profile'] ?? []; $em = strtolower((string)($partner['email'] ?? ''));
    $day = (string)($j['day'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) && $em !== '') {
        if ($bl = av_blocked($em, $day)) return 'away ' . av_block_txt($bl);
        $st = av_state($em, $day);
        if ($st !== null) {
            $slot = av_slot_of((string)($j['time'] ?? ''));
            if (!in_array($slot, $st, true)) return 'not free ' . strtolower(AV_SLOTS[$slot][0]) . ' on ' . $day . ' (their calendar)';
        }
        if ($em !== '' && av_busy($em, $day, av_slot_of((string)($j['time'] ?? '')), null, (string)($j['code'] ?? ''))) return 'already booked at that time';
        $left = (int)(new DateTime(av_today(), av_tz()))->diff(new DateTime($day, av_tz()))->format('%r%a');
        if ($left >= 0 && $left <= 2) {
            $tok = av_reach_tokens($prof);
            if ($tok && !empty(trim(av_job_haystack($j)))) {
                $hay = av_job_haystack($j); $hit = false;
                foreach ($tok as $x) if (mb_stripos($hay, $x) !== false) { $hit = true; break; }
                if (!$hit) return 'short notice: outside the stations or areas they listed';
            }
        }
    }
    return '';
}

/* ---------- partner portal ---------- */
function av_slot_head(): string {
    $h = ''; foreach (AV_SLOTS as [$en, $ja, $hr]) $h .= '<th style="text-align:center">' . e($en) . '<br>' . e($ja) . '<br><span class="muted">' . e($hr) . '</span></th>'; return $h;
}
function av_portal_page(string $em, string $csrf, string $self): string {
    $P = p2_get($em) ?? ['email' => $em]; $weekly = av_weekly($em);
    // 1. the usual week: set once
    $w = '<form method="post"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="act" value="avail_week">';
    $w .= '<table class="l"><tr><th>Day · 曜日</th>' . av_slot_head() . '</tr>';
    foreach (PF_DAYS as $n => [$en, $ja]) {
        $on = $weekly !== null ? $weekly[(string)$n] : av_default(['email' => $em, 'profile' => $P['profile'] ?? []] + $P, '2026-12-' . (13 + (int)$n)); // 14 Dec 2026 is a Monday
        $w .= '<tr><td><b>' . e($en) . ' ' . e($ja) . '</b></td>';
        foreach (AV_SLOTS as $k => $_) $w .= '<td style="text-align:center"><input type="checkbox" style="width:22px;height:22px" name="wk[' . $n . '][]" value="' . $k . '"' . (in_array($k, $on, true) ? ' checked' : '') . '></td>';
        $w .= '</tr>';
    }
    $w .= '</table><button class="k" type="submit" style="margin-top:12px">Save my usual week · 保存</button></form>';
    $intro = '<p class="muted" style="margin:0 0 10px">Set this once. It repeats every week, so you do not need to come back. Change it only when your hours change. · 一度設定すれば毎週くり返されます。時間が変わったときだけ変更してください。</p>';
    $warn = $weekly === null ? '<div class="callout t-amber" style="margin:0 0 10px"><div>Not set yet. Until you save it, we use the working days on your profile. · まだ設定されていません。保存するまでは登録済みの稼働曜日を使います。</div></div>' : '';
    $h = ui_card('calendar', 'Your usual week', 'いつもの稼働日時', $warn . $intro . $w, 'c-green');
    // 2. one-off changes
    $d2 = '<form method="post"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="act" value="avail_save"><table class="l"><tr><th>Day · 日</th>' . av_slot_head() . '</tr>';
    foreach (av_dates() as $d) {
        $explicit = is_array(av_all()[strtolower($em)][$d] ?? null); $on = av_state($em, $d) ?? av_default($P, $d);
        $dt = new DateTime($d, av_tz());
        $d2 .= '<tr><td><b>' . e($dt->format('j M')) . '</b> ' . e(av_dow($d)) . ' ' . e(av_dow($d, true)) . '<input type="hidden" name="seen[' . e($d) . ']" value="1">' . ($explicit ? '<br><span style="color:#B45309;font-size:12px;font-weight:700">changed · 変更あり</span>' : '') . '</td>';
        foreach (AV_SLOTS as $k => $_) $d2 .= '<td style="text-align:center"><input type="checkbox" style="width:22px;height:22px" name="slot[' . e($d) . '][]" value="' . $k . '"' . (in_array($k, $on, true) ? ' checked' : '') . '></td>';
        $d2 .= '</tr>';
    }
    $d2 .= '</table><button class="k" type="submit" style="margin-top:12px">Save changes · 保存</button></form>';
    $h .= ui_card('clock', 'Days off or different hours', '休み・時間の変更', '<p class="muted" style="margin:0 0 10px">Only for the next 14 days: untick a day you are away, or add a day you can work. Everything else follows your usual week. · 今後14日間の休みや、いつもと違う日だけ変更してください。それ以外はいつもの稼働日時になります。</p>' . $d2, 'c-blue');
    $away = '<form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="act" value="avail_away"><label>From · から<input type="date" name="from" required></label><label>To · まで<input type="date" name="to" required></label><label>Note · メモ (optional)<input type="text" name="note" maxlength="120"></label><button class="k" type="submit">Add · 追加</button></form>';
    $rows = ''; foreach (av_blocks($em) as $b) if ($b['to'] >= av_today()) $rows .= '<tr><td>' . e(av_block_txt($b)) . '</td><td><form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="act" value="avail_away_del"><input type="hidden" name="id" value="' . e($b['id']) . '"><button class="b w sm" type="submit">Remove · 削除</button></form></td></tr>';
    $h .= ui_card('pin', 'Away for longer', '長期不在', '<p class="muted" style="margin:0 0 10px">Holiday, travel or a break: block a period and we send you nothing in it. · 旅行や休みの期間を登録すると、その間は案件をご案内しません。</p>' . $away . ($rows !== '' ? '<table class="l" style="margin-top:12px">' . $rows . '</table>' : ''), 'c-amber');
    return $h;
}

/* ---------- admin ---------- */
function av_chips(?array $st, bool $busy = false): string {
    if ($st === null) return '<span class="muted">?</span>';
    if (!$st) return '<span class="muted">off</span>';
    $o = ''; foreach ($st as $k) $o .= '<span style="display:inline-block;margin:1px;padding:1px 6px;border-radius:8px;background:#D1FAE5;color:#065F46;font-size:12px;font-weight:700">' . strtoupper($k === 'ev' ? 'EV' : $k) . '</span>';
    return $o;
}
function av_admin_page(string $u): string {
    $partners = array_filter(p2_all(), fn($p) => !empty($p['active']));
    $wk = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['wk'] ?? '')) ? (string)$_GET['wk'] : av_today();
    $who = strtolower((string)($_GET['who'] ?? '')); if ($who !== '' && !isset($partners[$who])) $who = '';
    $dates = av_dates(7, $wk); $jobs = j2_list();
    $prev = (new DateTime($wk, av_tz()))->modify('-7 days')->format('Y-m-d'); $next = (new DateTime($wk, av_tz()))->modify('+7 days')->format('Y-m-d');
    $base = $u . '&tab=schedule';
    $h = '<div style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 12px"><a class="b w sm" href="' . e($base . '&wk=' . $prev . ($who ? '&who=' . rawurlencode($who) : '')) . '">&larr; Earlier</a><a class="b w sm" href="' . e($base . ($who ? '&who=' . rawurlencode($who) : '')) . '">This week</a><a class="b w sm" href="' . e($base . '&wk=' . $next . ($who ? '&who=' . rawurlencode($who) : '')) . '">Later &rarr;</a>'
        . '<form method="get" style="display:inline-flex;gap:6px"><input type="hidden" name="admin" value="1"><input type="hidden" name="tab" value="schedule"><input type="hidden" name="wk" value="' . e($wk) . '"><select name="who" onchange="this.form.submit()"><option value="">Everyone · 全員</option>';
    foreach ($partners as $em => $p) $h .= '<option value="' . e($em) . '"' . ($who === $em ? ' selected' : '') . '>' . e($p['name']) . '</option>';
    $h .= '</select></form></div>';
    $list = $who ? [$who => $partners[$who]] : $partners;
    $t = '<div style="overflow-x:auto"><table class="l"><tr><th>Partner</th>';
    foreach ($dates as $d) $t .= '<th>' . e((new DateTime($d, av_tz()))->format('j M')) . ' ' . e(av_dow($d)) . '</th>';
    $t .= '</tr>';
    foreach ($list as $em => $p) {
        $prof = $p['profile'] ?? [];
        $t .= '<tr><td><b>' . e($p['name']) . '</b>' . (!empty($prof['station']) ? '<br><span class="muted">' . e($prof['station']) . (!empty($prof['range_min']) ? ' · ' . (int)$prof['range_min'] . ' min' : '') . '</span>' : '') . (($ab = array_values(array_filter(av_blocks($em), fn($b) => $b['to'] >= av_today()))) ? '<br><span style="color:#991B1B;font-size:12px;font-weight:700">away ' . e(av_block_txt($ab[0])) . '</span>' : '') . '<br><a class="muted" href="' . e($base . '&who=' . rawurlencode($em) . '&wk=' . $wk) . '">only this partner</a></td>';
        foreach ($dates as $d) {
            $st = av_state($em, $d); $bk = '';
            foreach ($jobs as $j) if (strtolower((string)($j['assigned'] ?? '')) === $em && ($j['day'] ?? '') === $d && in_array($j['status'] ?? '', ['assigned', 'in_progress', 'paused', 'submitted', 'approved'], true)) $bk .= '<div style="font-size:12px;font-weight:700;color:#1D4ED8">' . e(($j['time'] ?? '') . ' ' . $j['code']) . '</div>';
            $bl = av_blocked($em, $d);
            $t .= '<td>' . ($bl ? '<span title="' . e($bl['note']) . '" style="display:inline-block;padding:1px 7px;border-radius:8px;background:#FEE2E2;color:#991B1B;font-size:12px;font-weight:700">away</span>' . ($bl['note'] !== '' ? '<div class="muted" style="font-size:11px">' . e($bl['note']) . '</div>' : '') : av_chips($st)) . $bk . '</td>';
        }
        $t .= '</tr>';
    }
    $t .= '</table></div><p class="muted">AM 9-12 · PM 12-17 · EV 17-21. ? = not saved (their usual days apply). Blue = booked project.</p>';
    // who is free for a project
    $fd = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['fd'] ?? '')) ? (string)$_GET['fd'] : '';
    $fs = isset(AV_SLOTS[$_GET['fs'] ?? '']) ? (string)$_GET['fs'] : 'am';
    $free = '<form method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end"><input type="hidden" name="admin" value="1"><input type="hidden" name="tab" value="schedule"><label>Day<input type="date" name="fd" value="' . e($fd) . '"></label><label>Time<select name="fs">';
    foreach (AV_SLOTS as $k => [$en, $ja]) $free .= '<option value="' . $k . '"' . ($fs === $k ? ' selected' : '') . '>' . e("$en · $ja") . '</option>';
    $free .= '</select></label><button class="k" type="submit">Who is free?</button></form>';
    if ($fd !== '') {
        $rows = '';
        foreach ($partners as $em => $p) {
            $st = av_state($em, $fd); $ok = $st !== null ? in_array($fs, $st, true) : in_array($fs, av_default($p, $fd), true);
            if (!$ok || av_busy($em, $fd, $fs, $jobs)) continue;
            $prof = $p['profile'] ?? [];
            $rows .= '<tr><td><b>' . e($p['name']) . '</b>' . ($st === null ? ' <span class="muted">(usual day, not confirmed)</span>' : '') . '</td><td>' . e(trim(($prof['station'] ?? '') . (!empty($prof['range_min']) ? ' · ' . (int)$prof['range_min'] . ' min' : ''))) . '</td><td>' . e((string)($prof['rush'] ?? '')) . '</td><td>' . e((string)($p['profile']['phone'] ?? '')) . '</td></tr>';
        }
        $free .= $rows !== '' ? '<table class="l" style="margin-top:12px"><tr><th>Partner</th><th>Home station</th><th>Short notice</th><th>Phone</th></tr>' . $rows . '</table>' : ui_empty('users', 'Nobody is free then.', 'その時間に対応できる人はいません。');
    }
    $blk = '<form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end">' . hid(['act' => 'av_block_add']) . '<label>Partner<select name="who">';
    foreach ($partners as $em => $p) $blk .= '<option value="' . e($em) . '">' . e($p['name']) . '</option>';
    $blk .= '</select></label><label>From<input type="date" name="from" required></label><label>To<input type="date" name="to" required></label><label>Note (optional)<input type="text" name="note" maxlength="120" placeholder="e.g. away, back 8 Jan"></label><button class="k" type="submit">Block these dates</button></form>';
    $cur = '';
    foreach (p2_all() as $em => $p) foreach (av_blocks($em) as $b) if ($b['to'] >= av_today()) $cur .= '<tr><td><b>' . e($p['name']) . '</b></td><td>' . e(av_block_txt($b)) . '</td><td><form method="post" style="display:inline">' . hid(['act' => 'av_block_del', 'who' => $em, 'id' => $b['id']]) . '<button class="b w sm" type="submit">Remove</button></form></td></tr>';
    $blk .= $cur !== '' ? '<table class="l" style="margin-top:12px"><tr><th>Partner</th><th>Blocked</th><th></th></tr>' . $cur . '</table>' : '';
    return ph3('Partners · 協力会社', 'Schedule', 'Who is free, and who is booked.') . ui_card('calendar', $who ? p2_name($who) : 'Everyone', $who ? 'One partner' : 'All active partners · 全員', $h . $t, 'c-blue') . ui_card('users', 'Who is free for a project?', '空いているのは誰?', $free, 'c-green') . ui_card('clock', 'Away or blocked dates', '不在・受付停止の期間', '<p class="muted" style="margin:0 0 10px">For a partner who is away for a longer time. They get no offers on those days.</p>' . $blk, 'c-blue');
}

/* ---------- public: open slots for the booking form (no names, no counts) ---------- */
function av_public(): array {
    $partners = array_filter(p2_all(), fn($p) => !empty($p['active']) && in_array('clean', pf_trades_ok($p), true) && in_array(pf_ins_status($p['profile'] ?? []), ['ok', 'soon'], true) && (!function_exists('rc_block') || rc_block($p) === ''));
    $jobs = j2_list(); $out = [];
    foreach (av_dates(28, (new DateTime(av_today(), av_tz()))->modify('+1 day')->format('Y-m-d')) as $d) {
        $open = [];
        foreach (AV_SLOTS as $k => $_) foreach ($partners as $em => $p) {
            $st = av_state($em, $d); if ($st === null || !in_array($k, $st, true) || av_busy($em, $d, $k, $jobs)) continue;
            $open[] = $k; break;
        }
        if ($open) $out[$d] = $open;
    }
    return $out;
}

/* ---------- Sunday reminder (runs from remind2.php, daily 18:00) ---------- */
function av_remind_all(): array {
    $log = []; if (!is_file(w2_data('avail_remind.on'))) return $log; // OFF until you create data/v2/avail_remind.on
    if (w2_now()->format('N') !== '7') return $log;
    $from = (new DateTime(av_today(), av_tz()))->modify('+1 day')->format('Y-m-d'); $url = w2_cfg()['portal_url'] . '?tab=avail';
    foreach (p2_all() as $em => $p) {
        if (empty($p['active']) || av_weekly($em) !== null || !av_unset_days($em, 7, $from)) continue;
        $name = trim(preg_replace('/\(.*?\)/', '', (string)($p['name'] ?? ''))) ?: 'there';
        $body = 'Please set your usual week once: the days and times you can work. It repeats every week, so you only come back when your hours change. We only offer you projects when you are free.<br><br>' . m_btn($url, 'Set my usual week · 稼働日時を設定', 'green') . '<br>いつもの稼働日時を一度ご登録ください。毎週くり返されます。空いている時間の案件のみご案内します。';
        w2_mail($em, 'Set your usual week / いつもの稼働日時のご登録', m_simple('Hi ' . e($name) . ',', $body, 'Set the times you can work'), "Hi $name,\n\nPlease set your usual week once (it repeats every week): $url\n\nいつもの稼働日時を一度ご登録ください。", [], '', 'eStreet! Ops');
        $log[] = "availability reminder $em";
    }
    return $log;
}
