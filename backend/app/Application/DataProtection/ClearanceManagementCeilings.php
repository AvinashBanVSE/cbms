<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthenticatedAuthorityChange;
use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\AuthorityDelegations;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\TrustedContext;
use App\Shared\DataGovernance\ClearanceBoundary;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Persisted ceilings bind to exact live central authority sources, not personal Sensitive Clearance. */
final readonly class ClearanceManagementCeilings
{
    public function __construct(private CentralAuthorization $authorization) {}

    public function assertCovers(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, string $operation, RoleOwner $owner, ClearanceBoundary $proposed): void
    {
        $this->authorize($actor, $session, $secret, $operation, $owner, [$proposed]);
    }

    /** @param non-empty-list<ClearanceBoundary> $boundaries
     * @param  list<string>  $affectedAccounts
     * @return array{type: string, id: string, ceiling_id?: string}
     */
    public function authorize(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, string $operation, RoleOwner $owner, array $boundaries,
        array $affectedAccounts = []): array
    {
        $this->authorization->assertAuthenticated($actor, $session, $secret);

        return $this->candidate($actor->account, $actor->context, $operation, $owner, $boundaries, $affectedAccounts);
    }

    /** @param non-empty-list<ClearanceBoundary> $boundaries
     * @param  list<string>  $affectedAccounts
     * @return array{type: string, id: string, ceiling_id?: string}
     */
    public function candidate(CanonicalIdentifier $account, CanonicalIdentifier $context, string $operation, RoleOwner $owner, array $boundaries,
        array $affectedAccounts = []): array
    {
        $direct = $this->candidateCeiling($account, $context, $operation, $owner, $boundaries);
        if ($direct !== null) {
            return $direct;
        }
        foreach ($this->authorization->candidateDelegations($account, $context, $operation, $owner) as $id) {
            /** @var object{boundary: string, ceiling_id: string, source_boundary: string, starts_at: string,
             * ends_at: string, issuer_id: string, recipient_id: string}|null $binding
             */
            $binding = DB::table('clearance_delegation_ceilings as binding')
                ->join('authorization_delegations as delegation', 'delegation.id', '=', 'binding.delegation_id')
                ->join('clearance_management_ceilings as ceiling', 'ceiling.id', '=', 'binding.ceiling_id')
                ->where('binding.delegation_id', $id)->where('ceiling.governing_id', $owner->id->value)
                ->whereNotIn('binding.ceiling_id', DB::table('clearance_ceiling_withdrawals')->select('ceiling_id'))
                ->where('ceiling.operation_key', $operation)
                ->whereColumn('ceiling.account_id', 'delegation.issuer_id')
                ->whereColumn('ceiling.context_id', 'delegation.issuer_context_id')
                ->whereColumn('ceiling.authority_source_id', 'delegation.operation_source_id')
                ->sharedLock()->first(['binding.boundary', 'binding.ceiling_id', 'ceiling.boundary as source_boundary',
                    'delegation.starts_at', 'delegation.ends_at', 'delegation.issuer_id', 'delegation.recipient_id']);
            if ($binding === null || array_intersect($affectedAccounts, [$binding->issuer_id, $binding->recipient_id]) !== []
                || ! $this->covers($binding->boundary, $boundaries) || ! $this->covers($binding->source_boundary, $boundaries)) {
                continue;
            }
            foreach ($boundaries as $boundary) {
                if ($boundary->startsAt < new DateTimeImmutable($binding->starts_at)
                    || $boundary->endsAt === null || $boundary->endsAt > new DateTimeImmutable($binding->ends_at)) {
                    continue 2;
                }
            }

            return ['type' => 'delegated', 'id' => $id, 'ceiling_id' => $binding->ceiling_id];
        }
        throw new InvalidArgumentException('No current complete Clearance Management Ceiling covers this request.');
    }

    /**
     * Issue through the common administrative Delegation lifecycle. The immutable data boundary
     * limits that Delegation even if a subsequent ordinary Delegation revision changes its scope.
     */
    public function delegate(TrustedContext $issuer, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, RoleOwner $owner, CanonicalIdentifier $recipient,
        RoleOwner $recipientContext, string $operation, ClearanceBoundary $boundary,
        CarbonImmutable $starts, CarbonImmutable $ends, string $reason, AuthorityChangeGuard $safeguards): CanonicalIdentifier
    {
        return DB::transaction(function () use ($issuer, $session, $secret, $owner, $recipient, $recipientContext,
            $operation, $boundary, $starts, $ends, $reason, $safeguards): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $source = $this->independentCeiling($issuer, $session, $secret, $operation, $owner, [$boundary]);
            if ($source === null || ! isset($source['ceiling_id']) || $boundary->startsAt < $starts
                || $boundary->endsAt === null || $boundary->endsAt > $ends) {
                throw new InvalidArgumentException('Administrative Clearance Delegation requires a bounded independent ceiling.');
            }
            ClearanceTarget::validateBoundary($owner, $boundary, FoundationDataElements::registry(), $operation !== 'clearances.view');
            $issuerContext = (new AuthorityScope)->resolve($issuer->context);
            $permission = DB::table('authorization_permissions')->where('operation_key', $operation)->value('id');
            if (! is_string($permission)) {
                throw new InvalidArgumentException('Clearance management Permission is unavailable.');
            }
            $guard = new AuthenticatedAuthorityChange($this->authorization, $issuer, $session, $secret, $issuerContext, $safeguards);
            $id = (new AuthorityDelegations)->create($guard, $issuer->account, $issuerContext, $recipient, $recipientContext,
                $owner, CanonicalIdentifier::fromString($permission), 'administrative', [$permission], $starts, $ends, $reason,
                exactOperationSource: CanonicalIdentifier::fromString($source['id']));
            DB::table('clearance_delegation_ceilings')->insert([
                'delegation_id' => $id->value, 'ceiling_id' => $source['ceiling_id'],
                'boundary' => json_encode($boundary->snapshot(), JSON_THROW_ON_ERROR),
            ]);

            return $id;
        }, 3);
    }

    /** @param non-empty-list<ClearanceBoundary> $boundaries
     * @return array{type: string, id: string, ceiling_id?: string}|null
     */
    private function independentCeiling(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, string $operation, RoleOwner $owner, array $boundaries): ?array
    {
        $this->authorization->assertAuthenticated($actor, $session, $secret);

        return $this->candidateCeiling($actor->account, $actor->context, $operation, $owner, $boundaries);
    }

    /** @param non-empty-list<ClearanceBoundary> $boundaries
     * @return array{type: string, id: string, ceiling_id?: string}|null
     */
    private function candidateCeiling(CanonicalIdentifier $account, CanonicalIdentifier $context, string $operation, RoleOwner $owner, array $boundaries): ?array
    {
        foreach ($boundaries as $boundary) {
            if ($boundary->business !== $owner->id->value) {
                throw new InvalidArgumentException('Ceiling governing boundary mismatch.');
            }
        }
        try {
            $grant = $this->authorization->protectionCandidate($account, $context, $operation, $owner);
        } catch (InvalidArgumentException) {
            return null;
        }
        if ($grant->protected !== null) {
            return ['type' => 'protected', 'id' => $grant->id];
        }
        /** @var list<object{id: string, boundary: string, authority_source_id: string}> $rows */
        $rows = DB::table('clearance_management_ceilings')->where('account_id', $actor->account->value)
            ->where('context_id', $actor->context->value)->where('governing_id', $owner->id->value)
            ->where('operation_key', $operation)
            ->whereNotIn('id', DB::table('clearance_ceiling_withdrawals')->select('ceiling_id'))
            ->orderBy('id')->sharedLock()->get(['id', 'boundary', 'authority_source_id'])->all();
        foreach ($rows as $row) {
            if (! $this->covers($row->boundary, $boundaries)) {
                continue;
            }
            try {
                $this->authorization->dataProtectionManagement($actor, $session, $secret, $operation, $owner, $row->authority_source_id);

                return ['type' => 'independent', 'id' => $row->authority_source_id, 'ceiling_id' => $row->id];
            } catch (InvalidArgumentException) {
                // A withdrawn source contributes no coverage.
            }
        }

        return null;
    }

    /** @param non-empty-list<ClearanceBoundary> $boundaries */
    private function covers(string $encoded, array $boundaries): bool
    {
        $ceiling = ClearanceBoundary::fromJson($encoded);
        $now = new DateTimeImmutable;
        if ($now < $ceiling->startsAt || ($ceiling->endsAt !== null && $now >= $ceiling->endsAt)) {
            return false;
        }
        foreach ($boundaries as $boundary) {
            if (! $ceiling->contains($boundary)) {
                return false;
            }
        }

        return true;
    }

    /** Attach one immutable ceiling to an already-authorized direct management Permission source. */
    public function provision(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, RoleOwner $owner, CanonicalIdentifier $source,
        ClearanceBoundary $boundary, string $reason, AuthorityChangeGuard $safeguards): CanonicalIdentifier
    {
        return DB::transaction(function () use ($actor, $session, $secret, $owner, $source, $boundary, $reason, $safeguards): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            /** @var object{account_id: string, context_id: string, permission_id: string, operation_key: string}|null $row */
            $row = DB::table('authorization_direct_grants as grant')
                ->join('authorization_permissions as permission', 'permission.id', '=', 'grant.permission_id')
                ->where('grant.id', $source->value)->where('grant.capability', 'use')->whereNull('grant.ended_at')
                ->lockForUpdate()->first(['grant.account_id', 'grant.context_id', 'grant.permission_id', 'permission.operation_key']);
            if ($row === null || ! str_starts_with($row->operation_key, 'clearances.') || trim($reason) === ''
                || $row->account_id === $actor->account->value || $boundary->business !== $owner->id->value
                || ! DB::table('user_masters')->where('id', $row->account_id)->where('state', 'Active')->sharedLock()->exists()) {
                throw new InvalidArgumentException('Clearance ceiling provisioning target is ineligible.');
            }
            $scope = new AuthorityScope;
            $recipient = CanonicalIdentifier::fromString($row->account_id);
            $context = $scope->resolve(CanonicalIdentifier::fromString($row->context_id));
            $home = $scope->accountContext($recipient);
            if (($home->id->value !== $context->id->value
                    && (! $scope->isDirectChild($home, $context) || ! $scope->associated($recipient, $context)))
                || ! $scope->available($context, $owner) || ! $scope->assigned($recipient, $context, $owner)) {
                throw new InvalidArgumentException('Clearance ceiling recipient lacks current exact Scope.');
            }
            $provenance = $this->independentCeiling($actor, $session, $secret, $row->operation_key, $owner, [$boundary]);
            if ($provenance === null) {
                throw new InvalidArgumentException('Provisioning requires an independently held ceiling.');
            }
            ClearanceTarget::validateBoundary($owner, $boundary, FoundationDataElements::registry(), $row->operation_key !== 'clearances.view');
            $this->authorization->grantCeiling($actor, $session, $secret, $owner->id, [$row->permission_id]);
            $id = CanonicalIdentifier::generate();
            $snapshot = ['id' => $id->value, 'account_id' => $row->account_id, 'context_id' => $row->context_id,
                'governing_id' => $owner->id->value, 'operation_key' => $row->operation_key,
                'authority_source_id' => $source->value, 'boundary' => $boundary->snapshot()];
            $safeguards->verify($row->operation_key, $actor->account, [],
                [...$snapshot, 'record_type' => 'clearance_management_ceiling', 'authority' => $provenance], $reason);
            DB::table('clearance_management_ceilings')->insert([...$snapshot,
                'boundary' => json_encode($boundary->snapshot(), JSON_THROW_ON_ERROR),
                'actor_id' => $actor->account->value, 'reason' => $reason, 'created_at' => now()]);

            return $id;
        }, 3);
    }

    /** Withdraw one ceiling without rewriting its source or transferring authority to another ceiling. */
    public function withdraw(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        RoleOwner $owner, CanonicalIdentifier $ceiling, string $reason, AuthorityChangeGuard $safeguards): void
    {
        DB::transaction(function () use ($actor, $session, $secret, $owner, $ceiling, $reason, $safeguards): void {
            SecurityChangeFence::acquire();
            /** @var object{account_id: string, operation_key: string, boundary: string, authority_source_id: string}|null $record */
            $record = DB::table('clearance_management_ceilings')->where('id', $ceiling->value)
                ->where('governing_id', $owner->id->value)->lockForUpdate()->first();
            if ($record === null || trim($reason) === ''
                || DB::table('clearance_ceiling_withdrawals')->where('ceiling_id', $ceiling->value)->exists()) {
                throw new InvalidArgumentException('Clearance ceiling withdrawal is unavailable.');
            }
            $boundary = ClearanceBoundary::fromJson($record->boundary);
            $authority = $this->independentCeiling($actor, $session, $secret, $record->operation_key, $owner, [$boundary]);
            if ($authority === null) {
                throw new InvalidArgumentException('Withdrawal requires an independently held ceiling.');
            }
            $permission = DB::table('authorization_permissions')->where('operation_key', $record->operation_key)->value('id');
            if (! is_string($permission)) {
                throw new InvalidArgumentException('Clearance management Permission is unavailable.');
            }
            $this->authorization->grantCeiling($actor, $session, $secret, $owner->id, [$permission]);
            $snapshot = ['id' => $ceiling->value, 'account_id' => $record->account_id, 'governing_id' => $owner->id->value,
                'authority_source_id' => $record->authority_source_id, 'boundary' => $boundary->snapshot()];
            $safeguards->verify($record->operation_key, $actor->account, $snapshot,
                [...$snapshot, 'withdrawn' => true, 'authority' => $authority], $reason);
            DB::table('clearance_ceiling_withdrawals')->insert([
                'ceiling_id' => $ceiling->value, 'actor_id' => $actor->account->value, 'reason' => $reason,
                'authority' => json_encode($authority, JSON_THROW_ON_ERROR), 'recorded_at' => now(),
            ]);
        }, 3);
    }
}
