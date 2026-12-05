<?php

$requiredEnvironment = 'testing';
$environment = getenv('APP_ENV') ?: null;
$connection = getenv('DB_CONNECTION') ?: null;
$database = getenv('DB_DATABASE') ?: null;
$developmentDatabase = getenv('DB_DEV_DATABASE') ?: getenv('DB_DATABASE_DEV') ?: null;

if ($environment !== $requiredEnvironment) {
    throw new RuntimeException('Tests require APP_ENV=testing.');
}

if ($connection !== 'pgsql') {
    throw new RuntimeException('Tests require DB_CONNECTION=pgsql.');
}

if ($database === null || $database === '') {
    throw new RuntimeException('Tests require an explicit DB_DATABASE.');
}

if ($developmentDatabase !== null && $database === $developmentDatabase) {
    throw new RuntimeException('Tests refuse to use the configured development database.');
}

require __DIR__.'/../vendor/autoload.php';
