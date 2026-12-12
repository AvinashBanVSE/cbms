<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityEvidence;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\ProtectedRoleIdentity;
use App\Application\Authorization\RoleOwner;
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

    /**
     * Internal administrative projection for SES.R010. Resolve the exact records before reading
     * fields and apply classification and clearance independently to each returned value.
     *
     * @param  list<CanonicalIdentifier>  $selection
     * @return list<array<string, string>>
     */
    public function sessionProjection(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, CanonicalIdentifier $account, array $selection): array
    {
        return DB::transaction(function () use ($actor, $session, $secret, $account, $selection): array {
            DB::select("SELECT pg_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0))");
            $operation = 'sessions.view_other';
            $protected = $this->authorization->sessionRecords($actor, $session, $secret, $operation, $account, $selection);
            $business = (new AuthorityScope)->accountContext($account);
            ClearanceTarget::sessionAccount($business, $account->value);
            $output = [];
            foreach ($selection as $record) {
                /** @var object{id: string, client: string, state: string}|null $row */
                $row = DB::table('normal_sessions')->where('id', $record->value)->sharedLock()->first(['id', 'client', 'state']);
                if ($row === null) {
                    throw new InvalidArgumentException('Authorization unavailable.');
                }
                $fields = [];
                foreach (['id', 'client', 'state'] as $field) {
                    if ($this->sessionFieldAllowed($actor, $business, $protected, $operation, $record, $field)) {
                        $fields[$field] = $row->{$field};
                    }
                }
                if (! isset($fields['id'])) {
                    throw new InvalidArgumentException('Authorization unavailable.');
                }
                $output[] = $fields;
            }

            return $output;
        }, 3);
    }

    /**
     * Independent write Clearance for the exact session mutation. The owning operation keeps the
     * transaction and applies the applicable fresh proof and execution safeguards before writing.
     *
     * @param  list<CanonicalIdentifier>  $selection
     */
    public function assertSessionWrite(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, string $operation, CanonicalIdentifier $account, array $selection): void
    {
        AuthorityEvidence::requireTransaction();
        if (! in_array($operation, ['sessions.revoke_other', 'sessions.bulk_revoke'], true)) {
            throw new InvalidArgumentException('Authorization unavailable.');
        }
        DB::select("SELECT pg_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0))");
        $protected = $this->authorization->sessionRecords($actor, $session, $secret, $operation, $account, $selection);
        $business = (new AuthorityScope)->accountContext($account);
        ClearanceTarget::sessionAccount($business, $account->value);
        foreach ($selection as $record) {
            if (! $this->sessionFieldAllowed($actor, $business, $protected, $operation, $record, 'state')) {
                throw new InvalidArgumentException('Authorization unavailable.');
            }
        }
    }

    private function sessionFieldAllowed(TrustedContext $actor, RoleOwner $business, ?ProtectedRoleIdentity $protected,
        string $operation, CanonicalIdentifier $record, string $field): bool
    {
        $element = $this->elements->get('normal_sessions', $field);
        $classification = $this->classification->resolve($business->id->value, 'normal_sessions', $field, $record->value);
        $clearance = $protected !== null || $classification === 'normal'
            || $this->clearance->resolve(new ClearanceContext($business->id->value, 'normal_sessions',
                $operation, $field, $record->value, true, $actor->context->value), $actor->account->value, new DateTimeImmutable)->sensitive;

        return DataProtection::canDiscloseElement($element, $classification, true, $clearance);
    }
}
