<?php
/**
 * Case studies made from finished cleaning projects.
 *
 *  - When the photo report is sent, a draft case study is made automatically (cs_draft).
 *  - Jake checks it in admin (title, intro, which photos), then publishes it with one click.
 *  - Published pages live at /cleaning/en/case-studies/<slug>/ and /cleaning/ja/case-studies/<slug>/,
 *    with Article and BreadcrumbList structured data, and are listed in /cleaning/sitemap-cases.xml.
 *  - Never shown: the customer's name, email, phone, street address, project code, prices, hours or crew size.
 *    Only the ward or city, the month, the service, the home size and the before and after photos.
 */
require_once __DIR__ . '/pf2.php';

const CS_FILE = 'casestudies.json';
const CS_WARDS = ['千代田' => 'Chiyoda', '中央' => 'Chuo', '港' => 'Minato', '新宿' => 'Shinjuku', '文京' => 'Bunkyo', '台東' => 'Taito', '墨田' => 'Sumida', '江東' => 'Koto', '品川' => 'Shinagawa', '目黒' => 'Meguro', '大田' => 'Ota', '世田谷' => 'Setagaya', '渋谷' => 'Shibuya', '中野' => 'Nakano', '杉並' => 'Suginami', '豊島' => 'Toshima', '北' => 'Kita', '荒川' => 'Arakawa', '板橋' => 'Itabashi', '練馬' => 'Nerima', '足立' => 'Adachi', '葛飾' => 'Katsushika', '江戸川' => 'Edogawa'];
const CS_CITIES = ['横浜' => 'Yokohama', '川崎' => 'Kawasaki', '相模原' => 'Sagamihara', 'さいたま' => 'Saitama', '川口' => 'Kawaguchi', '千葉' => 'Chiba', '船橋' => 'Funabashi', '市川' => 'Ichikawa', '浦安' => 'Urayasu', '松戸' => 'Matsudo', '柏' => 'Kashiwa', '武蔵野' => 'Musashino', '三鷹' => 'Mitaka', '調布' => 'Chofu', '府中' => 'Fuchu', '町田' => 'Machida', '八王子' => 'Hachioji', '立川' => 'Tachikawa', 'つくば' => 'Tsukuba', '宇都宮' => 'Utsunomiya', '高崎' => 'Takasaki', '前橋' => 'Maebashi'];
const CS_SVC = [
    'move' => ['Move-out cleaning', '退去清掃'], 'deep' => ['Deep cleaning', '徹底清掃'], 'minpaku' => ['Minpaku turnover cleaning', '民泊清掃'],
    'water' => ['Kitchen and bathroom cleaning', '水回り清掃'], 'office' => ['Office cleaning', 'オフィス清掃'], 'std' => ['House cleaning', 'ハウスクリーニング'],
    'post' => ['Post-construction cleaning', '竣工清掃'], '' => ['Cleaning', '清掃'],
];

function cs_db(): array { return w2_read(CS_FILE, []); }
function cs_save(array $d): void { w2_write(CS_FILE, $d); }
function cs_root(): string { return dirname(__DIR__) . '/public_html/cleaning'; }

/** Ward or city only, never the street. [en, ja] or null. */
function cs_place(array $j): ?array {
    $w = (string)($j['where'] ?? '');
    foreach (CS_WARDS as $ja => $en) if (preg_match('/(?<!\p{Han})' . $ja . '区/u', $w) || preg_match('/\b' . $en . '-?ku\b/i', $w)) return [$en . '-ku, Tokyo', $ja . '区'];
    foreach (CS_CITIES as $ja => $en) if (str_contains($w, $ja . '市') || preg_match('/\b' . $en . '\b/i', $w)) return [$en, $ja . '市'];
    $p = pf_job_pref($j); if ($p && $p !== 'その他') return [PF_AREAS[$p], $p];
    return null;
}
function cs_svc(array $j): string {
    $t = pf_job_text($j);
    if (preg_match('/post-?\s?construction|after construction|竣工|工事後/u', $t)) return 'post';
    return pf_job_svc($j) ?? '';
}
/** Areas that have both a before and an after photo. [[en, ja, beforeFile, afterFile]] */
function cs_pairs(array $j): array {
    $o = [];
    foreach ($j['checklist'] as $t) if (!empty($t['before']) && !empty($t['after'])) {
        $b = basename($t['before'][0]['f']); $a = basename(end($t['after'])['f']);
        if (is_file(j2_dir($j['code']) . "/$b") && is_file(j2_dir($j['code']) . "/$a")) $o[] = [$t['en'], $t['ja'], $b, $a];
    }
    return $o;
}
function cs_slugify(string $s): string { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-'); }
function cs_list_en(array $x): string { $n = count($x); return $n < 2 ? (string)($x[0] ?? '') : implode(', ', array_slice($x, 0, -1)) . ' and ' . $x[$n - 1]; }

/** Make (or remake) the draft for a project. Returns '' or a reason. Leaves published case studies alone. */
function cs_draft(string $code, bool $force = false): string {
    $j = j2_load($code); if (!$j) return 'Project not found.';
    if (($j['type'] ?? '') !== 'CL') return 'Case studies are made for cleaning projects only.';
    if (($j['business'] ?? 'estreet') !== 'estreet') return 'Case studies are only for eStreet! projects.';
    $pairs = cs_pairs($j); if (!$pairs) return 'No before and after photos.';
    $d = cs_db(); $cur = $d[$code] ?? null;
    if ($cur && ($cur['status'] === 'published' || !$force)) return $cur['status'] === 'published' ? 'Already published.' : '';
    $svc = cs_svc($j); [$sen, $sja] = CS_SVC[$svc]; $size = pf_job_size($j); $pl = cs_place($j);
    $mo = $j['day'] ? new DateTime($j['day']) : new DateTime(); $monEn = $mo->format('F Y'); $monJa = $mo->format('Y年n月');
    $areasEn = array_map(fn($p) => mb_strtolower($p[0]), $pairs); $areasJa = array_column($pairs, 1);
    $what = $size ? ($size === '1R' ? 'studio apartment' : "$size apartment") : 'home';
    $whatJa = $size ? ($size === '1R' ? 'ワンルーム' : $size) : 'お住まい';
    $titleEn = $sen . ' for a ' . $what . ($pl ? ' in ' . $pl[0] : '');
    $titleJa = ($pl ? $pl[1] . 'の' : '') . $whatJa . 'の' . $sja;
    $introEn = ($svc === '' ? 'A cleaning project' : 'A ' . strtolower($sen) . ' project') . ' in ' . ($pl ? $pl[0] : 'the Tokyo area') . ', ' . $monEn . '. Our partner team cleaned the ' . cs_list_en($areasEn) . ', and photographed every area before and after. Here is what changed.';
    $introJa = $monJa . '、' . ($pl ? $pl[1] : '首都圏') . 'での' . $sja . 'の事例です。' . implode('・', $areasJa) . 'を清掃し、すべての箇所を作業前と作業後に撮影しました。';
    $slug = cs_slugify($sen . '-' . ($size ?? '') . '-' . ($pl[0] ?? 'tokyo') . '-' . $mo->format('Y-m')) . '-' . substr(md5($code), 0, 4);
    $d[$code] = ['code' => $code, 'slug' => $cur['slug'] ?? $slug, 'status' => 'draft', 'svc' => $svc, 'size' => $size, 'place' => $pl, 'month' => $mo->format('Y-m'),
        'title_en' => $titleEn, 'title_ja' => $titleJa, 'intro_en' => $introEn, 'intro_ja' => $introJa,
        'pairs' => $pairs, 'skip' => [], 'created' => $cur['created'] ?? date('c'), 'updated' => date('c'), 'published' => null];
    cs_save($d);
    return '';
}

/** Page HTML. $preview = image URLs from admin, not public. */
function cs_html(array $c, string $l, ?string $previewBase = null): string {
    $ja = $l === 'ja'; $o = $ja ? 'en' : 'ja'; $base = 'https://estreet.jp/cleaning/';
    $url = $base . "$l/case-studies/{$c['slug']}/"; $alt = $base . "$o/case-studies/{$c['slug']}/";
    $title = $c[$ja ? 'title_ja' : 'title_en']; $intro = $c[$ja ? 'intro_ja' : 'intro_en'];
    [$sen, $sja] = CS_SVC[$c['svc']] ?? CS_SVC['']; $pl = $c['place']; $mo = new DateTime($c['month'] . '-01');
    $pairs = array_values(array_filter($c['pairs'], fn($p, $i) => !in_array($i, $c['skip'] ?? [], true), ARRAY_FILTER_USE_BOTH));
    $img = fn($i, $s) => $previewBase !== null ? $previewBase . rawurlencode($s === 'b' ? $pairs[$i][2] : $pairs[$i][3]) : "/cleaning/case-studies/img/{$c['slug']}/" . ($i + 1) . ($s === 'b' ? '-before' : '-after') . '.jpg';
    $placeTxt = $pl ? ($ja ? $pl[1] : $pl[0]) : ($ja ? '首都圏' : 'Tokyo area');
    $desc = $ja ? $intro : $sen . ' for a ' . ($c['size'] ?? 'home') . ' in ' . $placeTxt . ', ' . $mo->format('F Y') . '. Before and after photos of the ' . cs_list_en(array_map(fn($p) => mb_strtolower($p[0]), $pairs)) . '.';
    $L = fn($en, $j) => $ja ? $j : $en;
    $glance = '<dl class="cs-g"><div><dt>' . $L('Service', 'サービス') . '</dt><dd>' . e($ja ? $sja : $sen) . '</dd></div>'
        . ($c['size'] ? '<div><dt>' . $L('Home', '間取り') . '</dt><dd>' . e($c['size']) . '</dd></div>' : '')
        . '<div><dt>' . $L('Area', 'エリア') . '</dt><dd>' . e($placeTxt) . '</dd></div>'
        . '<div><dt>' . $L('When', '時期') . '</dt><dd>' . e($ja ? $mo->format('Y年n月') : $mo->format('F Y')) . '</dd></div>'
        . '<div><dt>' . $L('Areas cleaned', '清掃箇所') . '</dt><dd>' . e($ja ? implode('・', array_column($pairs, 1)) : implode(', ', array_column($pairs, 0))) . '</dd></div></dl>';
    $figs = '';
    foreach ($pairs as $i => $p) {
        $nm = $ja ? $p[1] : $p[0];
        $figs .= '<section class="cs-a"><h2>' . e($nm) . '</h2><div class="cs-p">'
            . '<figure><img src="' . e($img($i, 'b')) . '" alt="' . e($ja ? "{$placeTxt}の{$nm}（清掃前）" : "$nm before cleaning, $placeTxt") . '" loading="lazy" width="1200" height="900"><figcaption>' . $L('Before', '作業前') . '</figcaption></figure>'
            . '<figure><img src="' . e($img($i, 'a')) . '" alt="' . e($ja ? "{$placeTxt}の{$nm}（清掃後）" : "$nm after cleaning, $placeTxt") . '" loading="lazy" width="1200" height="900"><figcaption class="af">' . $L('After', '作業後') . '</figcaption></figure></div></section>';
    }
    $how = $ja
        ? '<h2>今回の作業について</h2><p>' . e(implode('・', array_column($pairs, 1))) . 'の' . count($pairs) . 'か所を清掃しました。作業前と作業後にすべての箇所を撮影し、お客様には写真レポートをお送りしています。eStreet!の清掃は、当社が選定した提携パートナーが行います。</p>'
        : '<h2>How we did it</h2><p>We cleaned ' . count($pairs) . ' areas: the ' . e(cs_list_en(array_map(fn($p) => mb_strtolower($p[0]), $pairs))) . '. Every area was photographed before and after, and the customer received a private photo report. eStreet! cleaning is carried out by our vetted delivery partners.</p>';
    $faq = $ja
        ? [['料金はどのくらいですか？', '料金はサービスと間取りによって異なります。写真をお送りいただければ、無料でお見積もりします。'], ['作業後の写真はもらえますか？', 'はい。すべてのご予約で、作業前と作業後の写真レポートをお送りします。']]
        : [['How much does this cost?', 'The price depends on the service and the size of the home. Send us a few photos for a free quote.'], ['Do I get photos after the cleaning?', 'Yes. Every booking comes with a before and after photo report.']];
    $faqH = ''; foreach ($faq as [$q, $a]) $faqH .= '<details><summary>' . e($q) . '</summary><p>' . e($a) . '</p></details>';
    $ld = ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'Article', 'headline' => $title, 'description' => $desc, 'inLanguage' => $ja ? 'ja' : 'en', 'url' => $url, 'mainEntityOfPage' => $url,
         'datePublished' => substr($c['published'] ?? $c['updated'], 0, 10), 'dateModified' => substr($c['updated'], 0, 10),
         'image' => array_map(fn($i) => 'https://estreet.jp' . $img($i, 'a'), array_keys($pairs)),
         'author' => ['@id' => 'https://estreet.jp/#org'], 'publisher' => ['@id' => 'https://estreet.jp/#org'],
         'about' => ['@type' => 'Service', 'name' => $ja ? $sja : $sen, 'provider' => ['@id' => 'https://estreet.jp/#org'], 'areaServed' => ['@type' => 'Place', 'name' => $pl ? ($ja ? $pl[1] : $pl[0]) : 'Tokyo']]],
        ['@type' => 'Organization', '@id' => 'https://estreet.jp/#org', 'name' => 'eStreet!', 'url' => 'https://estreet.jp/', 'logo' => 'https://estreet.jp/assets/estreet-logo.png'],
        ['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => $L('Home', 'ホーム'), 'item' => $base . "$l/"],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $L('Case studies', '施工事例'), 'item' => $base . "$l/case-studies/"],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $title, 'item' => $url]]],
        ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($x) => ['@type' => 'Question', 'name' => $x[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $x[1]]], $faq)]]];
    $body = '<div class="crumb"><a href="/cleaning/' . $l . '/">' . $L('Home', 'ホーム') . '</a> / <a href="/cleaning/' . $l . '/case-studies/">' . $L('Case studies', '施工事例') . '</a></div>'
        . '<span class="cs-eye">' . $L('Case study', '施工事例') . '</span><h1>' . e($title) . '</h1><p class="lede">' . e($intro) . '</p>'
        . '<div class="qa"><b>' . $L('At a glance', '概要') . '</b>' . $glance . '</div>'
        . $figs . $how
        . '<div class="cs-cta"><div><b>' . $L('Want the same result?', '同じ仕上がりをご希望ですか？') . '</b><span>' . $L('Send us a few photos for a free quote, in English or Japanese.', '写真を送るだけで無料お見積もり。日本語・英語対応。') . '</span></div><a class="btn" href="/cleaning/' . $l . '/quote/">' . $L('Get a free quote', '無料見積もり') . '</a></div>'
        . '<h2>' . $L('Questions', 'よくある質問') . '</h2>' . $faqH
        . '<p class="note">' . $L('Photos are published without people, names, addresses or anything that identifies the customer or their home.', '写真は、人物・氏名・住所など、お客様やお住まいを特定できる情報を含まない形で掲載しています。') . '</p>';
    return cs_shell($title . ' | eStreet!', $desc, $url, $alt, $l, $body, $ld, $previewBase === null ? 'https://estreet.jp' . $img(0, 'a') : '');
}
function cs_shell(string $title, string $desc, string $url, ?string $alt, string $l, string $body, array $ld, string $ogimg = ''): string {
    $ja = $l === 'ja'; $o = $ja ? 'en' : 'ja';
    $alts = $alt ? '<link rel="alternate" hreflang="' . $l . '" href="' . e($url) . '"><link rel="alternate" hreflang="' . $o . '" href="' . e($alt) . '"><link rel="alternate" hreflang="x-default" href="' . e($ja ? $alt : $url) . '">' : '';
    return '<!doctype html><html lang="' . $l . '"><head><meta charset="utf-8"><link rel="icon" href="/cleaning/assets/favicon.png"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . e($title) . '</title><meta name="description" content="' . e($desc) . '"><link rel="canonical" href="' . e($url) . '">' . $alts
        . '<meta property="og:type" content="article"><meta property="og:title" content="' . e($title) . '"><meta property="og:description" content="' . e($desc) . '"><meta property="og:url" content="' . e($url) . '">' . ($ogimg ? '<meta property="og:image" content="' . e($ogimg) . '">' : '')
        . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;800&family=Instrument+Serif:ital@1&family=Noto+Sans+JP:wght@400;700&display=swap">'
        . '<style>body{margin:0;font:400 17px/1.7 "Plus Jakarta Sans","Noto Sans JP",-apple-system,sans-serif;color:#0F172A;background:#F6F8FB}a{color:#1D4ED8}.top{background:#0A0F1C;padding:12px 20px;display:flex;justify-content:space-between;align-items:center}'
        . '.logo{display:inline-flex;align-items:center;gap:12px;color:#fff;text-decoration:none;font-weight:800;font-size:1.15rem;letter-spacing:-.02em}.logo img{width:34px;height:34px;padding-right:12px;border-right:1px solid rgba(255,255,255,.28)}.logo b{font:italic 400 1.5em/0 "Instrument Serif",Georgia,serif;color:#EF5350;margin-left:1px}.top .lang{color:#CBD5E1;text-decoration:none;font-size:14px}'
        . 'main{max-width:860px;margin:0 auto;padding:24px 20px 48px}.crumb{font-size:14px;color:#64748B}.crumb a{color:#64748B}.cs-eye{display:inline-block;margin-top:14px;font-size:12px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#E53935}h1{font-size:clamp(28px,5vw,40px);line-height:1.2;margin:6px 0 10px;letter-spacing:-.02em}h2{font-size:22px;margin:32px 0 12px}.lede{font-size:19px;color:#334155}'
        . '.qa{background:#fff;border:1px solid #E2E8F0;border-radius:16px;padding:16px 18px;margin:20px 0}.qa>b{font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#64748B}.cs-g{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:10px 0 0}.cs-g dt{font-size:13px;color:#64748B}.cs-g dd{margin:0;font-weight:600}'
        . '.cs-p{display:grid;grid-template-columns:1fr 1fr;gap:12px}@media(max-width:560px){.cs-p{grid-template-columns:1fr}}figure{margin:0;position:relative}figure img{width:100%;height:auto;aspect-ratio:4/3;object-fit:cover;border-radius:14px;display:block;background:#E2E8F0}figcaption{position:absolute;top:10px;left:10px;background:rgba(15,23,42,.8);color:#fff;font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;padding:4px 10px;border-radius:99px}figcaption.af{background:#059669}'
        . '.cs-cta{display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap;background:#0F172A;color:#fff;border-radius:18px;padding:20px 22px;margin:32px 0}.cs-cta span{display:block;color:#CBD5E1;font-size:15px}.btn{display:inline-block;background:#E53935;color:#fff;text-decoration:none;font-weight:800;border-radius:12px;padding:12px 20px}'
        . 'details{background:#fff;border:1px solid #E2E8F0;border-radius:12px;padding:12px 16px;margin:8px 0}summary{font-weight:700;cursor:pointer}.note{font-size:14px;color:#64748B;margin-top:28px}.cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:16px;margin-top:20px}.card{background:#fff;border:1px solid #E2E8F0;border-radius:16px;overflow:hidden;text-decoration:none;color:inherit}.card img{width:100%;aspect-ratio:4/3;object-fit:cover;display:block}.card div{padding:12px 14px}.card span{font-size:13px;color:#64748B}'
        . 'footer{text-align:center;font-size:14px;color:#64748B;padding:24px}footer a{color:#64748B;margin:0 8px}</style>'
        . '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script></head><body>'
        . '<div class="top"><a class="logo" href="/cleaning/' . $l . '/" aria-label="eStreet!"><img src="/cleaning/assets/estreet-logo.png" alt="" width="34" height="34"><span>eStreet<b>!</b></span></a>' . ($alt ? '<a class="lang" href="' . e(parse_url($alt, PHP_URL_PATH)) . '" hreflang="' . $o . '">' . ($ja ? 'English' : '日本語') . '</a>' : '') . '</div>'
        . '<main>' . $body . '</main><footer><a href="/cleaning/' . $l . '/">eStreet!</a><a href="/cleaning/' . $l . '/case-studies/">' . ($ja ? '施工事例' : 'Case studies') . '</a><a href="/cleaning/' . $l . '/quote/">' . ($ja ? '無料見積もり' : 'Free quote') . '</a><a href="/privacy.html">' . ($ja ? 'プライバシー' : 'Privacy') . '</a><br>© ' . date('Y') . ' eStreet Technologies</footer></body></html>';
}

/** Copy a photo for the web: re-saved without camera data (location, device), at most 1200 px wide. */
function cs_img(string $src, string $dest): bool {
    $im = @imagecreatefromstring((string)file_get_contents($src)); if (!$im) return false;
    $w = imagesx($im); $h = imagesy($im); $s = min(1, 1200 / $w);
    $o = imagecreatetruecolor((int)round($w * $s), (int)round($h * $s)); imagecopyresampled($o, $im, 0, 0, 0, 0, imagesx($o), imagesy($o), $w, $h);
    @mkdir(dirname($dest), 0755, true); return imagejpeg($o, $dest, 82);
}
function cs_publish(string $code): string {
    $d = cs_db(); $c = $d[$code] ?? null; if (!$c) return 'No draft.';
    $pairs = array_values(array_filter($c['pairs'], fn($p, $i) => !in_array($i, $c['skip'] ?? [], true), ARRAY_FILTER_USE_BOTH));
    if (!$pairs) return 'Keep at least one area with photos.';
    $r = cs_root(); $dir = "$r/case-studies/img/{$c['slug']}";
    foreach (glob("$dir/*.jpg") ?: [] as $f) @unlink($f);
    foreach ($pairs as $i => $p) foreach (['before' => 2, 'after' => 3] as $s => $k) if (!cs_img(j2_dir($code) . '/' . $p[$k], "$dir/" . ($i + 1) . "-$s.jpg")) return 'Could not copy a photo.';
    $c['status'] = 'published'; $c['published'] = $c['published'] ?? date('c'); $c['updated'] = date('c'); $d[$code] = $c; cs_save($d);
    foreach (['en', 'ja'] as $l) { @mkdir("$r/$l/case-studies/{$c['slug']}", 0755, true); file_put_contents("$r/$l/case-studies/{$c['slug']}/index.html", cs_html($c, $l)); }
    cs_rebuild();
    return '';
}
function cs_unpublish(string $code): string {
    $d = cs_db(); $c = $d[$code] ?? null; if (!$c || $c['status'] !== 'published') return 'Not published.';
    $r = cs_root();
    foreach (['en', 'ja'] as $l) { @unlink("$r/$l/case-studies/{$c['slug']}/index.html"); @rmdir("$r/$l/case-studies/{$c['slug']}"); }
    foreach (glob("$r/case-studies/img/{$c['slug']}/*.jpg") ?: [] as $f) @unlink($f); @rmdir("$r/case-studies/img/{$c['slug']}");
    $c['status'] = 'draft'; $d[$code] = $c; cs_save($d); cs_rebuild();
    return '';
}
/** The two list pages and the case-study sitemap. */
function cs_rebuild(): void {
    $r = cs_root(); $pub = array_filter(cs_db(), fn($c) => $c['status'] === 'published'); uasort($pub, fn($a, $b) => strcmp($b['month'] . $b['published'], $a['month'] . $a['published']));
    foreach (['en', 'ja'] as $l) {
        $ja = $l === 'ja'; $cards = '';
        foreach ($pub as $c) $cards .= '<a class="card" href="/cleaning/' . $l . '/case-studies/' . $c['slug'] . '/"><img src="/cleaning/case-studies/img/' . $c['slug'] . '/1-after.jpg" alt="" loading="lazy"><div><b>' . e($c[$ja ? 'title_ja' : 'title_en']) . '</b><br><span>' . e($ja ? (new DateTime($c['month'] . '-01'))->format('Y年n月') : (new DateTime($c['month'] . '-01'))->format('F Y')) . '</span></div></a>';
        $t = $ja ? '施工事例｜作業前・作業後の写真' : 'Cleaning case studies: before and after photos';
        $desc = $ja ? '東京・首都圏でeStreet!が行った清掃の事例を、作業前・作業後の写真でご紹介します。' : 'Real cleaning projects by eStreet! across Tokyo and Kanto, with before and after photos of every area.';
        $url = "https://estreet.jp/cleaning/$l/case-studies/"; $alt = 'https://estreet.jp/cleaning/' . ($ja ? 'en' : 'ja') . '/case-studies/';
        $ld = ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => $t, 'url' => $url, 'inLanguage' => $l,
            'hasPart' => array_values(array_map(fn($c) => ['@type' => 'Article', 'headline' => $c[$ja ? 'title_ja' : 'title_en'], 'url' => "https://estreet.jp/cleaning/$l/case-studies/{$c['slug']}/"], $pub))];
        @mkdir("$r/$l/case-studies", 0755, true);
        file_put_contents("$r/$l/case-studies/index.html", cs_shell($t . ' | eStreet!', $desc, $url, $alt, $l,
            '<div class="crumb"><a href="/cleaning/' . $l . '/">' . ($ja ? 'ホーム' : 'Home') . '</a> / ' . ($ja ? '施工事例' : 'Case studies') . '</div><h1>' . e($t) . '</h1><p class="lede">' . e($desc) . '</p>'
            . ($cards ? '<div class="cards">' . $cards . '</div>' : '<p>' . ($ja ? '事例は近日公開予定です。' : 'Case studies are coming soon.') . '</p>'), $ld));
    }
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
    $u = fn($p, $m) => '<url><loc>https://estreet.jp/cleaning/en/' . $p . '</loc><lastmod>' . $m . '</lastmod><xhtml:link rel="alternate" hreflang="en" href="https://estreet.jp/cleaning/en/' . $p . '"/><xhtml:link rel="alternate" hreflang="ja" href="https://estreet.jp/cleaning/ja/' . $p . '"/></url>' . "\n"
        . '<url><loc>https://estreet.jp/cleaning/ja/' . $p . '</loc><lastmod>' . $m . '</lastmod><xhtml:link rel="alternate" hreflang="en" href="https://estreet.jp/cleaning/en/' . $p . '"/><xhtml:link rel="alternate" hreflang="ja" href="https://estreet.jp/cleaning/ja/' . $p . '"/></url>' . "\n";
    $x .= $u('case-studies/', date('Y-m-d'));
    foreach ($pub as $c) $x .= $u("case-studies/{$c['slug']}/", substr($c['updated'], 0, 10));
    file_put_contents("$r/sitemap-cases.xml", $x . '</urlset>' . "\n");
    $ix = dirname($r) . '/sitemap.xml'; $s = (string)@file_get_contents($ix);
    if ($s !== '' && !str_contains($s, 'sitemap-cases.xml')) file_put_contents($ix, str_replace('</sitemapindex>', '<sitemap><loc>https://estreet.jp/cleaning/sitemap-cases.xml</loc><lastmod>' . date('Y-m-d') . '</lastmod></sitemap>' . "\n" . '</sitemapindex>', $s));
}

/** The "Case study" box on a project page in admin. $f is the admin's small-form helper. */
function cs_card(array $j, string $u, string $code, callable $f): string {
    if (($j['type'] ?? '') !== 'CL' || ($j['business'] ?? 'estreet') !== 'estreet' || !in_array($j['status'], ['approved', 'paid'], true)) return '';
    $c = cs_db()[$code] ?? null;
    if (!$c) return ui_card('image', 'Case study', 'Made automatically when you send the photo report.', cs_pairs($j) ? $f('cs_make', 'Make a case study draft now', 'w') : '<span class="muted">Needs before and after photos.</span>', 'c-violet');
    $pub = $c['status'] === 'published'; $live = 'https://estreet.jp/cleaning/en/case-studies/' . $c['slug'] . '/';
    $ph = ''; foreach ($c['pairs'] as $i => $p) $ph .= '<label style="display:inline-flex;gap:6px;align-items:center;margin:4px 12px 4px 0"><input type="checkbox" name="keep[]" value="' . $i . '"' . (in_array($i, $c['skip'] ?? [], true) ? '' : ' checked') . '><img src="' . e($u . '&job=' . rawurlencode($code) . '&img=' . rawurlencode($p[3])) . '" alt="" style="width:64px;height:48px;object-fit:cover;border-radius:6px"> ' . e($p[0]) . '</label>';
    $in = fn($k, $lab, $ta = false) => '<div class="muted">' . $lab . '</div>' . ($ta ? '<textarea name="' . $k . '" rows="3">' . e($c[$k]) . '</textarea>' : '<input type="text" name="' . $k . '" value="' . e($c[$k]) . '">');
    $form = '<form method="post">' . hid(['code' => $code]) . $in('title_en', 'Title (English)') . $in('title_ja', 'Title (Japanese)') . $in('intro_en', 'Intro (English)', true) . $in('intro_ja', 'Intro (Japanese)', true)
        . '<div class="muted" style="margin-top:8px">Photos to show (untick any that show a person, a name, an address, a nameplate, mail or documents)</div><div>' . $ph . '</div>'
        . '<p class="muted" style="margin:10px 0">Only publish if the customer has not asked us not to use their photos. The customer’s name, address, prices and times are never shown.</p>'
        . '<div class="acts"><button name="act" value="cs_save" class="w">Save</button> <button name="act" value="cs_pub" class="g">' . ($pub ? 'Publish changes' : 'Publish') . '</button></div></form>';
    return ui_card('image', 'Case study', ($pub ? '<b style="color:#047857">Live</b> · <a href="' . e($live) . '" target="_blank">' . e($live) . '</a>' : 'Draft, not public yet')
        . ' · Preview <a href="' . e($u . '&csprev=' . rawurlencode($code)) . '" target="_blank">English</a> · <a href="' . e($u . '&csprev=' . rawurlencode($code) . '&l=ja') . '" target="_blank">日本語</a>',
        $form . ($pub ? '<div style="margin-top:10px">' . $f('cs_unpub', 'Take it down', 'w', '', 'Take this case study off the website?') . '</div>' : ''), 'c-violet');
}
