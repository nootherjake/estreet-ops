<?php
/**
 * One daily summary email to Jake with everything that did not need him straight away.
 * Run once a day from a cPanel cron job, e.g. at 20:00:
 *   php /home/estreetjapan/workorders/digest2.php
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib2.php';
$n = w2_digest_send();
w2_log("daily summary: $n update(s)");
echo "$n\n";
