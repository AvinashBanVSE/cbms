<?php

declare(strict_types=1);

namespace Tests\Runtime;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Actual non-owner runtime identity; GF-02B tables remain default-deny and non-serving. */
final class RestrictedRuntimeDatabaseTest extends TestCase
{
    private PDO $database;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('runtime', getenv('CBMS_TEST_DB_MODE'));
        self::assertSame('cbms_test_runner', $_ENV['DB_USERNAME'] ?? $_SERVER['DB_USERNAME'] ?? null);

        $host = $_ENV['DB_HOST'] ?? $_SERVER['DB_HOST'] ?? null;
        $port = $_ENV['DB_PORT'] ?? $_SERVER['DB_PORT'] ?? null;
        $name = $_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? null;
        $user = $_ENV['DB_USERNAME'] ?? $_SERVER['DB_USERNAME'] ?? null;
        $password = $_ENV['DB_PASSWORD'] ?? $_SERVER['DB_PASSWORD'] ?? null;
        if (! is_string($host) || ! is_string($port) || ! is_string($name)
            || ! is_string($user) || ! is_string($password)) {
            throw new RuntimeException('Runtime test identity is unavailable.');
        }

        $this->database = new PDO("pgsql:host=$host;port=$port;dbname=$name;connect_timeout=3", $user, $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    public function test_attested_runtime_role_cannot_read_cross_business_or_sensitive_records(): void
    {
        $facts = $this->database->query(<<<'SQL'
SELECT current_database() AS database_name, current_user AS role_name,
       pg_get_userbyid(d.datdba) AS database_owner,
       r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolbypassrls OR r.rolreplication AS elevated,
       EXISTS (SELECT FROM pg_auth_members WHERE member = r.oid) AS role_member,
       has_schema_privilege(current_user, 'public', 'CREATE') AS schema_create,
       (SELECT nspowner = r.oid FROM pg_namespace WHERE nspname = 'public') AS schema_owner,
       (SELECT count(*) FROM pg_policies WHERE schemaname = 'public') AS policy_count,
       (SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relkind IN ('r','p') AND c.relrowsecurity) AS protected_table_count,
       (SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relkind IN ('r','p') AND c.relowner = r.oid) AS owned_table_count,
       (SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname = 'public' AND c.relkind = 'S' AND c.relowner = r.oid) AS owned_sequence_count
       , EXISTS (SELECT 1 FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
        WHERE n.nspname = 'public' AND p.prosecdef AND has_function_privilege(current_user, p.oid, 'EXECUTE')) AS executable_definer
FROM pg_database d JOIN pg_roles r ON r.rolname = current_user
WHERE d.datname = current_database()
SQL)->fetch(PDO::FETCH_ASSOC);

        self::assertSame('cbms_test', $facts['database_name']);
        self::assertSame('cbms_test_runner', $facts['role_name']);
        self::assertSame('postgres', $facts['database_owner']);
        self::assertSame(false, $facts['elevated']);
        self::assertSame(false, $facts['role_member']);
        self::assertSame(false, $facts['schema_create']);
        self::assertSame(false, $facts['schema_owner']);
        self::assertSame('0', (string) $facts['policy_count']);
        self::assertGreaterThan(0, (int) $facts['protected_table_count']);
        self::assertSame('0', (string) $facts['owned_table_count']);
        self::assertSame('0', (string) $facts['owned_sequence_count']);
        self::assertSame(false, $facts['executable_definer']);

        foreach (['business_entities', 'authorization_scope_mappings', 'sensitive_clearance_grants',
            'clearance_management_ceilings', 'clearance_delegation_ceilings', 'clearance_account_restoration_reviews',
            'clearance_ceiling_withdrawals', 'clearance_scope_restoration_reviews', 'clearance_scope_losses',
            'clearance_association_restoration_reviews', 'communication_channel_catalogues',
            'communication_channel_catalogue_history', 'communication_channel_contract_versions',
            'communication_channel_contract_history', 'communication_channel_effective_contracts',
            'communication_channel_effective_contract_history', 'communication_provider_configurations',
            'communication_provider_configuration_history', 'communication_channel_qualification_evidence',
            'communication_provider_configuration_qualification_evidence'] as $table) {
            self::assertFalse($this->database->query(
                "SELECT has_table_privilege(current_user, '$table', 'SELECT')"
            )->fetchColumn());
            $this->assertPermissionDenied("SELECT * FROM $table");
        }
    }

    public function test_attested_runtime_role_cannot_mutate_rls_protected_data(): void
    {
        foreach ([
            'INSERT INTO sensitive_clearance_grants DEFAULT VALUES',
            'UPDATE sensitive_clearance_grants SET version = version',
            'DELETE FROM sensitive_clearance_grants',
            'TRUNCATE sensitive_clearance_grants',
        ] as $statement) {
            $this->assertPermissionDenied($statement);
        }
    }

    private function assertPermissionDenied(string $statement): void
    {
        try {
            $this->database->exec($statement);
            self::fail('Restricted runtime role unexpectedly executed a protected statement.');
        } catch (PDOException $exception) {
            self::assertSame('42501', $exception->getCode());
        }
    }
}
