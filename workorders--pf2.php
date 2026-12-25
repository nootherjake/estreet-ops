<?php
/**
 * Partner profiles: areas, rates, notice, insurance, portfolio.
 *  - New companies apply at /partners/apply/ and wait in the admin Partners tab until approved.
 *  - Approved partners can update their rates and areas in the portal (Me tab).
 *  - Offers only go to partners whose area, notice, days and rate fit the job (j2_to_offer).
 * Partners without a profile (the original team) always fit.
 */

const PF_TRADES = ['ai' => ['AI & Digital Transformation (DX)', 'AI・DX推進'], 'it' => ['IT, Information Security, Engineering & Professional Services', 'IT・情報セキュリティ・エンジニアリング・専門サービス'], 'wh' => ['Supply chain and logistics', 'サプライチェーン・物流'], 'clean' => ['Property and facilities: cleaning', '不動産・施設：清掃']];
const PF_AI = ['ready' => ['AI readiness assessment', 'AI活用診断'], 'auto' => ['Workflow automation', '業務自動化'], 'gov' => ['AI governance', 'AIガバナンス'], 'aeo' => ['AI search visibility', 'AI検索対策'], 'dev' => ['AI and software development', 'AI・ソフトウェア開発'], 'data' => ['Data and analytics', 'データ分析'], 'web' => ['Web platforms', 'Web基盤'], 'pm' => ['DX project management', 'DXプロジェクト管理']];
/** Which trade a job's project type needs. OT (other) goes only to partners without a profile (your core team). */
const PF_ENG = ['job' => ['Single projects', '単発案件', 'One-off or recurring projects on set dates', '日時指定の単発・定期案件'], 'proj' => ['Fixed-term projects', '期間契約プロジェクト', 'Weeks to months, on a defined scope', '数週間〜数か月、範囲を定めた案件'], 'ret' => ['Monthly retainer', '月額契約（リテイナー）', 'Ongoing monthly advisory or support', '継続的な月額の顧問・支援']];
const PF_TYPE_TRADE = ['AI' => 'ai', 'CL' => 'clean', 'WH' => 'wh', 'LG' => 'wh', 'IT' => 'it'];
const PF_WH = ['pick' => ['Picking and packing', 'ピッキング・梱包'], 'qc' => ['Inspection / QC', '検品'], 'load' => ['Loading and unloading', '積み下ろし'], 'deliver' => ['Delivery', '配送'], 'move' => ['Moving', '引越し'], 'staff' => ['Staffing (send workers)', '人材手配']];
const PF_VEH = ['van' => ['Light van', '軽バン'], 't1' => ['1-1.5t truck', '1〜1.5tトラック'], 't2' => ['2t truck', '2tトラック'], 't4' => ['4t truck or larger', '4t以上']];
const PF_IT = ['pentest' => ['Penetration testing', 'ペネトレーションテスト'], 'vuln' => ['Vulnerability assessment', '脆弱性診断'], 'isms' => ['ISMS / ISO 27001', 'ISMS・ISO 27001'], 'pmark' => ['Privacy Mark (Pマーク)', 'Pマーク'],
    'grc' => ['GRC, policy and audit', 'GRC・規程・監査'], 'soc' => ['SOC / incident response', 'SOC・インシデント対応'], 'cloud' => ['Cloud security', 'クラウドセキュリティ'], 'net' => ['Network and infrastructure', 'ネットワーク・インフラ'],
    'tic' => ['Inspection, testing and certification', '検査・試験・認証'], 'eng' => ['Technical engineering services', '技術エンジニアリングサービス'], 'prof' => ['Consulting and professional services', 'コンサルティング・専門サービス']];
const PF_AREAS = ['東京都' => 'Tokyo', '神奈川県' => 'Kanagawa', '埼玉県' => 'Saitama', '千葉県' => 'Chiba', '茨城県' => 'Ibaraki', '栃木県' => 'Tochigi', '群馬県' => 'Gunma', 'その他' => 'Other parts of Japan, on request'];
/** Prefectures outside Kanto. A project in any of them needs a partner who ticked "Other parts of Japan" (or works remotely). */
const PF_PREF_OTHER = ['北海道' => 'Hokkaido', '青森' => 'Aomori', '岩手' => 'Iwate', '宮城' => 'Miyagi', '秋田' => 'Akita', '山形' => 'Yamagata', '福島' => 'Fukushima', '新潟' => 'Niigata', '富山' => 'Toyama', '石川' => 'Ishikawa', '福井' => 'Fukui', '山梨' => 'Yamanashi', '長野' => 'Nagano', '岐阜' => 'Gifu', '静岡' => 'Shizuoka', '愛知' => 'Aichi', '三重' => 'Mie', '滋賀' => 'Shiga', '京都' => 'Kyoto', '大阪' => 'Osaka', '兵庫' => 'Hyogo', '奈良' => 'Nara', '和歌山' => 'Wakayama', '鳥取' => 'Tottori', '島根' => 'Shimane', '岡山' => 'Okayama', '広島' => 'Hiroshima', '山口' => 'Yamaguchi', '徳島' => 'Tokushima', '香川' => 'Kagawa', '愛媛' => 'Ehime', '高知' => 'Kochi', '福岡' => 'Fukuoka', '佐賀' => 'Saga', '長崎' => 'Nagasaki', '熊本' => 'Kumamoto', '大分' => 'Oita', '宮崎' => 'Miyazaki', '鹿児島' => 'Kagoshima', '沖縄' => 'Okinawa'];
const PF_SIZES = ['1R' => '1R / 1K', '1LDK' => '1DK / 1LDK', '2LDK' => '2DK / 2LDK', '3LDK' => '3DK / 3LDK', '4LDK' => '4LDK +'];
// key => [en, ja, priced by layout?]
const PF_SVC = [
    'std'     => ['Standard cleaning', '通常清掃', true],
    'deep'    => ['Deep cleaning', '徹底清掃', true],
    'move'    => ['Move-out / vacant unit', '退去・空室クリーニング', true],
    'minpaku' => ['Minpaku / hotel turnover', '民泊・ホテル清掃', true],
    'water'   => ['Water areas set (kitchen, bath, toilet, sink)', '水回りセット（キッチン・浴室・トイレ・洗面）', false],
    'office'  => ['Office or shop, per person per hour', 'オフィス・店舗（1名1時間あたり）', false],
];
const PF_EXTRA = [
    'ac' => ['Air conditioners', 'エアコンクリーニング'], 'hood' => ['Range hood', 'レンジフード'], 'pressure' => ['Pressure washing', '高圧洗浄'],
    'sofa' => ['Sofa / carpet', 'ソファ・カーペット洗浄'], 'build' => ['After building work', '新築・リフォーム後清掃'], 'common' => ['Building common areas', '共用部清掃'],
    'floor' => ['Floor wax / coating', '床ワックス・コーティング'], 'window' => ['Windows', '窓ガラス清掃'], 'waste' => ['Junk removal (licensed)', '不用品回収（許可あり）'],
];
const PF_LEAD = ['same' => ['Same day', '当日', 0], 'next' => ['Next day', '翌日', 1], '2d' => ['2 to 3 days', '2〜3日前', 2], 'week' => ['1 week or more', '1週間以上前', 7]];
const PF_DAYS = ['1' => ['Mon', '月'], '2' => ['Tue', '火'], '3' => ['Wed', '水'], '4' => ['Thu', '木'], '5' => ['Fri', '金'], '6' => ['Sat', '土'], '7' => ['Sun', '日']];

/* ---------- storage ---------- */
/** Everyone who applied and is not yet approved or declined. */
function pf_applicants(string $status = 'applied'): array {
    return array_filter(w2_read('partners.json', []), fn($p) => ($p['status'] ?? '') === $status);
}
function pf_photo_dir(string $em): string { $d = w2_data('applicants/' . substr(hash('sha256', strtolower($em)), 0, 20)); if (!is_dir($d)) @mkdir($d, 0700, true); return $d; }

/* ---------- reading the form ---------- */
function pf_int($v): ?int { $v = preg_replace('/[^\d]/', '', mb_convert_kana((string)$v, 'n')); return $v === '' ? null : min(1000000, (int)$v); }
function pf_rate_txt(array $r): string { return trim((!empty($r['hour']) ? yen((int)$r['hour']) . '/h ' : '') . (!empty($r['day']) ? yen((int)$r['day']) . '/day ' : '') . (!empty($r['month']) ? yen((int)$r['month']) . '/month' : '')); }
function pf_str(array $a, string $k, int $max = 200): string { return trim(mb_substr(str_replace(["\r", "\0"], '', (string)($a[$k] ?? '')), 0, $max)); }

/** Returns [profile, errors]. $full = the public application (asks for name, email and the like). */
function pf_parse(array $in, bool $full): array {
    $err = [];
    $p = [
        'company' => pf_str($in, 'company', 120), 'contact' => pf_str($in, 'contact', 80), 'email' => strtolower(pf_str($in, 'email', 120)),
        'phone' => pf_str($in, 'phone', 40), 'web' => pf_str($in, 'web', 300), 'kind' => ($in['kind'] ?? '') === 'sole' ? 'sole' : 'corp',
        'invoice_no' => strtoupper(preg_replace('/\s+/', '', mb_convert_kana(pf_str($in, 'invoice_no', 20), 'an'))),
        'areas' => array_values(array_intersect(array_keys(PF_AREAS), (array)($in['areas'] ?? []))),
        'staff' => max(0, min(500, (int)pf_int($in['staff'] ?? ''))),
        'lead' => isset(PF_LEAD[$in['lead'] ?? '']) ? $in['lead'] : 'next',
        'days' => array_values(array_intersect(array_keys(PF_DAYS), (array)($in['days'] ?? []))),
        'hours' => pf_str($in, 'hours', 60),
        'station' => pf_str($in, 'station', 60), 'range_min' => max(0, min(300, (int)pf_int($in['range_min'] ?? ''))), 'rush' => pf_str($in, 'rush', 300),
        'trades' => array_values(array_intersect(array_keys(PF_TRADES), (array)($in['trades'] ?? []))),
        'eng' => array_values(array_intersect(array_keys(PF_ENG), (array)($in['eng'] ?? []))),
        'wh' => ['hour' => pf_int($in['wh_hour'] ?? ''), 'day' => pf_int($in['wh_day'] ?? ''), 'month' => pf_int($in['wh_month'] ?? ''), 'do' => array_values(array_intersect(array_keys(PF_WH), (array)($in['wh_do'] ?? []))), 'veh' => array_values(array_intersect(array_keys(PF_VEH), (array)($in['wh_veh'] ?? []))), 'forklift' => ($in['forklift'] ?? '') === 'yes'],
        'ai' => ['hour' => pf_int($in['ai_hour'] ?? ''), 'day' => pf_int($in['ai_day'] ?? ''), 'month' => pf_int($in['ai_month'] ?? ''), 'do' => array_values(array_intersect(array_keys(PF_AI), (array)($in['ai_do'] ?? []))), 'remote' => ($in['ai_remote'] ?? '') === 'yes', 'nda' => ($in['ai_nda'] ?? '') === 'yes'],
        'it' => ['hour' => pf_int($in['it_hour'] ?? ''), 'day' => pf_int($in['it_day'] ?? ''), 'month' => pf_int($in['it_month'] ?? ''), 'do' => array_values(array_intersect(array_keys(PF_IT), (array)($in['it_do'] ?? []))), 'certs' => pf_str($in, 'it_certs', 300), 'remote' => ($in['remote'] ?? '') === 'yes', 'nda' => ($in['nda'] ?? '') === 'yes'],
        'rates' => [], 'extras' => array_values(array_intersect(array_keys(PF_EXTRA), (array)($in['extras'] ?? []))),
        'supplies' => ($in['supplies'] ?? '') === 'yes', 'car' => ($in['car'] ?? '') === 'yes', 'photos_ok' => ($in['photos_ok'] ?? '') === 'yes',
        'insurance' => ($in['insurance'] ?? '') === 'yes', 'ins_detail' => pf_str($in, 'ins_detail', 200), 'ins_amount' => pf_str($in, 'ins_amount', 60),
        'ins_expiry' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['ins_expiry'] ?? '')) ? (string)$in['ins_expiry'] : '', 'ins_cert' => '',
        'theft_cover' => ($in['theft_cover'] ?? '') === 'yes', 'theft_detail' => pf_str($in, 'theft_detail', 200),
        'links' => pf_str($in, 'links', 1500), 'notes' => pf_str($in, 'notes', 1500), 'updated' => date('c'),
    ];
    foreach (PF_SVC as $k => [$en, $ja, $bySize]) {
        foreach ($bySize ? array_keys(PF_SIZES) : ['all'] as $s) { $v = pf_int($in['rate'][$k][$s] ?? ''); if ($v) $p['rates'][$k][$s] = $v; }
    }
    if (!in_array('clean', $p['trades'], true)) { $p['rates'] = []; $p['extras'] = []; }
    if (!in_array('wh', $p['trades'], true)) $p['wh'] = ['hour' => null, 'day' => null, 'month' => null, 'do' => [], 'veh' => [], 'forklift' => false];
    if (!in_array('ai', $p['trades'], true)) $p['ai'] = ['hour' => null, 'day' => null, 'month' => null, 'do' => [], 'remote' => false, 'nda' => false];
    if (!in_array('it', $p['trades'], true)) $p['it'] = ['hour' => null, 'day' => null, 'month' => null, 'do' => [], 'certs' => '', 'remote' => false, 'nda' => false];
    if (!$p['days']) $p['days'] = array_keys(PF_DAYS);
    if ($full) {
        if ($p['company'] === '') $err[] = 'Company or trade name · 会社名・屋号';
        if ($p['contact'] === '') $err[] = 'Contact person · ご担当者名';
        if (!filter_var($p['email'], FILTER_VALIDATE_EMAIL)) $err[] = 'Email · メールアドレス';
        if (strlen(preg_replace('/\D/', '', $p['phone'])) < 8) $err[] = 'Phone · 電話番号';
        if (empty($in['agree_japan'])) $err[] = 'We can only take partners who live in Japan or whose business is based in Japan · 日本国内に在住または事業所がある方のみ応募できます';
        if (empty($in['agree'])) $err[] = 'Please confirm the details are correct · 内容の確認';
        if (empty($in['agree_terms'])) $err[] = 'Please accept the partner agreement · 協力会社規約への同意';
    }
    if ($p['invoice_no'] !== '' && !preg_match('/^T\d{13}$/', $p['invoice_no'])) $err[] = 'Invoice number looks like T1234567890123 · 登録番号は「T＋13桁」';
    if (!$p['areas']) $err[] = 'At least one area · 対応エリアを1つ以上';
    if (!$p['trades']) $err[] = 'Services you provide · 対応業務を1つ以上';
    if (!$p['eng']) $err[] = 'What type of projects you want · 希望する契約形態を1つ以上';
    foreach ($p['trades'] as $t) {
        if ($t === 'clean' && !$p['rates']) $err[] = 'Cleaning: at least one price · 清掃：料金を1つ以上';
        if ($t !== 'clean' && !$p[$t]['hour'] && !$p[$t]['day'] && !$p[$t]['month']) $err[] = PF_TRADES[$t][0] . ': an hourly, daily or monthly rate · ' . PF_TRADES[$t][1] . '：時間単価・日額・月額のいずれか';
    }
    return [$p, $err];
}

/* ---------- the form (application and portal) ---------- */
function pf_form(array $p, bool $full): string {
    $v = fn($k) => e($p[$k] ?? '');
    $chk = fn($name, $val, $on, $label) => '<label class="pfc"><input type="checkbox" name="' . $name . '[]" value="' . e($val) . '"' . ($on ? ' checked' : '') . '> ' . $label . '</label>';
    $yn = fn($name, $on, $en, $ja) => '<div class="pfq"><span>' . $en . '<br><small>' . $ja . '</small></span><label><input type="radio" name="' . $name . '" value="yes"' . ($on ? ' checked' : '') . '> Yes · はい</label><label><input type="radio" name="' . $name . '" value="no"' . (!$on ? ' checked' : '') . '> No · いいえ</label></div>';
    $num = fn($name, $val, $lab) => '<label>' . e($lab) . '<input type="number" inputmode="numeric" min="0" step="100" name="' . $name . '" value="' . e($val ?? '') . '" placeholder="¥"></label>';
    $h = '<style>.pfc{display:inline-flex;align-items:center;gap:6px;margin:4px 14px 4px 0;font-size:15px}.pfc input{width:auto;margin:0}.pfq{display:flex;flex-wrap:wrap;align-items:center;gap:6px 16px;margin:10px 0}.pfq span{flex:1 1 220px}.pfq label{display:inline-flex;gap:6px;align-items:center}.pfq input{width:auto;margin:0}'
        . '.pfr{border:1px solid #E5E7EB;border-radius:14px;padding:12px 14px;margin:10px 0}.pfr b{display:block;margin-bottom:6px}.pfg{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:8px}.pfg label{font-size:12.5px;color:#64748B}.pfg input{margin-top:3px}'
        . '.pft{display:grid;gap:10px;margin:8px 0 4px}.pft label{display:flex;align-items:center;gap:12px;border:1.5px solid #E5E7EB;border-radius:14px;padding:14px 16px;font-size:16px;font-weight:600;cursor:pointer}.pft input{width:22px;height:22px;margin:0}.pft small{display:block;font-weight:400;color:#64748B;font-size:13px}.pft label:has(input:checked){border-color:#10B981;background:#ECFDF5}</style>';

    // Step 1: the kind of work decides which questions show.
    $h .= $full
        ? '<h3 class="sec first">Step 1: What services do you provide? · ステップ1：対応業務を選んでください *</h3><p class="muted" style="margin:0">Choose one. Only the questions for that service will show. Offer more than one service? Choose your main one now and add the others later in the partner app. · 1つ選んでください。選んだ業務の質問のみ表示されます。複数の業務に対応される場合は、まず主な業務を選び、ほかの業務は承認後にパートナーアプリから追加できます。</p><div class="pft">'
        : '<h3 class="sec first">Services you provide · 対応業務 *</h3><p class="muted" style="margin:0">New services need our approval before offers start. · 新しく追加した業務は、当社の承認後に案件のご案内が始まります。</p><div class="pft">';
    $sub = ['ai' => 'AI readiness, automation, AI governance, AI search, data · AI活用診断・業務自動化・AIガバナンス・AI検索対策・データ', 'clean' => 'Homes, minpaku, offices, move-out · 住宅・民泊・オフィス・退去', 'wh' => 'Picking, inspection, loading, delivery · ピッキング・検品・積み下ろし・配送', 'it' => 'Information security, inspection and testing, engineering, consulting · 情報セキュリティ・検査/試験・エンジニアリング・コンサルティング'];
    foreach (PF_TRADES as $k => [$en, $ja]) $h .= '<label><input type="' . ($full ? 'radio' : 'checkbox') . '" name="trades[]" value="' . $k . '"' . (in_array($k, $p['trades'] ?? [], true) ? ' checked' : '') . '><span>' . e("$en · $ja") . '<small>' . e($sub[$k]) . '</small></span></label>';
    $h .= '</div><div data-rest>';
    $h .= '<h3 class="sec">What type of projects do you want? · 希望する契約形態 *</h3><p class="muted" style="margin:0">Choose all that apply. We only offer you projects of these types. · 当てはまるものをすべて選んでください。選んだ形態の案件のみご案内します。</p><div class="pft">';
    foreach (PF_ENG as $k => [$en, $ja, $sen, $sja]) $h .= '<label><input type="checkbox" name="eng[]" value="' . $k . '"' . (in_array($k, $p['eng'] ?? [], true) ? ' checked' : '') . '><span>' . e("$en · $ja") . '<small>' . e("$sen · $sja") . '</small></span></label>';
    $h .= '</div>';

    if ($full) {
        $h .= '<h3 class="sec">About you · 会社情報</h3><div class="grid">'
            . '<div><div class="muted">Company or trade name · 会社名・屋号 *</div><input type="text" name="company" value="' . $v('company') . '" required></div>'
            . '<div><div class="muted">Contact person · ご担当者名 *</div><input type="text" name="contact" value="' . $v('contact') . '" required></div>'
            . '<div><div class="muted">Email · メールアドレス *</div><input type="email" name="email" value="' . $v('email') . '" required autocomplete="email"></div>'
            . '<div><div class="muted">Phone · 電話番号 *</div><input type="tel" name="phone" value="' . $v('phone') . '" required></div></div>'
            . '<div class="pfq"><span>Business type · 事業形態</span><label><input type="radio" name="kind" value="corp"' . (($p['kind'] ?? 'corp') === 'corp' ? ' checked' : '') . '> Company · 法人</label><label><input type="radio" name="kind" value="sole"' . (($p['kind'] ?? '') === 'sole' ? ' checked' : '') . '> Sole trader · 個人事業主</label></div>'
            . '<div class="grid"><div><div class="muted">Website or social media · ホームページ・SNS</div><input type="text" inputmode="url" name="web" value="' . $v('web') . '" placeholder="https://"></div>'
            . '<div><div class="muted">Invoice registration number (if you have one) · 登録番号（お持ちの場合）</div><input type="text" name="invoice_no" value="' . $v('invoice_no') . '" placeholder="T1234567890123"></div></div>';
    }

    $h .= '<h3 class="sec">Where and when · 対応エリア・日時</h3><div class="muted">Areas you cover · 対応エリア *</div><div>';
    foreach (PF_AREAS as $k => $en) $h .= $chk('areas', $k, in_array($k, $p['areas'] ?? [], true), e("$en · $k"));
    $h .= '</div><div class="grid" style="margin-top:8px"><div><div class="muted">Shortest notice you need · 最短の受付</div><select name="lead">';
    foreach (PF_LEAD as $k => [$en, $ja]) $h .= '<option value="' . $k . '"' . (($p['lead'] ?? 'next') === $k ? ' selected' : '') . '>' . e("$en · $ja") . '</option>';
    $h .= '</select></div><div><div class="muted">People you can send · 稼働可能な人数</div><input type="number" name="staff" min="0" value="' . e($p['staff'] ?? '') . '" placeholder="e.g. 5"></div>'
        . '<div><div class="muted">Working hours · 対応時間</div><input type="text" name="hours" value="' . $v('hours') . '" placeholder="e.g. 8:00-20:00"></div></div>'
        . '<div class="grid" style="margin-top:8px"><div><div class="muted">Nearest station to you · 最寄駅</div><input type="text" name="station" value="' . $v('station') . '" placeholder="e.g. Ojima / 大島"></div>'
        . '<div><div class="muted">Longest trip you will make, in minutes · 移動の上限（分）</div><input type="number" name="range_min" min="0" max="300" value="' . e($p['range_min'] ?? '') . '" placeholder="e.g. 60"></div></div>'
        . '<div class="muted" style="margin-top:8px">Stations or areas you can reach at short notice (within 2 days), separated by commas · 直前でも対応できる駅・エリア（2日以内、カンマ区切り）</div><input type="text" name="rush" value="' . $v('rush') . '" placeholder="e.g. Ojima, Kameido, Funabori, Koto-ku, Edogawa-ku">'
        . '<div class="muted" style="margin-top:8px">Days you work · 対応曜日</div><div>';
    foreach (PF_DAYS as $k => [$en, $ja]) $h .= $chk('days', $k, in_array((string)$k, array_map('strval', $p['days'] ?? array_keys(PF_DAYS)), true), e("$en $ja"));
    $h .= '</div>';

    // Cleaning only
    $h .= '<div data-trade="clean"><h3 class="sec">Cleaning: your prices to us · 清掃：当社への請求単価</h3><p class="muted" style="margin:0">Tax included, travel included, per project. Leave a box empty if you do not do it. We only offer you projects that pay at least your price.<br>税込・交通費込み・1件あたり。対応しない項目は空欄のままで結構です。単価以上の案件のみご案内します。</p>';
    foreach (PF_SVC as $k => [$en, $ja, $bySize]) {
        $h .= '<div class="pfr"><b>' . e($en) . ' <span class="muted" style="font-weight:500">· ' . e($ja) . '</span></b><div class="pfg">';
        foreach ($bySize ? PF_SIZES : ['all' => $k === 'office' ? '¥ per hour · 時給' : '¥ per project · 1件'] as $s => $lab)
            $h .= '<label>' . e($lab) . '<input type="number" inputmode="numeric" min="0" step="100" name="rate[' . $k . '][' . $s . ']" value="' . e($p['rates'][$k][$s] ?? '') . '" placeholder="¥"></label>';
        $h .= '</div></div>';
    }
    $h .= '<div class="muted">Other cleaning work · その他の清掃業務</div><div>';
    foreach (PF_EXTRA as $k => [$en, $ja]) $h .= $chk('extras', $k, in_array($k, $p['extras'] ?? [], true), e("$en · $ja"));
    $h .= '</div>' . $yn('supplies', $p['supplies'] ?? true, 'You bring your own equipment and cleaning products', '機材・洗剤は持参')
        . $yn('car', $p['car'] ?? false, 'You have a vehicle', '車両あり') . '</div>';

    // Supply chain and logistics only
    $wh = $p['wh'] ?? []; $it = $p['it'] ?? [];
    $h .= '<div data-trade="wh"><h3 class="sec">Supply chain and logistics · サプライチェーン・物流</h3><p class="muted" style="margin:0">Prices to us per person, tax and travel included. · 1名あたり・税込・交通費込み。</p><div class="pfg" style="margin:8px 0">'
        . $num('wh_hour', $wh['hour'] ?? null, '¥ per hour · 時給') . $num('wh_day', $wh['day'] ?? null, '¥ per 8-hour day · 日給（8時間）') . $num('wh_month', $wh['month'] ?? null, '¥ per month (retainer) · 月額（リテイナー）') . '</div><div class="muted">Services · 対応業務</div><div>';
    foreach (PF_WH as $k => [$en, $ja]) $h .= $chk('wh_do', $k, in_array($k, $wh['do'] ?? [], true), e("$en · $ja"));
    $h .= '</div><div class="muted">Vehicles · 車両</div><div>';
    foreach (PF_VEH as $k => [$en, $ja]) $h .= $chk('wh_veh', $k, in_array($k, $wh['veh'] ?? [], true), e("$en · $ja"));
    $h .= '</div>' . $yn('forklift', $wh['forklift'] ?? false, 'Forklift licence holders available', 'フォークリフト免許保有者あり') . '</div>';

    // IT and cyber security only
    $h .= '<div data-trade="it"><h3 class="sec">IT, Information Security, Engineering &amp; Professional Services · IT・情報セキュリティ・エンジニアリング・専門サービス</h3><p class="muted" style="margin:0">Prices to us, tax included. · 税込。</p><div class="pfg" style="margin:8px 0">'
        . $num('it_hour', $it['hour'] ?? null, '¥ per hour · 時間単価') . $num('it_day', $it['day'] ?? null, '¥ per day · 日額') . $num('it_month', $it['month'] ?? null, '¥ per month (retainer) · 月額（リテイナー）') . '</div><div class="muted">Services · 対応サービス</div><div>';
    foreach (PF_IT as $k => [$en, $ja]) $h .= $chk('it_do', $k, in_array($k, $it['do'] ?? [], true), e("$en · $ja"));
    $h .= '</div><div class="muted">Certifications (e.g. CISSP, CISA, 情報処理安全確保支援士) · 保有資格</div><input type="text" name="it_certs" value="' . e($it['certs'] ?? '') . '">'
        . $yn('remote', $it['remote'] ?? true, 'You can work remotely', 'リモート対応可') . $yn('nda', $it['nda'] ?? true, 'You can sign our NDA before a project', '案件前にNDA締結可') . '</div>';

    // AI and DX only
    $ai = $p['ai'] ?? [];
    $h .= '<div data-trade="ai"><h3 class="sec">AI &amp; Digital Transformation (DX) · AI・DX推進</h3><p class="muted" style="margin:0">Prices to us, tax included. · 税込。</p><div class="pfg" style="margin:8px 0">'
        . $num('ai_hour', $ai['hour'] ?? null, '¥ per hour · 時間単価') . $num('ai_day', $ai['day'] ?? null, '¥ per day · 日額') . $num('ai_month', $ai['month'] ?? null, '¥ per month (retainer) · 月額（リテイナー）') . '</div><div class="muted">Services · 対応サービス</div><div>';
    foreach (PF_AI as $k => [$en, $ja]) $h .= $chk('ai_do', $k, in_array($k, $ai['do'] ?? [], true), e("$en · $ja"));
    $h .= '</div>' . $yn('ai_remote', $ai['remote'] ?? true, 'You can work remotely', 'リモート対応可') . $yn('ai_nda', $ai['nda'] ?? true, 'You can sign our NDA before a project', '案件前にNDA締結可') . '</div>';

    // Photo reports: on-site work only
    $h .= '<div data-trade="clean wh">' . $yn('photos_ok', $p['photos_ok'] ?? true, 'You can send before and after photos from a phone', 'スマホで作業前後の写真を送れる') . '</div>';

    $h .= function_exists('rc_form') ? rc_form($p, $full) : '';
    // Insurance: everyone, wording by trade; required for cleaning.
    $cert = !empty($p['ins_cert']);
    $h .= '<h3 class="sec">Insurance · 保険</h3>'
        . '<div data-trade="clean"><div class="callout t-amber" style="margin:6px 0"><div>Cleaning partners must have liability insurance that covers damage to customers\' property, with a valid certificate. · 清掃パートナーは、お客様の財物への損害を補償する賠償責任保険への加入と、有効な保険証券の提出が必要です。</div></div></div>'
        . '<div data-trade="it ai"><div class="callout t-amber" style="margin:6px 0"><div>IT, information security and AI partners must have professional indemnity or cyber liability insurance of at least ¥10,000,000 per claim, with a valid certificate. · IT・情報セキュリティ・AIパートナーは、1請求あたり1,000万円以上の専門職業賠償責任保険またはサイバー保険への加入と、有効な保険証券の提出が必要です。</div></div></div>'
        . $yn('insurance', $p['insurance'] ?? false, 'You have liability insurance<span data-trade="clean wh"> (contractor\'s liability)</span><span data-trade="it ai"> (professional indemnity or cyber liability)</span>', '賠償責任保険に加入済み<span data-trade="clean wh">（請負業者賠償責任保険）</span><span data-trade="it ai">（専門職業賠償責任保険・サイバー保険）</span>')
        . '<div class="grid"><div><div class="muted">Insurer · 保険会社</div><input type="text" name="ins_detail" value="' . $v('ins_detail') . '" placeholder="e.g. 東京海上日動"></div>'
        . '<div><div class="muted">Cover per claim · 1事故あたりの補償額</div><input type="text" name="ins_amount" value="' . $v('ins_amount') . '" placeholder="e.g. ¥100,000,000"></div>'
        . '<div><div class="muted">Policy ends on · 保険期間の満了日</div><input type="date" name="ins_expiry" value="' . $v('ins_expiry') . '"></div></div>'
        . '<div class="muted">Insurance certificate (photo or PDF) · 保険証券（写真またはPDF）' . ($cert ? ' <b style="color:#059669">· on file · 提出済み</b>' : '') . '</div><input type="file" name="ins_cert" accept="image/*,application/pdf">' . ($cert ? '<input type="hidden" name="ins_cert_prev" value="' . e($p['ins_cert']) . '">' : '')
        . '<div data-trade="clean wh">' . $yn('theft_cover', $p['theft_cover'] ?? false, 'You have cover for theft or loss of customer property (e.g. fidelity guarantee)', 'お客様の財物の盗難・紛失を補償する保険あり（身元信用保険など）')
        . '<div class="muted">Which policy · 保険の種類</div><input type="text" name="theft_detail" value="' . $v('theft_detail') . '" placeholder="e.g. 身元信用保険"></div>';

    $h .= '<h3 class="sec">Your work · 実績</h3><div class="muted">Links to videos, photos or case studies (YouTube, Instagram, Google Drive), one per line · 動画・写真・事例のリンク（1行に1つ）</div>'
        . '<textarea name="links" rows="3" placeholder="https://">' . $v('links') . '</textarea>';
    if ($full) $h .= '<div class="muted">Photos of your work (up to 6) · 作業写真（6枚まで）</div><input type="file" name="photos[]" accept="image/*" multiple>';
    $h .= '<div class="muted">Anything else · その他</div><textarea name="notes" rows="3">' . $v('notes') . '</textarea>';
    if ($full) $h .= '<input type="text" name="website2" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">'
        . '<label class="pfc" style="margin:14px 0 4px"><input type="checkbox" name="agree_japan" value="1" required> I live in Japan now, or my business is based in Japan. Only people and companies in Japan can apply. · 現在日本国内に居住している、または事業所が日本国内にあります（日本国内の方・会社のみ応募できます）。</label>'
        . '<label class="pfc" style="margin:4px 0 4px"><input type="checkbox" name="agree" value="1" required> The details are correct, and eStreet may contact me about projects. · 内容に相違なく、eStreetからの連絡に同意します。</label>'
        . pf_terms_pick() . '<label class="pfc" style="margin:4px 0 14px"><input type="checkbox" name="agree_terms" value="1" required> I accept the partner agreement above for the service I chose. · 上記の協力会社規約（選択した業務に適用される内容）に同意します。</label>';
    $h .= '<!--pf-submit--></div>';
    $h .= '<script>(function(){var f=document.currentScript.closest("form");if(!f)return;function u(){var on={},any=false;f.querySelectorAll("input[name=\'trades[]\']").forEach(function(c){on[c.value]=c.checked;if(c.checked)any=true});'
        . 'f.querySelectorAll("[data-trade]").forEach(function(d){d.style.display=d.getAttribute("data-trade").split(" ").some(function(t){return on[t]})?"":"none"});var r=f.querySelector("[data-rest]");if(r)r.style.display=any?"":"none"}f.addEventListener("change",u);u();'
        . 'f.addEventListener("submit",async function(ev){var ins=[].slice.call(f.querySelectorAll("input[type=file]")).filter(function(i){return i.files&&i.files.length});if(!ins.length||!f.checkValidity())return;ev.preventDefault();'
        . 'var bt=f.querySelector("button[type=submit],button:not([type])");if(bt){bt.disabled=true;bt.textContent="Sending… 送信中…"}var fd=new FormData(f);'
        . 'for(const i of ins){fd.delete(i.name);for(const file of [].slice.call(i.files,0,6)){var blob=file,nm=file.name;if(/^image\//.test(file.type)){try{var bmp=await createImageBitmap(file),s=Math.min(1,1600/Math.max(bmp.width,bmp.height)),c=document.createElement("canvas");c.width=Math.round(bmp.width*s);c.height=Math.round(bmp.height*s);c.getContext("2d").drawImage(bmp,0,0,c.width,c.height);blob=await new Promise(function(r){c.toBlob(r,"image/jpeg",0.82)})||file;nm="photo.jpg"}catch(e){}}fd.append(i.name,blob,nm)}}'
        . 'var html=await fetch(f.action||location.href,{method:"POST",body:fd,credentials:"same-origin"}).then(function(r){return r.text()});document.open();document.write(html);document.close();window.scrollTo(0,0)})})();</script>';
    return $h;
}

/* ---------- matching a job ---------- */
function pf_job_text(array $j): string {
    return mb_strtolower(implode(' ', array_merge($j['items'] ?? [], array_column($j['checklist'] ?? [], 'en'), [$j['det_en'] ?? '', $j['property'] ?? '', $j['partner_note'] ?? ''])));
}
function pf_job_svc(array $j): ?string {
    if (($j['type'] ?? '') !== 'CL') return null;
    $t = pf_job_text($j);
    foreach (['move' => '/move-?\s?out|move-?\s?in|vacant|退去|空室|入居前/u', 'deep' => '/deep|徹底/u', 'minpaku' => '/minpaku|airbnb|turnover|hotel|民泊|ホテル/u',
              'water' => '/water[- ]area|水回り/u', 'office' => '/office|shop|オフィス|店舗/u', 'std' => '/standard|regular|home clean|express|通常|ハウスクリーニング/u'] as $k => $re)
        if (preg_match($re, $t)) return $k;
    return null;
}
function pf_job_size(array $j): ?string {
    $t = mb_convert_kana(pf_job_text($j), 'a');
    if (preg_match('/ワンルーム|\b1\s?(r|k)\b/u', $t)) return '1R';
    if (preg_match('/\b([1-9])\s?s?l?d?k\b/u', $t, $m)) { $n = (int)$m[1]; return $n >= 4 ? '4LDK' : $n . 'LDK'; }
    return null;
}
function pf_job_pref(array $j): ?string {
    $w = (string)($j['where'] ?? '');
    foreach (PF_AREAS as $ja => $en) if ($ja !== 'その他' && (str_contains($w, $ja) || stripos($w, $en) !== false)) return $ja;
    if (preg_match('/(?<!\p{Han})(千代田|中央|港|新宿|文京|台東|墨田|江東|品川|目黒|大田|世田谷|渋谷|中野|杉並|豊島|北|荒川|板橋|練馬|足立|葛飾|江戸川)区/u', $w)
        || preg_match('/\b(Chiyoda|Chuo|Minato|Shinjuku|Bunkyo|Taito|Sumida|Koto|Shinagawa|Meguro|Ota|Setagaya|Shibuya|Nakano|Suginami|Toshima|Arakawa|Itabashi|Nerima|Adachi|Katsushika|Edogawa)-?ku\b/i', $w)) return '東京都';
    if (preg_match('/東京|Tokyo/iu', $w)) return '東京都';
    foreach (PF_PREF_OTHER as $ja => $en) if (preg_match('/(?<!東)' . $ja . '/u', $w) || preg_match('/\b' . $en . '\b/i', $w)) return 'その他';
    return null;
}
/** The partner's price for this job, if they gave one. */
function pf_rate(array $prof, array $j): ?int {
    $svc = pf_job_svc($j); if (!$svc || empty($prof['rates'][$svc])) return null;
    $r = $prof['rates'][$svc];
    if (!PF_SVC[$svc][2]) return $r['all'] ?? null;
    $s = pf_job_size($j); if ($s && isset($r[$s])) return $r[$s];
    return null;
}
/** Trades you approved. Older partners who filled in a profile themselves count as approved for what they ticked. */
function pf_trades_ok(array $partner): array {
    $t = $partner['profile']['trades'] ?? ['clean'];
    return isset($partner['trades_ok']) ? array_values(array_intersect($t, $partner['trades_ok'])) : $t;
}
/** [fits?, reason in English]. Partners without a profile always fit. */
function pf_fit(array $partner, array $j): array {
    if (function_exists('av_fit') && ($why = av_fit($partner, $j)) !== '') return [false, $why];
    $prof = $partner['profile'] ?? null; if (!$prof) return [true, ''];
    if (function_exists('rc_block') && ($rcw = rc_block($partner)) !== '') return [false, $rcw];
    $trade = PF_TYPE_TRADE[$j['type'] ?? ''] ?? null;
    if (!$trade) return [false, 'other projects go to the core team only'];
    if (!in_array($trade, $prof['trades'] ?? ['clean'], true)) return [false, 'does not do ' . PF_TRADES[$trade][0]];
    if (!in_array($trade, pf_trades_ok($partner), true)) return [false, 'not approved for ' . PF_TRADES[$trade][0]];
    $eng = isset(PF_ENG[$j['eng'] ?? '']) ? $j['eng'] : 'job';
    if (!empty($prof['eng']) && !in_array($eng, $prof['eng'], true)) return [false, 'does not want ' . strtolower(PF_ENG[$eng][0])];
    $pref = pf_job_pref($j);
    if ($pref && !in_array($pref, $prof['areas'] ?? [], true) && !(in_array($trade, ['it', 'ai'], true) && !empty($prof[$trade]['remote']))) return [false, 'does not cover ' . PF_AREAS[$pref]];
    if (!empty($j['day']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $j['day'])) {
        $day = new DateTime($j['day'], new DateTimeZone('Asia/Tokyo')); $today = new DateTime(w2_now()->format('Y-m-d'), new DateTimeZone('Asia/Tokyo'));
        $left = (int)$today->diff($day)->format('%r%a'); $need = PF_LEAD[$prof['lead'] ?? 'next'][2];
        if ($left >= 0 && $left < $need) return [false, 'needs ' . PF_LEAD[$prof['lead']][0] . ' notice'];
        if (!empty($prof['days']) && !in_array($day->format('N'), array_map('strval', $prof['days']), true)) return [false, 'does not work ' . PF_DAYS[$day->format('N')][0]];
    }
    if (in_array($trade, ['clean', 'it', 'ai'], true) && pf_ins_status($prof) !== 'ok' && pf_ins_status($prof) !== 'soon') return [false, pf_ins_status($prof) === 'expired' ? 'insurance expired' : 'no insurance on file'];
    if ($trade !== 'clean') { $r = $prof[$trade] ?? []; return [true, pf_rate_txt($r)]; }
    $svc = pf_job_svc($j);
    if ($svc && empty($prof['rates'][$svc])) return [false, 'does not do ' . strtolower(PF_SVC[$svc][0])];
    $rate = pf_rate($prof, $j);
    if ($rate !== null && $svc !== 'office' && (int)($j['pay'] ?? 0) > 0 && $rate > j2_total($j)) return [false, 'asks ' . yen($rate)];
    return [true, $rate !== null ? 'asks ' . yen($rate) : ''];
}

/* ---------- admin views ---------- */
function pf_summary(array $p, string $photoUrl = ''): string {
    $prof = $p['profile'] ?? []; if (!$prof) return '<span class="muted">No rates or areas yet.</span>';
    $li = [];
    $ok = pf_trades_ok($p);
    $li[] = '<b>Work:</b> ' . implode(', ', array_map(fn($t) => e(PF_TRADES[$t][0]) . (isset($p['trades_ok']) && !in_array($t, $ok, true) ? ' <span style="color:#B45309">(not approved)</span>' : ''), $prof['trades'] ?? ['clean']));
    if (!empty($prof['eng'])) $li[] = '<b>Wants:</b> ' . e(implode(', ', array_map(fn($x) => PF_ENG[$x][0], $prof['eng'])));
    $li[] = '<b>Areas:</b> ' . e(implode(', ', array_map(fn($a) => PF_AREAS[$a], $prof['areas'] ?? []))) . ' · <b>Notice:</b> ' . e(PF_LEAD[$prof['lead'] ?? 'next'][0])
        . ' · <b>Staff:</b> ' . e((string)($prof['staff'] ?: '?')) . ' · <b>Days:</b> ' . e(implode(' ', array_map(fn($d) => PF_DAYS[$d][0], $prof['days'] ?? []))) . ($prof['hours'] !== '' ? ' ' . e($prof['hours']) : '');
    $rows = '';
    foreach ($prof['rates'] ?? [] as $k => $r) $rows .= '<tr><td>' . e(PF_SVC[$k][0] ?? $k) . '</td><td>' . e(implode(' · ', array_map(fn($s, $v) => ($s === 'all' ? '' : $s . ' ') . yen((int)$v), array_keys($r), $r))) . '</td></tr>';
    if ($rows) $li[] = '<table class="l" style="font-size:13.5px;margin:4px 0">' . $rows . '</table>';
    if (!empty($prof['extras'])) $li[] = '<b>Also:</b> ' . e(implode(', ', array_map(fn($x) => PF_EXTRA[$x][0], $prof['extras'])));
    $wh = $prof['wh'] ?? []; if (!empty($wh['hour']) || !empty($wh['day']) || !empty($wh['month'])) $li[] = '<b>Supply chain/logistics:</b> ' . e(pf_rate_txt($wh)) . ' · ' . e(implode(', ', array_map(fn($x) => PF_WH[$x][0], $wh['do'] ?? []))) . (($wh['veh'] ?? []) ? ' · vehicles: ' . e(implode(', ', array_map(fn($x) => PF_VEH[$x][0], $wh['veh']))) : '') . ' · forklift: ' . (!empty($wh['forklift']) ? 'yes' : 'no');
    $ai = $prof['ai'] ?? []; if (!empty($ai['hour']) || !empty($ai['day']) || !empty($ai['month'])) $li[] = '<b>AI and DX:</b> ' . e(pf_rate_txt($ai)) . ' · ' . e(implode(', ', array_map(fn($x) => PF_AI[$x][0], $ai['do'] ?? []))) . ' · remote: ' . (!empty($ai['remote']) ? 'yes' : 'no') . ' · NDA: ' . (!empty($ai['nda']) ? 'yes' : 'no');
    $it = $prof['it'] ?? []; if (!empty($it['hour']) || !empty($it['day']) || !empty($it['month'])) $li[] = '<b>IT, InfoSec, engineering:</b> ' . e(pf_rate_txt($it)) . ' · ' . e(implode(', ', array_map(fn($x) => PF_IT[$x][0], $it['do'] ?? []))) . ($it['certs'] !== '' ? ' · certs: ' . e($it['certs']) : '') . ' · remote: ' . (!empty($it['remote']) ? 'yes' : 'no') . ' · NDA: ' . (!empty($it['nda']) ? 'yes' : 'no');
    $st = pf_ins_status($prof); $col = ['ok' => '#059669', 'soon' => '#B45309', 'expired' => '#B91C1C', 'none' => '#B91C1C'][$st];
    $li[] = '<b>Insurance:</b> <span style="color:' . $col . '">' . ($prof['insurance'] ? 'Yes' . (($prof['ins_detail'] ?? '') !== '' ? ', ' . e($prof['ins_detail']) : '') . (($prof['ins_amount'] ?? '') !== '' ? ', ' . e($prof['ins_amount']) : '')
        . (($prof['ins_expiry'] ?? '') !== '' ? ', ends ' . e($prof['ins_expiry']) : '') . ($st === 'expired' ? ' (EXPIRED)' : ($st === 'soon' ? ' (ends within 30 days)' : '')) : 'None') . '</span>'
        . (!empty($prof['ins_cert']) && $photoUrl !== '' ? ' · <a href="' . e($photoUrl . rawurlencode($prof['ins_cert'])) . '" target="_blank">certificate</a>' : ' · <span style="color:#B91C1C">no certificate</span>')
        . ' · <b>Theft cover:</b> ' . (!empty($prof['theft_cover']) ? 'yes' . (($prof['theft_detail'] ?? '') !== '' ? ' (' . e($prof['theft_detail']) . ')' : '') : 'no') . '<br>'
        . ' · <b>Invoice no.:</b> ' . e(($prof['invoice_no'] ?? '') ?: 'none') . ' · <b>Own supplies:</b> ' . ($prof['supplies'] ? 'yes' : 'no') . ' · <b>Car:</b> ' . ($prof['car'] ? 'yes' : 'no') . ' · <b>Photo reports:</b> ' . ($prof['photos_ok'] ? 'yes' : 'no');
    if (function_exists('rc_summary') && ($prof['kind'] ?? '') === 'sole') $li[] = rc_summary($p, $photoUrl);
    if (($prof['web'] ?? '') !== '' || $prof['links'] !== '') {
        $ls = array_filter(array_map('trim', preg_split('/\s+/', ($prof['web'] ?? '') . "\n" . $prof['links'])), fn($x) => preg_match('#^https?://#i', $x));
        if ($ls) $li[] = '<b>Work:</b> ' . implode(' ', array_map(fn($x) => '<a href="' . e($x) . '" target="_blank" rel="noopener noreferrer nofollow">' . e(mb_strimwidth(preg_replace('#^https?://(www\.)?#i', '', $x), 0, 40, '…')) . '</a>', $ls));
    }
    if ($photoUrl !== '' && !empty($p['photos'])) $li[] = implode(' ', array_map(fn($f) => '<a href="' . e($photoUrl . rawurlencode($f)) . '" target="_blank"><img src="' . e($photoUrl . rawurlencode($f)) . '" alt="" style="width:84px;height:84px;object-fit:cover;border-radius:10px"></a>', $p['photos']));
    if ($prof['notes'] !== '') $li[] = '<b>Notes:</b> ' . nl2br(e($prof['notes']));
    return '<div style="font-size:14px;line-height:1.6">' . implode('<br>', $li) . '</div>';
}
/** Who this job goes to, and who is left out and why. Shown on the admin job page. */
function pf_admin_fit(array $j): string {
    if (!in_array($j['status'], ['draft', 'open'], true)) return '';
    $in = []; $out = [];
    $declined = array_map('strtolower', array_column(array_filter($j['responses'] ?? [], fn($r) => $r['action'] === 'decline'), 'email'));
    foreach (p2_active() as $em) {
        if (in_array($em, $declined, true)) { $out[] = p2_name($em) . ' (declined)'; continue; }
        [$ok, $why] = pf_fit(p2_get($em), $j);
        if ($ok) $in[] = p2_name($em) . ($why ? " ($why)" : ''); else $out[] = p2_name($em) . " ($why)";
    }
    $svc = pf_job_svc($j); $size = pf_job_size($j); $pref = pf_job_pref($j);
    $seen = 'Read as: ' . (PF_TRADES[PF_TYPE_TRADE[$j['type']] ?? ''][0] ?? 'Other (core team only)') . ' · ' . ($j['type'] === 'CL' ? ($svc ? PF_SVC[$svc][0] : 'service unknown') . ' · ' . ($size ?: 'layout unknown') . ' · ' : '') . ($pref ? PF_AREAS[$pref] : 'area unknown') . '. Unknown parts are not used to filter.';
    return '<div class="callout t-blue" style="margin:0 0 12px"><div><b>Who gets this offer</b> (with the pay as saved)<br>'
        . ($in ? e(implode(', ', $in)) : '<span style="color:#B91C1C">No one fits yet. Raise the pay or check the date.</span>')
        . ($out ? '<div class="muted" style="margin-top:4px">Left out: ' . e(implode(', ', $out)) . '</div>' : '') . '<div class="muted" style="margin-top:4px;font-size:12.5px">' . e($seen) . '</div></div></div>';
}

/* ---------- emails ---------- */
function pf_mail_received(array $p): void {
    $html = m_simple('Application received · 受付完了', 'Thank you, ' . e($p['contact']) . '. We received the application for <b>' . e($p['company']) . '</b>. We review every application and will email you if your areas and prices match our work. If approved, you get a sign-in link to our partner app, where project offers arrive.'
        . '<br><br><span style="color:#64748B">' . e($p['contact']) . '様、' . e($p['company']) . 'のご登録申請を受け付けました。内容を確認し、対応エリア・単価が当社の案件に合う場合はメールでご連絡いたします。承認後、パートナーアプリのログインリンクをお送りします。案件のご案内はアプリに届きます。</span>');
    w2_mail($p['email'], 'Application received / 協力会社登録の申請を受け付けました', $html, "We received your application for {$p['company']}. We will email you if approved.\n協力会社登録の申請を受け付けました。承認後にご連絡します。", [], '', 'eStreet! Partners');
}
function pf_mail_approved(string $em, string $name): void {
    $link = w2_cfg()['portal_url'] . '?k=' . p2_token_new('login', $em, 86400 * 7);
    $html = m_page(m_hero(['eyebrow' => 'Partner app · パートナーアプリ', 'title' => 'Welcome to eStreet!', 'sub' => '協力会社として承認されました'])
        . '<tr><td style="padding:26px 28px 0">' . m_p('Hello ' . e($name) . '. You are approved as an eStreet partner. Project offers that fit your areas and prices will arrive by email and in the app. Tap below to sign in and add your bank account.<br><span style="font-size:13px;color:#64748B">' . e($name) . '様、協力会社として承認されました。対応エリアと単価に合う案件をメールとアプリでご案内します。下のボタンからログインし、振込口座をご登録ください。</span>')
        . '<div style="margin-top:18px">' . m_btn($link, 'Sign in · ログイン &#8594;', 'green') . '</div><div style="' . m_t('font-size:12.5px;color:#94A3B8;margin-top:12px') . '">This link works once, for 7 days. Later, sign in at ' . e(w2_cfg()['portal_url']) . ' with this email.<br>リンクは7日間・1回のみ有効です。以降はこのメールアドレスでログインできます。</div></td></tr>' . m_end(), 'Welcome to eStreet! · 承認のお知らせ');
    w2_mail($em, 'You are approved as an eStreet partner / 協力会社として承認されました', $html, "You are approved. Sign in: $link\n協力会社として承認されました。ログイン: $link", [], '', 'eStreet! Partners');
}

/** Admin: tick which trades a partner may get offers for. $hid = the admin's hidden-fields helper. */
function pf_trades_form(string $em, array $p, callable $hid, string $act, string $btn): string {
    $ok = isset($p['trades_ok']) ? $p['trades_ok'] : ($p['profile']['trades'] ?? []);
    $h = '';
    foreach ($p['profile']['trades'] ?? [] as $t) $h .= '<label style="display:inline-flex;gap:6px;align-items:center;margin-right:12px"><input type="checkbox" name="trades_ok[]" value="' . e($t) . '" style="width:auto;margin:0"' . (in_array($t, $ok, true) ? ' checked' : '') . '> ' . e(PF_TRADES[$t][0]) . '</label>';
    return '<form method="post" style="display:inline">' . $hid(['act' => $act, 'email' => $em]) . $h . '<button class="g">' . e($btn) . '</button></form>';
}

/* ---------- insurance ---------- */
/** ok, soon (ends within 30 days), expired or none. */
function pf_ins_status(array $prof): string {
    if (empty($prof['insurance'])) return 'none';
    $x = (string)($prof['ins_expiry'] ?? ''); if ($x === '') return 'none';
    $today = w2_now()->format('Y-m-d');
    if ($x < $today) return 'expired';
    return $x <= (clone w2_now())->modify('+30 days')->format('Y-m-d') ? 'soon' : 'ok';
}
/** Saves an uploaded certificate (image or PDF). Returns the file name, '' if none was sent, or null if it was not usable. */
function pf_cert_save(string $em, $f): ?string {
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name']) || (int)$f['size'] > 10000000) return null;
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string)$f['tmp_name']) ?: '';
    $dir = pf_photo_dir($em); $name = 'cert-' . date('Ymd-His');
    if ($mime === 'application/pdf') return move_uploaded_file((string)$f['tmp_name'], "$dir/$name.pdf") ? "$name.pdf" : null;
    return img_store((string)$f['tmp_name'], "$dir/$name.jpg") ? "$name.jpg" : null;
}
/** Extra checks for cleaning partners: insurance, an end date in the future, and a certificate. */
/** Cover per claim typed by the partner, in yen (understands 1億, 1000万, ¥10,000,000). 0 if unreadable. */
function pf_yen_amount(string $s): int {
    $s = mb_convert_kana($s, 'n'); $s = str_replace([',', '，', ' '], '', $s);
    if (preg_match('/(\d+(?:\.\d+)?)億/u', $s, $m)) return (int)round((float)$m[1] * 100000000);
    if (preg_match('/(\d+(?:\.\d+)?)万/u', $s, $m)) return (int)round((float)$m[1] * 10000);
    return preg_match('/(\d{4,})/', $s, $m) ? (int)$m[1] : 0;
}
/** Partners whose services need insurance: cleaning, and IT, information security and AI. */
function pf_ins_needed(array $prof): bool { return (bool)array_intersect($prof['trades'] ?? [], ['clean', 'it', 'ai']); }
function pf_ins_errors(array $prof): array {
    if (!pf_ins_needed($prof)) return [];
    $tech = (bool)array_intersect($prof['trades'] ?? [], ['it', 'ai']);
    if (!in_array('clean', $prof['trades'] ?? [], true)) {
        $e = [];
        if (empty($prof['insurance'])) $e[] = 'IT, information security and AI: professional indemnity or cyber liability insurance is required · IT・情報セキュリティ・AI：専門職業賠償責任保険またはサイバー保険への加入が必要です';
        elseif (($prof['ins_expiry'] ?? '') === '' || $prof['ins_expiry'] < w2_now()->format('Y-m-d')) $e[] = 'Insurance: the date your policy ends (must be in the future) · 保険期間の満了日（今日以降）';
        if (!empty($prof['insurance']) && empty($prof['ins_cert'])) $e[] = 'Insurance: a photo or PDF of your insurance certificate · 保険証券の写真またはPDF';
        $a = pf_yen_amount((string)($prof['ins_amount'] ?? '')); if (!empty($prof['insurance']) && $a > 0 && $a < 10000000) $e[] = 'IT, information security and AI: cover must be at least ¥10,000,000 per claim · 1請求あたり1,000万円以上の補償が必要です';
        return $e;
    }
    $e = [];
    if ($tech) { $a = pf_yen_amount((string)($prof['ins_amount'] ?? '')); if (!empty($prof['insurance']) && $a > 0 && $a < 10000000) $e[] = 'IT, information security and AI: cover must be at least ¥10,000,000 per claim · 1請求あたり1,000万円以上の補償が必要です'; }
    if (empty($prof['insurance'])) $e[] = 'Cleaning: liability insurance is required · 清掃：賠償責任保険への加入が必要です';
    elseif (($prof['ins_expiry'] ?? '') === '' || $prof['ins_expiry'] < w2_now()->format('Y-m-d')) $e[] = 'Cleaning: the date your policy ends (must be in the future) · 清掃：保険期間の満了日（今日以降）';
    if (!empty($prof['insurance']) && empty($prof['ins_cert'])) $e[] = 'Cleaning: a photo or PDF of your insurance certificate · 清掃：保険証券の写真またはPDF';
    return $e;
}
/** Small chip for the admin partner list. */
function pf_ins_chip(array $p): string {
    if (empty($p['profile']) || !in_array('clean', $p['profile']['trades'] ?? [], true)) return '';
    $st = pf_ins_status($p['profile']);
    return $st === 'ok' ? '' : ' <span class="chip t-' . ($st === 'soon' ? 'amber' : 'red') . '">' . ($st === 'soon' ? 'Insurance ends ' . e($p['profile']['ins_expiry']) : ($st === 'expired' ? 'Insurance expired: offers paused' : 'No insurance: offers paused')) . '</span>';
}
/** Run daily (from the summary job): remind partners 30 days before and on expiry, and tell Jake once. */
function pf_ins_watch(): void {
    foreach (p2_all() as $em => $p) {
        $prof = $p['profile'] ?? null; if (!$prof || empty($prof['insurance']) || ($prof['ins_expiry'] ?? '') === '') continue;
        $st = pf_ins_status($prof); if ($st !== 'soon' && $st !== 'expired') continue;
        $key = $prof['ins_expiry'] . '|' . $st; if (($p['ins_alerted'] ?? '') === $key) continue;
        p2_update($em, function (&$x) use ($key) { $x['ins_alerted'] = $key; });
        $soon = $st === 'soon'; $d = e($prof['ins_expiry']);
        $html = m_simple($soon ? 'Your insurance ends soon · 保険期間満了のお知らせ' : 'Your insurance has expired · 保険期間が満了しました',
            ($soon ? "Your liability insurance on file ends on <b>$d</b>. Please upload your renewed certificate in the partner app (Me tab) before then, so you keep getting offers."
                   : "Your liability insurance on file ended on <b>$d</b>. Offers for cleaning, IT and AI projects are paused until you upload a renewed certificate in the partner app (Me tab).")
            . '<br><br><span style="color:#64748B">' . ($soon ? "ご登録の賠償責任保険は <b>$d</b> に満了します。引き続き清掃案件をご案内できるよう、満了前に更新後の保険証券をパートナーアプリ（登録情報）からアップロードしてください。"
                   : "ご登録の賠償責任保険は <b>$d</b> に満了しました。更新後の保険証券をパートナーアプリ（登録情報）からアップロードいただくまで、清掃案件のご案内を停止します。") . '</span><br><br>' . m_btn(w2_cfg()['portal_url'] . '?tab=profile', 'Open the partner app · アプリを開く &#8594;', 'green'));
        w2_mail($em, $soon ? 'Insurance ends soon / 保険期間満了のお知らせ' : 'Insurance expired: offers paused / 保険期間満了', $html, ($soon ? "Your insurance ends on {$prof['ins_expiry']}. " : "Your insurance ended on {$prof['ins_expiry']}. Cleaning offers are paused. ") . 'Upload your renewed certificate: ' . w2_cfg()['portal_url'] . '?tab=profile', [], '', 'eStreet! Partners');
        w2_alert(($soon ? 'Insurance ends soon: ' : 'Insurance expired: ') . p2_name($em), p2_name($em) . "'s liability insurance " . ($soon ? 'ends on ' : 'ended on ') . $prof['ins_expiry'] . '.' . ($soon ? '' : ' They no longer get cleaning offers until they upload a new certificate.') . ' They were emailed a reminder.');
    }
}

/** Certificate from this request: a new upload, or the one already on file. Adds an error if the upload was unusable. */
function pf_cert_from_request(string $em, array &$prof, array &$errs, string $old = ''): void {
    if (!filter_var($em, FILTER_VALIDATE_EMAIL)) return;
    $c = pf_cert_save($em, $_FILES['ins_cert'] ?? null);
    if ($c === null) { $errs[] = 'The certificate file could not be read. Please send a photo or a PDF under 10 MB. · 保険証券を読み込めませんでした。10MB以下の写真またはPDFを送ってください。'; return; }
    $prev = (string)($_POST['ins_cert_prev'] ?? $old);
    if ($c === '' && preg_match('/^cert-[\d-]+\.(pdf|jpg)$/', $prev) && is_file(pf_photo_dir($em) . '/' . $prev)) $c = $prev;
    $prof['ins_cert'] = $c;
}

/* ---------- partner agreement (業務委託) ---------- */
const PF_TERMS_V = '2026-12-25.2';
/**
 * Agreement sections. 'for' says who a section applies to: all partners, on-site work (cleaning, supply chain, IT and engineering), or cleaning only.
 * Partners see only the sections for the services they provide; the public page shows all of them, grouped.
 */
function pf_terms_secs(): array {
    return [
        ['all', 'Projects and pay', '業務と報酬', 'eStreet offers you projects through the partner app. You are free to accept or decline each one, and you work as an independent business, not an employee. Each work order shows the project, the pay and the payment date, and you get a payment statement for every project.', '当社はパートナーアプリで業務をご案内します。各業務の受託は任意で、貴殿は雇用関係ではなく独立した事業者として業務を行います。業務内容・報酬額・支払期日は各発注書に記載し、業務ごとに支払通知書を発行します。'],
        ['all', 'When you are paid', '報酬の支払期日', 'Each work order shows the payment date. We usually pay one week after the project date, once your completion photos are approved, and never later than 60 days after we accept your work. When a project is work a client has given eStreet, the work order says so, names the date the client pays eStreet, and we pay you within 30 days of that date.', '支払期日は各発注書に記載します。通常は、作業日の1週間後（完了写真の承認後）にお支払いし、遅くとも成果物を受領した日から60日以内です。当社がお客様から受託した業務の再委託である場合は、その旨と元委託支払期日を発注書に記載し、その日から30日以内にお支払いします。'],
        ['all', 'Customers and confidentiality', '顧客情報と守秘', 'Keep everything you learn about customers private, and use it only for the project. That includes their addresses, keys and access codes, and their systems, data, accounts and documents.', 'お客様について知り得た情報は秘密として扱い、当該業務にのみ使用してください。住所・鍵・暗証番号のほか、システム・データ・アカウント・書類も含みます。'],
        ['all', 'Customers you meet through eStreet', 'eStreetを通じて知り合ったお客様', 'While you are a partner and for 12 months after, do not offer or provide services, directly or through anyone else, to a customer you met through an eStreet project, unless eStreet agrees in writing. If you do, you pay eStreet 30% of everything that customer pays you or your business in the 12 months after the first such work. This is a fair estimate of eStreet\'s loss, not a penalty.', 'パートナーである期間およびその終了後12か月間は、当社の書面による同意なく、当社の案件を通じて知り合ったお客様に対し、直接または第三者を通じて業務を提供・営業しないでください。これに反した場合、最初の取引から12か月間に当該お客様が貴殿（貴社）に支払った金額の30%を当社にお支払いいただきます。これは当社の損害の合理的な見積もりです。'],
        ['all', 'Photos and work samples', '写真・実績資料', 'eStreet may use the photos and videos you take on eStreet projects, and the work samples you send us, to check quality and in eStreet\'s marketing. We never show people, names, addresses or anything that identifies a customer. Tell us if a photo or sample must not be used.', '当社は、当社業務で貴殿が撮影した写真・動画および貴殿が提出した実績資料を、品質確認および当社の広告・宣伝に使用できるものとします。人物・氏名・住所などお客様を特定できるものは掲載しません。使用を控えるべき写真・資料がある場合はお知らせください。'],
        ['all', 'Your own business', '独立した事業者として', 'You run your own business and decide how and when to do each project you accept. You use your own tools and methods, and you may work for others (the "Customers you meet" section still applies). You are responsible for your own taxes, invoicing, registrations and insurance. eStreet does not provide social insurance, paid leave or other employee benefits.', '貴殿は独立した事業者として、受託した業務の進め方・時間を自ら決定します。道具・方法は貴殿が用意し、他社の業務も行えます（ただし「eStreetを通じて知り合ったお客様」の条項は適用されます）。税金・請求・登録・保険は貴殿の責任で行ってください。当社は社会保険・有給休暇その他の従業員向けの福利厚生を提供しません。'],
        ['all', 'Right to work', '就労資格', 'You confirm that you are legally allowed to do the work you accept, and so is anyone you send. Tell us promptly if that changes. We may pause offers until it is sorted out.', '貴殿および貴殿が派遣する者が、引き受ける業務を行う法的な資格を有していることを確認してください。変更があった場合は速やかにお知らせください。解決するまで、案件のご案内を停止することがあります。'],
        ['all', 'Based in Japan', '日本国内在住・所在', 'We only take partners who live in Japan, or whose business is based in Japan, at the time they apply and for as long as they are a partner. Tell us if you move away.', '応募時およびパートナーである期間中、日本国内に居住している方、または事業所が日本国内にある方のみをパートナーとして受け入れます。日本を離れる場合はお知らせください。'],
        ['all', 'Payment details', 'お支払い', 'We pay by bank transfer to the account you gave us in the partner app, in your name or your business\'s name. We do not pay a stand-in. Keep your bank, invoice-registration and contact details up to date, and tell us of any change in the same month.', '報酬は、パートナーアプリでご登録いただいた貴殿（または貴社）名義の口座への銀行振込でお支払いします。第三者（代理人）への支払いはしません。口座・インボイス登録・連絡先に変更があった場合は、同じ月内にお知らせください。'],
        ['all', 'People you send', '再委託・従業者', 'You are responsible for anyone you send to a project: their work, conduct, right to work, and keeping customer information private. You may not hand a project to someone else or transfer this agreement without our written OK.', '貴殿が業務に派遣する者の業務・行動・就労資格・お客様情報の守秘について、貴殿が責任を負います。当社の書面による同意なく、業務を第三者に委託したり、本規約上の地位を譲渡したりすることはできません。'],
        ['all', 'Customer information in more detail', 'お客様情報の取扱い', 'Use customer information only for the project. Do not copy it, keep it after the project, or post photos, videos or details of a customer\'s home, premises or systems anywhere public. If information is lost or seen by the wrong person, tell us the same day. This continues after this agreement ends.', 'お客様の情報は当該業務のためにのみ使用してください。複製、業務終了後の保管、お客様の住居・施設・システムに関する写真・動画・情報の公開はしないでください。情報の紛失や第三者への漏えいがあった場合は、当日中にお知らせください。本条は本規約の終了後も有効です。'],
        ['all', 'Your work is yours to give', '成果物', 'You confirm that what you deliver is your own work or properly licensed, and does not break anyone\'s rights. You give eStreet and the customer the right to use the deliverables for the project.', '納品物が貴殿自身の成果物または適法にライセンスされたものであり、第三者の権利を侵害しないことを確認してください。当該業務のため、当社およびお客様が納品物を使用する権利を許諾してください。'],
        ['all', 'No links to crime groups', '反社会的勢力の排除', 'You confirm that you and your people have no links to organised crime groups. If that is not true, we may end this agreement at once.', '貴殿および貴殿の従業者が反社会的勢力と関係がないことを確認してください。これに反する場合、当社は直ちに本規約に基づく取引を終了できます。'],
        ['all', 'Changes to these terms', '規約の変更', 'We may update these terms. We will tell you in the partner app and by email at least 30 days before a change applies, and you can end the agreement if you do not agree. Projects you have already accepted stay under the terms they were accepted under.', '当社は本規約を変更することがあります。変更の少なくとも30日前に、パートナーアプリおよびメールでお知らせします。変更に同意されない場合は、取引を終了できます。受託済みの業務には、受託時の規約が適用されます。'],
        ['all', 'Ending', '終了', 'Either side can end this agreement at any time by email. Projects already accepted are completed and paid as agreed.', 'いずれの当事者も、メールでの通知によりいつでも本規約に基づく取引を終了できます。受託済みの業務は、合意どおり完了・支払いを行います。'],
        ['site', 'Damage, loss and theft', '破損・紛失・盗難', 'When you work at a customer\'s premises or handle their property, you are responsible for damage to, or loss or theft of, customers\' property caused by you or anyone you send. Report any incident to eStreet the same day with photos, and work with eStreet, the customer and the insurers. If eStreet pays a customer for something you caused, you or your insurer repay eStreet.', 'お客様の施設で作業する場合やお客様の財物を取り扱う場合、貴殿または貴殿が派遣した者によるお客様の財物の破損・紛失・盗難については、貴殿が責任を負います。事故があった場合は当日中に写真を添えて当社に報告し、当社・お客様・保険会社の対応にご協力ください。貴殿の責による損害を当社がお客様に支払った場合は、貴殿または貴殿の保険会社が当社に弁済するものとします。'],
        ['tech', 'Insurance for IT, information security and AI work', 'IT・情報セキュリティ・AI業務の保険', 'Partners who work on customers\' systems, networks or data keep professional indemnity or cyber liability insurance of at least ¥10,000,000 per claim for as long as they are a partner, and upload the renewed certificate before it ends. These offers pause while there is no valid certificate.', 'お客様のシステム・ネットワーク・データを取り扱うパートナーは、パートナーである期間中、1請求あたり1,000万円以上の専門職業賠償責任保険またはサイバー保険に加入し、満了前に更新後の保険証券をアップロードしてください。有効な保険証券がない間は、該当する案件のご案内を停止します。'],
        ['clean', 'Insurance for cleaning', '清掃の保険', 'Cleaning partners keep liability insurance that covers damage to customers\' property for as long as they are a partner, and upload the renewed certificate before it ends. Cleaning offers pause while there is no valid certificate.', '清掃パートナーは、パートナーである期間中、お客様の財物への損害を補償する賠償責任保険に加入し、満了前に更新後の保険証券をアップロードしてください。有効な保険証券がない間は、清掃案件のご案内を停止します。'],
    ];
}
/** Which section groups apply to a partner with these services. Empty list = show everything (public page). */
function pf_terms_groups(array $trades): array {
    if (!$trades) return ['all', 'site', 'tech', 'clean'];
    $g = ['all'];
    if (array_intersect($trades, ['clean', 'wh', 'it'])) $g[] = 'site';
    if (array_intersect($trades, ['it', 'ai'])) $g[] = 'tech';
    if (in_array('clean', $trades, true)) $g[] = 'clean';
    return $g;
}
function pf_terms_html(array $trades = []): string {
    $grp = pf_terms_groups($trades); $pub = !$trades;
    $lab = ['all' => ['Every partner', '全パートナー共通'], 'site' => ['Work at a customer\'s premises: cleaning, supply chain, IT and engineering', 'お客様先での作業：清掃・サプライチェーン・IT・エンジニアリング'], 'tech' => ['IT, information security and AI partners', 'IT・情報セキュリティ・AIパートナー'], 'clean' => ['Cleaning partners only', '清掃パートナーのみ']];
    $h = '<h2 style="margin-top:0">Partner agreement · 協力会社規約（業務委託）</h2><p class="muted">Version ' . PF_TERMS_V . ($pub ? '. Partners only see the sections for the services they provide. · 各パートナーには、対応業務に関係する条項のみ表示されます。' : '') . '</p>';
    $n = 0; $last = '';
    foreach (pf_terms_secs() as [$for, $en, $ja, $te, $tj]) {
        if (!in_array($for, $grp, true)) continue;
        if ($pub && $for !== $last) $h .= '<p class="muted" style="margin:14px 0 0;font-weight:700">' . e($lab[$for][0] . ' · ' . $lab[$for][1]) . '</p>';
        $last = $for; $n++;
        $h .= '<h3 class="sec">' . $n . '. ' . e($en) . ' · ' . e($ja) . '</h3><p style="margin:4px 0">' . e($te) . '</p><p class="muted" style="margin:4px 0 0">' . e($tj) . '</p>';
    }
    return $h;
}
function pf_terms_sum(array $trades): string {
    $g = pf_terms_groups($trades);
    $en = ['pay and payment dates', 'working as an independent business', 'right to work', 'confidentiality and customer data', 'working with customers you meet through eStreet', 'photos and work samples', 'changes to the terms']; $ja = ['報酬と支払期日', '独立した事業者としての業務', '就労資格', '守秘・お客様情報', '当社のお客様との直接取引', '写真・実績資料', '規約の変更'];
    if (in_array('site', $g, true)) { $en[] = 'damage and theft on site'; $ja[] = '現場での破損・盗難'; }
    if (in_array('tech', $g, true)) { $en[] = 'insurance for IT and AI work'; $ja[] = 'IT・AI業務の保険'; }
    if (in_array('clean', $g, true)) { $en[] = 'insurance for cleaning'; $ja[] = '清掃の保険'; }
    return 'It covers ' . implode(', ', array_slice($en, 0, -1)) . ' and ' . end($en) . '. · ' . implode('、', $ja) . 'について定めています。';
}
/** On the application form: the agreement for the service picked in step 1 (hidden until one is picked). */
function pf_terms_pick(): string {
    $h = '<div class="muted" style="margin-top:14px">Partner agreement for your service · 選択した業務の協力会社規約</div><div style="border:1px solid #E5E7EB;border-radius:12px;padding:12px 14px;margin:6px 0 8px;max-height:340px;overflow:auto;background:#FAFBFC">';
    foreach (array_keys(PF_TRADES) as $t) $h .= '<div data-trade="' . $t . '">' . pf_terms_html([$t]) . '</div>';
    return $h . '</div>';
}
/** Shown at the top of the partner app until the partner accepts the current agreement. */
function pf_terms_banner(array $P): string {
    if (($P['terms']['v'] ?? '') === PF_TERMS_V) return '';
    return '<div class="card p" style="border:2px solid #F59E0B"><b>Please read and accept our partner agreement · 協力会社規約への同意のお願い</b><p class="muted" style="margin:6px 0">' . pf_terms_sum($P['profile']['trades'] ?? []) . '</p><details><summary>Read the agreement · 規約を読む</summary>' . pf_terms_html($P['profile']['trades'] ?? []) . '</details><form method="post" style="margin-top:10px"><input type="hidden" name="csrf" value="' . csrf2() . '"><input type="hidden" name="act" value="terms_accept"><button class="k">I accept · 同意する</button></form></div>';
}
