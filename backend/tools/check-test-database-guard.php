<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';

$database = getenv('CBMS_TEST_DB_NAME');
$role = getenv('CBMS_TEST_DB_ROLE');
$marker = getenv('CBMS_TEST_DB_MARKER');
$password = getenv('CBMS_TEST_DB_PASSWORD');
$host = getenv('DB_HOST');
$port = getenv('DB_PORT') ?: '5432';

if ($database !== 'cbms_test' || $role !== 'cbms_test_runner' || ! is_string($password) || $host !== '127.0.0.1'
    || ! is_string($marker) || preg_match('/^cbms-isolated-test-v1:[a-f0-9]{32}$/D', $marker) !== 1) {
    throw new RuntimeException('The test database guard requires the provisioned isolated runtime identity.');
}

$environment = [
    'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => $host,
    'DB_PORT' => $port, 'DB_DATABASE' => $database, 'DB_USERNAME' => $role,
    'DB_PASSWORD' => $password, 'CBMS_TEST_DB_NAME' => $database,
    'CBMS_TEST_DB_ROLE' => $role, 'CBMS_TEST_DB_MARKER' => $marker,
    'CBMS_TEST_DB_MODE' => 'runtime', 'DB_URL' => false,
];

$run = static function (array $env): int {
    $process = new Process([PHP_BINARY, 'tools/verify-test-database.php'], dirname(__DIR__), $env);
    $process->run();

    return $process->getExitCode() ?? 1;
};

if ($run($environment) !== 0
    || $run([...$environment, 'CBMS_TEST_DB_MARKER' => 'cbms-isolated-test-v1:'.str_repeat('0', 32)]) !== 2
    || $run([...$environment, 'DB_USERNAME' => 'postgres', 'CBMS_TEST_DB_ROLE' => 'postgres']) !== 2) {
    throw new RuntimeException('The runtime database guard did not distinguish the attested non-owner role.');
}

fwrite(STDOUT, "Test database guard accepted only the attested non-owner runtime identity.\n");
