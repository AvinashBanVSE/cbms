<?php

declare(strict_types=1);

use Dotenv\Dotenv;

$applicationRoot = dirname(__DIR__);
require $applicationRoot.'/vendor/autoload.php';

$developmentEnvironment = Dotenv::createArrayBacked($applicationRoot, ['.env'])->safeLoad();
$environment = Dotenv::createArrayBacked($applicationRoot, ['.env.testing'])->safeLoad();

// Keep the checked-in testing defaults, but let the published helper inject the
// attested fixture or restricted-runtime identity without rewriting .env.testing.
// All injected values still pass the exact identity and database guards below.
foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $key) {
    $injected = getenv($key);
    if ($injected !== false) {
        $environment[$key] = $injected;
    }
}

$cacheSources = [];
$cacheValue = getenv('APP_CONFIG_CACHE');
if ($cacheValue !== false) {
    $cacheSources[] = $cacheValue;
}
if (array_key_exists('APP_CONFIG_CACHE', $_ENV)) {
    $cacheSources[] = $_ENV['APP_CONFIG_CACHE'];
}
if (array_key_exists('APP_CONFIG_CACHE', $_SERVER)) {
    $cacheSources[] = $_SERVER['APP_CONFIG_CACHE'];
}
if (array_key_exists('APP_CONFIG_CACHE', $environment)) {
    $cacheSources[] = $environment['APP_CONFIG_CACHE'];
}
if (count(array_unique($cacheSources, SORT_REGULAR)) > 1) {
    throw new RuntimeException('Tests reject conflicting APP_CONFIG_CACHE configuration.');
}

$cachePath = $cacheSources[0] ?? null;
$cachePath = is_string($cachePath) && $cachePath !== ''
    ? $cachePath
    : $applicationRoot.'/bootstrap/cache/config.php';
if (! str_starts_with($cachePath, DIRECTORY_SEPARATOR)) {
    $cachePath = $applicationRoot.'/'.$cachePath;
}

if (is_file($cachePath)) {
    throw new RuntimeException('Tests refuse to run with cached Laravel configuration.');
}

$testMode = getenv('CBMS_TEST_DB_MODE') ?: 'fixture';
$testRole = match ($testMode) {
    'fixture' => 'cbms_test_fixture',
    'runtime' => 'cbms_test_runner',
    default => throw new RuntimeException('Tests require an explicit fixture or runtime database identity.'),
};

$required = [
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'pgsql',
    'DB_HOST' => getenv('DB_HOST') ?: 'cbms-postgres',
    'DB_PORT' => getenv('DB_PORT') ?: '5432',
    'DB_DATABASE' => 'cbms_test',
    'DB_USERNAME' => $testRole,
];

if (($developmentEnvironment['DB_DATABASE'] ?? null) === $required['DB_DATABASE']) {
    throw new RuntimeException('Tests refuse to use the configured development database.');
}

$getSources = static function (string $key): array {
    $sources = [];
    $value = getenv($key);
    if ($value !== false) {
        $sources['getenv'] = $value;
    }
    if (array_key_exists($key, $_ENV)) {
        $sources['_ENV'] = $_ENV[$key];
    }
    if (array_key_exists($key, $_SERVER)) {
        $sources['_SERVER'] = $_SERVER[$key];
    }

    return $sources;
};

foreach ($required as $key => $expected) {
    $actual = $environment[$key] ?? null;
    if ($actual !== $expected) {
        throw new RuntimeException("Tests require {$key}={$expected}.");
    }

    foreach ($getSources($key) as $source => $inherited) {
        if ($inherited !== $expected) {
            throw new RuntimeException("Tests reject the inherited {$key} configuration.");
        }
    }
}

$password = $environment['DB_PASSWORD'] ?? null;
foreach ($getSources('DB_PASSWORD') as $inheritedPassword) {
    if ($inheritedPassword !== $password) {
        throw new RuntimeException('Tests reject an inherited database credential mismatch.');
    }
}
if (! is_string($password) || $password === '') {
    throw new RuntimeException('Tests require a non-empty testing database credential.');
}

$developmentDatabase = $environment['DB_DEV_DATABASE'] ?? $_ENV['DB_DEV_DATABASE'] ?? $_SERVER['DB_DEV_DATABASE'] ?? null;
if ($developmentDatabase !== null && $developmentDatabase === $required['DB_DATABASE']) {
    throw new RuntimeException('Tests refuse to use the configured development database.');
}

foreach (['DB_URL', 'DATABASE_URL'] as $urlKey) {
    if (
        getenv($urlKey) !== false
        || isset($_ENV[$urlKey])
        || isset($_SERVER[$urlKey])
        || array_key_exists($urlKey, $environment)
    ) {
        throw new RuntimeException("Tests refuse a conflicting {$urlKey}.");
    }
}

Dotenv::createImmutable($applicationRoot, ['.env.testing'])->load();

$connection = @pg_connect(sprintf(
    'host=%s port=%s dbname=%s user=%s password=%s connect_timeout=3',
    $environment['DB_HOST'],
    $environment['DB_PORT'],
    $environment['DB_DATABASE'],
    $environment['DB_USERNAME'],
    $password,
));

if ($connection === false) {
    throw new RuntimeException('Tests require authenticated access to the approved testing database.');
}

$result = pg_query($connection, 'SELECT current_user, current_database(), has_database_privilege(current_user, current_database(), \'CONNECT\')');
$identity = $result === false ? null : pg_fetch_assoc($result);
pg_close($connection);

if (
    $identity === null
    || $identity['current_user'] !== $required['DB_USERNAME']
    || $identity['current_database'] !== $required['DB_DATABASE']
    || $identity['has_database_privilege'] !== 't'
) {
    throw new RuntimeException('Tests require the approved testing database identity and privilege.');
}
