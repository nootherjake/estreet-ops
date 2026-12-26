<?php
/** Shared eStreet support availability. No client details or signed URLs leave this site. */
declare(strict_types=1);

const S2_PAGE = 'https://estreet.jp/hooks/support.php';
const S2_CHAT = 'https://line.me/R/ti/p/@globalaccess';
const S2_EMAIL = 'hello@estreet.jp';

function s2_valid_link(string $url): bool {
    if ($url === '' || strlen($url) > 600 || preg_match('/[\s\x00-\x1f]/', $url)) return false;
    $u = parse_url($url);
    return is_array($u) && ($u['scheme'] ?? '') === 'https' &&
        in_array(strtolower((string)($u['host'] ?? '')), ['line.me', 'lin.ee', 'liff.line.me'], true) &&
        !isset($u['user']) && !isset($u['pass']) && !isset($u['port']) &&
        isset($u['path']) && $u['path'] !== '/';
}

function s2_state(): array {
    $x = w2_read('support-settings.json', []);
    if (!is_array($x)) $x = [];
    $url = is_string($x['line_call_url'] ?? null) && s2_valid_link($x['line_call_url']) ? $x['line_call_url'] : '';
    $until = is_int($x['available_until'] ?? null) ? $x['available_until'] : 0;
    $operator = is_string($x['operator'] ?? null) ? $x['operator'] : '';
    // The operator's manual confirmation must always expire; no 24/7 promise.
    return ['line_call_url' => $url, 'operator' => $operator, 'available_until' => $until, 'available' => $url !== '' && $until > time() && $until <= time() + 8 * 3600 && ($operator === '' || s2_active_operator($operator))];
}

function s2_write(array $data): bool {
    $path = w2_data('support-settings.json');
    $tmp = tempnam(dirname($path), '.support-');
    if (!$tmp) return false;
    try {
        $bytes = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return chmod($tmp, 0600) && file_put_contents($tmp, $bytes) === strlen($bytes) && rename($tmp, $path);
    } finally { if (is_file($tmp)) unlink($tmp); }
}

function s2_mutate(callable $fn): string {
    $h = fopen(w2_data('support-settings.lock'), 'c');
    if (!$h) return 'Unable to save support settings.';
    try {
        @chmod(w2_data('support-settings.lock'), 0600);
        if (!flock($h, LOCK_EX)) return 'Unable to save support settings.';
        return $fn();
    } finally { flock($h, LOCK_UN); fclose($h); }
}
function s2_active_operator(string $email): bool {
    if ($email === '') return false;
    try {
        require_once __DIR__ . '/tasks2.php';
        return t2_account_active(t2_read(), $email);
    } catch (Throwable $e) { return false; }
}
function s2_save(string $url, string $hours, bool $confirmed, string $operator = ''): string {
    $url = trim($url);
    $operator = strtolower(trim($operator));
    if ($url !== '' && (!s2_valid_link($url) || !$confirmed)) return 'Paste the official LINE Call URL and confirm it was tested.';
    if (!in_array($hours, ['0','1','2','3','4','6','8'], true)) return 'Choose a valid availability period.';
    if ($hours !== '0' && $url === '') return 'A tested LINE Call URL is required before going online.';
    if ($operator !== '' && !s2_active_operator($operator)) return 'Select an active task-only support operator.';
    return s2_mutate(function () use ($url, $hours, $operator) {
        return s2_write(['line_call_url' => $url, 'operator' => $operator, 'available_until' => $hours === '0' ? 0 : time() + (int)$hours * 3600]) ? 'Support settings saved.' : 'Unable to save support settings.';
    });
}
function s2_is_operator(string $email): bool {
    return $email !== '' && hash_equals(s2_state()['operator'], $email) && s2_active_operator($email);
}
function s2_duty(string $email, string $hours): string {
    if (!in_array($hours, ['0','1','2','3','4','6','8'], true)) return 'Choose a valid availability period.';
    return s2_mutate(function () use ($email, $hours) {
        $s = s2_state();
        if (!hash_equals($s['operator'], $email) || !s2_active_operator($email)) return 'You are not assigned to support duty.';
        if ($s['line_call_url'] === '' && $hours !== '0') return 'The LINE Call URL is not configured.';
        return s2_write(['line_call_url' => $s['line_call_url'], 'operator' => $email, 'available_until' => $hours === '0' ? 0 : time() + (int)$hours * 3600]) ? 'Support duty updated.' : 'Unable to save support settings.';
    });
}
function s2_period_options(): string {
    $opts = '<option value="0">Offline / messages only</option>';
    foreach ([1,2,3,4,6,8] as $h) $opts .= '<option value="' . $h . '">On duty for ' . $h . ' hour' . ($h === 1 ? '' : 's') . '</option>';
    return $opts;
}
function s2_operator_card(string $email, string $action, string $csrf): string {
    if (!s2_is_operator($email)) return '';
    $s = s2_state();
    return ui_card('phone', 'Support duty · サポート担当', $s['available'] ? 'On duty until ' . e(date('H:i', $s['available_until'])) . ' JST' : 'Offline / messages only', '<p class="muted">Before going on duty, open the LINE Official Account app or manager and make sure incoming call notifications are enabled. End your shift here when you stop answering.</p><form method="post" action="' . e($action) . '"><input type="hidden" name="act" value="support_duty"><input type="hidden" name="csrf" value="' . e($csrf) . '"><select name="hours">' . s2_period_options() . '</select><button class="k">Update availability</button></form>', 'c-green');
}

function s2_contact_card(): string {
    $s = s2_state(); $on = $s['available'];
    $badge = ui_chip($on ? 'On duty · 対応時間中' : 'Messages only · メッセージ受付中', $on ? 'green' : 'amber');
    $call = $on ? '<a class="b g" href="' . e($s['line_call_url']) . '" rel="noreferrer noopener">' . ui_i('phone', 18) . ' Call eStreet on LINE · LINEで通話</a><p class="muted">Voice or video in LINE. If the team is busy, please leave a message. · LINEで音声・ビデオ通話が可能です。応答できない場合はメッセージをお送りください。</p>' : '<p class="muted">Live calls are not available right now. Please send us a message or request a callback. · 現在、通話には対応しておりません。メッセージまたは折り返しのご希望をお知らせください。</p>';
    return ui_card('phone', 'eStreet Support · サポート', 'Japanese and English · 日本語・英語', '<p>' . $badge . '</p>' . $call
        . '<a class="b k" href="' . e(S2_CHAT) . '" rel="noreferrer noopener">' . ui_i('chat', 18) . ' Message on LINE · LINEでメッセージ</a>'
        . '<a class="b w" href="mailto:' . e(S2_EMAIL) . '">' . ui_i('mail', 18) . ' Email or request a callback · メール・折り返し依頼</a>'
        . '<p class="muted">If this concerns an existing booking or project, include your reference number. Please avoid sharing access codes in chat. · ご予約・案件に関するご連絡の際は、受付番号をお知らせください。暗証番号などの共有はお控えください。</p>', 'c-green');
}

function s2_admin_page(string $action, string $csrf): string {
    $s = s2_state();
    $options = s2_period_options();
    $operators = '<option value="">Admin manages availability</option>';
    foreach (t2_read()['accounts'] as $email => $a) if (s2_active_operator($email)) $operators .= '<option value="' . e($email) . '"' . ($s['operator'] === $email ? ' selected' : '') . '>' . e($a['name'] ?? $email) . '</option>';
    $status = $s['available'] ? 'On duty until ' . date('Y-m-d H:i', $s['available_until']) . ' JST' : 'Offline / messages only';
    return '<section class="hero"><div class="eyebrow">eStreet communications</div><h1>Support</h1><div class="sub">' . e($status) . '</div></section>'
        . ui_card('phone', 'LINE Call setup', '', '<p class="muted">Use the call URL from the eStreet LINE Official Account Manager (not the regular friend-add link). Enable audio and video, and first test an incoming call to the on-duty operator. Availability automatically expires; this is not a guarantee that an operator is free.</p><form method="post" action="' . e($action) . '"><input type="hidden" name="act" value="support_save"><input type="hidden" name="csrf" value="' . e($csrf) . '"><label>Official LINE Call URL<input type="url" name="line_call_url" maxlength="600" value="' . e($s['line_call_url']) . '"></label><label class="opt"><input type="checkbox" name="confirmed" value="1"> I verified this is the eStreet call URL and tested an incoming call.</label><label>Task-only support operator<select name="operator">' . $operators . '</select></label><label>Availability<select name="hours">' . $options . '</select></label><button class="k">Save support settings</button></form><p class="muted">Default is offline. Choose a staffed period whenever your operator starts a shift. Blank URL disables calls.</p><p><a href="' . e(S2_PAGE) . '" rel="noreferrer noopener">View public support page</a></p>', 'c-green');
}
