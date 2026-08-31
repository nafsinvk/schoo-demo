<?php
/**
 * Why will the application not connect when the mysql client can?
 *
 * Prints the real driver error instead of the generic message the site shows, and checks
 * the two things that most often differ between the client and PDO: how the password
 * survived .env parsing, and whether 'localhost' resolves to a socket PDO cannot find.
 *
 *     php tools/diagnose-db.php
 */
require __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(__DIR__ . '/..')->load();

$host = $_ENV['DB_HOST'] ?? '(unset)';
$name = $_ENV['DB_NAME'] ?? '(unset)';
$user = $_ENV['DB_USER'] ?? '(unset)';
$pass = $_ENV['DB_PASS'] ?? '';

echo "How .env was parsed\n";
printf("  DB_HOST  %s\n", $host);
printf("  DB_NAME  %s\n", $name);
printf("  DB_USER  %s\n", $user);
printf("  DB_PASS  %d characters, first %s last %s\n",
    strlen($pass),
    $pass === '' ? '-' : "'" . substr($pass, 0, 1) . "'",
    $pass === '' ? '-' : "'" . substr($pass, -1) . "'");

// A password containing # or a space is the classic .env casualty: dotenv treats an
// unquoted # as the start of a comment and silently truncates the value.
$raw = @file_get_contents(__DIR__ . '/../.env');
if ($raw !== false && preg_match('/^DB_PASS=(.*)$/m', $raw, $m)) {
    $line = rtrim($m[1]);
    $quoted = (strlen($line) > 1 && ($line[0] === '"' || $line[0] === "'"));
    printf("  .env line is %s and %d characters long\n",
        $quoted ? 'quoted' : 'UNQUOTED', strlen($line));
    if (!$quoted && preg_match('/[#\s"\'\\\\]/', $line)) {
        echo "  ** the raw line contains a character dotenv treats specially (# space quote backslash)\n";
        echo "  ** that is almost certainly the problem — the password needs quoting\n";
    }
}

echo "\nConnection attempts\n";
foreach (['localhost', '127.0.0.1'] as $try) {
    $dsn = "mysql:host={$try};dbname={$name};charset=utf8mb4";
    try {
        $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        printf("  %-12s CONNECTED — %d students\n", $try,
            $pdo->query('SELECT COUNT(*) FROM student')->fetchColumn());
    } catch (PDOException $e) {
        printf("  %-12s failed: %s\n", $try, $e->getMessage());
    }
}

echo "\nWhere PDO looks for the socket when host is 'localhost'\n";
printf("  pdo_mysql.default_socket = %s\n", ini_get('pdo_mysql.default_socket') ?: '(empty)');
printf("  mysqli.default_socket    = %s\n", ini_get('mysqli.default_socket') ?: '(empty)');
foreach (['/var/lib/mysql/mysql.sock', '/tmp/mysql.sock', '/var/run/mysqld/mysqld.sock'] as $s) {
    printf("  %-32s %s\n", $s, file_exists($s) ? 'exists' : '-');
}
