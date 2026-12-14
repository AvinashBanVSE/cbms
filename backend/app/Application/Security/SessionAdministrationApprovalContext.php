<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Authorization\ProtectedRoleIdentity;
use App\Application\Authorization\RoleOwner;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Rebuilds a requester's current Session approval facts from the exact locked records. */
final readonly class SessionAdministrationApprovalContext
{
    public function __construct(
        private CentralAuthorization $authorization,
        private AuthorityScope $scopes = new AuthorityScope,
    ) {}

    /** @param non-empty-list<SessionAdministrationTarget> $targets */
    public function current(CanonicalIdentifier $requester, RoleOwner $context, SessionAdministrationOperation $operation,
        CanonicalIdentifier $account, array $targets): ApprovalResolutionContext
    {
        SecurityChangeFence::assertHeld();
        $operation->conditionFacts(count($targets));
        $working = $this->scopes->resolve($context->id);
        if ($working->type !== $context->type) {
            throw new InvalidArgumentException('Session approval context unavailable.');
        }
        $selection = array_map(static fn (SessionAdministrationTarget $target): CanonicalIdentifier => $target->session, $targets);
        if (! $this->authorization->sessionExecutionCandidate($requester, $working, $operation, $account, $selection)) {
            throw new InvalidArgumentException('Session approval context unavailable.');
        }
        $expected = [];
        foreach ($targets as $target) {
            if (isset($expected[$target->session->value])) {
                throw new InvalidArgumentException('Session approval context unavailable.');
            }
            $expected[$target->session->value] = $target->generation;
        }
        /** @var list<object{id: string, generation: int|string}> $current */
        $current = DB::table('normal_sessions')->whereIn('id', array_keys($expected))
            ->orderBy('id')->sharedLock()->get(['id', 'generation'])->all();
        if (count($current) !== count($expected)) {
            throw new InvalidArgumentException('Session approval context unavailable.');
        }
        foreach ($current as $row) {
            if ((int) $row->generation !== $expected[$row->id]) {
                throw new InvalidArgumentException('Session approval context unavailable.');
            }
        }
        /** @var list<string> $roles */
        $roles = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $requester->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $working->type)->where('role.owner_id', $working->id->value)
            ->where('role.state', 'Active')->orderBy('role.id')->sharedLock()->pluck('role.id')->all();
        $protected = $working->type === 'main'
            && ProtectedRoleIdentity::current($working->id, $requester) !== null;

        return ApprovalResolutionContext::fromVerifiedFacts(
            $requester->value, $working->type, $working->id->value, $operation->value, $account->value,
            $roles, [$account->value], $operation->conditionFacts(count($current)), $protected, $working->id->value,
        );
    }
}
