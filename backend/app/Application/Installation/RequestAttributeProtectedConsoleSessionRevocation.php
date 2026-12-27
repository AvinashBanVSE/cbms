<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Delegates only to an already-qualified console operation supplied by the protected edge. */
final readonly class RequestAttributeProtectedConsoleSessionRevocation implements ProtectedConsoleSessionRevocationContract
{
    public const ATTRIBUTE = 'cbms.protected_console_session_revocation';

    public function __construct(private Request $request) {}

    public function revoke(CanonicalIdentifier $target, string $requestKey, string $reason): string
    {
        $authority = $this->request->attributes->get(RequestAttributeProtectedConsoleAuthority::ATTRIBUTE);
        if (! $authority instanceof ProtectedConsoleAuthority) {
            throw new InvalidArgumentException('Protected console authority unavailable.');
        }
        $authority->assertAuthorized($target, ProtectedConsolePurpose::EmergencySessionRevocation);

        $operation = $this->request->attributes->get(self::ATTRIBUTE);
        if (! $operation instanceof ProtectedConsoleSessionRevocationContract || $operation === $this) {
            throw new InvalidArgumentException('Protected session revocation unavailable.');
        }

        return $operation->revoke($target, $requestKey, $reason);
    }
}
