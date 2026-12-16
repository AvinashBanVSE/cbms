<?php

declare(strict_types=1);

namespace App\Application\Provisioning;

use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalConditionType;
use App\Application\Approval\ApprovalResolutionContext;
use App\Application\Authorization\RoleOwner;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class CreationIntent
{
    public string $operation;

    public function __construct(public CreationPlan $plan, public string $fingerprint)
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) {
            throw new InvalidArgumentException('Invalid creation fingerprint.');
        }
        $this->operation = $plan->operation();
    }

    public function target(): string
    {
        return $this->plan->business->value;
    }

    /** @return array<string,string|int|bool|null> */
    public function payload(): array
    {
        return ['operation' => $this->operation, 'business' => $this->target(), 'kind' => $this->plan->kind->value,
            'parent' => $this->plan->parent?->value, 'reuse' => $this->plan->reuseAccount?->value, 'fingerprint' => $this->fingerprint,
            'profile' => $this->plan->profile?->id->value, 'profile_version' => $this->plan->profile?->version,
            ...($this->plan->selectedProvider === null ? [] : ['selected_provider' => $this->plan->selectedProvider->value]),
            ...($this->plan->accountBinding === null ? [] : ['account_binding' => $this->plan->accountBinding]),
            ...$this->unitFacts()];
    }

    /** @return array<string,bool> */
    private function unitFacts(): array
    {
        return $this->plan->kind->isUnit() ? ['local_management' => $this->plan->localManagement] : [];
    }

    /** @return non-empty-list<string> */
    public function effects(): array
    {
        return [hash('sha256', 'business-identity:'.$this->target())];
    }

    /** @return array<string,ApprovalConditionParameter> */
    public function parameters(): array
    {
        $boolean = new ApprovalConditionParameter(ApprovalConditionType::BOOLEAN,
            [ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::NOT_EQUALS]);

        return ['reuse_account' => $boolean, ...array_fill_keys(array_keys($this->unitFacts()), $boolean)];
    }

    public function context(CanonicalIdentifier $account, RoleOwner $working, bool $protected): ApprovalResolutionContext
    {
        /** @var list<string> $roles */
        $roles = DB::table('authorization_role_assignments as assignment')
            ->join('authorization_roles as role', 'role.id', '=', 'assignment.role_id')
            ->where('assignment.account_id', $account->value)->whereNull('assignment.ended_at')
            ->where('role.owner_kind', $working->type)->where('role.owner_id', $working->id->value)
            ->where('role.state', 'Active')->orderBy('role.id')->sharedLock()->pluck('role.id')->all();

        return ApprovalResolutionContext::fromVerifiedFacts($account->value, $working->type, $working->id->value,
            $this->plan->operation(), $this->plan->business->value, $roles, $this->plan->reuseAccount === null ? [] : [$this->plan->reuseAccount->value],
            ['reuse_account' => $this->plan->reuseAccount !== null, ...$this->unitFacts()], $protected, $working->id->value);
    }

    public function domainKey(string $id): string
    {
        return hash('sha256', 'reviewed-creation:'.$id);
    }

    public function domainFingerprint(string $id): string
    {
        return hash('sha256', json_encode([$id, $this->payload()], JSON_THROW_ON_ERROR));
    }
}
