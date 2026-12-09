<?php
/** Execute a .sql file statement by statement. Returns the number of statements run. */
function run_sql_file(PDO $pdo, string $file): int
{
    $sql = preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($file));
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $n = 0;
    foreach (preg_split('/;\s*\n/', $sql) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '') continue;
        $pdo->exec($stmt);
        $n++;
    }
    return $n;
}
