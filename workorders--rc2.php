<?php
/**
 * eStreet! Ops: residence status and card tracking for partners who are sole traders (Dec 2026).
 *  - Sole traders choose their residence status, enter the card number and end date, and upload the card.
 *  - Statuses that cannot do independent work are refused at the application. Some need a manual look.
 *  - An expired card pauses offers and blocks approval (onboarding stays incomplete) until a new one is uploaded.
 *  - Reminders go out 60 days before and on the day the card ends. Admin can mark "renewal filed" (特例期間).
 * Status groups follow the Immigration Services Agency's table of residence statuses:
 *   no work limits (永住者, 日本人の配偶者等, 永住者の配偶者等, 定住者, 特別永住者) = ok;
 *   work depends on the activity or designation (経営・管理, 高度専門職, 特定活動) = review;
 *   work visas limited to one activity, students, dependants, trainees, visitors = refused.
 * Card photos live in the partner's private folder, the card number is stored encrypted.
 */
declare(strict_types=1);

const RC_SOON_DAYS = 60;
/** Partners already working with us before this feature get until this day to add their card. */
const RC_GRACE_UNTIL = '2027-01-15';
const RC_STATUS = [
    'jp'         => ['I am a Japanese national (no residence card)', '日本国籍（在留カードなし）', 'ok'],
    'permanent'  => ['Permanent resident', '永住者', 'ok'],
    'spouse_jp'  => ['Spouse or child of a Japanese national', '日本人の配偶者等', 'ok'],
    'spouse_pr'  => ['Spouse or child of a permanent resident', '永住者の配偶者等', 'ok'],
    'long_term'  => ['Long-term resident', '定住者', 'ok'],
    'special_pr' => ['Special permanent resident (certificate)', '特別永住者（特別永住者証明書）', 'ok'],
    'biz_mgr'    => ['Business Manager', '経営・管理', 'review'],
    'hsp'        => ['Highly Skilled Professional', '高度専門職', 'review'],
    'designated' => ['Designated Activities', '特定活動', 'review'],
    'work'       => ['Work visa (e.g. Engineer/Specialist in Humanities/International Services, Skilled Labor, Instructor)', '就労ビザ（技術・人文知識・国際業務、技能、教育など）', 'no'],
    'ssw'        => ['Specified Skilled Worker or Technical Intern', '特定技能・技能実習', 'no'],
    'student'    => ['Student', '留学', 'no'],
    'dependent'  => ['Dependent', '家族滞在', 'no'],
    'visit'      => ['Temporary visitor, trainee or cultural activities', '短期滞在・研修・文化活動', 'no'],
    'other'      => ['Other or none', 'その他・なし', 'no'],
];
function rc_class(string $s): string { return RC_STATUS[$s][2] ?? ''; }
function rc_label(string $s): string { return isset(RC_STATUS[$s]) ? RC_STATUS[$s][0] . ' · ' . RC_STATUS[$s][1] : '-'; }

function rc_no_open(array $prof): string { $b = !empty($prof['rc_no']) ? bank_open((string)$prof['rc_no']) : null; return (string)($b['n'] ?? ''); }
function rc_no_mask(array $prof): string { $n = rc_no_open($prof); return $n === '' ? '' : '****' . substr($n, -4); }

/** na, none, rejected, review, expired, renewing, soon or ok. $partner needs a 'profile'. */
function rc_state(array $partner): string {
    $prof = $partner['profile'] ?? null;
    if (!$prof || ($prof['kind'] ?? '') !== 'sole') return 'na';
    $st = (string)($prof['rc_status'] ?? '');
    if ($st === 'jp') return 'na';
    if ($st === '') return 'none';
    $cl = rc_class($st);
    if ($cl === 'no' || $cl === '') return 'rejected';
    if ($cl === 'review' && empty($prof['rc_review_ok'])) return 'review';
    $x = (string)($prof['rc_expiry'] ?? '');
    if ($x === '' || empty($prof['rc_front']) || empty($prof['rc_no'])) return 'none';
    $today = w2_now()->format('Y-m-d');
    if ($x < $today) return (($prof['rc_renew_until'] ?? '') >= $today) ? 'renewing' : 'expired';
    return $x <= (clone w2_now())->modify('+' . RC_SOON_DAYS . ' days')->format('Y-m-d') ? 'soon' : 'ok';
}
/** Whether a partner who joined before this feature is still inside the grace period. */
function rc_in_grace(array $partner): bool {
    $prof = $partner['profile'] ?? [];
    return ($partner['status'] ?? '') !== 'applied' && !empty($partner['active']) && (string)($prof['rc_status'] ?? '') === '' && w2_now()->format('Y-m-d') <= RC_GRACE_UNTIL;
}
/** Reason offers are paused, or ''. Used when matching jobs. */
function rc_block(array $partner): string {
    $s = rc_state($partner);
    return match ($s) {
        'expired' => 'residence card expired',
        'none' => rc_in_grace($partner) ? '' : 'no residence card on file',
        'rejected' => 'residence status not eligible',
        'review' => 'residence status being checked',
        default => '',
    };
}
/** Message if an application cannot be approved yet, or ''. */
function rc_approve_block(array $partner): string {
    $s = rc_state($partner);
    return match ($s) {
        'none' => 'Onboarding is not complete: residence card details or photo are missing.',
        'expired' => 'Onboarding is not complete: the residence card has expired.',
        'rejected' => 'This residence status cannot work as an independent contractor. Decline the application.',
        'review' => 'Check their residence card (就労制限の有無) first, then tick "Status checked" under Edit profile.',
        default => '',
    };
}

/* ---------- form ---------- */
function rc_form(array $p, bool $full): string {
    $v = fn($k) => e((string)($p[$k] ?? ''));
    $opts = '<option value="">Choose · 選択してください</option>';
    foreach (RC_STATUS as $k => [$en, $ja]) $opts .= '<option value="' . $k . '"' . (($p['rc_status'] ?? '') === $k ? ' selected' : '') . '>' . e("$en · $ja") . '</option>';
    $front = !empty($p['rc_front']); $back = !empty($p['rc_back']); $mask = rc_no_mask($p);
    $show = $full || (($p['kind'] ?? '') === 'sole');
    $h = '<div data-rc="1"' . ($show ? '' : ' style="display:none"') . '><h3 class="sec">Residence status and card · 在留資格と在留カード</h3>'
        . '<div class="callout t-amber" style="margin:6px 0"><div>Sole traders must be allowed to work independently in Japan. We check your residence status and keep your card end date, and we pause offers if the card expires until you upload the new one. Only the eStreet admin team can see your card. · 個人事業主の方は、日本で独立して就労できる在留資格が必要です。在留資格と在留カードの満了日を確認し、期限が切れた場合は新しいカードをアップロードいただくまで案件のご案内を停止します。カードは当社の管理者のみが閲覧できます。</div></div>'
        . '<div class="muted">Residence status · 在留資格</div><select name="rc_status">' . $opts . '</select>'
        . '<div data-rc-card' . (($p['rc_status'] ?? '') === 'jp' ? ' style="display:none"' : '') . '><div class="grid">'
        . '<div><div class="muted">Residence card number · 在留カード番号</div><input type="text" name="rc_no" autocomplete="off" placeholder="' . ($mask !== '' ? 'On file ' . e($mask) . ' (leave blank to keep)' : 'AB12345678CD') . '"></div>'
        . '<div><div class="muted">Card ends on · 在留期間の満了日</div><input type="date" name="rc_expiry" value="' . $v('rc_expiry') . '"></div></div>'
        . '<div class="muted">Card, front (photo or PDF) · 在留カード表面' . ($front ? ' <b style="color:#059669">· on file · 提出済み</b>' : '') . '</div><input type="file" name="rc_front" accept="image/*,application/pdf">' . ($front ? '<input type="hidden" name="rc_front_prev" value="' . e($p['rc_front']) . '">' : '')
        . '<div class="muted">Card, back if it has writing (photo or PDF) · 在留カード裏面（記載がある場合）' . ($back ? ' <b style="color:#059669">· on file · 提出済み</b>' : '') . '</div><input type="file" name="rc_back" accept="image/*,application/pdf">' . ($back ? '<input type="hidden" name="rc_back_prev" value="' . e($p['rc_back']) . '">' : '')
        . '</div></div>'
        . '<script>(function(){var s=document.currentScript,f=s.closest("form");if(!f)return;var b=f.querySelector("[data-rc]");function u(){var k=f.querySelector("input[name=kind]:checked");if(k)b.style.display=k.value==="sole"?"":"none";var st=f.querySelector("select[name=rc_status]"),c=f.querySelector("[data-rc-card]");if(st&&c)c.style.display=st.value==="jp"?"none":""}f.addEventListener("change",u);u()})();</script>';
    return $h;
}
function rc_save($f, string $em, string $side) {
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name']) || (int)$f['size'] > 10000000) return null;
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string)$f['tmp_name']) ?: '';
    $dir = pf_photo_dir($em); $name = 'rc-' . $side . '-' . date('Ymd-His');
    if ($mime === 'application/pdf') return move_uploaded_file((string)$f['tmp_name'], "$dir/$name.pdf") ? "$name.pdf" : null;
    return img_store((string)$f['tmp_name'], "$dir/$name.jpg") ? "$name.jpg" : null;
}
/**
 * Reads the residence fields from this request into $prof and adds errors. Returns true when the status itself is refused.
 * $kind is the partner's business type ('sole' or 'corp'); $old is the profile already on file (admin marks are kept).
 */
function rc_from_request(string $em, array &$prof, array &$errs, string $kind, array $old = []): bool {
    $keep = ['rc_review_ok', 'rc_renew_until', 'rc_verified'];
    foreach ($keep as $k) if (isset($old[$k])) $prof[$k] = $old[$k];
    if ($kind !== 'sole') { foreach (['rc_status', 'rc_expiry', 'rc_no', 'rc_front', 'rc_back'] as $k) unset($prof[$k]); return false; }
    $st = (string)($_POST['rc_status'] ?? ($old['rc_status'] ?? ''));
    if (!isset(RC_STATUS[$st])) { $errs[] = 'Please choose your residence status. · 在留資格を選択してください。'; $prof['rc_status'] = ''; return false; }
    $prof['rc_status'] = $st;
    if (rc_class($st) === 'no') {
        $errs[] = 'Sorry, we cannot take an application under this residence status. Independent contract work is not allowed with it. If your status has changed, or this is a mistake, please email hello@estreet.jp. · 恐れ入りますが、ご選択の在留資格では個人事業主として業務委託をお受けできないため、お申し込みをお受けできません。在留資格が変わった場合や誤りがある場合は、hello@estreet.jp までご連絡ください。';
        return true;
    }
    if ($st === 'jp') { foreach (['rc_expiry', 'rc_no', 'rc_front', 'rc_back'] as $k) unset($prof[$k]); return false; }
    $ok = filter_var($em, FILTER_VALIDATE_EMAIL) !== false;
    $prof['rc_expiry'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['rc_expiry'] ?? '')) ? (string)$_POST['rc_expiry'] : (string)($old['rc_expiry'] ?? '');
    $n = strtoupper(preg_replace('/[\s\-]/', '', mb_convert_kana((string)($_POST['rc_no'] ?? ''), 'a')));
    if ($n !== '') { if (preg_match('/^[A-Z0-9]{10,14}$/', $n)) $prof['rc_no'] = bank_seal(['n' => $n]); else { $errs[] = 'The card number looks wrong. It is 2 letters, 8 digits and 2 letters. · 在留カード番号の形式が正しくありません（英字2・数字8・英字2）。'; $prof['rc_no'] = (string)($old['rc_no'] ?? ''); } }
    else $prof['rc_no'] = (string)($old['rc_no'] ?? '');
    foreach (['front', 'back'] as $side) {
        $c = $ok ? rc_save($_FILES['rc_' . $side] ?? null, $em, $side) : '';
        if ($c === null) { $errs[] = 'The card file could not be read. Please send a photo or a PDF under 10 MB. · 在留カードを読み込めませんでした。10MB以下の写真またはPDFを送ってください。'; $c = ''; }
        $prev = (string)($_POST['rc_' . $side . '_prev'] ?? ($old['rc_' . $side] ?? ''));
        if ($c === '' && $ok && preg_match('/^rc-(front|back)-[\d-]+\.(pdf|jpg)$/', $prev) && is_file(pf_photo_dir($em) . '/' . $prev)) $c = $prev;
        $prof['rc_' . $side] = $c;
    }
    if ($prof['rc_expiry'] === '') $errs[] = 'The date your residence card ends. · 在留カードの満了日を入力してください。';
    elseif ($prof['rc_expiry'] < w2_now()->format('Y-m-d') && ($prof['rc_renew_until'] ?? '') < w2_now()->format('Y-m-d')) $errs[] = 'Your residence card has expired. Please upload your new card. · 在留カードの期限が切れています。新しいカードをアップロードしてください。';
    if ($prof['rc_no'] === '') $errs[] = 'Your residence card number. · 在留カード番号を入力してください。';
    if (empty($prof['rc_front'])) $errs[] = 'A photo or PDF of the front of your residence card. · 在留カード表面の写真またはPDFを添付してください。';
    return false;
}

/* ---------- views ---------- */
function rc_chip(array $p): string {
    $s = rc_state($p); if ($s === 'na' || $s === 'ok') return '';
    $d = e((string)($p['profile']['rc_expiry'] ?? ''));
    [$t, $txt] = match ($s) {
        'soon' => ['amber', "Card ends $d"], 'renewing' => ['amber', 'Card renewal filed'], 'expired' => ['red', 'Card expired: offers paused'],
        'review' => ['amber', 'Residence status to check'], 'rejected' => ['red', 'Status not eligible'],
        default => rc_in_grace($p) ? ['amber', 'Card needed by ' . RC_GRACE_UNTIL] : ['red', 'No residence card: offers paused'],
    };
    return ' <span class="chip t-' . $t . '">' . e($txt) . '</span>';
}
/** Line for the admin application summary. */
function rc_summary(array $p, string $photoUrl): string {
    $prof = $p['profile'] ?? []; if (($prof['kind'] ?? '') !== 'sole') return '<b>Residence card:</b> not needed (company)';
    $st = (string)($prof['rc_status'] ?? ''); $s = rc_state($p);
    $col = in_array($s, ['ok', 'na'], true) ? '#059669' : ($s === 'soon' || $s === 'renewing' || $s === 'review' ? '#B45309' : '#B91C1C');
    $l = '<b>Residence:</b> <span style="color:' . $col . '">' . e($st !== '' ? rc_label($st) : 'not given') . (!empty($prof['rc_expiry']) ? ', ends ' . e($prof['rc_expiry']) : '') . ($s === 'expired' ? ' (EXPIRED)' : '') . '</span>';
    foreach (['rc_front' => 'front', 'rc_back' => 'back'] as $k => $lab) if (!empty($prof[$k]) && $photoUrl !== '') $l .= ' · <a href="' . e($photoUrl . rawurlencode($prof[$k])) . '" target="_blank">card ' . $lab . '</a>';
    return $l;
}
function rc_banner(array $P): string {
    $s = rc_state($P); if (in_array($s, ['na', 'ok', 'rejected'], true)) return '';
    $d = e((string)($P['profile']['rc_expiry'] ?? ''));
    $msg = match ($s) {
        'expired' => ["Your residence card ended on $d. Offers are paused until you upload your new card.", "在留カードの期限（{$d}）が切れています。新しいカードをアップロードいただくまで案件のご案内を停止します。", '#B91C1C'],
        'soon' => ["Your residence card ends on $d. Please upload the new card when you receive it, or offers will pause.", "在留カードの満了日は {$d} です。新しいカードを受け取ったらアップロードしてください。期限が切れると案件のご案内が止まります。", '#F59E0B'],
        'renewing' => ["You told us you have applied to renew your residence card. Please upload the new card as soon as you get it.", '在留期間の更新を申請中とのことです。新しいカードを受け取り次第アップロードしてください。', '#F59E0B'],
        'review' => ['We are checking your residence status. We will be in touch.', '在留資格を確認中です。確認でき次第ご連絡します。', '#F59E0B'],
        default => rc_in_grace($P)
            ? ['Please add your residence status and card in the Me tab by ' . RC_GRACE_UNTIL . ', or offers will pause.', '「登録情報」タブで、' . RC_GRACE_UNTIL . ' までに在留資格と在留カードを登録してください。登録がない場合、案件のご案内が止まります。', '#F59E0B']
            : ['Offers are paused. Please add your residence status and card in the Me tab.', '案件のご案内を停止しています。「登録情報」タブで在留資格と在留カードを登録してください。', '#B91C1C'],
    };
    return '<div class="card p" style="border:2px solid ' . $msg[2] . '"><b>Residence card · 在留カード</b><p style="margin:6px 0">' . e($msg[0]) . '<br><span class="muted">' . e($msg[1]) . '</span></p><a class="b k" href="' . e(w2_cfg()['portal_url'] . '?tab=profile') . '">Open · 開く</a></div>';
}
/** Daily: remind 60 days before and on expiry; tell Jake once per state. */
function rc_watch(): void {
    foreach (p2_all() as $em => $p) {
        $s = rc_state($p); if ($s !== 'soon' && $s !== 'expired') continue;
        $prof = $p['profile']; $key = $prof['rc_expiry'] . '|' . $s; if (($p['rc_alerted'] ?? '') === $key) continue;
        p2_update($em, function (&$x) use ($key) { $x['rc_alerted'] = $key; });
        $soon = $s === 'soon'; $d = e($prof['rc_expiry']);
        $html = m_simple($soon ? 'Your residence card ends soon · 在留カードの満了が近づいています' : 'Your residence card has ended · 在留カードの期限が切れました',
            ($soon ? "Your residence card on file ends on <b>$d</b>. Please upload your new card in the partner app (Me tab) once you have it. If it ends before then, offers pause."
                   : "Your residence card on file ended on <b>$d</b>. We cannot offer you new projects until you upload your new card in the partner app (Me tab). If you have applied to renew, please tell us and send the receipt.")
            . '<br><br><span style="color:#64748B">' . ($soon ? "ご登録の在留カードの満了日は <b>$d</b> です。新しいカードを受け取り次第、パートナーアプリ（登録情報）からアップロードしてください。それまでに期限が切れると、案件のご案内が止まります。"
                   : "ご登録の在留カードの期限（<b>$d</b>）が切れました。新しいカードをパートナーアプリ（登録情報）からアップロードいただくまで、新しい案件をご案内できません。更新を申請中の場合は、受付票とあわせてご連絡ください。") . '</span><br><br>' . m_btn(w2_cfg()['portal_url'] . '?tab=profile', 'Open the partner app · アプリを開く &#8594;', 'green'));
        w2_mail($em, $soon ? 'Residence card ends soon / 在留カードの満了が近づいています' : 'Residence card ended: offers paused / 在留カードの期限切れ', $html, ($soon ? "Your residence card ends on {$prof['rc_expiry']}. " : "Your residence card ended on {$prof['rc_expiry']}. Offers are paused. ") . 'Upload the new card: ' . w2_cfg()['portal_url'] . '?tab=profile', [], '', 'eStreet! Partners');
        w2_alert(($soon ? 'Residence card ends soon: ' : 'Residence card expired: ') . p2_name($em), p2_name($em) . "'s residence card " . ($soon ? 'ends on ' : 'ended on ') . $prof['rc_expiry'] . '.' . ($soon ? '' : ' They get no new offers until they upload a new card.') . ' They were emailed.');
    }
}

/* ---------- admin: card on the Edit profile page ---------- */
function rc_admin_card(string $u, string $em, array $p): string {
    $prof = $p['profile'] ?? []; $kind = ($prof['kind'] ?? '') === 'sole';
    if (!$kind) return ui_card('shield', 'Residence card', '在留カード', '<p class="muted">Not needed for companies. If this partner is a sole trader, set that under Details first.</p>');
    $s = rc_state($p); $st = (string)($prof['rc_status'] ?? '');
    $opts = '<option value="">Not set</option>'; foreach (RC_STATUS as $k => [$en, $ja]) $opts .= '<option value="' . $k . '"' . ($st === $k ? ' selected' : '') . '>' . e("$en · $ja") . '</option>';
    $base = $u . '&apimg=' . rawurlencode($em) . '&f='; $links = '';
    foreach (['rc_front' => 'Front', 'rc_back' => 'Back'] as $k => $lab) if (!empty($prof[$k])) $links .= '<a class="b w sm" href="' . e($base . rawurlencode($prof[$k])) . '" target="_blank">' . $lab . '</a> ';
    $no = rc_no_open($prof);
    $info = '<p style="margin:0 0 8px">State: <b>' . e($s) . '</b>' . rc_chip($p) . '<br>Status: <b>' . e($st !== '' ? rc_label($st) : 'not given') . '</b><br>Card ends: <b>' . e((string)($prof['rc_expiry'] ?? '-')) . '</b> · Card number: <b>' . e($no !== '' ? $no : '-') . '</b></p>'
        . ($links !== '' ? '<p style="margin:0 0 8px">' . $links . '</p>' : '<p class="muted">No card photo yet.</p>')
        . '<p class="muted" style="margin:0 0 10px">Check the number and end date on the Immigration Services Agency lookup (在留カード等番号失効情報照会): <a href="https://lapse-immi.moj.go.jp/html/top.html" target="_blank" rel="noopener">lapse-immi.moj.go.jp</a>. It only works from inside Japan. Check the back or the 就労制限の有無 line for 経営・管理, 高度専門職 or 特定活動.</p>';
    $f = '<form method="post">' . hid(['act' => 'rc_admin', 'email' => $em]) . '<div class="grid">'
        . '<div><div class="muted">Residence status</div><select name="rc_status">' . $opts . '</select></div>'
        . '<div><div class="muted">Card ends on</div><input type="date" name="rc_expiry" value="' . e((string)($prof['rc_expiry'] ?? '')) . '"></div>'
        . '<div><div class="muted">Renewal filed: allow work until (max 2 months after the end date)</div><input type="date" name="rc_renew_until" value="' . e((string)($prof['rc_renew_until'] ?? '')) . '"></div></div>'
        . '<label class="pfc"><input type="checkbox" name="rc_review_ok" value="1"' . (!empty($prof['rc_review_ok']) ? ' checked' : '') . '> Status checked: this status may work as an independent contractor</label><br>'
        . '<label class="pfc"><input type="checkbox" name="rc_verified" value="1"' . (!empty($prof['rc_verified']) ? ' checked' : '') . '> Number checked on the ISA lookup</label><br>'
        . '<button class="k">Save residence card</button></form>';
    return ui_card('shield', 'Residence card', '在留カード', $info . $f, in_array($s, ['ok', 'na'], true) ? 'c-green' : 'c-amber');
}
function rc_admin_act(): ?string {
    $em = strtolower((string)($_POST['email'] ?? '')); if (!p2_get($em)) return 'Partner not found.';
    $st = (string)($_POST['rc_status'] ?? ''); $x = (string)($_POST['rc_expiry'] ?? ''); $rn = (string)($_POST['rc_renew_until'] ?? '');
    p2_update($em, function (&$p) use ($st, $x, $rn) {
        $pr = $p['profile'] ?? []; if (($pr['kind'] ?? '') !== 'sole') return;
        $pr['rc_status'] = isset(RC_STATUS[$st]) ? $st : '';
        $pr['rc_expiry'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $x) ? $x : '';
        $pr['rc_renew_until'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rn) ? $rn : '';
        $pr['rc_review_ok'] = !empty($_POST['rc_review_ok']); $pr['rc_verified'] = !empty($_POST['rc_verified']);
        $p['profile'] = $pr; unset($p['rc_alerted']);
    });
    return 'Residence card saved.';
}
