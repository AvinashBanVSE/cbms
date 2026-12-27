<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Installation\MainPortalOperationalOverviewContract;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Http\JsonResponse;

/** Protected read-only operation readiness projection; it grants no operation authority. */
final class ProtectedConsoleOperationPrerequisitesController extends Controller
{
    public function __construct(private readonly MainPortalOperationalOverviewContract $overview) {}

    public function show(string $target, string $operation): JsonResponse
    {
        return response()->json($this->overview->readRegisteredOperationPrerequisites(
            CanonicalIdentifier::fromString($target), $operation,
        ));
    }
}
