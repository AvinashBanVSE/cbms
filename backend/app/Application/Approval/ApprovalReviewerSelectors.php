<?php

declare(strict_types=1);

namespace App\Application\Approval;

use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\RoleOwner;
use App\Application\Security\SecurityAccounts;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Current selector identities only. The owning ReviewerAuthorityBinding must independently establish eligibility. */
final readonly class ApprovalReviewerSelectors
{
    public function __construct(private AuthorityScope $scopes = new AuthorityScope) {}

    /**
     * Called by an authorized operation in its owning transaction, before freezing eligible individuals.
     * No session is manufactured for an offline candidate; selector membership grants no review authority.
     *
     * @return list<array{kind: string, reference: string}>
     */
    public function resolve(ApprovalStage $stage, RoleOwner $context): array
    {
        SecurityChangeFence::acquire();
        $current = $this->scopes->resolve($context->id);
        if ($current->type !== $context->type) {
            throw new InvalidArgumentException('Reviewer context unavailable.');
        }
        $ids = [];
        foreach ($stage->reviewerSelectors as $selector) {
            $id = CanonicalIdentifier::fromString($selector['reference']);
            if ($selector['kind'] === 'user') {
                $ids[$id->value] = $id;

                continue;
            }
            /** @var list<string> $members */
            $members = DB::table('authorization_role_assignments as assignment')
                ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
                ->where('role.id', $id->value)->where('role.state', 'Active')
                ->where('role.owner_kind', $context->type)->where('role.owner_id', $context->id->value)
                ->whereNull('assignment.ended_at')->orderBy('assignment.account_id')->sharedLock()
                ->pluck('assignment.account_id')->all();
            foreach ($members as $member) {
                $ids[$member] = CanonicalIdentifier::fromString($member);
            }
        }
        ksort($ids, SORT_STRING);
        if ($ids !== []) {
            SecurityAccounts::lockMany(...array_values($ids));
        }
        $candidates = [];
        foreach ($ids as $id) {
            /** @var object{state: string}|null $user */
            $user = DB::table('user_masters')->where('id', $id->value)->first(['state']);
            if ($user === null || $user->state !== 'Active') {
                continue;
            }
            $home = $this->scopes->accountContext($id);
            if ($home->id->value !== $context->id->value
                && (! $this->scopes->isDirectChild($home, $context) || ! $this->scopes->associated($id, $context))) {
                continue;
            }
            $candidates[] = ['kind' => 'user', 'reference' => $id->value];
        }

        return $candidates;
    }
}
