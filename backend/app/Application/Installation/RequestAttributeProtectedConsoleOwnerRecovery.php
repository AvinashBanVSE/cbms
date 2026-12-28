<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Application\Security\AdministrativeRecoveryPurpose;
use App\Domain\AccountIdentity\AccountState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Delegates only to an already-qualified existing-owner recovery operation at the protected edge. */
final readonly class RequestAttributeProtectedConsoleOwnerRecovery implements ProtectedConsoleOwnerRecoveryContract
{
    public const ATTRIBUTE = 'cbms.protected_console_owner_recovery';

    public function __construct(private Request $request) {}

    public function begin(
        CanonicalIdentifier $target,
        CanonicalIdentifier $account,
        AdministrativeRecoveryPurpose $purpose,
        string $reason,
    ): array {
        $this->assertAuthority($target);

        return $this->operation()->begin($target, $account, $purpose, $reason);
    }

    public function restore(
        CanonicalIdentifier $target,
        CanonicalIdentifier $account,
        AccountState $before,
        int $version,
        string $reason,
    ): int {
        $this->assertAuthority($target);

        return $this->operation()->restore($target, $account, $before, $version, $reason);
    }

    private function assertAuthority(CanonicalIdentifier $target): void
    {
        $this->requirePlatformIngress();
        $authority = $this->request->attributes->get(RequestAttributeProtectedConsoleAuthority::ATTRIBUTE);
        if (! $authority instanceof ProtectedConsoleAuthority) {
            throw new InvalidArgumentException('Protected console authority unavailable.');
        }
        $authority->assertAuthorized($target, ProtectedConsolePurpose::ExistingOwnerRecovery);
    }

    private function requirePlatformIngress(): void
    {
        $ingress = $this->request->attributes->get(RequestAttributeTrustedIngressProvider::ATTRIBUTE);
        if (! $ingress instanceof CanonicalIngress || $ingress->kind !== 'platform') {
            throw new InvalidArgumentException('Protected console ingress unavailable.');
        }
    }

    private function operation(): ProtectedConsoleOwnerRecoveryContract
    {
        $operation = $this->request->attributes->get(self::ATTRIBUTE);
        if (! $operation instanceof ProtectedConsoleOwnerRecoveryContract || $operation === $this) {
            throw new InvalidArgumentException('Protected owner recovery unavailable.');
        }

        return $operation;
    }
}
