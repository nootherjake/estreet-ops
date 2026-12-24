<?php
/**
 * Property calendar sync (Airbnb iCal feeds). Run from a cPanel cron job every few hours:
 *   php /home/estreetjapan/workorders/cal2.php          live: emails + saves state
 *   php /home/estreetjapan/workorders/cal2.php --dry    prints only: no email, no state saved
 *
 * The feed URLs are private. They live only in data/v2/calendars.json and are never put in
 * emails, work orders or web pages.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib2.php';
date_default_timezone_set('Asia/Tokyo');

$DRY = in_array('--dry', $argv ?? [], true);
$today = date('Y-m-d');

function cal_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function cal_wd(string $d): string {
    $w = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    return $w[(int)date('w', strtotime($d . ' 12:00:00'))];
}
function cal_wdja(string $d): string {
    $w = ['日', '月', '火', '水', '木', '金', '土'];
    return $w[(int)date('w', strtotime($d . ' 12:00:00'))];
}
function cal_en(string $d): string { return cal_wd($d) . ' ' . (int)date('j', strtotime($d)) . ' ' . date('M', strtotime($d)); }
function cal_ja(string $d): string { return (int)date('n', strtotime($d)) . '月' . (int)date('j', strtotime($d)) . '日（' . cal_wdja($d) . '）'; }

function cal_fetch(string $url): ?string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'eStreet-calendar/1.0',
    ]);
    $r = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($r !== false && $code === 200 && strpos((string)$r, 'BEGIN:VCALENDAR') !== false) ? (string)$r : null;
}

/** Returns reservations only: uid => [uid,start,end]. For all-day events DTEND is the check-out day. */
function cal_parse(string $ics): array {
    $ics = preg_replace("/\r?\n[ \t]/", '', $ics);
    $out = [];
    $parts = preg_split('/BEGIN:VEVENT/', $ics);
    foreach ($parts as $i => $blk) {
        if ($i === 0) continue;
        $blk = explode('END:VEVENT', $blk)[0];
        $ev = [];
        foreach (preg_split("/\r?\n/", $blk) as $ln) {
            if (preg_match('/^([A-Z-]+)(;[^:]*)?:(.*)$/', $ln, $m)) $ev[$m[1]] = trim($m[3]);
        }
        if (empty($ev['DTSTART']) || empty($ev['DTEND'])) continue;
        if (stripos($ev['SUMMARY'] ?? '', 'reserved') === false) continue; // skip owner blocks
        $s = DateTime::createFromFormat('Ymd', substr($ev['DTSTART'], 0, 8));
        $e = DateTime::createFromFormat('Ymd', substr($ev['DTEND'], 0, 8));
        if (!$s || !$e) continue;
        $uid = $ev['UID'] ?? md5($ev['DTSTART'] . $ev['DTEND']);
        $out[$uid] = ['uid' => $uid, 'start' => $s->format('Y-m-d'), 'end' => $e->format('Y-m-d')];
    }
    uasort($out, fn($a, $b) => strcmp($a['start'], $b['start']));
    return $out;
}

function cal_jobs(string $match, string $today): array {
    $out = [];
    foreach (glob(w2_data('jobs') . '/*.json') ?: [] as $f) {
        $j = json_decode((string)file_get_contents($f), true);
        if (!is_array($j) || empty($j['day']) || $j['day'] < $today) continue;
        $hay = json_encode($j['flags'] ?? [], JSON_UNESCAPED_UNICODE) . ' ' . ($j['where'] ?? '');
        if ($match === '' || stripos($hay, $match) === false) continue;
        if (in_array($j['status'] ?? '', ['cancelled', 'canceled', 'void'], true)) continue;
        $out[] = $j;
    }
    return $out;
}

function cal_nights(string $a, string $b): int { return (int)round((strtotime($b) - strtotime($a)) / 86400); }

$cfg = w2_read('calendars.json', []);
$state = w2_read('calendars_state.json', []);
$partners = w2_read('partners.json', []);

foreach ($cfg as $cal) {
    $id = (string)($cal['id'] ?? '');
    $url = (string)($cal['ics_url'] ?? '');
    $name = (string)($cal['name'] ?? $id);
    if ($id === '' || $url === '') continue;
    $st = $state[$id] ?? ['stays' => null, 'fails' => 0];

    $ics = cal_fetch($url);
    if ($ics === null) {
        $st['fails'] = (int)($st['fails'] ?? 0) + 1;
        $line = "calendar $id: fetch failed (" . $st['fails'] . ' in a row)';
        echo $line, "\n"; w2_log($line);
        if ($st['fails'] === 3 && !$DRY) {
            foreach ((array)($cal['fail_notify'] ?? []) as $to) {
                w2_mail($to, "Calendar sync problem: $name",
                    '<p>The calendar feed for ' . cal_h($name) . ' could not be read 3 times in a row. The link may have changed or been turned off.</p>',
                    "The calendar feed for $name could not be read 3 times in a row. The link may have changed or been turned off.",
                    [], '', 'eStreet! Calendar');
            }
        }
        if (!$DRY) $state[$id] = $st;
        continue;
    }

    $new = [];
    $prev = $st['stays'] ?? null;
    foreach (cal_parse($ics) as $k => $s) {
        if ($s['end'] < $today) continue;
        $s['seen'] = (int)($prev[$k]['seen'] ?? time());
        $s['base'] = $prev === null ? true : (bool)($prev[$k]['base'] ?? false);
        $new[$k] = $s;
    }
    $old = $st['stays'];
    $first = $old === null;
    $changes = [];
    if (!$first) {
        foreach ($new as $k => $s) {
            if (!isset($old[$k])) $changes[] = ['type' => 'new', 'to' => $s];
            elseif ($old[$k]['start'] !== $s['start'] || $old[$k]['end'] !== $s['end']) $changes[] = ['type' => 'changed', 'from' => $old[$k], 'to' => $s];
        }
        foreach ($old as $k => $s) {
            if (!isset($new[$k]) && $s['end'] >= $today) $changes[] = ['type' => 'cancelled', 'from' => $s];
        }
    }

    $jobs = cal_jobs((string)($cal['match'] ?? ''), $today);

    // ---- email to the office: baseline on first run, otherwise only when something changed
    $rowsH = ''; $rowsT = '';
    foreach ($new as $s) {
        $hit = [];
        foreach ($jobs as $j) { if (in_array($j['day'], [$s['start'], $s['end']], true)) $hit[] = ($j['code'] ?? '?') . ' ' . cal_en($j['day']) . ' ' . ($j['time'] ?? ''); }
        $jobTxt = $hit ? implode(', ', $hit) : 'no cleaning job planned yet';
        $n = cal_nights($s['start'], $s['end']);
        $rowsH .= '<tr><td>' . cal_h(cal_en($s['start'])) . '</td><td>' . cal_h(cal_en($s['end'])) . '</td><td>' . $n . '</td><td>' . cal_h($jobTxt) . '</td></tr>';
        $rowsT .= cal_en($s['start']) . ' to ' . cal_en($s['end']) . " ($n nights): $jobTxt\n";
    }
    $chH = ''; $chT = '';
    foreach ($changes as $c) {
        if ($c['type'] === 'new') $t = 'New booking: ' . cal_en($c['to']['start']) . ' to ' . cal_en($c['to']['end']);
        elseif ($c['type'] === 'cancelled') $t = 'Booking gone from the calendar: ' . cal_en($c['from']['start']) . ' to ' . cal_en($c['from']['end']);
        else $t = 'Booking changed: ' . cal_en($c['from']['start']) . ' to ' . cal_en($c['from']['end']) . '  ->  ' . cal_en($c['to']['start']) . ' to ' . cal_en($c['to']['end']);
        $chH .= '<li>' . cal_h($t) . '</li>'; $chT .= "- $t\n";
    }

    if ($first || $changes) {
        $subject = $first ? "Calendar connected: $name" : "Calendar change: $name (" . count($changes) . ')';
        $html = '<p>' . ($first ? 'The booking calendar is connected. Current bookings:' : 'The booking calendar changed:') . '</p>'
            . ($chH ? '<ul>' . $chH . '</ul><p>All upcoming bookings:</p>' : '')
            . '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse"><tr><th>Check-in</th><th>Check-out</th><th>Nights</th><th>Cleaning job</th></tr>' . $rowsH . '</table>'
            . '<p>Cleaning is needed on the check-out day. Please check with the customer by email before moving or cancelling any job.</p>';
        $text = ($first ? "The booking calendar is connected. Current bookings:\n" : "The booking calendar changed:\n" . $chT . "\nAll upcoming bookings:\n") . $rowsT
            . "\nCleaning is needed on the check-out day. Please check with the customer by email before moving or cancelling any job.\n";
        echo "== $name: $subject\n$text\n";
        if (!$DRY) foreach ((array)($cal['notify'] ?? []) as $to) w2_mail($to, $subject, $html, $text, [], '', 'eStreet! Calendar');
    } else {
        echo "$name: no changes (" . count($new) . " upcoming bookings)\n";
    }

    // ---- heads-up to the cleaner whose job sits on a changed date (no customer details, no calendar link)
    $notified = $st['notified'] ?? [];
    foreach ($changes as $c) {
        $dates = [];
        foreach (['from', 'to'] as $side) { if (isset($c[$side])) { $dates[] = $c[$side]['start']; $dates[] = $c[$side]['end']; } }
        foreach ($jobs as $j) {
            $to = (string)($j['assigned'] ?? '');
            if ($to === '' || !in_array($j['day'], $dates, true) || !isset($partners[$to])) continue;
            $key = ($j['code'] ?? '') . '|' . $c['type'] . '|' . implode(',', $dates);
            if (isset($notified[$key])) continue;
            $pn = (string)($partners[$to]['name'] ?? '');
            $code = (string)($j['code'] ?? '');
            $when = cal_en($j['day']) . ' ' . ($j['time'] ?? '');
            $whenJa = cal_ja($j['day']) . ' ' . ($j['time'] ?? '');
            $sub = "$code: calendar update near your job / 予約カレンダーの更新 ($when)";
            $tx = "Hi $pn,\n\nThe booking calendar for this property changed. Your job $code ($when) is unchanged for now. We will message you straight away if the date or time moves. No action is needed.\n\n"
                . "$pn 様\n\nこの物件の予約カレンダーに変更がありました。案件 $code（$whenJa）は現時点で変更ありません。日時が変わる場合はすぐにご連絡いたします。対応は不要です。\n\nLINE @globalaccess / WhatsApp +1 469-607-0030\n";
            echo "-> cleaner heads-up for $code\n";
            if (!$DRY) { w2_mail($to, $sub, nl2br(cal_h($tx)), $tx, [], '', 'eStreet! Work Orders'); $notified[$key] = time(); }
        }
    }

    $st['stays'] = $new; $st['fails'] = 0; $st['notified'] = $notified; $st['last_ok'] = time();
    if (!$DRY) $state[$id] = $st;
    w2_log("calendar $id: " . count($new) . ' upcoming bookings, ' . count($changes) . ' change(s)' . ($first ? ' (baseline)' : '') . ($DRY ? ' [dry]' : ''));
}
if (!$DRY) w2_write('calendars_state.json', $state);
