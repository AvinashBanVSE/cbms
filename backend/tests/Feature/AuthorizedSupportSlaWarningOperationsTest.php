<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Support\AuthorizedSupportSlaWarningOperations;
use App\Application\Support\SupportSlaWarningLedger;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AuthorizedSupportSlaWarningOperationsTest extends TestCase
{
    public function test_warning_emission_requires_the_registered_support_operation(): void
    {
        $guard = new class implements AuthorityChangeGuard
        {
            public bool $verified = false;

            public function verify(string $operation, ?CanonicalIdentifier $actor, array $before,
                array $after, string $reason): void
            {
                if ($operation !== 'support_sla_warnings.emit'
                    || ($after['record_type'] ?? null) !== 'support_ticket_sla_warning'
                    || $actor === null || $reason === '') {
                    throw new InvalidArgumentException('Support SLA warning authority unavailable.');
                }
                $this->verified = true;
                throw new InvalidArgumentException('stop before database access');
            }
        };
        $operations = new AuthorizedSupportSlaWarningOperations(new SupportSlaWarningLedger, $guard);

        $this->expectExceptionMessage('stop before database access');
        $operations->emitForMeasurement(
            CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'emit warnings',
        );
        self::assertTrue($guard->verified);
    }
}
