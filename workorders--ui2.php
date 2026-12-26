<?php
/**
 * eStreet! work orders v2 — one design system for emails, the partner app, the customer report and the admin.
 *  - ui_*: web app (portal, admin, report). PWA-ready head (theme colour, standalone, safe areas, icon).
 *  - m_*:  emails. Table layout with inline styles so Gmail, Outlook and Apple Mail all render it.
 */
declare(strict_types=1);

const UI_FONT = "font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Hiragino Sans','Hiragino Kaku Gothic ProN',Meiryo,Arial,sans-serif;";
const UI_INK = '#0B1220';

/* =====================================================================
   Web app
   ===================================================================== */

/** App icon (also the favicon): the eStreet! "e!" mark on the night gradient. */
function ui_icon_svg(): string {
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#0B1220"/><stop offset=".6" stop-color="#14204A"/><stop offset="1" stop-color="#1D4ED8"/></linearGradient></defs>'
        . '<rect width="64" height="64" rx="15" fill="url(#g)"/><text x="13" y="45" font-family="Arial,Helvetica,sans-serif" font-size="36" font-weight="800" fill="#fff">e</text><text x="38" y="45" font-family="Georgia,serif" font-style="italic" font-size="36" font-weight="700" fill="#F43F5E">!</text></svg>';
}

/** <head><meta charset="utf-8"> for every page. Ready to become an installable app later: only a manifest and service worker are missing. */
/** Brand files: pages use the site path, emails need the full address. */
const UI_BRAND_PATH = '/hooks/brand/';
const UI_BRAND_URL = 'https://estreet.jp/hooks/brand/';
function ui_head(string $title, string $extraCss = ''): string {
    return '<!doctype html><html lang="en"><head>'
        . '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
        . '<meta name="theme-color" content="' . UI_INK . '"><meta name="color-scheme" content="light">'
        . '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes">'
        . '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"><meta name="apple-mobile-web-app-title" content="eStreet!">'
        . '<meta name="format-detection" content="telephone=no"><meta name="robots" content="noindex,nofollow">'
        . '<link rel="icon" href="' . UI_BRAND_PATH . 'favicon.ico" sizes="any"><link rel="icon" type="image/png" sizes="32x32" href="' . UI_BRAND_PATH . 'favicon-32.png">'
        . '<link rel="apple-touch-icon" href="' . UI_BRAND_PATH . 'apple-touch-icon.png">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">'
        . '<title>' . e($title) . '</title><style>' . ui_css() . $extraCss . '</style></head>';
}

/** Small line icons (Lucide-style, stroke = currentColor). */
function ui_i(string $name, int $size = 20): string {
    $p = [
        'briefcase' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 13h18"/>',
        'wallet' => '<path d="M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-3"/><path d="M21 12h-5a2 2 0 0 0 0 4h5v-4z"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'users' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 3.5a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6.3"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'pin' => '<path d="M12 22s7-6.1 7-12a7 7 0 0 0-14 0c0 5.9 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>',
        'train' => '<rect x="5" y="3" width="14" height="14" rx="3"/><path d="M5 11h14M8 21l2-4M16 21l-2-4"/><circle cx="9" cy="14" r=".6"/><circle cx="15" cy="14" r=".6"/>',
        'yen' => '<path d="M6 3l6 8 6-8M12 11v10M7 13h10M7 17h10"/>',
        'camera' => '<path d="M4 7h3l2-3h6l2 3h3a1 1 0 0 1 1 1v11a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="4"/>',
        'check' => '<path d="M20 6L9 17l-5-5"/>',
        'checkc' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/>',
        'alert' => '<path d="M12 3l9.5 17h-19L12 3z"/><path d="M12 10v4M12 17.5v.01"/>',
        'home' => '<path d="M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1v-9z"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'chev' => '<path d="M9 6l6 6-6 6"/>',
        'back' => '<path d="M15 6l-6 6 6 6"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'file' => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 17h5"/>',
        'send' => '<path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/>',
        'phone' => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
        'chat' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L3 21l1.9-6.4A8 8 0 1 1 21 12z"/>',
        'list' => '<path d="M9 6h12M9 12h12M9 18h12"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
        'receipt' => '<path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'flag' => '<path d="M4 22V4M4 4h12l-2 4 2 4H4"/>',
        'spark' => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M5.6 5.6l2.8 2.8M15.6 15.6l2.8 2.8M5.6 18.4l2.8-2.8M15.6 8.4l2.8-2.8"/>',
        'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8.5-8 9-4.5-.5-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'bank' => '<path d="M3 10l9-6 9 6M5 10v8M9 10v8M15 10v8M19 10v8M3 21h18"/>',
        'map' => '<path d="M9 4L3 6v14l6-2 6 2 6-2V4l-6 2-6-2zM9 4v14M15 6v14"/>',
        'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'print' => '<path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'image' => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="M21 15l-5-5L5 21"/>',
    ][$name] ?? '';
    return '<svg class="ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function ui_brand(string $sub = ''): string { return '<img class="logo-img" src="' . UI_BRAND_PATH . 'wordmark-white.png" alt="eStreet!" width="118" height="26">' . ($sub !== '' ? '<span class="brand-sub">' . e($sub) . '</span>' : ''); }

/** Calendar tile: DEC / 14 / MON. */
function ui_dt(string $day, string $cls = ''): string {
    if ($day === '') return '<div class="dt ' . $cls . '"><div class="m">DATE</div><div class="d">?</div><div class="w">TBC</div></div>';
    $t = new DateTime($day);
    return '<div class="dt ' . $cls . '"><div class="m">' . strtoupper($t->format('M')) . '</div><div class="d">' . $t->format('j') . '</div><div class="w">' . strtoupper($t->format('D')) . '</div></div>';
}

/** Soft status chip. $tone: blue, green, amber, red, grey, violet. */
function ui_chip(string $text, string $tone = 'grey'): string {
    $p = explode(' · ', $text, 2);
    $in = count($p) === 2 ? e($p[0]) . '<span class="cs"> · </span><span class="cj">' . e($p[1]) . '</span>' : e($text);
    return '<span class="chip t-' . $tone . '"><span class="ct">' . $in . '</span></span>';
}
function ui_tone(string $color): string {
    return [C_BLUE => 'blue', C_GREEN => 'green', C_AMBER => 'amber', C_RED => 'red', C_GREY => 'grey'][$color] ?? 'grey';
}

/** Card with an icon header. */
function ui_card(string $icon, string $title, string $sub, string $body, string $cls = '', string $right = ''): string {
    return '<section class="card ' . $cls . '"><div class="card-h"><span class="ib">' . ui_i($icon, 18) . '</span><div class="ct"><h2>' . e($title) . '</h2>' . ($sub !== '' ? '<div class="muted">' . $sub . '</div>' : '') . '</div>' . $right . '</div><div class="card-b">' . $body . '</div></section>';
}
function ui_empty(string $icon, string $en, string $ja = ''): string { return '<div class="empty">' . ui_i($icon, 26) . '<div>' . e($en) . ($ja !== '' ? '<br><span>' . e($ja) . '</span>' : '') . '</div></div>'; }
function ui_kpi(string $icon, string $label, string $value, string $sub = '', string $tone = 'blue'): string {
    return '<div class="kpi k-' . $tone . '"><div class="kl"><span class="kib">' . ui_i($icon, 16) . '</span>' . e($label) . '</div><div class="kv">' . $value . '</div>' . ($sub !== '' ? '<div class="ks">' . $sub . '</div>' : '') . '</div>';
}

function ui_css(): string {
    return <<<'CSS'
:root{--ink:#0B1220;--ink2:#1E293B;--muted:#64748B;--faint:#94A3B8;--line:#E2E8F0;--line2:#EEF2F7;--bg:#F3F6FB;--card:#fff;--brand:#F43F5E;--blue:#2563EB;--blue2:#1D4ED8;--green:#10B981;--green2:#059669;--amber:#F59E0B;--red:#EF4444;--r:20px;
--sh:0 1px 2px rgba(15,23,42,.04),0 10px 28px -12px rgba(15,23,42,.14);--sh2:0 18px 40px -16px rgba(15,23,42,.28);
--night:radial-gradient(900px 340px at 105% -10%,rgba(59,130,246,.55),transparent 60%),radial-gradient(700px 300px at -10% 120%,rgba(244,63,94,.28),transparent 60%),linear-gradient(135deg,#0B1220 0%,#111C3A 58%,#172554 100%);
--sab:env(safe-area-inset-bottom,0px);--sat:env(safe-area-inset-top,0px)}
*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}
body{margin:0;background:var(--bg);font-family:Inter,-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Hiragino Sans','Hiragino Kaku Gothic ProN',Meiryo,Arial,sans-serif;color:var(--ink);font-size:15.5px;line-height:1.5;-webkit-font-smoothing:antialiased;font-feature-settings:"cv11","ss01"}
a{color:var(--blue);text-decoration:none}a:hover{text-decoration:underline}
h1,h2,h3{letter-spacing:-.02em;margin:0}h1{font-size:28px;font-weight:800;line-height:1.15}h2{font-size:17px;font-weight:750}
.muted{color:var(--muted);font-size:13.5px}.ic{flex:none;vertical-align:middle}
.brand{font-weight:800;font-size:20px;letter-spacing:-.04em;color:#fff}.brand i{color:var(--brand);font-family:Georgia,serif;font-weight:700;margin-left:1px}.logo-img{display:block;height:26px;width:auto}.brand-sub{font-size:12.5px;font-weight:600;color:#94A3B8;margin-left:10px;letter-spacing:0}
/* app bar + tab bar */
.appbar{position:sticky;top:0;z-index:30;background:rgba(11,18,32,.92);backdrop-filter:saturate(1.4) blur(14px);-webkit-backdrop-filter:saturate(1.4) blur(14px);padding-top:var(--sat);border-bottom:1px solid rgba(255,255,255,.06)}
.appbar .in{max-width:720px;margin:0 auto;height:58px;padding:0 18px;display:flex;align-items:center;gap:12px}.appbar .sp{flex:1}
.appbar .ab{display:inline-flex;align-items:center;gap:6px;color:#CBD5E1;font-size:13px;font-weight:600;padding:8px 10px;border-radius:10px}.appbar .ab:hover{background:rgba(255,255,255,.08);color:#fff;text-decoration:none}
.av{width:34px;height:34px;border-radius:50%;display:inline-grid;place-items:center;font-weight:800;font-size:13px;color:#fff;background:linear-gradient(135deg,#3B82F6,#8B5CF6);box-shadow:0 0 0 2px rgba(255,255,255,.15)}
.tabbar{position:fixed;left:50%;transform:translateX(-50%);bottom:calc(12px + var(--sab));z-index:40;display:flex;gap:4px;padding:6px;background:rgba(255,255,255,.9);backdrop-filter:saturate(1.6) blur(16px);-webkit-backdrop-filter:saturate(1.6) blur(16px);border:1px solid rgba(15,23,42,.08);border-radius:22px;box-shadow:var(--sh2)}
.tabbar a{display:flex;flex-direction:column;align-items:center;gap:2px;min-width:84px;padding:8px 10px 6px;border-radius:16px;color:var(--muted);font-size:11.5px;font-weight:650;text-decoration:none}
.tabbar a span{white-space:nowrap;line-height:1.1}.tabbar a small{font-size:9.5px;font-weight:600;opacity:.7;line-height:1;white-space:nowrap}.tabbar a.on{background:var(--ink);color:#fff}.tabbar a:not(.on):hover{background:#F1F5F9;color:var(--ink)}
.wrap{max-width:720px;margin:0 auto;padding:18px 16px calc(120px + var(--sab))}
/* hero */
.hero{position:relative;overflow:hidden;border-radius:26px;background:var(--night);color:#fff;padding:22px;box-shadow:var(--sh2);margin-bottom:16px}
.hero:after{content:"";position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='160' height='160'%3E%3Cg fill='none' stroke='%23ffffff' stroke-opacity='.05'%3E%3Cpath d='M0 40h160M0 80h160M0 120h160M40 0v160M80 0v160M120 0v160'/%3E%3C/g%3E%3C/svg%3E");pointer-events:none;mask-image:linear-gradient(180deg,#000,transparent 85%)}
.hero>*{position:relative;z-index:1}.hero .eyebrow{font-size:11.5px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#93C5FD}
.hero h1{color:#fff;margin-top:6px}.hero .sub{color:#CBD5E1;margin-top:4px;font-size:14.5px}
.hero .row{display:flex;gap:16px;align-items:center}.hero .grow{flex:1 1 200px;min-width:0}
.hero .code{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;color:#CBD5E1;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.12);padding:3px 9px;border-radius:999px;display:inline-block}
.hero .big{font-size:40px;font-weight:800;letter-spacing:-.04em;line-height:1}
.hero .kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:18px}
.hero .kp{background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.1);border-radius:16px;padding:12px}
.hero .kp b{display:block;font-size:22px;font-weight:800;letter-spacing:-.03em;white-space:nowrap}.hero .kp span{display:block;font-size:11.5px;color:#CBD5E1;font-weight:600;line-height:1.35;margin-top:2px}
.hero .meta{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}
.hero .mt{display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.12);color:#E2E8F0;font-size:13px;font-weight:600;padding:6px 11px;border-radius:12px}
/* date tile */
.dt{width:56px;flex:none;border-radius:14px;background:#fff;text-align:center;overflow:hidden;box-shadow:0 1px 0 rgba(15,23,42,.04),0 4px 12px -4px rgba(15,23,42,.18);border:1px solid var(--line)}
.dt .m{background:linear-gradient(135deg,#F43F5E,#E11D48);color:#fff;font-size:10px;font-weight:800;letter-spacing:.1em;padding:3px 0}
.dt .d{font-size:23px;font-weight:800;letter-spacing:-.04em;line-height:1.05;padding-top:5px;color:var(--ink)}.dt .w{font-size:9.5px;font-weight:700;color:var(--muted);letter-spacing:.08em;padding:1px 0 6px}
.dt.lg{width:76px;border-radius:18px;border:0}.dt.lg .m{font-size:11px;padding:4px 0}.dt.lg .d{font-size:34px;padding-top:6px}.dt.lg .w{font-size:11px;padding-bottom:8px}
/* cards */
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--r);box-shadow:var(--sh);margin-bottom:16px;overflow:hidden}
.card-h{display:flex;align-items:center;gap:12px;padding:18px 20px 0}.card-h .ct{flex:1;min-width:0}.card-h h2{font-size:16.5px}.card-h .muted{font-size:12.5px;margin-top:1px}
.card-b{padding:14px 20px 20px}.p{padding:20px}
.ib{width:36px;height:36px;border-radius:12px;display:grid;place-items:center;flex:none;background:#EEF2FF;color:#4F46E5}
.c-green .ib{background:#ECFDF5;color:#059669}.c-amber .ib{background:#FFFBEB;color:#D97706}.c-red .ib{background:#FEF2F2;color:#DC2626}.c-blue .ib{background:#EFF6FF;color:#2563EB}.c-ink .ib{background:#0B1220;color:#fff}.c-violet .ib{background:#F5F3FF;color:#7C3AED}
.sep{height:1px;background:var(--line2);margin:14px 0}
.kv{display:grid;grid-template-columns:auto 1fr;gap:10px 18px;font-size:14.5px}.kv dt{color:var(--muted);font-size:12.5px;font-weight:600;padding-top:2px}.kv dd{margin:0}
.big-money{font-size:34px;font-weight:800;letter-spacing:-.04em;line-height:1.1}
.note{background:#F8FAFC;border:1px solid var(--line2);border-radius:14px;padding:12px 14px;font-size:14px}
.callout{display:flex;gap:12px;align-items:flex-start;border-radius:16px;padding:14px 16px;margin-bottom:16px;border:1px solid}
.callout .ib{width:32px;height:32px;border-radius:10px}
.callout.t-blue{background:#EFF6FF;border-color:#BFDBFE}.callout.t-green{background:#ECFDF5;border-color:#A7F3D0}.callout.t-amber{background:#FFFBEB;border-color:#FDE68A}.callout.t-red{background:#FEF2F2;border-color:#FECACA}
.callout.t-green .ib{background:#10B981;color:#fff}.callout.t-amber .ib{background:#F59E0B;color:#fff}.callout.t-red .ib{background:#EF4444;color:#fff}.callout.t-blue .ib{background:#2563EB;color:#fff}
/* chips */
.chip{display:inline-flex;align-items:center;gap:6px;padding:4px 10px 4px 8px;border-radius:999px;font-size:12px;font-weight:700;line-height:1.3;white-space:nowrap}
.chip:before{content:"";width:7px;height:7px;border-radius:50%;background:currentColor}
.t-blue.chip{background:#EFF6FF;color:#1D4ED8}.t-green.chip{background:#ECFDF5;color:#047857}.t-amber.chip{background:#FFFBEB;color:#B45309}.t-red.chip{background:#FEF2F2;color:#B91C1C}.t-grey.chip{background:#F1F5F9;color:#475569}.t-violet.chip{background:#F5F3FF;color:#6D28D9}
.hero .chip{background:rgba(255,255,255,.14);color:#fff}.hero .chip.t-green:before{background:#34D399}.hero .chip.t-blue:before{background:#60A5FA}.hero .chip.t-amber:before{background:#FBBF24}.hero .chip.t-red:before{background:#F87171}
/* job rows */
.jl{display:flex;flex-direction:column;gap:10px}
.jrow{display:flex;align-items:center;gap:14px;padding:12px 14px;border-radius:18px;background:#fff;border:1px solid var(--line);color:inherit;transition:transform .15s,box-shadow .15s,border-color .15s}
.jrow:hover{text-decoration:none;transform:translateY(-1px);box-shadow:var(--sh);border-color:#CBD5E1}
.jrow .jm{flex:1;min-width:0}.jrow .jt{font-weight:700;font-size:15px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.jrow .js{color:var(--muted);font-size:12.5px;margin-top:2px;display:flex;flex-wrap:wrap;gap:4px 10px;align-items:center}
.jrow .js span{display:inline-flex;align-items:center;gap:4px}.jrow .jr{text-align:right;display:flex;flex-direction:column;align-items:flex-end;gap:6px}.jrow .jp{font-weight:800;font-size:16px;letter-spacing:-.02em}
.jrow .go{color:var(--faint)}.jrow.dim{opacity:.55}
/* buttons */
button,.b{font-family:inherit;font-size:16px;font-weight:700;border:1px solid transparent;border-radius:14px;padding:14px 18px;cursor:pointer;width:100%;margin:6px 0;display:flex;align-items:center;justify-content:center;gap:8px;text-align:center;text-decoration:none;transition:transform .08s,box-shadow .15s,filter .15s;line-height:1.25}
button:hover,.b:hover{text-decoration:none;filter:brightness(1.04)}button:active,.b:active{transform:translateY(1px) scale(.995)}button[disabled]{opacity:.45;cursor:not-allowed}
.g{background:linear-gradient(135deg,#10B981,#059669);color:#fff;box-shadow:0 8px 20px -8px rgba(5,150,105,.6)}
.k{background:linear-gradient(135deg,#1E293B,#0B1220);color:#fff;box-shadow:0 8px 20px -10px rgba(11,18,32,.6)}
.bl{background:linear-gradient(135deg,#3B82F6,#1D4ED8);color:#fff;box-shadow:0 8px 20px -8px rgba(29,78,216,.55)}
.w{background:#fff;color:var(--ink);border-color:#CBD5E1}.w:hover{background:#F8FAFC;filter:none}
.r{background:#fff;color:#DC2626;border-color:#FECACA}.r:hover{background:#FEF2F2;filter:none}
.a{background:#fff;color:#B45309;border-color:#FDE68A}.a:hover{background:#FFFBEB;filter:none}
.sm{font-size:13.5px;padding:9px 14px;width:auto;display:inline-flex;border-radius:12px;margin:4px 6px 4px 0}
.btn-row{display:flex;gap:10px;flex-wrap:wrap}.btn-row>*{flex:1}
/* forms */
label{display:block}.opt{display:block;padding:13px 15px;border:1px solid var(--line);border-radius:14px;margin:8px 0;font-size:15px;cursor:pointer;background:#fff}.opt:hover{border-color:#CBD5E1;background:#F8FAFC}.opt small{display:block;color:var(--muted)}
input[type=text],input[type=email],input[type=number],input[type=date],input[type=tel],input[type=password],select,textarea{width:100%;font-family:inherit;font-size:16px;padding:13px 14px;border:1px solid #CBD5E1;border-radius:14px;margin:6px 0 14px;background:#fff;color:var(--ink);transition:border-color .15s,box-shadow .15s;-webkit-appearance:none;appearance:none}
select{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%2364748B' stroke-width='1.8'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center;padding-right:36px}
input:focus,select:focus,textarea:focus{outline:0;border-color:var(--blue);box-shadow:0 0 0 4px rgba(37,99,235,.14)}input::placeholder,textarea::placeholder{color:#94A3B8}
input[readonly],textarea[readonly]{background:#F8FAFC;color:var(--muted)}
.lab,form .muted{display:block;font-weight:650;color:#334155;font-size:12.5px;margin-top:2px}
details{border:1px solid var(--line);border-radius:16px;padding:0 16px;margin:10px 0;background:#fff}details[open]{padding-bottom:12px}
summary{cursor:pointer;font-weight:650;padding:14px 0;list-style:none;display:flex;align-items:center;justify-content:space-between}summary::-webkit-details-marker{display:none}
summary:after{content:"";width:9px;height:9px;border-right:2px solid var(--faint);border-bottom:2px solid var(--faint);transform:rotate(45deg);margin:-4px 4px 0 10px;transition:transform .2s}details[open] summary:after{transform:rotate(-135deg);margin-top:4px}
/* tables */
table.l{width:100%;border-collapse:collapse;font-size:14.5px}table.l td,table.l th{text-align:left;padding:12px 8px;border-bottom:1px solid var(--line2);vertical-align:top}table.l tr:last-child td{border-bottom:0}
table.l th{font-size:11.5px;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);font-weight:700}
@media (max-width:720px){table.l.stack,table.l.stack tbody,table.l.stack tr,table.l.stack td{display:block;width:100%}table.l.stack tr{padding:10px 0;border-bottom:1px solid var(--line2)}table.l.stack tr:last-child{border-bottom:0}table.l.stack td{border-bottom:0;padding:6px 4px;word-break:break-word}table.l.stack td:last-child{display:flex;flex-wrap:wrap;gap:8px;align-items:center}table.l.stack td:last-child form{display:inline}}
/* photos + checklist */
.thumbs{display:flex;flex-wrap:wrap;gap:8px;margin-top:6px}.thumbs img,.th img{width:92px;height:92px;object-fit:cover;border-radius:14px;border:1px solid var(--line);display:block}.th{display:flex;flex-wrap:wrap;gap:8px}
.task{border:1px solid var(--line);border-radius:18px;padding:16px;margin:12px 0;background:#fff}.task.ok{border-color:#A7F3D0;background:linear-gradient(180deg,#F0FDF4,#fff)}
.task .tt{display:flex;align-items:center;gap:10px;font-weight:700}.tick{width:26px;height:26px;border-radius:50%;display:grid;place-items:center;border:2px solid #CBD5E1;color:transparent;flex:none}.task.ok .tick{background:#10B981;border-color:#10B981;color:#fff}
.side{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:12px}.side>div{background:#F8FAFC;border:1px dashed #CBD5E1;border-radius:14px;padding:10px}.side .sl{font-size:11px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--muted)}
.up{display:inline-flex;align-items:center;gap:6px;background:linear-gradient(135deg,#3B82F6,#1D4ED8);color:#fff;border-radius:12px;padding:9px 12px;font-weight:700;font-size:13px;cursor:pointer;margin-top:8px;box-shadow:0 6px 14px -8px rgba(29,78,216,.7)}.up input{display:none}
.prog{height:8px;background:#EEF2F7;border-radius:99px;overflow:hidden;margin-top:8px}.prog i{display:block;height:100%;background:linear-gradient(90deg,#10B981,#34D399);border-radius:99px}
.steps{counter-reset:s;display:grid;gap:12px}.steps>div{counter-increment:s;display:flex;gap:12px;align-items:flex-start}.steps>div:before{content:counter(s);width:28px;height:28px;flex:none;border-radius:50%;display:grid;place-items:center;font-weight:800;font-size:13px;color:#fff;background:linear-gradient(135deg,#3B82F6,#8B5CF6)}
/* KPI tiles */
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:18px}
.kpi{background:#fff;border:1px solid var(--line);border-radius:20px;padding:16px 18px;box-shadow:var(--sh);position:relative;overflow:hidden}
.kpi:after{content:"";position:absolute;right:-30px;top:-30px;width:110px;height:110px;border-radius:50%;opacity:.12;background:currentColor}
.kpi .kl{display:flex;align-items:center;gap:8px;font-size:12.5px;font-weight:700;color:var(--muted)}.kib{width:28px;height:28px;border-radius:9px;display:grid;place-items:center;background:var(--kc)}.kib .ic{color:#fff}
.kpi .kv{font-size:28px;font-weight:800;letter-spacing:-.04em;margin-top:10px;color:var(--ink)}.kpi .ks{font-size:12px;color:var(--muted);margin-top:2px}
.k-blue{--kc:#2563EB;color:#2563EB}.k-green{--kc:#059669;color:#059669}.k-amber{--kc:#D97706;color:#D97706}.k-violet{--kc:#7C3AED;color:#7C3AED}.k-red{--kc:#DC2626;color:#DC2626}
.empty{display:flex;align-items:center;gap:12px;color:var(--faint);font-size:14px;padding:6px 2px}.empty span{font-size:12.5px}
.flash{display:flex;gap:10px;align-items:flex-start;padding:14px 16px;border-radius:16px;margin-bottom:16px;background:#ECFDF5;border:1px solid #A7F3D0;color:#065F46;font-weight:500}.flash.err{background:#FEF2F2;border-color:#FECACA;color:#991B1B}
.sticky-cta{position:sticky;bottom:calc(86px + var(--sab));z-index:20;margin:0 -4px 16px;padding:12px;border-radius:22px;background:rgba(255,255,255,.92);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);border:1px solid var(--line);box-shadow:var(--sh2)}
.fade-in{animation:fi .35s ease both}@keyframes fi{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
@media (max-width:560px){.jrow{align-items:flex-start}.jrow .jt{white-space:normal;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;line-height:1.3}.jrow .go{display:none}.jrow .chip{white-space:normal;align-items:flex-start;max-width:100%}.jrow .chip:before{margin-top:6px;flex:none}.jrow .chip .cs{display:none}.jrow .chip .cj{display:block;font-weight:600;font-size:11.5px;opacity:.9}.jrow .chip{border-radius:14px;padding:5px 12px 5px 9px}.jrow .jm .js{margin-top:4px}.hero .kp{padding:10px}.hero .kp b{font-size:18px}.jrow{gap:12px;padding:12px}.jrow .jp{font-size:15px}h1{font-size:24px}.hero .big{font-size:34px}.kpis{grid-template-columns:1fr 1fr}.tabbar a{min-width:72px}.side{grid-template-columns:1fr}}
@media print{.appbar,.tabbar,.noprint,.sticky-cta{display:none!important}body{background:#fff}.card{box-shadow:none;border:0}.hero{background:#fff;color:#000;box-shadow:none;border-bottom:2px solid #000;border-radius:0}.hero h1,.hero .sub,.hero .eyebrow{color:#000}}
CSS;
}

/* =====================================================================
   Emails (tables + inline styles)
   ===================================================================== */
const M_TONES = [
    'blue' => ['#EFF6FF', '#BFDBFE', '#2563EB'], 'green' => ['#ECFDF5', '#A7F3D0', '#059669'], 'amber' => ['#FFFBEB', '#FDE68A', '#D97706'],
    'red' => ['#FEF2F2', '#FECACA', '#DC2626'], 'grey' => ['#F8FAFC', '#E2E8F0', '#64748B'],
];
function m_t(string $css): string { return UI_FONT . $css; }

/** Whole email. $pre is the grey preview line shown in the inbox list. */
function m_page(string $rows, string $pre = '', string $foot = 'eStreet! · Tokyo · estreet.jp'): string {
    return '<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light">'
        . '<style>u + .body .gm-s{background:#000;mix-blend-mode:screen}u + .body .gm-d{background:#000;mix-blend-mode:difference}[data-ogsc] .ds-w{color:#ffffff!important}[data-ogsc] .ds-l{color:#CBD5E1!important}</style></head>'
        . '<body class="body" style="margin:0;padding:0;background:#E9EEF5;-webkit-text-size-adjust:100%">'
        . ($pre !== '' ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all">' . e($pre) . str_repeat('&#8204;&nbsp;', 40) . '</div>' : '')
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#E9EEF5"><tr><td align="center" style="padding:28px 12px 18px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px">'
        . '<tr><td style="background:#ffffff;border-radius:26px;overflow:hidden;border:1px solid #E2E8F0;box-shadow:0 12px 34px rgba(15,23,42,.10)"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $rows . '</table></td></tr>'
        . '<tr><td align="center" style="' . m_t('padding:18px 8px 4px;font-size:12px;color:#94A3B8;line-height:1.6') . '">' . e($foot) . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/**
 * Light text on a dark or coloured background. Gmail's phone apps flip text colours in dark mode
 * (white text turns dark on our dark header); these wrappers flip it back. Other apps ignore them.
 */
function m_w(string $html, bool $inline = false): string {
    $t = $inline ? 'span' : 'div'; $d = $inline ? ' style="display:inline-block"' : '';
    return "<$t class=\"gm-s\"$d><$t class=\"gm-d\"$d>$html</$t></$t>";
}
function m_logo(string $brand = 'eStreet!'): string {
    return $brand === 'eStreet!' ? '<img src="' . UI_BRAND_URL . 'wordmark-white.png" alt="eStreet!" width="136" height="30" style="display:block;border:0;height:30px;width:136px;color:#fff;font-size:20px;font-weight:800">' : e($brand);
}

/**
 * Night-gradient header.
 * $o: brand, code, eyebrow, title, sub, day (Y-m-d), time, chips (html), place
 */
function m_hero(array $o): string {
    $brand = $o['brand'] ?? 'eStreet!';
    $h = '<tr><td bgcolor="#0B1220" style="background-color:#0B1220;background-image:radial-gradient(520px 200px at 100% 0%,rgba(59,130,246,.55),rgba(59,130,246,0) 70%),radial-gradient(420px 180px at 0% 100%,rgba(244,63,94,.30),rgba(244,63,94,0) 70%),linear-gradient(135deg,#0B1220 0%,#111C3A 58%,#172554 100%);padding:26px 28px 28px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
        . '<td style="' . m_t('color:#fff;font-size:22px;font-weight:800;letter-spacing:-0.6px') . '">' . m_logo($brand) . '</td>'
        . (!empty($o['code']) ? '<td align="right"><span style="font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;display:inline-block;font-size:12px;color:#CBD5E1;background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.14);padding:4px 10px;border-radius:999px">' . m_w('<span class="ds-l">' . e($o['code']) . '</span>', true) . '</span></td>' : '')
        . '</tr></table>';
    if (!empty($o['eyebrow'])) $h .= '<div style="' . m_t('margin-top:22px;font-size:11.5px;font-weight:800;letter-spacing:2px;text-transform:uppercase;color:#93C5FD') . '">' . m_w(e($o['eyebrow'])) . '</div>';
    $h .= '<div style="' . m_t('margin-top:6px;font-size:30px;line-height:1.15;font-weight:800;letter-spacing:-0.8px;color:#ffffff') . '" class="ds-w">' . m_w(e($o['title'] ?? '')) . '</div>';
    if (!empty($o['sub'])) $h .= '<div style="' . m_t('margin-top:6px;font-size:15px;color:#CBD5E1') . '" class="ds-l">' . m_w(e($o['sub'])) . '</div>';
    if (array_key_exists('day', $o)) {
        $day = (string)$o['day'];
        $t = $day !== '' ? new DateTime($day) : null;
        $tile = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="width:78px;background:#ffffff;border-radius:18px;overflow:hidden"><tr><td align="center" style="' . m_t('background:#F43F5E;background-image:linear-gradient(135deg,#F43F5E,#E11D48);color:#fff;font-size:11px;font-weight:800;letter-spacing:1.5px;padding:5px 0') . '" class="ds-w">' . m_w($t ? strtoupper($t->format('M')) : 'DATE') . '</td></tr>'
            . '<tr><td align="center" style="' . m_t('font-size:34px;font-weight:800;letter-spacing:-1px;color:#0B1220;line-height:1;padding:8px 0 2px') . '">' . ($t ? $t->format('j') : '?') . '</td></tr>'
            . '<tr><td align="center" style="' . m_t('font-size:11px;font-weight:700;letter-spacing:1px;color:#64748B;padding:0 0 9px') . '">' . ($t ? strtoupper($t->format('D')) : 'TBC') . '</td></tr></table>';
        $right = '<div class="ds-w" style="' . m_t('font-size:17px;font-weight:700;color:#fff') . '">' . m_w(e($t ? day_en($day) : 'Date to be confirmed')) . '</div>'
            . '<div class="ds-l" style="' . m_t('font-size:13.5px;color:#CBD5E1;margin-top:2px') . '">' . m_w(e($t ? day_ja($day) : '日程調整中')) . '</div>'
            . (!empty($o['time']) ? '<div style="margin-top:10px"><span style="' . m_t('display:inline-block;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);color:#fff;font-size:14px;font-weight:700;padding:7px 12px;border-radius:12px') . '" class="ds-w">' . m_w('&#9201;&nbsp; Start · 開始 ' . e($o['time']), true) . '</span></div>' : '')
            . (!empty($o['place']) ? '<div style="' . m_t('font-size:13.5px;color:#E2E8F0;margin-top:8px') . '" class="ds-l">' . m_w('&#128205;&nbsp; ' . e($o['place'])) . '</div>' : '');
        $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:22px"><tr><td width="92" valign="top">' . $tile . '</td><td valign="middle" style="padding-left:4px">' . $right . '</td></tr></table>';
    }
    if (!empty($o['chips'])) $h .= '<div style="margin-top:16px">' . $o['chips'] . '</div>';
    return $h . '</td></tr>';
}
function m_chip(string $text, string $dot = '#34D399'): string {
    return '<span style="' . m_t('display:inline-block;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.16);color:#fff;font-size:12px;font-weight:700;padding:5px 11px;border-radius:999px;margin:0 6px 6px 0') . '" class="ds-w">' . m_w('<span style="color:' . $dot . '">&#9679;</span>&nbsp; ' . e($text), true) . '</span>';
}

/** Coloured message box with an emoji badge. $extra goes under the text (buttons, notes). */
function m_callout(string $tone, string $emoji, string $en, string $ja, string $extra = ''): string {
    [$bg, $bd, $c] = M_TONES[$tone] ?? M_TONES['grey'];
    return '<tr><td style="padding:22px 28px 0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . $bg . ';border:1px solid ' . $bd . ';border-radius:18px"><tr>'
        . '<td width="52" valign="top" style="padding:16px 0 16px 16px"><div style="width:38px;height:38px;line-height:38px;border-radius:12px;background:' . $c . ';text-align:center;font-size:18px">' . $emoji . '</div></td>'
        . '<td valign="top" style="padding:16px 18px 16px 12px"><div style="' . m_t('font-size:16px;font-weight:750;color:#0B1220;line-height:1.35') . '">' . e($en) . '</div>'
        . ($ja !== '' ? '<div style="' . m_t('font-size:13px;color:#475569;margin-top:3px;line-height:1.5') . '">' . e($ja) . '</div>' : '') . $extra . '</td></tr></table></td></tr>';
}

/** One section with an emoji badge and a bilingual label. */
function m_sec(string $emoji, string $en, string $ja, string $inner, bool $first = false): string {
    return '<tr><td style="padding:24px 28px 0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">'
        . ($first ? '' : '<tr><td style="border-top:1px solid #EEF2F7;font-size:0;line-height:0;height:1px;padding:0 0 22px">&nbsp;</td></tr>')
        . '<tr><td><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td width="40" valign="middle"><div style="width:32px;height:32px;line-height:32px;border-radius:10px;background:#F1F5F9;text-align:center;font-size:16px">' . $emoji . '</div></td>'
        . '<td valign="middle" style="' . m_t('font-size:11.5px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;color:#64748B') . '">' . e($en) . ' <span style="letter-spacing:0;text-transform:none;font-weight:500;color:#94A3B8">· ' . e($ja) . '</span></td></tr></table></td></tr>'
        . '<tr><td style="padding-top:12px">' . $inner . '</td></tr></table></td></tr>';
}
function m_end(): string { return '<tr><td style="height:28px;font-size:0;line-height:0">&nbsp;</td></tr>'; }

/** Big bulletproof button. Tones: green, blue, ink, white, red. */
function m_btn(string $href, string $label, string $tone = 'green'): string {
    $s = [
        'green' => ['#059669', 'linear-gradient(135deg,#10B981,#059669)', '#ffffff', '#059669'],
        'blue' => ['#1D4ED8', 'linear-gradient(135deg,#3B82F6,#1D4ED8)', '#ffffff', '#1D4ED8'],
        'ink' => ['#0B1220', 'linear-gradient(135deg,#1E293B,#0B1220)', '#ffffff', '#0B1220'],
        'white' => ['#ffffff', 'none', '#0B1220', '#CBD5E1'],
        'red' => ['#ffffff', 'none', '#DC2626', '#FECACA'],
    ][$tone] ?? ['#059669', 'none', '#fff', '#059669'];
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0"><tr><td align="center" bgcolor="' . $s[0] . '" style="border-radius:14px;background-color:' . $s[0] . ';background-image:' . $s[1] . ';border:1.5px solid ' . $s[3] . '">'
        . '<a href="' . e($href) . '" style="' . m_t('display:block;padding:16px 20px;font-size:16px;font-weight:750;color:' . $s[2] . ';text-decoration:none;border-radius:14px;line-height:1.2') . '"' . ($s[2] === '#ffffff' ? ' class="ds-w">' . m_w($label, true) : '>' . $label) . '</a></td></tr></table>';
}
/** Two buttons side by side. */
function m_btn2(string $a, string $b): string {
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td width="50%" valign="top" style="padding-right:5px">' . $a . '</td><td width="50%" valign="top" style="padding-left:5px">' . $b . '</td></tr></table>';
}

/** Up to three fact tiles: [[emoji, label, value], ...]. */
function m_facts(array $facts): string {
    $c = '';
    $w = (int)floor(100 / max(1, count($facts)));
    foreach ($facts as $i => [$emo, $lab, $val]) {
        $c .= '<td width="' . $w . '%" valign="top" style="padding:' . ($i ? '0 0 0 5px' : '0 5px 0 0') . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F8FAFC;border:1px solid #EEF2F7;border-radius:16px"><tr><td style="padding:14px 14px 13px">'
            . '<div style="font-size:18px;line-height:1">' . $emo . '</div><div style="' . m_t('font-size:10.5px;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#94A3B8;margin-top:8px') . '">' . e($lab) . '</div>'
            . '<div style="' . m_t('font-size:16px;font-weight:800;color:#0B1220;margin-top:2px;letter-spacing:-0.3px') . '">' . $val . '</div></td></tr></table></td>';
    }
    return '<tr><td style="padding:22px 28px 0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $c . '</tr></table></td></tr>';
}

/** Checklist with green ticks: [[en, ja], ...]. */
function m_list(array $items, string $mark = '&#10003;', string $markBg = '#ECFDF5', string $markFg = '#059669'): string {
    $h = '';
    foreach ($items as [$en, $ja]) $h .= '<tr><td width="34" valign="top" style="padding:5px 0"><div style="width:24px;height:24px;line-height:24px;border-radius:12px;background:' . $markBg . ';color:' . $markFg . ';text-align:center;font-size:13px;font-weight:800">' . $mark . '</div></td>'
        . '<td valign="top" style="' . m_t('padding:5px 0;font-size:15px;color:#0B1220;line-height:1.45') . '">' . e($en) . ($ja !== '' ? '<br><span style="font-size:13px;color:#64748B">' . e($ja) . '</span>' : '') . '</td></tr>';
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $h . '</table>';
}
/** Numbered steps with gradient circles. */
function m_steps(array $items): string {
    $h = '';
    foreach (array_values($items) as $i => [$en, $ja]) $h .= '<tr><td width="40" valign="top" style="padding:6px 0"><div style="' . m_t('width:28px;height:28px;line-height:28px;border-radius:14px;background:#3B82F6;background-image:linear-gradient(135deg,#3B82F6,#8B5CF6);color:#fff;text-align:center;font-size:13px;font-weight:800') . '" class="ds-w">' . m_w((string)($i + 1), true) . '</div></td>'
        . '<td valign="top" style="' . m_t('padding:6px 0;font-size:14.5px;color:#0B1220;line-height:1.45') . '"><b>' . e($en) . '</b><br><span style="font-size:13px;color:#64748B">' . e($ja) . '</span></td></tr>';
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $h . '</table>';
}
function m_p(string $html, string $css = ''): string { return '<div style="' . m_t('font-size:15px;color:#0B1220;line-height:1.55;' . $css) . '">' . $html . '</div>'; }
function m_note(string $html): string { return '<div style="' . m_t('background:#F8FAFC;border:1px solid #EEF2F7;border-radius:14px;padding:13px 15px;font-size:14px;line-height:1.55;color:#0B1220') . '">' . $html . '</div>'; }

/** Dark footer with LINE and WhatsApp (partners). */
function m_foot_partner(): string {
    $col = fn($href, $img, $name, $bg, $id) => '<td width="50%" align="center" valign="top" style="padding:0 6px">'
        . '<a href="' . e($href) . '" style="text-decoration:none"><img src="' . e($img) . '" width="96" height="96" alt="' . e($name) . '" style="display:block;width:96px;height:96px;border-radius:14px;border:4px solid #ffffff;background:#fff"></a>'
        . '<a href="' . e($href) . '" style="' . m_t('display:inline-block;margin-top:10px;background:' . $bg . ';color:#fff;text-decoration:none;font-size:13px;font-weight:750;padding:8px 16px;border-radius:999px') . '" class="ds-w">' . m_w(e($name), true) . '</a>'
        . '<div class="ds-l" style="' . m_t('font-size:12px;color:#94A3B8;margin-top:6px') . '">' . m_w(e($id)) . '</div></td>';
    return '<tr><td bgcolor="#0B1220" style="background-color:#0B1220;background-image:linear-gradient(135deg,#0B1220,#111C3A);padding:26px 28px">'
        . '<div class="ds-w" style="' . m_t('font-size:16px;font-weight:800;color:#fff;text-align:center') . '">' . m_w('Questions? Message us') . '</div>'
        . '<div class="ds-l" style="' . m_t('font-size:12.5px;color:#94A3B8;text-align:center;margin:2px 0 16px') . '">' . m_w('ご不明点はこちらへ') . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
        . $col('https://line.me/R/ti/p/@globalaccess', 'https://estreet.jp/assets/qr/wo-line-globalaccess.png', 'LINE', '#06C755', '@globalaccess')
        . $col('https://wa.me/14696070030', 'https://estreet.jp/assets/qr/wo-whatsapp-14696070030.png', 'WhatsApp', '#25D366', '+1 469-607-0030')
        . '</tr></table></td></tr>';
}
/** Light footer for customers. */
function m_foot_customer(string $brand, string $code): string {
    return '<tr><td style="' . m_t('background:#F8FAFC;border-top:1px solid #EEF2F7;padding:20px 28px;font-size:13px;color:#64748B;line-height:1.6') . '">'
        . '<b style="color:#0B1220">Questions?</b> Just reply to this email. · ご不明点はこのメールにご返信ください。<br>' . ($brand === 'eStreet!' ? '<a href="' . e(S2_PAGE) . '">Contact eStreet Support · サポートへ連絡</a><br>' : '') . '<span style="color:#94A3B8">' . e($brand) . ' · Booking ' . e($code) . '</span></td></tr>';
}
/** Simple note email (alerts to Jake, confirmations). */
function m_simple(string $title, string $bodyHtml, string $pre = ''): string {
    return m_page(m_hero(['title' => $title]) . '<tr><td style="padding:24px 28px 28px">' . m_p($bodyHtml) . '</td></tr>', $pre !== '' ? $pre : $title);
}
