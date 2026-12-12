<?php

declare(strict_types=1);

namespace App\Application\Approval;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Versioned persistence adapter. Policy identity remains stable while configuration versions and history advance.
 *
 * @phpstan-type PolicyRow object{id:string, governing_entity:string, account_context:string, business_context:string, source:string, subject_reference:?string, operation:string, target_boundary:string, configuration:string, version:int, state:string, creator_reference:string, provenance:string}
 * @phpstan-type ConditionRow object{condition_key:string, value_type:string, comparison:string, expected_value:string, joiner:string}
 * @phpstan-type StageRow object{stage_key:string, ordinal:int, required_count:int, reviewer_selectors:string, mode:string}
 */
final class ApprovalPolicyStore
{
    public function create(ApprovalPolicy $policy, string $actorReference, string $reason): void
    {
        DB::transaction(function () use ($policy, $actorReference, $reason): void {
            if (DB::table('approval_policies')->where('id', $policy->id)->exists()) {
                throw new InvalidArgumentException('Approval policy already exists.');
            }
            $this->insert($policy);
            $this->history($policy->id, $policy->version, 'created', null, $policy->state, $actorReference, $reason);
        }, 3);
    }

    public function transition(string $id, ApprovalPolicyState $to, string $actorReference, string $reason): ApprovalPolicyState
    {
        return DB::transaction(function () use ($id, $to, $actorReference, $reason): ApprovalPolicyState {
            /** @var self::PolicyRow|null $row */
            $row = DB::table('approval_policies')->where('id', $id)->lockForUpdate()->first();
            if ($row === null) {
                throw new InvalidArgumentException('Approval policy is unavailable.');
            }
            $from = ApprovalPolicyState::from((string) $row->state);
            $next = ApprovalPolicyLifecycle::transition($from, $to);
            DB::table('approval_policies')->where('id', $id)->update(['state' => $to->value, 'updated_at' => now()]);
            $this->historyFromRow((string) $row->id, (int) $row->version, 'transition', $from, $to, $actorReference, $reason);

            return $next;
        }, 3);
    }

    public function modify(ApprovalPolicy $policy, string $actorReference, string $reason): void
    {
        DB::transaction(function () use ($policy, $actorReference, $reason): void {
            /** @var self::PolicyRow|null $row */
            $row = DB::table('approval_policies')->where('id', $policy->id)->lockForUpdate()->first();
            if ($row === null || ApprovalPolicyState::from((string) $row->state) === ApprovalPolicyState::ARCHIVED || $policy->version <= (int) $row->version) {
                throw new InvalidArgumentException('Approval policy modification is unavailable.');
            }
            DB::table('approval_policy_conditions')->where('policy_id', $policy->id)->where('policy_version', $row->version)->delete();
            DB::table('approval_policy_stages')->where('policy_id', $policy->id)->where('policy_version', $row->version)->delete();
            DB::table('approval_policies')->where('id', $policy->id)->update($this->columns($policy));
            $this->children($policy);
            $this->historyFromRow((string) $row->id, (int) $row->version, 'modified', ApprovalPolicyState::from((string) $row->state), $policy->state, $actorReference, $reason);
        }, 3);
    }

    public function get(string $id): ApprovalPolicy
    {
        /** @var self::PolicyRow|null $row */
        $row = DB::table('approval_policies')->where('id', $id)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Approval policy is unavailable.');
        }

        return $this->hydrate($row);
    }

    /** @return list<ApprovalPolicy> */
    public function all(): array
    {
        /** @var list<self::PolicyRow> $rows */
        $rows = DB::table('approval_policies')->orderBy('id')->get()->all();

        return array_values(array_map(fn (object $row): ApprovalPolicy => $this->hydrate($row), $rows));
    }

    private function insert(ApprovalPolicy $policy): void
    {
        DB::table('approval_policies')->insert($this->columns($policy));
        $this->children($policy);
    }

    /** @return array<string,mixed> */
    private function columns(ApprovalPolicy $policy): array
    {
        return [
            'id' => $policy->id, 'governing_entity' => $policy->governingEntity, 'account_context' => $policy->accountContext,
            'business_context' => $policy->businessContext, 'source' => $policy->source->value, 'subject_reference' => $policy->subjectReference,
            'operation' => $policy->operation, 'target_boundary' => json_encode($policy->targetBoundary, JSON_THROW_ON_ERROR),
            'configuration' => json_encode(['condition_joiner' => $policy->conditionJoiner], JSON_THROW_ON_ERROR),
            'version' => $policy->version, 'state' => $policy->state->value, 'creator_reference' => $policy->creatorReference,
            'provenance' => json_encode($policy->provenance, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ];
    }

    private function children(ApprovalPolicy $policy): void
    {
        foreach ($policy->conditions as $condition) {
            DB::table('approval_policy_conditions')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'policy_id' => $policy->id, 'policy_version' => $policy->version,
                'condition_key' => $condition->key, 'value_type' => $condition->type->value, 'comparison' => $condition->operator->value,
                'expected_value' => json_encode($condition->expected, JSON_THROW_ON_ERROR), 'joiner' => $condition->joiner,
            ]);
        }
        foreach ($policy->stages as $stage) {
            DB::table('approval_policy_stages')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'policy_id' => $policy->id, 'policy_version' => $policy->version,
                'stage_key' => $stage->key, 'ordinal' => $stage->ordinal, 'required_count' => $stage->requiredCount,
                'mode' => $stage->mode, 'reviewer_selectors' => json_encode($stage->reviewerSelectors, JSON_THROW_ON_ERROR),
            ]);
        }
    }

    private function history(string $policyId, int $version, string $action, ?ApprovalPolicyState $from, ApprovalPolicyState $to, string $actor, string $reason): void
    {
        DB::table('approval_policy_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'policy_id' => $policyId, 'version' => $version,
            'action' => $action, 'from_state' => $from?->value, 'to_state' => $to->value, 'actor_reference' => $actor,
            'reason' => $reason, 'facts' => json_encode(['version' => $version], JSON_THROW_ON_ERROR), 'effective_at' => now(),
        ]);
    }

    private function historyFromRow(string $id, int $version, string $action, ?ApprovalPolicyState $from, ApprovalPolicyState $to, string $actor, string $reason): void
    {
        $this->history($id, $version, $action, $from, $to, $actor, $reason);
    }

    /** @param self::PolicyRow $row */
    private function hydrate(object $row): ApprovalPolicy
    {
        $conditions = [];
        /** @var list<self::ConditionRow> $conditionRows */
        $conditionRows = DB::table('approval_policy_conditions')->where('policy_id', $row->id)->where('policy_version', $row->version)->orderBy('condition_key')->get()->all();
        foreach ($conditionRows as $condition) {
            $conditions[] = new ApprovalCondition($condition->condition_key, ApprovalConditionType::from($condition->value_type), ApprovalConditionOperator::from($condition->comparison), json_decode($condition->expected_value, true, flags: JSON_THROW_ON_ERROR), $condition->joiner);
        }
        $stages = [];
        /** @var list<self::StageRow> $stageRows */
        $stageRows = DB::table('approval_policy_stages')->where('policy_id', $row->id)->where('policy_version', $row->version)->orderBy('ordinal')->get()->all();
        foreach ($stageRows as $stage) {
            /** @var list<array{kind:string,reference:string}> $selectors */
            $selectors = json_decode($stage->reviewer_selectors, true, flags: JSON_THROW_ON_ERROR);
            $stages[] = new ApprovalStage($stage->stage_key, (int) $stage->ordinal, (int) $stage->required_count, $selectors, $stage->mode);
        }
        /** @var array<string,mixed> $configuration */
        $configuration = json_decode($row->configuration, true, flags: JSON_THROW_ON_ERROR);

        /** @var array<string,mixed> $targetBoundary */
        $targetBoundary = json_decode($row->target_boundary, true, flags: JSON_THROW_ON_ERROR);
        /** @var array<string,mixed> $provenance */
        $provenance = json_decode($row->provenance, true, flags: JSON_THROW_ON_ERROR);
        return new ApprovalPolicy($row->id, $row->governing_entity, $row->account_context, $row->business_context,
            ApprovalPolicySource::from($row->source), $row->subject_reference, $row->operation,
            $targetBoundary, $conditions, $stages, (int) $row->version,
            ApprovalPolicyState::from($row->state), $row->creator_reference, $provenance, is_string($configuration['condition_joiner'] ?? null) ? $configuration['condition_joiner'] : 'AND');
    }
}
