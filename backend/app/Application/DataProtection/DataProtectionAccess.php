<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\TrustedContext;
use App\Shared\DataGovernance\ClearanceContext;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\DataGovernance\DataProtection;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** One backend field gate: current operation authority, current clearance and non-disclosable boundary. */
final class DataProtectionAccess
{
    public function __construct(
        private readonly CentralAuthorization $authorization,
        private readonly DatabaseClearanceResolver $clearance,
        private readonly DatabaseEffectiveClassificationResolver $classification,
        private readonly DataElementRegistry $elements,
    ) {}

    public function mayDisclose(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        string $operation,
        CanonicalIdentifier $business,
        string $resource,
        string $field,
        string $target,
    ): bool {
        if (DB::transactionLevel() < 1 || $target === '') {
            throw new InvalidArgumentException('Data access requires an exact current operation transaction.');
        }
        // Take the shared governance fence before account/role locks; assignment changes take its exclusive form.
        DB::select("SELECT pg_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0))");
        $grant = $this->authorization->businessGrant($actor, $session, $secret, $operation, $business);
        $element = $this->elements->get($resource, $field);
        $context = new ClearanceContext($business->value, $resource, $operation, $field, $target, true);
        $root = $grant->protected !== null;
        $cleared = $root || $this->clearance->resolve($context, $actor->account->value, new DateTimeImmutable)->sensitive;
        $effectiveClassification = $this->classification->resolve($business->value, $resource, $field);

        return DataProtection::canDiscloseElement($element, $effectiveClassification, true, $cleared);
    }
}
