<?php

declare(strict_types=1);

namespace App\Application\Approval;

use InvalidArgumentException;

/** Central source precedence and composition. It accepts only server-resolved condition facts. */
final class ApprovalPolicyResolver
{
    /**
     * Development-owned enum domains, keyed by exact operation and parameter.
     *
     * @param  array<string,array<string,list<string>>>  $enumDomains
     */
    public function __construct(private readonly array $enumDomains = [])
    {
        foreach ($enumDomains as $operation => $parameters) {
            foreach ($parameters as $key => $values) {
                if ($operation === '' || $key === '' || $values === []
                    || count(array_unique($values)) !== count($values)) {
                    throw new InvalidArgumentException('Invalid registered approval enum domain.');
                }
                foreach ($values as $value) {
                    if ($value === '') {
                        throw new InvalidArgumentException('Invalid registered approval enum domain.');
                    }
                }
            }
        }
    }

    /** @param iterable<ApprovalPolicy> $policies */
    public function resolve(ApprovalResolutionContext $context, iterable $policies): ApprovalResolution
    {
        /** @var list<ApprovalPolicy> $applicable */
        $applicable = [];
        foreach ($policies as $policy) {
            if ($policy->matches($context) && $this->conditionsMatch($policy, $context->facts)) {
                $applicable[] = $policy;
            }
        }
        if ($applicable === []) {
            return ApprovalResolution::notConfigured();
        }

        foreach ([ApprovalPolicySource::USER, ApprovalPolicySource::ROLE, ApprovalPolicySource::BUSINESS, ApprovalPolicySource::INHERITED] as $source) {
            /** @var list<ApprovalPolicy> $sourcePolicies */
            $sourcePolicies = [];
            foreach ($applicable as $policy) {
                if ($policy->source === $source) {
                    $sourcePolicies[] = $policy;
                }
            }
            if ($sourcePolicies === []) {
                continue;
            }
            if ($source === ApprovalPolicySource::USER || $source === ApprovalPolicySource::BUSINESS || $source === ApprovalPolicySource::INHERITED) {
                $selected = $this->selectSpecific($sourcePolicies);

                return $selected->isRequired()
                    ? new ApprovalResolution(true, true, [$selected], $this->qualifiedStages([$selected]))
                    : ApprovalResolution::noApproval($selected);
            }

            /** @var list<ApprovalPolicy> $selected */
            $selected = $this->selectRoles($sourcePolicies);
            if ($selected === []) {
                continue;
            }
            $allNone = true;
            foreach ($selected as $policy) {
                $allNone = $allNone && ! $policy->isRequired();
            }
            if ($allNone) {
                /** @var list<ApprovalStage> $noStages */
                $noStages = [];

                return new ApprovalResolution(true, false, $selected, $noStages);
            }
            /** @var list<ApprovalStage> $stages */
            $stages = $this->qualifiedStages($selected);
            if ($stages === []) {
                throw new InvalidArgumentException('Conflicting role approval composition.');
            }

            return new ApprovalResolution(true, true, $selected, $stages);
        }

        return ApprovalResolution::notConfigured();
    }

    /**
     * @param  list<ApprovalPolicy>  $policies
     * @return list<ApprovalStage>
     */
    private function qualifiedStages(array $policies): array
    {
        /** @var list<ApprovalStage> $stages */
        $stages = [];
        foreach ($policies as $policy) {
            foreach ($policy->stages as $stage) {
                $stages[] = $stage->forPolicy($policy->id, $policy->version);
            }
        }

        usort($stages, static fn (ApprovalStage $left, ApprovalStage $right): int => $left->ordinal <=> $right->ordinal
            ?: $left->qualifiedKey() <=> $right->qualifiedKey());

        return $stages;
    }

    /** @param list<ApprovalPolicy> $policies */
    private function selectSpecific(array $policies): ApprovalPolicy
    {
        usort($policies, static fn (ApprovalPolicy $left, ApprovalPolicy $right): int => $right->specificity() <=> $left->specificity());
        $top = array_values(array_filter($policies, fn (ApprovalPolicy $policy): bool => $policy->specificity() === $policies[0]->specificity()));
        if (count($top) > 1) {
            throw new InvalidArgumentException($this->equivalent($top)
                ? 'Equivalent duplicate approval policy.'
                : 'Ambiguous approval policy.');
        }

        return $top[0];
    }

    /**
     * @param  list<ApprovalPolicy>  $policies
     * @return list<ApprovalPolicy>
     */
    private function selectRoles(array $policies): array
    {
        /** @var array<string,list<ApprovalPolicy>> $byRole */
        $byRole = [];
        foreach ($policies as $policy) {
            $byRole[$policy->subjectReference ?? ''] ??= [];
            $byRole[$policy->subjectReference ?? ''][] = $policy;
        }
        /** @var list<ApprovalPolicy> $selected */
        $selected = [];
        foreach ($byRole as $rolePolicies) {
            $selected[] = $this->selectSpecific($rolePolicies);
        }
        usort($selected, static fn (ApprovalPolicy $left, ApprovalPolicy $right): int => $left->id <=> $right->id);

        return $selected;
    }

    /** @param list<ApprovalPolicy> $policies */
    private function equivalent(array $policies): bool
    {
        $first = $policies[0];
        foreach (array_slice($policies, 1) as $policy) {
            if ($policy->isRequired() !== $first->isRequired()
                || json_encode($policy->stages, JSON_THROW_ON_ERROR) !== json_encode($first->stages, JSON_THROW_ON_ERROR)
                || json_encode($policy->conditions, JSON_THROW_ON_ERROR) !== json_encode($first->conditions, JSON_THROW_ON_ERROR)) {
                return false;
            }
        }

        return true;
    }

    /** @param array<string,mixed> $facts */
    private function conditionsMatch(ApprovalPolicy $policy, array $facts): bool
    {
        if ($policy->conditions === []) {
            return true;
        }
        /** @var list<bool> $results */
        $results = [];
        foreach ($policy->conditions as $condition) {
            if (! array_key_exists($condition->key, $facts)) {
                throw new InvalidArgumentException('Required approval condition is unavailable.');
            }
            if ($condition->type === ApprovalConditionType::ENUM) {
                $domain = $this->enumDomains[$policy->operation][$condition->key] ?? null;
                if ($domain === null) {
                    throw new InvalidArgumentException('Registered approval enum domain is unavailable.');
                }
                $expected = in_array($condition->operator, [ApprovalConditionOperator::IN, ApprovalConditionOperator::NOT_IN], true)
                    ? $condition->expected : [$condition->expected];
                if (! is_array($expected)) {
                    throw new InvalidArgumentException('Invalid approval enum condition.');
                }
                foreach ($expected as $value) {
                    if ($condition->operator !== ApprovalConditionOperator::EXISTS && ! in_array($value, $domain, true)) {
                        throw new InvalidArgumentException('Approval enum value is outside its registered domain.');
                    }
                }
                $actual = $facts[$condition->key];
                if (! ($condition->operator === ApprovalConditionOperator::EXISTS && $actual === null)
                    && ! in_array($actual, $domain, true)) {
                    throw new InvalidArgumentException('Approval enum value is outside its registered domain.');
                }
            }
            $results[] = $condition->matches($facts[$condition->key]);
        }

        return $policy->conditionJoiner === 'OR' ? in_array(true, $results, true) : ! in_array(false, $results, true);
    }
}
