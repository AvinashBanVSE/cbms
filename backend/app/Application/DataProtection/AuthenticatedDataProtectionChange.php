<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\TrustedContext;
use App\Shared\DataGovernance\ClearanceBoundary;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\Identity\CanonicalIdentifier;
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
        if ($change->actor !== null && $change->actor->value !== $this->actor->account->value) {
            throw new InvalidArgumentException('Data protection audit actor does not match the authenticated actor.');
        }
        $this->authorization->dataProtectionManagement($this->actor, $this->session, $this->secret,
            $change->operation, $change->owner);
        if (in_array($this->actor->account->value, $change->affectedAccounts, true)
            && str_starts_with($change->operation, 'clearances.')) {
            throw new InvalidArgumentException('Clearance management cannot amplify its actor.');
        }
        if (str_starts_with($change->operation, 'clearances.')) {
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
                    $snapshot = (array) $stored;
                }
                if (! is_array($snapshot)) {
                    throw new InvalidArgumentException('Clearance boundary evidence is invalid.');
                }
                foreach (['business_id', 'resource_key', 'operation_key', 'field_key', 'target_key', 'starts_at'] as $key) {
                    if (! isset($snapshot[$key]) || ! is_string($snapshot[$key])) {
                        throw new InvalidArgumentException('Clearance boundary evidence is incomplete.');
                    }
                }
                $element = $this->elements->get($snapshot['resource_key'], $snapshot['field_key']);
                if ($element->nonDisclosable) {
                    throw new InvalidArgumentException('Security material is not clearance-disclosable.');
                }
                $end = $snapshot['ends_at'] ?? null;
                if ($end !== null && ! is_string($end)) {
                    throw new InvalidArgumentException('Clearance validity is invalid.');
                }
                $boundary = new ClearanceBoundary($snapshot['business_id'], $snapshot['resource_key'], 'Selected',
                    [$element->identity], [$snapshot['operation_key']], [$snapshot['target_key']],
                    new DateTimeImmutable($snapshot['starts_at']), $end === null || $end === '' ? null : new DateTimeImmutable($end));
                $this->ceilings->assertCovers($this->actor, $this->session, $this->secret, $change->operation,
                    $change->owner, $boundary);
            }
        }
        $this->safeguards->verify($change->operation, $this->actor->account,
            ['records' => $change->before], ['records' => $change->after, 'governing_id' => $change->owner->id->value,
                'record_id' => $change->record->value, 'affected_accounts' => $change->affectedAccounts], 'Data protection management');
    }
}
