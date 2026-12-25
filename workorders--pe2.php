<?php
/**
 * Admin "Edit profile" for a partner: contact details, trading name, station, and bank account.
 * A bank account typed here by the admin is used straight away (no approval step needed),
 * and replaces any details the partner sent that were waiting.
 */
declare(strict_types=1);

function pe_page(string $u, string $em): string {
    $p = p2_get($em); if (!$p) return ui_card('users', 'Partner not found', '', '<p class="muted">No partner with that email.</p>');
    $v = fn($k) => e((string)($p[$k] ?? ''));
    $b = bank_open($p['bank'] ?? null) ?: [];
    $bv = fn($k) => e((string)($b[$k] ?? ''));
    $bt = ''; foreach (BANK_TYPES as $k => $l) $bt .= '<option value="' . e($k) . '"' . (($b['type'] ?? '普通') === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    $kind = ($p['kind'] ?? '') === 'sole' ? 'sole' : 'corp';
    $contact = '<form method="post" autocomplete="off">' . hid(['act' => 'pe_save', 'email' => $em])
        . '<div class="grid">'
        . '<div><div class="muted">Name shown in Ops</div><input type="text" name="name" value="' . $v('name') . '" required></div>'
        . '<div><div class="muted">Trading name · 屋号 / company name</div><input type="text" name="company" value="' . $v('company') . '"></div>'
        . '<div><div class="muted">Contact person</div><input type="text" name="contact" value="' . $v('contact') . '"></div>'
        . '<div><div class="muted">Phone</div><input type="text" name="phone" value="' . $v('phone') . '"></div>'
        . '<div><div class="muted">Company or sole trader</div><select name="kind"><option value="corp"' . ($kind === 'corp' ? ' selected' : '') . '>Company · 法人</option><option value="sole"' . ($kind === 'sole' ? ' selected' : '') . '>Sole trader · 個人事業主</option></select></div>'
        . '<div><div class="muted">Invoice number (T + 13 digits)</div><input type="text" name="invoice_no" value="' . $v('invoice_no') . '" placeholder="T1234567890123"></div>'
        . '<div><div class="muted">Sign-in and work-order email</div><input type="email" name="login_email" value="' . $v('login_email') . '" placeholder="name@example.com"></div>'
        . '<div><div class="muted">Nearest station · 最寄駅</div><input type="text" name="station" value="' . $v('station') . '"></div>'
        . '<div><div class="muted">Longest trip in minutes</div><input type="number" name="range_min" min="0" max="300" value="' . $v('range_min') . '"></div>'
        . '</div><div class="muted">Stations or areas they can reach on short notice</div><input type="text" name="rush" value="' . $v('rush') . '">'
        . '<button class="k">Save profile</button></form>';
    $now = $b ? '<p class="muted" style="margin:0 0 8px">Now on file: <b>' . e(bank_mask($b)) . '</b></p>' : '<p class="muted" style="margin:0 0 8px">No bank account on file yet.</p>';
    $bank = $now . '<form method="post" autocomplete="off">' . hid(['act' => 'pe_bank', 'email' => $em])
        . '<div class="grid">'
        . '<div><div class="muted">Bank · 銀行名</div><input type="text" name="bank" value="' . $bv('bank') . '" placeholder="例 ゆうちょ銀行" required></div>'
        . '<div><div class="muted">Branch · 支店名 or 支店番号</div><input type="text" name="branch" value="' . $bv('branch') . '" required></div>'
        . '<div><div class="muted">Type · 種別</div><select name="type">' . $bt . '</select></div>'
        . '<div><div class="muted">Account number · 口座番号</div><input type="text" name="number" inputmode="numeric" value="' . $bv('number') . '" required></div>'
        . '</div><div class="muted">Account holder in katakana · 口座名義</div><input type="text" name="holder" value="' . $bv('holder') . '" required>'
        . '<button class="k">Save bank account</button></form>'
        . '<p class="muted">Used straight away for payouts. Only you can see the full number; partners see it masked.</p>';
    return ph3('Team', 'Edit profile · ' . (string)($p['name'] ?? $em), $em, '<a class="b w sm" href="' . e($u . '&tab=partners') . '">Back to partners</a>')
        . ui_card('users', 'Details', '', $contact, 'c-blue')
        . (function_exists('rc_admin_card') ? rc_admin_card($u, $em, $p) : '')
        . ui_card('bank', 'Bank account', '振込先口座', $bank, 'c-green');
}

function pe_admin_act(string $act): ?string {
    if ($act === 'rc_admin' && function_exists('rc_admin_act')) return rc_admin_act();
    if ($act !== 'pe_save' && $act !== 'pe_bank') return null;
    $em = strtolower(trim((string)($_POST['email'] ?? '')));
    $p = p2_get($em); if (!$p) return 'Partner not found.';
    $s = fn($k, $max = 120) => trim(mb_substr(str_replace(["\r", "\0"], '', (string)($_POST[$k] ?? '')), 0, $max));
    if ($act === 'pe_save') {
        $inv = strtoupper(preg_replace('/\s+/', '', mb_convert_kana($s('invoice_no', 20), 'an')));
        if ($inv !== '' && !preg_match('/^T\d{13}$/', $inv)) return 'The invoice number should look like T1234567890123. Nothing saved.';
        $name = $s('name', 80); if ($name === '') return 'The name cannot be empty. Nothing saved.';
        $le = strtolower($s('login_email', 120));
        if ($le !== '') {
            if (!filter_var($le, FILTER_VALIDATE_EMAIL)) return 'That sign-in email does not look right. Nothing saved.';
            $other = p2_by_login($le); if ($other !== null && $other !== $em) return 'That email already belongs to another partner. Nothing saved.';
        }
        p2_update($em, function (&$x) use ($s, $inv, $name, $le) {
            if ($le !== '') $x['login_email'] = $le; else unset($x['login_email']);
            $x['name'] = $name; $x['company'] = $s('company'); $x['contact'] = $s('contact', 80); $x['phone'] = $s('phone', 40);
            $x['kind'] = ($_POST['kind'] ?? '') === 'sole' ? 'sole' : 'corp'; $x['invoice_no'] = $inv;
            $x['station'] = $s('station', 60); $x['range_min'] = max(0, min(300, (int)($_POST['range_min'] ?? 0))); $x['rush'] = $s('rush', 300);
        });
        return 'Profile saved for ' . $name . '.';
    }
    $b = ['bank' => $s('bank', 60), 'branch' => $s('branch', 60), 'type' => (string)($_POST['type'] ?? ''), 'number' => preg_replace('/\D/', '', mb_convert_kana($s('number', 20), 'n')), 'holder' => $s('holder', 80)];
    if ($b['bank'] === '' || $b['branch'] === '' || !isset(BANK_TYPES[$b['type']])) return 'Please fill in the bank, the branch and the type. Nothing saved.';
    if (!preg_match('/^\d{6,8}$/', $b['number'])) return 'The account number should be 6 to 8 digits. Nothing saved.';
    if (!preg_match('/^[ァ-ヶー・\s　（）()．.]+$/u', $b['holder'])) return 'The account holder must be in katakana. Nothing saved.';
    p2_update($em, function (&$x) use ($b) { $x['bank'] = bank_seal($b); $x['bank_at'] = date('c'); unset($x['bank_pending'], $x['bank_pending_at']); });
    return 'Bank account saved for ' . p2_name($em) . ': ' . bank_mask($b);
}
