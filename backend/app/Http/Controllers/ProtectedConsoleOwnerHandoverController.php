<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Installation\ProtectedInstallationBoundary;
use App\Application\Installation\ProtectedOwnerHandover;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Protected-console owner-code handover adapter; it never issues a session or credential. */
final class ProtectedConsoleOwnerHandoverController extends Controller
{
    public function __construct(
        private readonly ProtectedInstallationBoundary $installation,
        private readonly ProtectedOwnerHandover $handover,
    ) {}

    public function show(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'account' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
        ]);
        $account = $data['account'] ?? null;
        if (! is_string($account)) {
            throw new InvalidArgumentException('The request is invalid.');
        }

        return response()->json(['user_code' => $this->installation->committedOwnerCode(
            CanonicalIdentifier::fromString($target), CanonicalIdentifier::fromString($account), $this->handover,
        )]);
    }
}
