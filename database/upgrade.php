<?php
/**
 * Applies the agentic AI schema to an existing installation without touching data.
 *   php database/upgrade.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run from the command line.'); }
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/sql_runner.php';
$pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
echo 'Agentic schema applied to ' . DB_NAME . ' (' . run_sql_file($pdo, __DIR__ . '/schema_agentic.sql') . " statements).\n";
