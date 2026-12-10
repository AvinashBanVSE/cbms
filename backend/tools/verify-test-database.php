<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$deny = static function (): never {
    fwrite(STDERR, "Test database identity or isolation could not be verified. No migration or test was run.\n");
    exit(2);
};

$name = getenv('CBMS_TEST_DB_NAME');
$role = getenv('CBMS_TEST_DB_ROLE');
$marker = getenv('CBMS_TEST_DB_MARKER');

if (! $app->environment('testing') || config('database.default') !== 'pgsql' ||
    config('database.connections.pgsql.url') !== null ||
    ! is_string($name) || ! preg_match('/^cbms_[a-z0-9_]*test[a-z0-9_]*$/', $name) ||
    ! is_string($role) || ! preg_match('/^cbms_[a-z0-9_]*test[a-z0-9_]*$/', $role) ||
    ! is_string($marker) || ! preg_match('/^cbms-isolated-test-v1:[a-f0-9]{32}$/', $marker) ||
    config('database.connections.pgsql.database') !== $name ||
    config('database.connections.pgsql.username') !== $role) {
    $deny();
}

try {
    $row = DB::connection('pgsql')->selectOne(<<<'SQL'
SELECT current_database() AS database_name, current_user AS role_name,
    shobj_description(d.oid, 'pg_database') AS marker,
    CASE WHEN r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolbypassrls OR d.datdba = r.oid THEN 1 ELSE 0 END AS privileged,
    CASE WHEN EXISTS (
        SELECT 1 FROM pg_database other
        WHERE other.datname NOT IN (current_database(), 'postgres') AND other.datallowconn
          AND NOT other.datistemplate AND has_database_privilege(current_user, other.oid, 'CONNECT')
    ) THEN 1 ELSE 0 END AS other_database_access
FROM pg_database d JOIN pg_roles r ON r.rolname = current_user
WHERE d.datname = current_database() AND d.datallowconn AND NOT d.datistemplate
SQL);
} catch (Throwable) {
    $deny();
}

if ($row === null || $row->database_name !== $name || $row->role_name !== $role ||
    $row->marker !== $marker || (int) $row->privileged !== 0 || (int) $row->other_database_access !== 0) {
    $deny();
}

fwrite(STDOUT, "Qualified isolated PostgreSQL test database connection.\n");
