<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\RoleOwner;
use App\Application\DataProtection\DataProtectionChange;
use App\Shared\DataGovernance\ClearanceBoundary;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ClearanceBoundaryTest extends TestCase
{
    /** @param list<string> $elements */
    private function boundary(array $elements = ['contact.email'], string $selector = 'Selected',
        ?string $end = '2026-12-14T00:00:00Z', string $business = 'organization-1'): ClearanceBoundary
    {
        return new ClearanceBoundary($business, 'contacts', $selector, $elements, ['contacts.read'], ['record-1'],
            new DateTimeImmutable('2026-12-12T00:00:00Z'), $end === null ? null : new DateTimeImmutable($end));
    }

    public function test_ceiling_covers_complete_boundary_and_validity_without_dimension_joining(): void
    {
        $ceiling = $this->boundary(['contact.email', 'contact.phone']);
        self::assertTrue($ceiling->contains($this->boundary()));
        self::assertFalse($ceiling->contains($this->boundary(['contact.address'])));
        self::assertFalse($ceiling->contains($this->boundary(end: null)));
        self::assertFalse($ceiling->contains($this->boundary(end: '2026-12-15T00:00:00Z')));
        self::assertFalse($ceiling->contains($this->boundary(business: 'organization-2')));
        self::assertTrue($this->boundary(end: null)->contains($this->boundary()));
    }

    public function test_fixed_selectors_never_authorize_dynamic_or_new_elements(): void
    {
        foreach (['Selected', 'CurrentEligibleSnapshot'] as $selector) {
            $fixed = $this->boundary(selector: $selector);
            self::assertFalse($fixed->contains($this->boundary(selector: 'ExplicitDynamicEligible')));
            self::assertFalse($fixed->contains($this->boundary(['contact.email', 'contact.future'])));
        }
        self::assertTrue($this->boundary(selector: 'ExplicitDynamicEligible')->contains($this->boundary()));
    }

    public function test_permission_management_cannot_be_substituted_for_data_protection_management(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DataProtectionChange('roles.revise', new RoleOwner('organization', CanonicalIdentifier::generate()),
            CanonicalIdentifier::generate(), [], [], []);
    }

    public function test_unbounded_executable_or_unknown_selector_is_rejected(): void
    {
        foreach (['*', 'WHERE active = true', 'Dynamic'] as $selector) {
            try {
                $this->boundary(selector: $selector);
                self::fail('Unknown selector accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $this->boundary(['*']);
    }
}
