<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Installation\ProtectedConsoleSessionRevocationContract;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Protected-console HTTP adapter; the request attributes must come from a qualified console edge. */
final class ProtectedConsoleSessionController extends Controller
{
    public function __construct(private readonly ProtectedConsoleSessionRevocationContract $revocation) {}

    public function emergencyRevoke(Request $request, string $target): JsonResponse
    {
        $data = $request->validate([
            'request_key' => ['required', 'string', 'max:150'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $requestKey = $data['request_key'] ?? null;
        $reason = $data['reason'] ?? null;
        if (! is_string($requestKey) || ! is_string($reason)) {
            throw new InvalidArgumentException('The request is invalid.');
        }

        return response()->json([
            'attempt' => $this->revocation->revoke(CanonicalIdentifier::fromString($target), $requestKey, $reason),
        ]);
    }
}
