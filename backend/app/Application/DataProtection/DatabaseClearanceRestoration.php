<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\AuthorizationCatalogue;
use App\Application\Authorization\RoleOwner;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\Identity\CanonicalIdentifier;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Restore an explicitly Suspended grant from its actual latest suspension and current owner-domain facts. */
final readonly class DatabaseClearanceRestoration
{
    public function __construct(private DataElementRegistry $elements) {}

    /** @param array<string, string|int> $grantSnapshot
     * @param  list<string>  $affectedAccounts
     */
    public function evaluate(RoleOwner $governing, CanonicalIdentifier $grant, int $expectedVersion,
        CanonicalIdentifier $actor, array $grantSnapshot, array $affectedAccounts): ClearanceRestorationEvidence
    {
        $scope = new AuthorityScope;
        $owner = $scope->resolve($governing->id);
        if ($owner->type !== $governing->type || $grantSnapshot['business_id'] !== $owner->id->value
            || $grantSnapshot['state'] !== 'Suspended'
            || new DateTimeImmutable((string) $grantSnapshot['starts_at']) > new DateTimeImmutable) {
            throw new InvalidArgumentException('Current Clearance restoration boundary is unavailable.');
        }
        (new AuthorizationCatalogue)->availableOperation((string) $grantSnapshot['operation_key'], $owner->type);
        $element = $this->elements->get((string) $grantSnapshot['resource_key'], (string) $grantSnapshot['field_key']);
        if ($element->nonDisclosable
            || ! in_array((string) $grantSnapshot['operation_key'], $element->clearanceOperations, true)) {
            throw new InvalidArgumentException('Current resource restoration is unavailable.');
        }
        if ($element->resource === 'normal_sessions') {
            ClearanceTarget::sessionAccount($owner, (string) $grantSnapshot['target_key']);
        } elseif ($element->resource === 'session_security_history') {
            ClearanceTarget::sessionHistory($owner, (string) $grantSnapshot['target_key']);
        } elseif (in_array($element->resource, ['session_setting_revisions', 'security_setting_revisions'], true)) {
            ClearanceTarget::configurationScope($owner, (string) $grantSnapshot['target_key']);
        } else {
            throw new InvalidArgumentException('Current resource restoration is unavailable.');
        }
        foreach ($affectedAccounts as $beneficiary) {
            if ($scope->accountContext(CanonicalIdentifier::fromString($beneficiary))->id->value !== $owner->id->value) {
                throw new InvalidArgumentException('Current Clearance restoration beneficiary is unavailable.');
            }
        }
        $suspension = DB::table('sensitive_clearance_history')->where('grant_id', $grant->value)
            ->where('event', 'Suspended')->where('version', '<=', $expectedVersion)->orderByDesc('version')
            ->sharedLock()->first(['id', 'version']);
        if ($suspension === null || ! is_string($suspension->id) || ! is_int($suspension->version)) {
            throw new InvalidArgumentException('Clearance suspension evidence is unavailable.');
        }

        return new ClearanceRestorationEvidence($grant, $expectedVersion, $owner->type, $owner->id, $actor,
            ClearanceRestorationCause::ExplicitClearanceSuspension, CanonicalIdentifier::fromString($suspension->id),
            null, $suspension->version, new DateTimeImmutable);
    }
}
