<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\TrustedContext;
use App\Shared\DataGovernance\ClearanceBoundary;
use App\Shared\DataGovernance\ClearanceSelector;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Concrete current management binding; owning proof/approval/audit guards remain independent. */
final readonly class AuthenticatedDataProtectionChange implements DataProtectionChangeAuthority
{
    public function __construct(private CentralAuthorization $authorization, private ClearanceManagementCeilings $ceilings,
        private DataElementRegistry $elements, private TrustedContext $actor, private CanonicalIdentifier $session,
        #[SensitiveParameter] private string $secret, private AuthorityChangeGuard $safeguards) {}

    public function authorize(DataProtectionChange $change): void
    {
        $this->authorization->assertAuthenticated($this->actor, $this->session, $this->secret);
        if ($change->operation === 'clearances.review' && $change->targetBusiness !== null) {
            $this->authorization->assertClearanceReviewScope($this->actor, $this->session, $this->secret,
                $change->owner, $change->targetBusiness);
        }
        $authority = self::candidate($this->authorization, $this->ceilings, $this->elements, $this->actor->account,
            $this->actor->context, $change);
        $this->safeguards->verify($change->operation, $this->actor->account,
            ['records' => $change->before], ['records' => $change->after, 'governing_id' => $change->owner->id->value,
                'record_id' => $change->record->value, 'affected_accounts' => $change->affectedAccounts,
                'target_business' => $change->targetBusiness?->value, 'authority' => $authority], $change->reason);
    }

    /** @return array{type:string,id:string,ceiling_id?:string} */
    public static function candidate(CentralAuthorization $authorization, ClearanceManagementCeilings $ceilings,
        DataElementRegistry $elements, CanonicalIdentifier $account, CanonicalIdentifier $context, DataProtectionChange $change): array
    {
        if (in_array($change->operation, ['clearances.grant', 'clearances.modify', 'clearances.expand',
            'clearances.suspend', 'clearances.restore', 'clearances.revoke', 'clearances.review', 'classifications.customize'], true)) {
            SecurityChangeFence::assertHeld();
        }
        if ($change->actor !== null && $change->actor->value !== $account->value) {
            throw new InvalidArgumentException('Data protection audit actor does not match the authenticated actor.');
        }
        if (in_array($account->value, $change->affectedAccounts, true)
            && str_starts_with($change->operation, 'clearances.')) {
            throw new InvalidArgumentException('Clearance management cannot amplify its actor.');
        }
        if (in_array($change->operation, ['clearances.grant', 'clearances.modify', 'clearances.expand', 'clearances.restore'], true)) {
            $scopes = new AuthorityScope;
            foreach ($change->affectedAccounts as $beneficiaryId) {
                $beneficiary = CanonicalIdentifier::fromString($beneficiaryId);
                $home = $scopes->accountContext($beneficiary);
                if (! DB::table('user_masters')->where('id', $beneficiaryId)->where('state', 'Active')->sharedLock()->exists()
                    || ($home->id->value !== $change->owner->id->value
                        && (! $scopes->isDirectChild($home, $change->owner) || ! $scopes->associated($beneficiary, $change->owner)))) {
                    throw new InvalidArgumentException('Clearance beneficiary is outside the current governing boundary.');
                }
            }
        }
        if (str_starts_with($change->operation, 'clearances.')) {
            $boundaries = [];
            foreach ([...$change->before, ...$change->after] as $evidence) {
                if (str_starts_with($evidence, '{')) {
                    $snapshot = json_decode($evidence, true, flags: JSON_THROW_ON_ERROR);
                } else {
                    $stored = DB::table('sensitive_clearance_grants')->where('id', $evidence)
                        ->where('governing_type', $change->owner->type)->where('governing_id', $change->owner->id->value)
                        ->sharedLock()->first();
                    if ($stored === null) {
                        throw new InvalidArgumentException('Clearance source is unavailable.');
                    }
                    $history = DB::table('sensitive_clearance_history')->where('grant_id', $evidence)
                        ->where('version', $stored->version)->value('snapshot');
                    if (! is_string($history)) {
                        throw new InvalidArgumentException('Clearance source history is unavailable.');
                    }
                    $snapshot = json_decode($history, true, flags: JSON_THROW_ON_ERROR);
                    if (is_array($snapshot)) {
                        $snapshot = [...$snapshot, ...(array) $stored];
                    }
                }
                if (! is_array($snapshot)) {
                    throw new InvalidArgumentException('Clearance boundary evidence is invalid.');
                }
                foreach (['business_id', 'resource_key', 'operation_key', 'field_key', 'target_key', 'starts_at'] as $key) {
                    if (! isset($snapshot[$key]) || ! is_string($snapshot[$key])) {
                        throw new InvalidArgumentException('Clearance boundary evidence is incomplete.');
                    }
                }
                $element = $elements->get($snapshot['resource_key'], $snapshot['field_key']);
                if ($element->nonDisclosable) {
                    throw new InvalidArgumentException('Security material is not clearance-disclosable.');
                }
                if (! in_array($snapshot['resource_key'], ['normal_sessions', 'session_security_history',
                    'session_setting_revisions', 'security_setting_revisions'], true)
                    || ! in_array($snapshot['operation_key'], $element->clearanceOperations, true)) {
                    throw new InvalidArgumentException('Clearance lacks a currently qualified data operation and target.');
                }
                if ($snapshot['resource_key'] === 'normal_sessions') {
                    ClearanceTarget::sessionAccount($change->owner, $snapshot['target_key'], requireActive: $change->operation !== 'clearances.view');
                } elseif ($snapshot['resource_key'] === 'session_security_history') {
                    ClearanceTarget::sessionHistory($change->owner, $snapshot['target_key'], requireActive: $change->operation !== 'clearances.view');
                } else {
                    ClearanceTarget::configurationScope($change->owner, $snapshot['target_key'], requireActive: $change->operation !== 'clearances.view');
                }
                $end = $snapshot['ends_at'] ?? null;
                if ($end !== null && ! is_string($end)) {
                    throw new InvalidArgumentException('Clearance validity is invalid.');
                }
                $kind = $snapshot['selector'] ?? null;
                $ids = $snapshot['selector_elements'] ?? null;
                if (! is_string($kind) || ClearanceSelector::tryFrom($kind) === null
                    || ! is_array($ids) || ! array_is_list($ids) || array_filter($ids, 'is_string') !== $ids) {
                    throw new InvalidArgumentException('Invalid Clearance selector evidence.');
                }
                $boundaries[] = new ClearanceBoundary($snapshot['business_id'], $snapshot['resource_key'], $kind,
                    $ids, [$snapshot['operation_key']], [$snapshot['target_key']],
                    new DateTimeImmutable($snapshot['starts_at']), $end === null || $end === '' ? null : new DateTimeImmutable($end));
            }
            if ($boundaries === []) {
                throw new InvalidArgumentException('Management requires an exact Clearance boundary.');
            }
            $authority = $ceilings->candidate($account, $context, $change->operation,
                $change->owner, $boundaries, $change->affectedAccounts);
        } else {
            $grant = $authorization->protectionCandidate($account, $context,
                $change->operation, $change->owner, classificationTarget: $change->targetBusiness);
            $authority = ['type' => $grant->source, 'id' => $grant->id];
        }

        return $authority;
    }
}
