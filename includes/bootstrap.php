<?php
/**
 * Single entry point every page includes first.
 * Order matters: config -> db -> security/session -> auth -> functions -> domain engines.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/accounting.php';
require_once __DIR__ . '/inventory.php';
require_once __DIR__ . '/sales.php';
require_once __DIR__ . '/purchasing.php';
require_once __DIR__ . '/reporting.php';
require_once __DIR__ . '/mfg.php';
require_once __DIR__ . '/mfg_ops.php';
require_once __DIR__ . '/mfg_ui.php';
require_once __DIR__ . '/navs.php';
require_once __DIR__ . '/ai/config.php';
require_once __DIR__ . '/ai/memory.php';
require_once __DIR__ . '/ai/gemini.php';
require_once __DIR__ . '/ai/agents.php';
require_once __DIR__ . '/ai/tools.php';
require_once __DIR__ . '/ai/actions.php';
require_once __DIR__ . '/ai/monitor.php';
require_once __DIR__ . '/ai/engine.php';
require_once __DIR__ . '/ai/ui.php';
