<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityScope;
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
            $output = [];
            foreach ($selection as $record) {
                /** @var object{id: string, client: string, state: string}|null $row */
                $row = DB::table('normal_sessions')->where('id', $record->value)->sharedLock()->first(['id', 'client', 'state']);
                if ($row === null) {
                    throw new InvalidArgumentException('Session projection is unavailable.');
                }
                $fields = [];
                foreach (['id', 'client', 'state'] as $field) {
                    $element = $this->elements->get('normal_sessions', $field);
                    $classification = $this->classification->resolve($business->id->value, 'normal_sessions', $field);
                    $clearance = $protected !== null || $classification === 'normal'
                        || $this->clearance->resolve(new ClearanceContext($business->id->value, 'normal_sessions',
                            $operation, $field, $record->value, true), $actor->account->value, new DateTimeImmutable)->sensitive;
                    if (DataProtection::canDiscloseElement($element, $classification, true, $clearance)) {
                        $fields[$field] = $row->{$field};
                    }
                }
                $output[] = $fields;
            }

            return $output;
        }, 3);
    }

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
