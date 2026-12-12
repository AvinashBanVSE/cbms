<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\TrustedContext;
use App\Shared\DataGovernance\ClearanceBoundary;
use App\Shared\Identity\CanonicalIdentifier;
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
        $grant = $this->authorization->dataProtectionManagement($actor, $session, $secret, $operation, $owner);
        if ($proposed->business !== $owner->id->value) {
            throw new InvalidArgumentException('Ceiling governing boundary mismatch.');
        }
        if ($grant->protected !== null) {
            return;
        }
        $now = new DateTimeImmutable;
        /** @var list<object{boundary: string, authority_source_id: string}> $rows */
        $rows = DB::table('clearance_management_ceilings')->where('account_id', $actor->account->value)
            ->where('context_id', $actor->context->value)->where('governing_id', $owner->id->value)
            ->where('operation_key', $operation)->orderBy('id')->sharedLock()->get(['boundary', 'authority_source_id'])->all();
        foreach ($rows as $row) {
            $boundary = ClearanceBoundary::fromJson($row->boundary);
            if ($now < $boundary->startsAt || ($boundary->endsAt !== null && $now >= $boundary->endsAt)
                || ! $boundary->contains($proposed)) {
                continue;
            }
            try {
                $this->authorization->dataProtectionManagement($actor, $session, $secret, $operation, $owner,
                    $row->authority_source_id);

                return;
            } catch (InvalidArgumentException) {
                // Another complete independently current source may cover the request.
            }
        }
        throw new InvalidArgumentException('No current complete Clearance Management Ceiling covers this request.');
    }

    /** Attach one immutable ceiling to an already-authorized direct management Permission source. */
    public function provision(TrustedContext $actor, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, RoleOwner $owner, CanonicalIdentifier $source,
        ClearanceBoundary $boundary, string $reason, AuthorityChangeGuard $safeguards): CanonicalIdentifier
    {
        return DB::transaction(function () use ($actor, $session, $secret, $owner, $source, $boundary, $reason, $safeguards): CanonicalIdentifier {
            AdministrativeLockout::serializeChange();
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
            $this->assertCovers($actor, $session, $secret, $row->operation_key, $owner, $boundary);
            $this->authorization->grantCeiling($actor, $session, $secret, $owner->id, [$row->permission_id]);
            $id = CanonicalIdentifier::generate();
            $snapshot = ['id' => $id->value, 'account_id' => $row->account_id, 'context_id' => $row->context_id,
                'governing_id' => $owner->id->value, 'operation_key' => $row->operation_key,
                'authority_source_id' => $source->value, 'boundary' => $boundary->snapshot()];
            $safeguards->verify($row->operation_key, $actor->account, [],
                [...$snapshot, 'record_type' => 'clearance_management_ceiling'], $reason);
            DB::table('clearance_management_ceilings')->insert([...$snapshot,
                'boundary' => json_encode($boundary->snapshot(), JSON_THROW_ON_ERROR),
                'actor_id' => $actor->account->value, 'reason' => $reason, 'created_at' => now()]);

            return $id;
        }, 3);
    }
}
