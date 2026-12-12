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

$run = static function (array $env): array {
    $process = new Process([PHP_BINARY, 'tools/verify-test-database.php'], dirname(__DIR__), $env);
    $process->run();

    return [$process->getExitCode() ?? 1, trim($process->getOutput()), trim($process->getErrorOutput())];
};

$positive = $run($environment);
$wrongMarker = $run([...$environment, 'CBMS_TEST_DB_MARKER' => 'cbms-isolated-test-v1:'.str_repeat('0', 32)]);
$wrongRole = $run([...$environment, 'DB_USERNAME' => 'postgres', 'DB_PASSWORD' => 'cbms_test_admin_password',
    'CBMS_TEST_DB_ROLE' => 'postgres']);

if ($positive[0] !== 0 || $wrongMarker[0] !== 2 || $wrongRole[0] !== 2) {
    throw new RuntimeException(sprintf(
        'Runtime test database guard outcomes were positive=%d (%s), wrong-marker=%d (%s), wrong-role=%d (%s).',
        $positive[0], $positive[1].' '.$positive[2], $wrongMarker[0], $wrongMarker[1].' '.$wrongMarker[2],
        $wrongRole[0], $wrongRole[1].' '.$wrongRole[2],
    ));
}

fwrite(STDOUT, "Test database guard accepted only the attested non-owner runtime identity.\n");
