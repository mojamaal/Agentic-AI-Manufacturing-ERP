<?php
/**
 * Creates the `calitrade_ai` database, loads the schema and (optionally) the demo data.
 *
 *   php database/install.php            create DB + schema + demo data
 *   php database/install.php --no-demo  create DB + schema only
 *   php database/install.php --force    DROP the calitrade_ai database first and rebuild it
 *
 * This script only ever touches the `calitrade_ai` database. It never reads or changes `calitrade` or `calipos`.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run from the command line.'); }

require_once __DIR__ . '/../config/config.php';
$args = $argv ?? [];
$force = in_array('--force', $args, true);
$demo = !in_array('--no-demo', $args, true);

if (DB_NAME !== 'calitrade_ai') { fwrite(STDERR, "Refusing to run: DB_NAME is not 'calitrade_ai'.\n"); exit(1); }

$pdo = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$exists = (bool) $pdo->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'calitrade_ai'")->fetchColumn();
if ($exists) {
    $tables = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'calitrade_ai'")->fetchColumn();
    if ($tables > 0 && !$force) { fwrite(STDERR, "Database 'calitrade_ai' already has $tables tables. Re-run with --force to rebuild it (all calitrade_ai data will be lost).\n"); exit(1); }
    if ($force) { $pdo->exec('DROP DATABASE `calitrade_ai`'); echo "Dropped existing calitrade_ai database.\n"; }
}

require_once __DIR__ . '/sql_runner.php';
$n = run_sql_file($pdo, __DIR__ . '/schema.sql');
$n += run_sql_file($pdo, __DIR__ . '/schema_agentic.sql');
echo "Schema loaded ($n statements).
";

if ($demo) {
    require __DIR__ . '/seed_demo.php';
    require __DIR__ . '/seed_agentic.php';
} else {
    echo "Done. Sign in with admin / admin123.\n";
}
