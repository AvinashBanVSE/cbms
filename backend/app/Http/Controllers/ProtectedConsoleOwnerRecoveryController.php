<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Installation\ProtectedConsoleOwnerRecoveryContract;
use App\Application\Security\AdministrativeRecoveryPurpose;
use App\Domain\AccountIdentity\AccountState;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Protected-console recovery adapter; the qualified edge must supply both authority and operation. */
final class ProtectedConsoleOwnerRecoveryController extends Controller
{
    public function __construct(private readonly ProtectedConsoleOwnerRecoveryContract $recovery) {}

    public function begin(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'purpose' => ['required', 'string', 'in:admin-password,admin-authenticator,admin-combined'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $account = $data['account'] ?? null;
        $purpose = $data['purpose'] ?? null;
        $reason = $data['reason'] ?? null;
        if (! is_string($account) || ! is_string($purpose) || ! is_string($reason)) {
            throw new InvalidArgumentException('The request is invalid.');
        }

        $flow = $this->recovery->begin(
            CanonicalIdentifier::fromString($target), CanonicalIdentifier::fromString($account),
            AdministrativeRecoveryPurpose::from($purpose), $reason,
        );

        return response()->json(['flow' => [
            'id' => $flow['id']->value,
            'secret' => $flow['secret'],
        ]]);
    }

    public function restore(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'before' => ['required', 'string', 'in:Locked,Suspended,Deactivated'],
            'version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $account = $data['account'] ?? null;
        $before = $data['before'] ?? null;
        $version = $data['version'] ?? null;
        $reason = $data['reason'] ?? null;
        if (! is_string($account) || ! is_string($before) || ! is_int($version) || ! is_string($reason)) {
            throw new InvalidArgumentException('The request is invalid.');
        }

        return response()->json(['version' => $this->recovery->restore(
            CanonicalIdentifier::fromString($target), CanonicalIdentifier::fromString($account),
            AccountState::from($before), $version, $reason,
        )]);
    }
}
