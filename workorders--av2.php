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
/** Saved slots for that day, or null if the partner has not saved the day. */
function av_state(string $em, string $day): ?array {
    $a = av_all()[strtolower($em)][$day] ?? null; return is_array($a) ? array_values(array_intersect(array_keys(AV_SLOTS), $a)) : null;
}
/** What the form starts with: the saved day, else the profile's working days (all slots), else all. */
function av_default(array $partner, string $day): array {
    $days = $partner['profile']['days'] ?? array_keys(PF_DAYS);
    $n = (string)(new DateTime($day, av_tz()))->format('N');
    return in_array($n, array_map('strval', $days), true) ? array_keys(AV_SLOTS) : [];
}
function av_save(string $em, array $post): int {
    $em = strtolower($em); $dates = av_dates(); $n = 0;
    $h = fopen(w2_data('avail.json.lock'), 'c'); flock($h, LOCK_EX);
    try {
        $all = w2_read('avail.json', []); $mine = $all[$em] ?? [];
        foreach ($mine as $d => $_) if ($d < av_today()) unset($mine[$d]);
        foreach ($dates as $d) {
            if (!isset($post['seen'][$d])) continue;
            $mine[$d] = array_values(array_intersect(array_keys(AV_SLOTS), (array)($post['slot'][$d] ?? []))); $n++;
        }
        ksort($mine); $all[$em] = $mine; w2_write('avail.json', $all);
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
function av_portal_page(string $em, string $csrf, string $self): string {
    $P = p2_get($em) ?? []; $h = '';
    $unset = av_unset_days($em, 7);
    $h .= '<form method="post"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="act" value="avail_save">';
    $h .= '<table class="l"><tr><th>Day · 日</th>';
    foreach (AV_SLOTS as [$en, $ja, $hr]) $h .= '<th style="text-align:center">' . e($en) . '<br>' . e($ja) . '<br><span class="muted">' . e($hr) . '</span></th>';
    $h .= '</tr>';
    foreach (av_dates() as $d) {
        $st = av_state($em, $d); $conf = $st !== null; $on = $st ?? av_default($P, $d);
        $dt = new DateTime($d, av_tz());
        $h .= '<tr><td><b>' . e($dt->format('j M')) . '</b> ' . e(av_dow($d)) . ' ' . e(av_dow($d, true)) . '<input type="hidden" name="seen[' . e($d) . ']" value="1">' . ($conf ? '' : '<br><span class="muted">not saved yet · 未保存</span>') . '</td>';
        foreach (AV_SLOTS as $k => $_) $h .= '<td style="text-align:center"><input type="checkbox" style="width:22px;height:22px" name="slot[' . e($d) . '][]" value="' . $k . '"' . (in_array($k, $on, true) ? ' checked' : '') . '></td>';
        $h .= '</tr>';
    }
    $h .= '</table><button class="k" type="submit" style="margin-top:12px">Save my week · 保存</button></form>';
    $note = '<p class="muted" style="margin:0 0 10px">Tick the times you can work. We only offer you projects that start when you are free, and we use this to know who to contact first. Days you do not save follow your usual working days. · 対応できる時間帯にチェックを入れてください。空いている時間の案件のみご案内します。保存しない日は、登録済みの稼働曜日になります。</p>';
    $warn = $unset ? '<div class="callout t-amber" style="margin:0 0 10px"><div>' . count($unset) . ' of the next 7 days are not saved yet. · 今後7日間のうち' . count($unset) . '日が未保存です。</div></div>' : '';
    return ui_card('calendar', 'When you can work', '稼働できる日時', $warn . $note . $h, 'c-green');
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
        $t .= '<tr><td><b>' . e($p['name']) . '</b>' . (!empty($prof['station']) ? '<br><span class="muted">' . e($prof['station']) . (!empty($prof['range_min']) ? ' · ' . (int)$prof['range_min'] . ' min' : '') . '</span>' : '') . '<br><a class="muted" href="' . e($base . '&who=' . rawurlencode($em) . '&wk=' . $wk) . '">only this partner</a></td>';
        foreach ($dates as $d) {
            $st = av_state($em, $d); $bk = '';
            foreach ($jobs as $j) if (strtolower((string)($j['assigned'] ?? '')) === $em && ($j['day'] ?? '') === $d && in_array($j['status'] ?? '', ['assigned', 'in_progress', 'paused', 'submitted', 'approved'], true)) $bk .= '<div style="font-size:12px;font-weight:700;color:#1D4ED8">' . e(($j['time'] ?? '') . ' ' . $j['code']) . '</div>';
            $t .= '<td>' . av_chips($st) . $bk . '</td>';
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
    return ph3('Partners · 協力会社', 'Schedule', 'Who is free, and who is booked.') . ui_card('calendar', $who ? p2_name($who) : 'Everyone', $who ? 'One partner' : 'All active partners · 全員', $h . $t, 'c-blue') . ui_card('users', 'Who is free for a project?', '空いているのは誰?', $free, 'c-green');
}

/* ---------- public: open slots for the booking form (no names, no counts) ---------- */
function av_public(): array {
    $partners = array_filter(p2_all(), fn($p) => !empty($p['active']) && in_array('clean', pf_trades_ok($p), true) && in_array(pf_ins_status($p['profile'] ?? []), ['ok', 'soon'], true));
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
    $log = []; if (w2_now()->format('N') !== '7') return $log;
    $from = (new DateTime(av_today(), av_tz()))->modify('+1 day')->format('Y-m-d'); $url = w2_cfg()['portal_url'] . '?tab=avail';
    foreach (p2_all() as $em => $p) {
        if (empty($p['active']) || !av_unset_days($em, 7, $from)) continue;
        $name = trim(preg_replace('/\(.*?\)/', '', (string)($p['name'] ?? ''))) ?: 'there';
        $body = 'Please set the times you can work this week. It takes a minute, and we only offer you projects when you are free.<br><br>' . m_btn($url, 'Set my week · 稼働日時を設定', 'green') . '<br>来週の稼働できる日時をご登録ください。空いている時間の案件のみご案内します。';
        w2_mail($em, 'Your week / 今週の稼働日時', m_simple('Hi ' . e($name) . ',', $body, 'Set the times you can work'), "Hi $name,\n\nPlease set the times you can work this week: $url\n\n来週の稼働できる日時をご登録ください。", [], '', 'eStreet! Ops');
        $log[] = "availability reminder $em";
    }
    return $log;
}
