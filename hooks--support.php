<?php
/** Public eStreet help landing page. No job or customer details are exposed. */
declare(strict_types=1);
require dirname(__DIR__, 2) . '/workorders/lib2.php';
header('Cache-Control: no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow');
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) { http_response_code(405); header('Allow: GET, HEAD'); exit; }
echo ui_head('eStreet Support · サポート') . '<body><header class="appbar"><div class="in">' . ui_brand('Support · サポート') . '</div></header><main class="wrap fade-in">' . s2_contact_card() . '</main></body></html>';
