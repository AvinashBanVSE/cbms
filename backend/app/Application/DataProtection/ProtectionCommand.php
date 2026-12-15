<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Approval\ApprovalSecureError;
use App\Application\Authorization\FoundationAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Shared\DataGovernance\ClearanceSelector;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\DataGovernance\SensitiveClearanceGrant;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class ProtectionCommand
{
    /** @param array<string,string|DateTimeImmutable|null> $changes
     * @param  list<string>  $elements
     */
    public function __construct(
        public string $operation,
        public RoleOwner $owner,
        public CanonicalIdentifier $record,
        public int $version,
        public string $reason,
        public ?SensitiveClearanceGrant $grant = null,
        public array $changes = [],
        public ClearanceSelector $selector = ClearanceSelector::Selected,
        public array $elements = [],
        public ?string $element = null,
        public bool $remove = false,
    ) {
        if (! in_array($operation, FoundationAuthorization::PROTECTION_OPERATIONS, true)
            || $version < 0 || trim($reason) === '' || trim($reason) !== $reason
            || (($operation === 'clearances.grant') !== ($grant !== null))
            || ($grant !== null && ($grant->id !== $record->value || $version !== 0))
            || ($grant === null && ($elements !== [] || $selector !== ClearanceSelector::Selected))
            || (($operation === 'clearances.modify') !== ($changes !== []))
            || (($operation === 'classifications.customize') !== ($element !== null))
            || ($element === null && ($remove || ($grant === null && $version === 0)))) {
            throw new InvalidArgumentException('Invalid protection command.');
        }
    }

    public function target(): string
    {
        return $this->record->value;
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        $changes = $this->changes;
        ksort($changes);
        $elements = $this->elements;
        sort($elements, SORT_STRING);

        return ['operation' => $this->operation, 'owner' => $this->owner->id->value, 'kind' => $this->owner->type,
            'record' => $this->target(), 'version' => $this->version, 'reason' => $this->reason,
            'grant' => json_encode($this->grant, JSON_THROW_ON_ERROR), 'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
            'selector' => $this->selector->value, 'elements' => $elements, 'element' => $this->element, 'remove' => $this->remove];
    }

    /** @return non-empty-list<string> */
    public function effects(): array
    {
        $keys = [hash('sha256', json_encode([$this->owner->id->value, $this->target(), $this->element], JSON_THROW_ON_ERROR))];
        if ($this->grant !== null) {
            $keys[] = hash('sha256', json_encode([$this->owner->id->value, $this->grant->subjectKind, $this->grant->subject,
                $this->grant->resource, $this->grant->operation, $this->grant->target], JSON_THROW_ON_ERROR));
        }
        if (str_starts_with($this->operation, 'clearances.')) {
            SecurityChangeFence::assertHeld();
            $role = $this->grant?->subjectKind === 'role' ? $this->grant->subject : null;
            if ($this->grant === null) {
                $role = DB::table('sensitive_clearance_grants')->where('id', $this->target())
                    ->where('governing_type', $this->owner->type)->where('governing_id', $this->owner->id->value)
                    ->where('subject_kind', 'role')->value('subject_id');
            }
            if (is_string($role)) {
                // Use the Role writer's existing effect identity for assignment/restoration overlap.
                $keys[] = hash('sha256', $this->owner->id->value.':record:'.$role);
            }
        }

        return $keys;
    }

    public function apply(CanonicalIdentifier $actor, DataProtectionChangeAuthority $authority): string
    {
        $elements = FoundationDataElements::registry();
        if ($this->element !== null) {
            $writer = new OrganizationClassificationGovernance($elements);
            if ($this->remove) {
                $writer->remove($this->owner, $this->element, $this->record, $this->version, $actor, $this->reason, $authority);
            } else {
                $writer->strengthen($this->owner, $this->element, $this->record, $this->version, $actor, $this->reason, $authority);
            }
        } else {
            $writer = new SensitiveClearanceGovernance($elements);
            if ($this->grant !== null) {
                $writer->grant($this->owner, $this->grant, $actor, $this->reason, $authority, $this->selector, $this->elements);
            } elseif ($this->operation === 'clearances.modify') {
                $writer->modify($this->owner, $this->record, $this->version, $this->changes, $actor, $this->reason, $authority);
            } else {
                $next = match ($this->operation) {
                    'clearances.suspend' => 'Suspended',
                    'clearances.restore' => 'Active',
                    'clearances.revoke' => 'Revoked',
                    default => throw new ApprovalSecureError,
                };
                $writer->transition($this->owner, $this->record, $this->version, $next, $actor, $this->reason, $authority);
            }
        }

        return $this->target();
    }

    public function preview(CanonicalIdentifier $actor): DataProtectionChange
    {
        SecurityChangeFence::assertHeld();
        try {
            $this->apply($actor, new ProtectionPreview);
        } catch (ProtectionPreview $preview) {
            return $preview->change ?? throw new ApprovalSecureError;
        }
        throw new ApprovalSecureError;
    }

    private function snapshot(int $version, ?CanonicalIdentifier $actor): ?string
    {
        $query = $this->element === null
            ? DB::table('sensitive_clearance_history')->where('grant_id', $this->target())
            : DB::table('organization_data_classification_history')->whereIn('configuration_id',
                DB::table('organization_data_classifications')->select('id')->where('organization_id', $this->owner->id->value)
                    ->where('target_business_id', $this->target())->where('element_identity', $this->element));
        if ($actor !== null) {
            $query->where('actor_id', $actor->value)->where('reason', $this->reason);
        }
        $snapshot = $query->where('version', $version)->value('snapshot');

        return is_string($snapshot) ? $snapshot : null;
    }

    public function historyExists(string $result, CanonicalIdentifier $actor): bool
    {
        return $result === $this->target() && $this->snapshot($this->version + 1, $actor) !== null;
    }

    public function current(CanonicalIdentifier $actor): DataProtectionChange
    {
        SecurityChangeFence::assertHeld();
        $after = $this->snapshot($this->version + 1, $actor);
        if ($after === null) {
            return $this->preview($actor);
        }
        $before = $this->version === 0 ? [] : [$this->snapshot($this->version, null) ?? throw new ApprovalSecureError];
        $elements = FoundationDataElements::registry();
        $affected = $this->element === null
            ? (new SensitiveClearanceGovernance($elements))->currentBeneficiaries($this->owner, $this->record, $actor)
            : (new OrganizationClassificationGovernance($elements))->affectedAccounts($this->owner, $this->record);

        return new DataProtectionChange($this->operation, $this->owner, $this->record, $before, [$after],
            $affected, $actor, $this->reason, $this->element === null ? null : $this->record);
    }
}
