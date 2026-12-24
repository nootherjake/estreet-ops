<?php
/**
 * Day-before reminders to customers. Run once a day from a cPanel cron job, e.g. at 18:00:
 *   php /home/estreetjapan/workorders/remind2.php
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib2.php';
foreach (c2_remind_all() as $line) { w2_log("reminder: $line"); echo $line, "\n"; }
if (function_exists('av_remind_all')) foreach (av_remind_all() as $line) { w2_log("availability: $line"); echo $line, "\n"; }
