<?php

declare(strict_types=1);

namespace App\Application\AccountIdentity;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\TrustedContext;
use App\Domain\AccountIdentity\AssociationAction;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Exact Customer association changes preserve account identity, credentials, and independent grants. */
final readonly class UnitAssociationLifecycle
{
    public function __construct(private CentralAuthorization $authorization, private AuthorityChangeGuard $safeguards) {}

    public function change(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $account,
        CanonicalIdentifier $unit,
        AssociationAction $action,
        int $expectedVersion,
        string $reason,
    ): CanonicalIdentifier {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Association change unavailable.');
        }

        return DB::transaction(function () use ($actor, $session, $secret, $account, $unit, $action, $expectedVersion, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $this->authorization->unitAssociation($actor, $session, $secret, $account, $unit, $action);
            $query = DB::table('user_business_associations')->where('user_id', $account->value)->where('unit_id', $unit->value);
            /** @var object{id: string, version: int, ended_at: ?string, suspended_at: ?string}|null $association */
            $association = (clone $query)->lockForUpdate()->first();
            $at = now();
            $before = [
                'account_id' => $account->value, 'unit_id' => $unit->value, 'version' => $association->version ?? 0,
                'suspended_at' => $association->suspended_at ?? null, 'ended_at' => $association->ended_at ?? null,
            ];
            if ($expectedVersion !== $before['version'] || ($association === null) !== ($action === AssociationAction::Establish)
                || $before['ended_at'] !== null
                || ($action === AssociationAction::Activate && $before['suspended_at'] === null)
                || ($action === AssociationAction::Suspend && $before['suspended_at'] !== null)) {
                throw new InvalidArgumentException('Association change unavailable.');
            }

            $changes = match ($action) {
                AssociationAction::Establish => [],
                AssociationAction::Suspend => ['suspended_at' => $at],
                AssociationAction::Activate => ['suspended_at' => null],
                AssociationAction::Revoke => ['ended_at' => $at],
            };
            $id = $association === null ? CanonicalIdentifier::generate() : CanonicalIdentifier::fromString($association->id);
            $scopeReviewRequired = false;
            if (in_array($action, [AssociationAction::Suspend, AssociationAction::Revoke], true)) {
                $scopes = new AuthorityScope;
                $scopeReviewRequired = $scopes->assigned($account, $scopes->accountContext($account), $scopes->resolve($unit));
            }
            if ($association === null) {
                DB::table('user_business_associations')->insert([
                    'id' => $id->value, 'user_id' => $account->value, 'unit_id' => $unit->value, 'created_at' => $at,
                ]);
            } else {
                $query->update($changes);
            }
            $next = $expectedVersion + 1;
            $this->safeguards->verify('associations.'.$action->value, $actor->account, $before, [
                ...$before, ...$changes, 'association_id' => $id->value, 'version' => $next,
            ], $reason);
            DB::table('user_business_association_history')->insert([
                'association_id' => $id->value, 'version' => $next, 'action' => $action->value,
                'actor_id' => $actor->account->value, 'actor_context_id' => $actor->context->value,
                'reason' => $reason, 'recorded_at' => DB::raw('clock_timestamp()'), 'scope_review_required' => $scopeReviewRequired,
            ]);

            return $id;
        }, 3);
    }
}
