<?php
/**
 * eStreet! work orders v2 — customer emails.
 *  1. booked:   payment confirmation immediately for verified web bookings; legacy booking confirmation otherwise
 *  1a. team_assigned / team_pending: separate factual staffing status for new online paid bookings
 *  2. reminder: the day before (sent by remind2.php from a daily cron job)
 *  3. report:   before/after photo report with a Google review request (only when you click "Send report to customer")
 *  4. review:   a short thank-you and Google review request, for jobs that never got a report (e.g. old jobs entered by hand)
 * Customers never see the contractor's name, contact details or pay.
 */
declare(strict_types=1);

const C2_BRAND = ['estreet' => 'eStreet!', 'globalaccess' => 'GLOBAL ACCESS'];
/** Google review links, per business. Only eStreet! has one so far. */
const C2_REVIEW = ['estreet' => 'https://search.google.com/local/writereview?placeid=ChIJa-tIdQCLGGARlM9ZHq0d4Os'];
function c2_brand(array $j): string { return C2_BRAND[$j['business'] ?? 'estreet'] ?? 'eStreet!'; }
function c2_url(): string { return w2_cfg()['report_url'] ?? 'https://estreet.jp/hooks/report.php'; }
function c2_sig(string $code): string { return wo_sig('c2|' . $code, 'customer'); }
function c2_report_link(array $j): string { return c2_url() . '?c=' . rawurlencode($j['code']) . '&t=' . c2_sig($j['code']); }
function c2_ok(string $code, string $t): bool { return hash_equals(c2_sig($code), $t); }
function c2_email_ok(string $em): bool { return (bool)filter_var($em, FILTER_VALIDATE_EMAIL); }
function c2_sent(array $j, string $kind): ?string { return $j['cust_mail'][$kind] ?? null; }
function c2_is_cleaning(array $j): bool { return ($j['type'] ?? '') === 'CL'; }
/** The report is ready once you have approved the contractor's photos. */
function c2_report_ready(array $j): bool { return in_array($j['status'], ['approved', 'paid'], true) && !$j['historical']; }
/** Customers can report a problem for 24 hours after the report is sent. */
function c2_problem_open(array $j): bool { $s = c2_sent($j, 'report'); return $s !== null && time() - strtotime($s) < 86400; }

/** Google review request block (English and Japanese) with the review button. '' when the business has no review link. */
function c2_review_block(array $j, bool $after_report, bool $first = false): string {
    $rv = C2_REVIEW[$j['business'] ?? 'estreet'] ?? ''; if ($rv === '') return '';
    $cl = c2_is_cleaning($j);
    $ask = ($cl ? 'We hope everything looks just the way you wanted. If you were happy with ' . ($after_report ? 'today’s cleaning' : 'our cleaning') . ', would you take a moment to leave us a short Google review?' : 'We hope you are happy with the work. If so, would you take a moment to leave us a short Google review?')
        . ' It takes less than a minute, and it helps other people in Tokyo find a team they can trust. Our whole team reads every review, and your words mean a great deal to us.';
    $askJa = ($cl ? '仕上がりにご満足いただけましたら、' : '今回の作業にご満足いただけましたら、') . 'Googleに短いレビューをお寄せいただけないでしょうか。1分ほどで完了し、東京で信頼できるサービスを探している方の大きな助けになります。いただいたレビューはスタッフ全員で拝読しています。';
    $foot = $after_report && $cl ? 'If anything was not right, please tell us first with the “Report a problem” button in your report, so we can put it right. · ご不満な点があれば、まずレポートの「問題を報告」ボタンからお知らせください。きちんと対応いたします。'
        : 'If anything was not right, please just reply to this email first, so we can put it right. · ご不満な点があれば、まずこのメールにご返信ください。きちんと対応いたします。';
    return m_sec('&#11088;', 'A small favour', 'お願い', '<p style="' . m_t('margin:0 0 6px;font-size:15px;line-height:1.65;color:#0B1220') . '">' . $ask . '</p><p style="' . m_t('margin:0 0 12px;font-size:13.5px;line-height:1.7;color:#64748B') . '">' . $askJa . '</p>'
        . m_btn($rv, '&#11088;&nbsp; Leave a Google review · Googleでレビューを書く', 'blue')
        . '<p style="' . m_t('margin:10px 0 0;font-size:13px;line-height:1.6;color:#64748B') . '">' . $foot . '</p>', $first);
}
/** A review request can go to a finished job (or an old job entered by hand) that has not been asked yet in any email. */
function c2_review_ok(array $j): bool {
    return (C2_REVIEW[$j['business'] ?? 'estreet'] ?? '') !== '' && $j['status'] !== 'cancelled' && (in_array($j['status'], ['approved', 'paid'], true) || !empty($j['historical']));
}
function c2_hero(array $j, string $eye, string $en, string $ja): string {
    return m_hero(['brand' => c2_brand($j), 'code' => $j['code'], 'eyebrow' => $eye, 'title' => $en, 'sub' => $ja, 'day' => (string)$j['day'], 'time' => $j['time']]);
}
function c2_where(array $j): string {
    return $j['where'] !== '' ? m_sec('&#128205;', 'Where', '場所', '<div style="' . m_t('font-size:16px;font-weight:650;color:#0B1220;line-height:1.5') . '">' . nl2br(e(j2_full_addr($j))) . '</div>', true) : '';
}
function c2_scope(array $j): string {
    return $j['checklist'] ? m_sec('&#10024;', 'What is included', '作業内容', m_list(array_map(fn($t) => [$t['en'], $t['ja']], $j['checklist']))) : '';
}
function c2_foot(array $j): string { return m_foot_customer(c2_brand($j), $j['code']); }
/** Promise list: [[emoji, en, ja], ...]. */
function c2_rows(array $rows): string {
    $h = '';
    foreach ($rows as [$emo, $en, $ja]) $h .= '<tr><td width="44" valign="top" style="padding:7px 0"><div style="width:32px;height:32px;line-height:32px;border-radius:10px;background:#F1F5F9;text-align:center;font-size:16px">' . $emo . '</div></td>'
        . '<td valign="top" style="' . m_t('padding:7px 0;font-size:14.5px;color:#0B1220;line-height:1.5') . '">' . e($en) . '<br><span style="font-size:13px;color:#64748B">' . e($ja) . '</span></td></tr>';
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $h . '</table>';
}
/** Up to $n before/after pairs for the email (smallest first so the email stays light). */
function c2_pairs(array $j, int $n): array {
    $o = [];
    foreach ($j['checklist'] as $t) {
        if (empty($t['before']) || empty($t['after'])) continue;
        $b = j2_dir($j['code']) . '/' . basename($t['before'][0]['f']); $a = j2_dir($j['code']) . '/' . basename(end($t['after'])['f']);
        if (is_file($b) && is_file($a)) $o[] = [$t, $b, $a];
        if (count($o) >= $n) break;
    }
    return $o;
}

/** Send one of the customer emails. Returns '' on success or a reason it was not sent. */
function c2_send(string $code, string $kind, bool $once = false): string {
    return j2_locked($code, function (&$j) use ($kind,$once) {
        if (!is_array($j)) return 'Job not found.';
        return c2_send_job($j,$kind,$once);
    });
}
function c2_send_job(array &$j, string $kind, bool $once): string {
    $isNew = function_exists('bc_is_new') && bc_is_new($j);
    if ($once && $kind === 'booked' && c2_sent($j,'booked')) return '';
    $assignmentKey = $isNew ? bc_assignment_key($j) : null;
    if ($kind === 'team_assigned') {
        if (!$isNew || $assignmentKey === null || empty($j['day']) || empty($j['time']) || empty($j['where'])) return 'Team is not confirmed.';
        if (($j['booking_comm']['assignment_notified'] ?? null) === $assignmentKey) return '';
    }
    if ($kind === 'team_pending') {
        if (!$isNew || !in_array($j['status'] ?? '', ['draft','open'],true) || !empty($j['assigned']) || empty($j['booking_comm']['assignment_notified'])) return 'No staffing update to send.';
        if (($j['booking_comm']['pending_notified'] ?? null) === $j['booking_comm']['assignment_notified']) return '';
    }
    $to = strtolower(trim((string)($j['cust_email'] ?? '')));
    if (!c2_email_ok($to)) return 'Add the customer’s email first.';
    if (in_array($j['status'], ['cancelled', 'draft'], true) && $kind !== 'report' && !($kind === 'booked' && ($j['status'] ?? '') === 'draft' && (int)($j['amount_paid'] ?? 0) > 0) && !($isNew && $kind === 'team_pending' && $j['status'] === 'draft')) return 'This job is not booked.';
    if ($kind === 'report' && !c2_report_ready($j)) return 'Approve the contractor’s photos first.';
    if ($kind === 'review' && !c2_review_ok($j)) return 'A review request can only go to a finished job.';
    if ($kind === 'review' && (c2_sent($j, 'review') || c2_sent($j, 'report'))) return 'This customer has already been asked for a review.';
    $brand = c2_brand($j); $when = $j['day'] ? day_short($j['day']) . ($j['time'] ? ' ' . $j['time'] : '') : '';
    $photos = [];
    switch ($kind) {
        case 'booked':
            $subject = c2_subject($j, $when);
            if ($isNew) {
                $ref = $j['booking_comm']['ref']; $amount = yen((int)$j['amount_paid']);
                $rows = [['&#128179;', 'Payment received: ' . $amount, 'お支払いを確認しました：' . $amount],
                         ['&#128196;', 'Booking reference: ' . $ref, 'ご予約番号：' . $ref],
                         ['&#128197;', 'We are arranging the on-site team. We will send a separate update when a delivery partner accepts your booking.', '訪問スタッフを手配しております。担当が確定次第、改めてご連絡いたします。'],
                         ['&#9993;', 'If you need assistance or a change to your booking, reply to this email.', 'ご予約の変更やご相談は、本メールにご返信ください。']];
                $html = m_page(c2_hero($j, 'Payment received · お支払い確認', 'Payment received', 'お支払いを確認しました') . m_callout('green', '&#10003;', 'Your payment has been received', 'お支払いが完了しました') . c2_where($j) . c2_scope($j) . m_sec('&#128196;','Booking reference and next steps','ご予約番号と今後のご案内',c2_rows($rows)) . m_end() . c2_foot($j), 'Payment received · ' . $ref);
                $text = "Payment received / お支払い確認\n\nBooking reference: $ref / ご予約番号：$ref\n" . ($j['day'] ? 'Requested date / ご希望日: ' . day_en($j['day']) . ' ' . $j['time'] . "\n" : '') . "\n" . implode("\n",array_map(fn($r)=>$r[1]." / ".$r[2],$rows));
                break;
            }
            $paid = (int)($j['amount_paid'] ?? 0); $inv = (string)($j['invoice_number'] ?? '');
            $rows = [['&#128179;', 'Payment received' . ($paid ? ': ' . yen($paid) : '') . ($inv !== '' ? " (invoice $inv)" : '') . '. Your booking is confirmed.', 'お支払い' . ($paid ? '（' . yen($paid) . '）' : '') . 'を確認しました。ご予約が確定しました。'],
                     ];
    if (c2_is_cleaning($j)) $rows[] = ['&#128197;', 'Need a different date? Date changes are free once your booking is paid. Just reply to this email.', '日程変更は、お支払い後は無料です。このメールにご返信ください。'];
            if (c2_is_cleaning($j)) $rows[] = ['&#128737;', 'If anything is missed, tell us within 24 hours and we come back free of charge.', '仕上がりに不備があれば、24時間以内にご連絡いただければ無料で再清掃します。'];
            if (c2_is_cleaning($j)) $rows[] = ['&#128248;', 'You will receive a before-and-after photo report within 24 hours of the job.', '作業後24時間以内に、作業前・作業後の写真レポートをお送りします。'];
            $rows[] = ['&#128276;', 'We will send you a reminder the day before.', '前日にリマインダーをお送りします。'];
            $html = m_page(c2_hero($j, 'Booking confirmed · ご予約確定', 'You’re all set', 'ご予約が確定しました') . m_callout('green', '&#10003;', 'Your booking is confirmed', 'ご予約が確定しました') . c2_where($j) . c2_scope($j) . m_sec('&#128161;', 'Good to know', 'ご案内', c2_rows($rows)) . m_end() . c2_foot($j), 'Booking confirmed · ' . $when);
            $text = "Your booking is confirmed / ご予約が確定しました\n\n" . ($j['day'] ? day_en($j['day']) . ' ' . $j['time'] : '') . "\n" . $j['where'] . "\n\n" . implode("\n", array_map(fn($r) => $r[1], $rows));
            break;
        case 'team_assigned':
            $subject = 'Team assigned / 担当スタッフ確定 · ' . $j['booking_comm']['ref'];
            $rows = [['&#9989;', 'A delivery partner has accepted your booking.', '担当スタッフが確定いたしました。'],
                     ['&#128196;', 'Booking reference: ' . $j['booking_comm']['ref'], 'ご予約番号：' . $j['booking_comm']['ref']],
                     ['&#9993;', 'For changes or questions, please reply to this email.', '変更・ご質問はこのメールにご返信ください。']];
            $html = m_page(c2_hero($j,'Team assigned · 担当決定','Your cleaning team is confirmed','担当スタッフが確定しました') . c2_where($j) . m_sec('&#9989;','Your visit','ご訪問のご案内',c2_rows($rows)) . m_end() . c2_foot($j), 'Team assigned · ' . $when);
            $text = "Your cleaning team is confirmed / 担当スタッフが確定しました\n\n" . day_en($j['day']) . ' ' . $j['time'] . "\n\n" . implode("\n",array_map(fn($r)=>$r[1]." / ".$r[2],$rows));
            break;
        case 'team_pending':
            $subject = 'Staffing update / 手配状況のご案内 · ' . $j['booking_comm']['ref'];
            $rows = [['&#9993;', 'We are arranging a replacement team for your booking. We will update you when the team accepts.', '代わりの担当スタッフを手配しております。確定次第改めてご連絡いたします。'], ['&#128196;', 'Booking reference: ' . $j['booking_comm']['ref'], 'ご予約番号：' . $j['booking_comm']['ref']]];
            $html = m_page(c2_hero($j,'Staffing update · 手配状況','We are arranging your team','担当スタッフを手配中です') . m_sec('&#9993;','Staffing update','手配状況',c2_rows($rows),true) . m_end() . c2_foot($j),'Staffing update');
            $text = implode("\n",array_map(fn($r)=>$r[1]." / ".$r[2],$rows));
            break;
        case 'reminder':
            $subject = c2_subject($j, $when);
            $rows = [['&#128273;', 'Please make sure we can get in at the start time.', '開始時刻に入室できるようご準備をお願いします。']];
            if (c2_is_cleaning($j)) $rows[] = ['&#128161;', 'Please have the electricity and water on.', '電気と水道が使える状態にしてください。'];
            $rows[] = ['&#9993;', 'If anything has changed, reply to this email.', '変更がある場合は、このメールにご返信ください。'];
            $html = m_page(c2_hero($j, 'Reminder · リマインダー', 'See you tomorrow', '明日お伺いします') . c2_where($j) . m_sec('&#9989;', 'Before we arrive', 'ご準備のお願い', c2_rows($rows)) . m_end() . c2_foot($j), 'See you tomorrow · ' . $when);
            $text = "See you tomorrow / 明日お伺いします\n\n" . day_en($j['day']) . ' ' . $j['time'] . "\n" . $j['where'] . "\n\n" . implode("\n", array_map(fn($r) => $r[1], $rows));
            break;
        case 'report':
            $link = c2_report_link($j);
            $subject = c2_subject($j, $when);
            $cells = '';
            foreach (c2_pairs($j, 3) as $i => [$t, $b, $a]) {
                $photos[] = ['before' . $i . '.jpg', (string)file_get_contents($b)]; $photos[] = ['after' . $i . '.jpg', (string)file_get_contents($a)];
                $tag = fn($x, $bg, $fg) => '<div style="' . m_t('margin-top:6px') . '"><span style="' . m_t('display:inline-block;background:' . $bg . ';color:' . $fg . ';font-size:11px;font-weight:800;letter-spacing:1px;padding:3px 9px;border-radius:999px') . '">' . $x . '</span></div>';
                $cells .= '<tr><td colspan="2" style="' . m_t('font-size:15px;font-weight:750;color:#0B1220;padding:' . ($i ? '18px' : '2px') . ' 4px 6px') . '">&#10003;&nbsp; ' . e($t['en']) . ($t['ja'] !== '' ? ' <span style="font-weight:400;color:#94A3B8">/ ' . e($t['ja']) . '</span>' : '') . '</td></tr>'
                    . '<tr><td width="50%" valign="top" style="padding:4px"><img src="cid:photo' . (count($photos) - 2) . '@estreet" width="262" style="display:block;width:100%;max-width:262px;border-radius:14px" alt="Before">' . $tag('BEFORE · 作業前', '#F1F5F9', '#475569') . '</td>'
                    . '<td width="50%" valign="top" style="padding:4px"><img src="cid:photo' . (count($photos) - 1) . '@estreet" width="262" style="display:block;width:100%;max-width:262px;border-radius:14px" alt="After">' . $tag('AFTER · 作業後', '#ECFDF5', '#047857') . '</td></tr>';
            }
            $n = count(array_filter($j['checklist'], fn($t) => !empty($t['after'])));
            $rows = [['&#128196;', 'The full report has before and after photos of every area' . ($n ? " ($n in all)" : '') . '. You can save it as a PDF.', 'すべての作業箇所の作業前・作業後の写真はレポートでご覧いただけます。PDFで保存もできます。']];
            if (c2_is_cleaning($j)) $rows[] = ['&#128737;', 'Anything not right? Use the “Report a problem” button in the report within 24 hours and we will come back free of charge.', '不備があれば、24時間以内にレポートの「問題を報告」ボタンからご連絡ください。無料で再清掃します。'];
            $rv = C2_REVIEW[$j['business'] ?? 'estreet'] ?? ''; $review = c2_review_block($j, true);
            $html = m_page(c2_hero($j, 'Job complete · 作業完了', 'All done. Here’s your photo report.', '作業が完了しました')
                . '<tr><td style="padding:24px 28px 0">' . m_btn($link, '&#128248;&nbsp; View your photo report · 写真レポートを見る', 'green') . '</td></tr>'
                . ($cells !== '' ? m_sec('&#10024;', 'Before and after', '作業前・作業後', '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $cells . '</table>', true) : '')
                . m_sec('&#128161;', 'Good to know', 'ご案内', c2_rows($rows), $cells === '') . $review . m_end() . c2_foot($j), 'Your photo report is ready · ' . $when);
            $text = "Your job is complete / 作業が完了しました\n\nPhoto report / 写真レポート:\n$link\n\n" . implode("\n", array_map(fn($r) => $r[1], $rows))
                . ($rv !== '' ? "\n\nHappy with our work? We would be grateful for a short Google review. It takes less than a minute.\nGoogleでレビューをお寄せいただけると嬉しいです（1分ほどで完了します）:\n$rv" : '');
            break;
        case 'review':
            $rv = C2_REVIEW[$j['business'] ?? 'estreet'] ?? '';
            $subject = 'Thank you from ' . $brand . ' / ありがとうございました' . ($when !== '' ? " · $when" : '');
            $html = m_page(m_hero(['brand' => $brand, 'code' => $j['code'], 'eyebrow' => 'Thank you · ありがとうございました', 'title' => 'Thank you for choosing ' . $brand, 'sub' => $brand . 'をご利用いただきありがとうございました', 'day' => (string)$j['day'], 'time' => $j['time']])
                . c2_review_block($j, false, true) . m_end() . c2_foot($j), 'A small favour from ' . $brand);
            $text = "Thank you for choosing $brand / ご利用ありがとうございました\n\nIf you were happy with our work, would you take a moment to leave us a short Google review? It takes less than a minute, and it helps other people in Tokyo find a team they can trust.\nGoogleに短いレビューをお寄せいただけないでしょうか（1分ほどで完了します）:\n$rv\n\nIf anything was not right, please reply to this email first so we can put it right. / ご不満な点があれば、まずこのメールにご返信ください。";
            break;
        default: return 'Unknown email.';
    }
    if ($brand === 'eStreet!') $text .= "\n\nContact eStreet Support / サポートへ連絡: " . S2_PAGE;
    if (!c2_mail($to, $subject, $html, $text, $photos, $brand, w2_thread($j['code'], $to))) return 'The email could not be sent.';
    $j['cust_mail'][$kind] = date('c');
    if ($kind === 'team_assigned') $j['booking_comm']['assignment_notified'] = $assignmentKey;
    if ($kind === 'team_pending') $j['booking_comm']['pending_notified'] = $j['booking_comm']['assignment_notified'];
    j2_note($j, 'Customer emailed: ' . ['booked' => ($isNew ? 'payment receipt' : 'booking confirmation'), 'team_assigned'=>'partner assignment update', 'team_pending'=>'replacement staffing update', 'reminder' => 'day-before reminder', 'report' => 'photo report', 'review' => 'review request'][$kind] . ($isNew ? '' : " ($to)"));
    return '';
}

/** Like wo_mail, but the sender name is the brand, not "Work Orders". Test mode saves instead of sending. */
/** Same subject for every email about one booking, so the customer sees one conversation. */
function c2_subject(array $j, string $when): string { return "Your booking / ご予約: " . ($when !== '' ? "$when " : '') . "[{$j['code']}]"; }
function c2_mail(string $to, string $subject, string $html, string $text, array $photos, string $brand, string $thread = ''): bool {
    if (!empty(w2_cfg()['test_mode'])) {
        file_put_contents(w2_data('outbox/' . sprintf('%.6f', microtime(true)) . '-' . substr(md5($to . $subject), 0, 6) . '.html'), '<!-- To: ' . e($to) . ' | Subject: ' . e($subject) . ' | Photos: ' . count($photos) . ($thread !== '' ? ' | Thread: ' . e($thread) : '') . " -->\n" . $html);
        w2_log("TEST customer mail to $to: $subject");
        return true;
    }
    $cfg = wo_cfg();
    $b1 = 'c2_' . bin2hex(random_bytes(8)); $b2 = 'alt_' . bin2hex(random_bytes(8));
    $msg = "--$b1\r\nContent-Type: multipart/alternative; boundary=\"$b2\"\r\n\r\n"
        . "--$b2\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
        . "--$b2\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b2--\r\n";
    foreach ($photos as $i => [$fn, $data]) $msg .= "--$b1\r\nContent-Type: image/jpeg; name=\"$fn\"\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <photo$i@estreet>\r\nContent-Disposition: inline; filename=\"$fn\"\r\n\r\n" . chunk_split(base64_encode($data));
    $msg .= "--$b1--\r\n";
    $name = '=?UTF-8?B?' . base64_encode($brand) . '?=';
    $headers = "From: $name <{$cfg['from']}>\r\nReply-To: {$cfg['reply_to']}\r\nMIME-Version: 1.0\r\nContent-Type: multipart/related; type=\"multipart/alternative\"; boundary=\"$b1\"" . w2_thread_headers($thread);
    $ok = mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $msg, $headers, '-f' . $cfg['from']);
    if (!$ok) w2_log("customer mail failed to $to: $subject");
    return $ok;
}

/** Day-before reminders: run once a day (cron). Returns how many were sent. */
function c2_remind_all(): array {
    $tomorrow = w2_now()->modify('+1 day')->format('Y-m-d'); $out = [];
    foreach (j2_list() as $j) {
        if ($j['day'] !== $tomorrow || !in_array($j['status'], ['open', 'assigned', 'in_progress'], true) || c2_sent($j, 'reminder') || !c2_email_ok((string)($j['cust_email'] ?? ''))) continue;
        if (function_exists('bc_is_new') && bc_is_new($j) && empty($j['assigned'])) continue;
        $r = c2_send($j['code'], 'reminder'); $out[] = $j['code'] . ($r === '' ? ' sent' : " skipped: $r");
    }
    return $out;
}
