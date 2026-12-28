<?php
/** Schedule ONLY this separate worker every minute (existing daily reminder/digest unchanged). */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib2.php';
require_once __DIR__ . '/tasks2.php';
require_once __DIR__ . '/bookcomm2.php';
echo bc_tick() . " booking escalation(s)\n";
