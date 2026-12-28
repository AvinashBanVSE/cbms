<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\CanonicalIngress;
use App\Application\Execution\RequestAttributeTrustedIngressProvider;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Delegates owner-code disclosure only to an already-qualified protected-console handover edge. */
final readonly class RequestAttributeProtectedOwnerHandover implements ProtectedOwnerHandover
{
    public const ATTRIBUTE = 'cbms.protected_owner_handover';

    public function __construct(private Request $request) {}

    public function assertVerifiedSubject(CanonicalIdentifier $target, CanonicalIdentifier $account): void
    {
        $this->requirePlatformIngress();
        $handover = $this->handover();
        if ($handover === $this) {
            throw new InvalidArgumentException('Protected owner handover unavailable.');
        }
        $handover->assertVerifiedSubject($target, $account);
    }

    public function recordAuthorizedDisclosure(CanonicalIdentifier $target, CanonicalIdentifier $account): void
    {
        $this->requirePlatformIngress();
        $handover = $this->handover();
        if ($handover === $this) {
            throw new InvalidArgumentException('Protected owner handover unavailable.');
        }
        $handover->recordAuthorizedDisclosure($target, $account);
    }

    private function handover(): ProtectedOwnerHandover
    {
        $handover = $this->request->attributes->get(self::ATTRIBUTE);
        if (! $handover instanceof ProtectedOwnerHandover) {
            throw new InvalidArgumentException('Protected owner handover unavailable.');
        }

        return $handover;
    }

    private function requirePlatformIngress(): void
    {
        $ingress = $this->request->attributes->get(RequestAttributeTrustedIngressProvider::ATTRIBUTE);
        if (! $ingress instanceof CanonicalIngress || $ingress->kind !== 'platform') {
            throw new InvalidArgumentException('Protected console ingress unavailable.');
        }
    }
}
