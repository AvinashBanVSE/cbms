<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Shared\DataGovernance\ClearanceContext;
use App\Shared\DataGovernance\ClearanceLifecycle;
use App\Shared\DataGovernance\DataElement;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\DataGovernance\EffectiveClearanceResolver;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\DataGovernance\SensitiveClearanceGrant;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SensitiveClearanceTest extends TestCase
{
    private function context(bool $eligible = true): ClearanceContext
    {
        return new ClearanceContext('org-1', 'accounts', 'accounts.view', 'email', 'user-2', $eligible);
    }

    private function grant(
        string $id = 'grant-1', string $kind = 'user', string $subject = 'user-1',
        string $business = 'org-1', string $resource = 'accounts', string $operation = 'accounts.view',
        string $field = 'email', string $target = 'user-2', string $state = 'Active',
        string $starts = '2026-01-01T00:00:00Z', ?string $ends = null,
    ): SensitiveClearanceGrant {
        return new SensitiveClearanceGrant($id, $kind, $subject, $business, $resource, $operation,
            $field, $target, $state, new DateTimeImmutable($starts), $ends === null ? null : new DateTimeImmutable($ends));
    }

    public function test_data_element_identity_is_semantic_and_protection_only_strengthens(): void
    {
        $registry = new DataElementRegistry;
        $registry->register(new DataElement('accounts', 'email', 'normal'));
        self::assertSame('sensitive', $registry->get('accounts', 'email')->effective(['sensitive']));
        self::assertSame('normal', $registry->get('accounts', 'email')->effective());
        $this->expectException(InvalidArgumentException::class);
        $registry->get('accounts', 'unregistered');
    }

    public function test_foundation_session_and_credential_inventory_marks_security_material_non_disclosable(): void
    {
        $registry = FoundationDataElements::registry();
        self::assertSame('sensitive', $registry->get('normal_sessions', 'state')->effective());
        self::assertTrue($registry->get('normal_sessions', 'secret_verifier')->nonDisclosable);
        self::assertTrue($registry->get('totp_authenticators', 'encrypted_secret')->nonDisclosable);
        self::assertTrue($registry->get('otp_issues', 'verifier')->nonDisclosable);
        self::assertTrue($registry->get('credential_identities', 'password_hash')->nonDisclosable);
        self::assertTrue($registry->get('retired_session_verifiers', 'verifier')->nonDisclosable);
    }

    public function test_resolver_uses_complete_direct_and_role_sources_without_partial_dimension_join(): void
    {
        $resolver = new EffectiveClearanceResolver;
        $now = new DateTimeImmutable('2026-12-12T12:00:00Z');
        $direct = $this->grant();
        $role = $this->grant('role-grant', 'role', 'role-1');
        $wrong = $this->grant('wrong-target', 'user', 'user-1', 'org-1', 'accounts', 'accounts.view', 'email', 'user-3');
        $result = $resolver->resolve($this->context(), $now, 'user-1', ['role-1'], [$direct, $role, $wrong]);
        self::assertTrue($result->eligible);
        self::assertTrue($result->sensitive);
        self::assertSame(['grant-1', 'role-grant'], $result->grantIds);

        // A different field or target cannot contribute a partial match to the exact tuple.
        $otherField = $this->grant('a', 'user', 'user-1', 'org-1', 'accounts', 'accounts.view', 'phone');
        $otherTarget = $this->grant('b', 'user', 'user-1', 'org-1', 'accounts', 'accounts.view', 'email', 'user-3');
        $composed = $resolver->resolve($this->context(), $now, 'user-1', [], [$otherField, $otherTarget]);
        self::assertFalse($composed->sensitive);
        self::assertSame([], $composed->grantIds);
    }

    public function test_ineligible_context_and_expired_or_suspended_grants_never_supply_clearance(): void
    {
        $resolver = new EffectiveClearanceResolver;
        $now = new DateTimeImmutable('2026-12-12T12:00:00Z');
        $result = $resolver->resolve($this->context(false), $now, 'user-1', [], [$this->grant()]);
        self::assertFalse($result->eligible);
        self::assertFalse($result->sensitive);
        self::assertSame([], $result->grantIds);

        foreach ([
            $this->grant(state: 'Suspended'),
            $this->grant(starts: '2027-01-01T00:00:00Z'),
            $this->grant(ends: '2026-12-12T12:00:00Z'),
        ] as $invalid) {
            self::assertFalse($resolver->resolve($this->context(), $now, 'user-1', [], [$invalid])->sensitive);
        }
    }

    public function test_exact_clearance_lifecycle_and_restoration_guards(): void
    {
        self::assertSame('Suspended', ClearanceLifecycle::transition('Active', 'Suspended', true));
        self::assertSame('Expired', ClearanceLifecycle::transition('Active', 'Expired', false, atEndTime: true));
        self::assertSame('Terminated', ClearanceLifecycle::transition('Suspended', 'Terminated', false));
        self::assertSame('Active', ClearanceLifecycle::transition('Suspended', 'Active', true, restorationReady: true));

        foreach ([
            fn () => ClearanceLifecycle::transition('Active', 'Revoked', false),
            fn () => ClearanceLifecycle::transition('Active', 'Expired', false),
            fn () => ClearanceLifecycle::transition('Suspended', 'Active', true),
            fn () => ClearanceLifecycle::transition('Revoked', 'Active', true, restorationReady: true),
            fn () => ClearanceLifecycle::transition('Active', 'Terminated', true),
        ] as $invalid) {
            try {
                $invalid();
                self::fail('Invalid transition accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    #[DataProvider('invalidDataElementProvider')]
    public function test_invalid_data_elements_fail_closed(string $resource, string $field, string $classification, bool $secret): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DataElement($resource, $field, $classification, $secret);
    }

    public static function invalidDataElementProvider(): array
    {
        return [
            'unknown classification' => ['accounts', 'email', 'unknown', false],
            'secret cannot be normal' => ['accounts', 'password', 'normal', true],
            'invalid semantic key' => ['Accounts', 'email', 'normal', false],
        ];
    }
}
