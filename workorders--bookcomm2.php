<?php
/** Customer payment and staffing states for NEW paid online fixed-price cleaning bookings.
 * Include only private state from verified live Stripe invoice events. No external API calls.
 * Customer mail and operations messages are never sent from the public status page.
 */
declare(strict_types=1);
function bc_ref($r): bool { return is_string($r) && preg_match('/^BK-[0-9]{6}-[A-F0-9]{6}$/D', $r) === 1; }
function bc_plan($p): bool { return is_string($p) && preg_match('/^(?:(?:Home|Deep|Move-out|Express) (?:1R1K|1DK|1LDK|2LDK|3LDK|4LDK)|Water (?:3|4) areas(?: \+ hood)?)$/D', $p) === 1; }
/** Only call after verifying the webhook signature. Never infer payment from a browser redirect. */
function bc_event(array $event, ?int $now = null): ?array {
    $now = $now ?? time();
    if (($event['livemode'] ?? null) !== true || !in_array($event['type'] ?? '', ['invoice.paid', 'invoice.payment_succeeded'], true)) return null;
    $v = $event['data']['object'] ?? null;
    if (!is_array($v) || ($v['object'] ?? '') !== 'invoice' || ($v['status'] ?? '') !== 'paid' || ($v['currency'] ?? '') !== 'jpy') return null;
    $meta = $v['metadata'] ?? [];
    if (!is_array($meta) || ($meta['source'] ?? '') !== 'book-now' || !bc_ref($meta['booking'] ?? null) || !bc_plan($meta['plan'] ?? null)) return null;
    $id = $v['id'] ?? null; $amount = $v['amount_paid'] ?? null;
    if (!is_string($id) || !preg_match('/^in_[A-Za-z0-9]{10,80}$/D', $id) || !is_int($amount) || $amount <= 0) return null;
    $paid = $v['status_transitions']['paid_at'] ?? ($event['created'] ?? $now);
    if (!is_int($paid) || $paid <= 0 || $paid > $now + 60) $paid = $now;
    return ['ref'=>$meta['booking'], 'plan'=>$meta['plan'], 'amount'=>$amount, 'invoice'=>$id, 'paid_at'=>min($paid,$now)];
}
function bc_base(): string { return (getenv('BP_DATA') ?: __DIR__ . '/bookpay') . '/paid-status'; }
/** Permanent private proof written atomically; repeated signed invoice events are harmless. */
function bc_proof_write(array $proof): bool {
    if (!bc_ref($proof['ref'] ?? null) || !bc_plan($proof['plan'] ?? null) || !is_int($proof['amount'] ?? null) || $proof['amount'] <= 0) return false;
    $d = bc_base(); if (!is_dir($d) && !@mkdir($d, 0700, true) && !is_dir($d)) return false;
    if (is_link($d)) return false;
    $p = $d . '/' . $proof['ref'] . '.json'; $lock = @fopen($p . '.lock', 'c'); if (!$lock) return false;
    @chmod($p . '.lock',0600);
    try {
        if (!flock($lock, LOCK_EX)) return false;
        if (is_file($p)) {
            $old = json_decode((string)file_get_contents($p), true);
            return is_array($old) && ($old['invoice'] ?? '') === $proof['invoice'] && ($old['amount'] ?? 0) === $proof['amount'] && ($old['plan'] ?? '') === $proof['plan'];
        }
        $tmp = tempnam($d, 'bc-'); if ($tmp === false) return false;
        @chmod($tmp,0600); $raw = json_encode(array_intersect_key($proof,array_flip(['ref','plan','amount','invoice','paid_at'])), JSON_THROW_ON_ERROR);
        if (file_put_contents($tmp,$raw) !== strlen($raw) || !rename($tmp,$p)) { @unlink($tmp); return false; }
        return true;
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}
function bc_proof_read(string $ref, array $record): ?array {
    if (!bc_ref($ref)) return null;
    $f = bc_base() . '/' . $ref . '.json';
    $p = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    if (!is_array($p) || ($p['ref'] ?? '') !== $ref || ($p['plan'] ?? '') !== ($record['plan'] ?? null) || ($p['amount'] ?? 0) !== ($record['total'] ?? null)) return null;
    if (!is_int($p['paid_at'] ?? null) || $p['paid_at'] <= 0) return null;
    return $p;
}
function bc_is_new(array $j): bool {
    $b = $j['booking_comm'] ?? null;
    return is_array($b) && bc_ref($b['ref'] ?? null) && bc_plan($b['plan'] ?? null) && ($j['business'] ?? '') === 'estreet'
        && ($j['type'] ?? '') === 'CL' && empty($j['historical']) && (int)($j['amount_paid'] ?? 0) > 0
        && is_int($b['paid_at'] ?? null) && $b['paid_at'] > 0;
}
function bc_active(array $j): bool { return bc_is_new($j) && in_array($j['status'] ?? '', ['draft','open','assigned','in_progress'], true); }
function bc_assignment_key(array $j): ?string {
    if (!bc_active($j) || !in_array($j['status'] ?? '', ['assigned','in_progress'],true) || empty($j['assigned']) || empty($j['accepted_at'])) return null;
    return hash('sha256',(string)$j['assigned'].'|'.(string)$j['accepted_at']);
}
function bc_escalation_due(array $j, int $now): bool {
    if (!bc_active($j) || !in_array($j['status'] ?? '', ['draft','open'],true) || !empty($j['assigned'])) return false;
    $paid = $j['booking_comm']['paid_at'];
    // Do not activate pre-release jobs or email about old/expired projects.
    // Missing date/time still warrants an alert (operations has to complete it).
    if ($now - $paid < 900 || $now - $paid > 86400) return false;
    $day = (string)($j['day'] ?? ''); $today = (new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Asia/Tokyo'))->format('Y-m-d');
    return $day === '' || $day >= $today;
}
/** Serialize each attempt with partner acceptance/cancellation. Successful recipients are recorded once. */
function bc_escalate(string $code, int $now): bool {
    return j2_locked($code, function (&$j) use ($code,$now) {
        if (!is_array($j) || !bc_escalation_due($j,$now)) return false;
        $to = array_values(array_unique(array_filter((array)(wo_cfg()['notify'] ?? []),'is_string')));
        $subject = 'URGENT: paid booking unassigned after 15 minutes · ' . $code;
        $link = w2_cfg()['admin_url'] . '?admin&job=' . rawurlencode($code);
        $body = "Booking reference: " . $j['booking_comm']['ref'] . "\nNo partner has accepted this paid booking. Review now: " . $link;
        $sent = false;
        foreach ($to as $recipient) {
            if (!filter_var($recipient,FILTER_VALIDATE_EMAIL)) continue;
            $key = hash('sha256',strtolower($recipient));
            if (!empty($j['booking_comm']['ops_notified'][$key])) continue;
            if (w2_mail($recipient, $subject, m_simple($subject,nl2br(e($body)),$subject),$body,[], '', 'eStreet! Ops')) {
                $j['booking_comm']['ops_notified'][$key] = $now;
                $sent = true;
            }
        }
        if ($sent) j2_note($j,'15-minute paid booking escalation sent to operations.');
        return $sent;
    }) === true;
}
/** Called outside any job lock. The mail implementation locks the actual current job. */
function bc_customer_sync(string $code): void {
    $j = j2_load($code); if (!$j || !bc_active($j)) return;
    if (!c2_sent($j,'booked') && c2_email_ok((string)($j['cust_email'] ?? ''))) c2_send($code,'booked',true);
    $j = j2_load($code); if (!$j || !bc_active($j) || !c2_sent($j,'booked')) return;
    $key = bc_assignment_key($j);
    if ($key !== null && ($j['booking_comm']['assignment_notified'] ?? null) !== $key && !empty($j['day']) && !empty($j['time']) && !empty($j['where'])) c2_send($code,'team_assigned',true);
    elseif ($key === null && !empty($j['booking_comm']['assignment_notified']) && ($j['booking_comm']['pending_notified'] ?? null) !== $j['booking_comm']['assignment_notified'] && in_array($j['status'] ?? '', ['draft','open'],true)) c2_send($code,'team_pending',true);
}
function bc_tick(?int $now = null): int {
    $now = $now ?? time(); $n=0;
    foreach (j2_list() as $j) {
        if (!bc_active($j) || $now - $j['booking_comm']['paid_at'] > 86400) continue;
        try {
            if (bc_proof_read($j['booking_comm']['ref'], ['plan'=>$j['booking_comm']['plan'],'total'=>$j['booking_comm']['amount']]) === null) bc_proof_write($j['booking_comm']);
            bc_customer_sync($j['code']);
            if (bc_escalation_due($j,$now)) {
                $missing = array_filter((array)(wo_cfg()['notify'] ?? []), fn($em)=>is_string($em) && filter_var($em,FILTER_VALIDATE_EMAIL) && empty($j['booking_comm']['ops_notified'][hash('sha256',strtolower($em))]));
                if ($missing && bc_escalate($j['code'],$now)) ++$n;
            }
        } catch (Throwable $e) { w2_log('booking communication retry failed: ' . $j['code']); }
    }
    return $n;
}
