<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';

$database = getenv('DB_DATABASE');
$user = getenv('DB_USERNAME');
$password = getenv('DB_PASSWORD');
$host = getenv('DB_HOST');
$port = getenv('DB_PORT') ?: '5432';

if ($database !== 'cbms_test' || $user !== 'cbms_test_runner' || ! is_string($password) || $host !== '127.0.0.1') {
    throw new RuntimeException('This check is limited to the isolated CI PostgreSQL service.');
}

$pdo = new PDO("pgsql:host=$host;port=$port;dbname=$database", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$role = 'cbms_guard_test_runner';
$rolePassword = bin2hex(random_bytes(24));
$marker = 'cbms-isolated-test-v1:'.bin2hex(random_bytes(16));
$prior = $pdo->query("SELECT shobj_description(oid, 'pg_database') FROM pg_database WHERE datname = current_database()")->fetchColumn();
$pdo->exec("CREATE ROLE $role LOGIN PASSWORD ".$pdo->quote($rolePassword));

try {
    $pdo->exec('COMMENT ON DATABASE cbms_test IS '.$pdo->quote($marker));
    $environment = [
        'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => $host,
        'DB_PORT' => $port, 'DB_DATABASE' => $database, 'DB_USERNAME' => $role,
        'DB_PASSWORD' => $rolePassword, 'CBMS_TEST_DB_NAME' => $database,
        'CBMS_TEST_DB_ROLE' => $role, 'CBMS_TEST_DB_MARKER' => $marker,
        'DB_URL' => false,
    ];
    $run = static function (array $env): int {
        $process = new Process([PHP_BINARY, 'tools/verify-test-database.php'], dirname(__DIR__), $env);
        $process->run();

        return $process->getExitCode() ?? 1;
    };
    if ($run($environment) !== 0 || $run([...$environment, 'CBMS_TEST_DB_MARKER' => 'cbms-isolated-test-v1:'.str_repeat('0', 32)]) !== 2 ||
        $run([...$environment, 'DB_USERNAME' => $user, 'DB_PASSWORD' => $password, 'CBMS_TEST_DB_ROLE' => $user]) !== 2) {
        throw new RuntimeException('Test database guard positive or negative check failed.');
    }
    fwrite(STDOUT, "Test database guard accepted only the attested unprivileged connection.\n");
} finally {
    $pdo->exec('COMMENT ON DATABASE cbms_test IS '.($prior === false || $prior === null ? 'NULL' : $pdo->quote((string) $prior)));
    $pdo->exec("DROP ROLE $role");
}
