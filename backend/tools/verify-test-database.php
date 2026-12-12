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
$mode = getenv('CBMS_TEST_DB_MODE') ?: 'runtime';
$expectedRoles = [
    'migration' => 'cbms_test_migrator',
    'fixture' => 'cbms_test_fixture',
    'runtime' => 'cbms_test_runner',
];

if (! $app->environment('testing') || config('database.default') !== 'pgsql' ||
    config('database.connections.pgsql.url') !== null ||
    ! is_string($name) || ! preg_match('/^cbms_[a-z0-9_]*test[a-z0-9_]*$/', $name) ||
    ! is_string($role) || ! preg_match('/^cbms_[a-z0-9_]*test[a-z0-9_]*$/', $role) ||
    ! isset($expectedRoles[$mode]) || $role !== $expectedRoles[$mode] ||
    ! is_string($marker) || ! preg_match('/^cbms-isolated-test-v1:[a-f0-9]{32}$/', $marker) ||
    config('database.connections.pgsql.database') !== $name ||
    config('database.connections.pgsql.username') !== $role) {
    $deny();
}

try {
    $row = DB::connection('pgsql')->selectOne(<<<'SQL'
SELECT current_database() AS database_name, current_user AS role_name,
    shobj_description(d.oid, 'pg_database') AS marker,
    pg_get_userbyid(d.datdba) AS database_owner,
    CASE WHEN r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolbypassrls OR r.rolreplication OR d.datdba = r.oid THEN 1 ELSE 0 END AS privileged,
    CASE WHEN EXISTS (SELECT 1 FROM pg_auth_members m WHERE m.member = r.oid) THEN 1 ELSE 0 END AS role_member,
    CASE WHEN has_schema_privilege(current_user, 'public', 'CREATE') THEN 1 ELSE 0 END AS schema_create,
    CASE WHEN pg_get_userbyid((SELECT nspowner FROM pg_namespace WHERE nspname = 'public')) = current_user THEN 1 ELSE 0 END AS schema_owner,
    (SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p')) AS table_count,
    (SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p') AND c.relrowsecurity) AS rls_table_count,
    (SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p') AND c.relowner = r.oid) AS owned_table_count,
    (SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relkind = 'S' AND c.relowner = r.oid) AS owned_sequence_count,
    (SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relkind = 'S') AS sequence_count,
    CASE WHEN EXISTS (
        SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p', 'v', 'm')
          AND (has_table_privilege(current_user, c.oid, 'SELECT')
            OR has_table_privilege(current_user, c.oid, 'INSERT')
            OR has_table_privilege(current_user, c.oid, 'UPDATE')
            OR has_table_privilege(current_user, c.oid, 'DELETE')
            OR has_table_privilege(current_user, c.oid, 'TRUNCATE')
            OR has_table_privilege(current_user, c.oid, 'REFERENCES')
            OR has_table_privilege(current_user, c.oid, 'TRIGGER'))
    ) THEN 1 ELSE 0 END AS object_privileges,
    CASE WHEN EXISTS (
        SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relkind = 'S'
          AND (has_sequence_privilege(current_user, c.oid, 'USAGE')
            OR has_sequence_privilege(current_user, c.oid, 'SELECT')
            OR has_sequence_privilege(current_user, c.oid, 'UPDATE'))
    ) THEN 1 ELSE 0 END AS sequence_privileges,
    CASE WHEN EXISTS (
        SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        JOIN pg_policies p ON p.schemaname = n.nspname AND p.tablename = c.relname
        WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p') AND c.relrowsecurity
    ) THEN 1 ELSE 0 END AS runtime_policies,
    CASE WHEN EXISTS (
        SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
        WHERE n.nspname = 'public' AND p.prosecdef AND has_function_privilege(current_user, p.oid, 'EXECUTE')
    ) THEN 1 ELSE 0 END AS security_definer_privileges,
    CASE WHEN EXISTS (
        SELECT 1 FROM pg_database other
        WHERE other.datname NOT IN (current_database(), 'postgres') AND other.datallowconn
          AND NOT other.datistemplate AND has_database_privilege(current_user, other.oid, 'CONNECT')
    ) THEN 1 ELSE 0 END AS other_database_access
FROM pg_database d JOIN pg_roles r ON r.rolname = current_user
WHERE d.datname = current_database() AND d.datallowconn AND NOT d.datistemplate
SQL);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Database attestation query failed: '.get_class($exception).': '.$exception->getMessage()."\n");
    $deny();
}

if ($row === null || $row->database_name !== $name || $row->role_name !== $role ||
    $row->database_owner === $role || $row->marker !== $marker || (int) $row->privileged !== 0 ||
    (int) $row->role_member !== 0 || (int) $row->other_database_access !== 0 ||
    ($mode === 'migration' && (int) $row->schema_create !== 1) ||
    ($mode === 'fixture' && ((int) $row->table_count === 0 || (int) $row->schema_owner !== 1
        || (int) $row->owned_table_count !== (int) $row->table_count
        || (int) $row->owned_sequence_count !== (int) $row->sequence_count
        || (int) $row->runtime_policies !== 0)) ||
    ($mode === 'runtime' && ((int) $row->schema_create !== 0 || (int) $row->schema_owner !== 0
        || (int) $row->owned_table_count !== 0 || (int) $row->owned_sequence_count !== 0
        || (int) $row->object_privileges !== 0 || (int) $row->sequence_privileges !== 0
        || (int) $row->runtime_policies !== 0 || (int) $row->security_definer_privileges !== 0
        || (int) $row->rls_table_count === 0))) {
    if ($row !== null) {
        fwrite(STDERR, 'Database attestation catalogue: '.json_encode([
            'database_matches' => $row->database_name === $name,
            'role_matches' => $row->role_name === $role,
            'database_is_owner' => $row->database_owner === $role,
            'privileged' => (int) $row->privileged,
            'role_member' => (int) $row->role_member,
            'other_database_access' => (int) $row->other_database_access,
            'schema_create' => (int) $row->schema_create,
            'schema_owner' => (int) $row->schema_owner,
            'table_count' => (int) $row->table_count,
            'rls_table_count' => (int) $row->rls_table_count,
            'owned_tables' => (int) $row->owned_table_count,
            'owned_sequences' => (int) $row->owned_sequence_count,
            'sequences' => (int) $row->sequence_count,
            'object_privileges' => (int) $row->object_privileges,
            'sequence_privileges' => (int) $row->sequence_privileges,
            'runtime_policies' => (int) $row->runtime_policies,
            'security_definer_privileges' => (int) $row->security_definer_privileges,
        ], JSON_THROW_ON_ERROR)."\n");
    }

    $deny();
}

fwrite(STDOUT, "Qualified isolated PostgreSQL test database connection.\n");
