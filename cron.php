<?php
// Runs every hour from the server's cron. Posts today's item at 7 PM IST (or later the same day if a run was missed).
if (php_sapi_name() !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/lib.php';
refresh_token_if_needed();
$st = state(); $today = date('Y-m-d');
if (!empty(settings()['paused'])) exit;
if ((int)date('G') < POST_HOUR) exit;
if (!empty($st['posted'][$today])) exit;
if (($st['failed'][$today] ?? 0) >= 3) exit;
echo run_for_date($today), "\n";
