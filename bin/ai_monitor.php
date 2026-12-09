<?php
/**
 * Run the AI agents' proactive checks from Task Scheduler or cron:
 *   php bin/ai_monitor.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../includes/bootstrap.php';
echo date('Y-m-d H:i'), ' · ', ai_monitor_run(), " open finding(s)\n";
