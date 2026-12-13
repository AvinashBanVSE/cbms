<?php

declare(strict_types=1);

namespace App\Application\Approval;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Versioned persistence adapter. Policy identity remains stable while configuration versions and history advance.
 *
 * @phpstan-type PolicyRow object{id:string, governing_entity:string, account_context:string, business_context:string, source:string, subject_reference:?string, operation:string, target_boundary:string, configuration:string, version:int, state:string, creator_reference:string, provenance:string, created_at:string, updated_at:string}
 * @phpstan-type ConditionRow object{condition_key:string, value_type:string, comparison:string, expected_value:string, joiner:string}
 * @phpstan-type StageRow object{stage_key:string, ordinal:int, required_count:int, reviewer_selectors:string, mode:string, reviewer_constraint:string}
 */
final class ApprovalPolicyStore
{
    public static function lockApplicability(string $accountContext, string $businessContext, string $operation): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [self::applicabilityKey($accountContext, $businessContext, $operation)]);
    }

    public static function applicabilityKey(string $accountContext, string $businessContext, string $operation): string
    {
        return 'approval-applicability:'.hash('sha256', json_encode([$accountContext, $businessContext, $operation], JSON_THROW_ON_ERROR));
    }

    /** @return list<ApprovalPolicy> */
    public function currentForContext(ApprovalResolutionContext $context): array
    {
        /** @var list<PolicyRow> $rows */
        $rows = DB::table('approval_policies')->where('account_context', $context->accountContext)
            ->where('business_context', $context->businessContext)->where('operation', $context->operation)
            ->orderBy('id')->lockForUpdate()->get()->all();

        return array_map(fn (object $row): ApprovalPolicy => $this->hydrate($row), $rows);
    }

    public function create(ApprovalPolicy $policy, string $actorReference, string $reason): void
    {
        DB::transaction(function () use ($policy, $actorReference, $reason): void {
            self::lockApplicability($policy->accountContext, $policy->businessContext, $policy->operation);
            $this->lockPolicy($policy->id);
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
            /** @var PolicyRow|null $row */
            $row = DB::table('approval_policies')->where('id', $id)->first();
            if ($row === null) {
                throw new InvalidArgumentException('Approval policy is unavailable.');
            }
            self::lockApplicability((string) $row->account_context, (string) $row->business_context, (string) $row->operation);
            $this->lockPolicy($id);
            /** @var PolicyRow|null $row */
            $row = DB::table('approval_policies')->where('id', $id)->lockForUpdate()->first();
            if ($row === null) {
                throw new InvalidArgumentException('Approval policy is unavailable.');
            }
            $from = ApprovalPolicyState::from((string) $row->state);
            $next = ApprovalPolicyLifecycle::transition($from, $to);
            DB::table('approval_policies')->where('id', $id)->update(['state' => $to->value, 'updated_at' => now()]);
            $this->historyFromRow((string) $row->id, (int) $row->version, 'transition', $from, $to, $actorReference, $reason);
            $this->invalidateAffectedRequests($id, (int) $row->version, $actorReference, 'policy_'.$to->value);

            return $next;
        }, 3);
    }

    public function modify(ApprovalPolicy $policy, string $actorReference, string $reason): void
    {
        DB::transaction(function () use ($policy, $actorReference, $reason): void {
            self::lockApplicability($policy->accountContext, $policy->businessContext, $policy->operation);
            $this->lockPolicy($policy->id);
            /** @var PolicyRow|null $row */
            $row = DB::table('approval_policies')->where('id', $policy->id)->lockForUpdate()->first();
            if ($row === null || ApprovalPolicyState::from((string) $row->state) === ApprovalPolicyState::ARCHIVED
                || $policy->version !== ((int) $row->version + 1)
                || $policy->id !== (string) $row->id
                || $policy->governingEntity !== (string) $row->governing_entity
                || $policy->accountContext !== (string) $row->account_context
                || $policy->businessContext !== (string) $row->business_context
                || $policy->source->value !== (string) $row->source
                || $policy->subjectReference !== $row->subject_reference
                || $policy->operation !== (string) $row->operation) {
                throw new InvalidArgumentException('Approval policy modification is unavailable.');
            }
            $this->revisionFromRow($row);
            /** @var array<string,mixed> $columns */
            $columns = $this->columns($policy, $row);
            DB::table('approval_policies')->where('id', $policy->id)->update($columns);
            $this->revision($policy);
            $this->children($policy);
            $this->historyFromRow((string) $row->id, (int) $row->version, 'modified', ApprovalPolicyState::from((string) $row->state), $policy->state, $actorReference, $reason);
            $this->invalidateAffectedRequests($policy->id, $policy->version, $actorReference, 'policy_modified');
        }, 3);
    }

    public function get(string $id): ApprovalPolicy
    {
        /** @var PolicyRow|null $row */
        $row = DB::table('approval_policies')->where('id', $id)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Approval policy is unavailable.');
        }

        return $this->hydrate($row);
    }

    /** @return list<ApprovalPolicy> */
    public function all(): array
    {
        /** @var list<PolicyRow> $rows */
        $rows = DB::table('approval_policies')->orderBy('id')->get()->all();

        $policies = [];
        foreach ($rows as $row) {
            $policies[] = $this->hydrate($row);
        }

        return $policies;
    }

    private function insert(ApprovalPolicy $policy): void
    {
        DB::table('approval_policies')->insert($this->columns($policy));
        $this->revision($policy);
        $this->children($policy);
    }

    private function lockPolicy(string $id): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['approval-policy:'.$id]);
    }

    private function revision(ApprovalPolicy $policy): void
    {
        DB::table('approval_policy_revisions')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'policy_id' => $policy->id,
            'version' => $policy->version,
            'state' => $policy->state->value,
            'identity_evidence' => json_encode([
                'governing_entity' => $policy->governingEntity,
                'account_context' => $policy->accountContext,
                'business_context' => $policy->businessContext,
                'source' => $policy->source->value,
                'subject_reference' => $policy->subjectReference,
                'operation' => $policy->operation,
                'target_boundary' => $policy->targetBoundary,
            ], JSON_THROW_ON_ERROR),
            'configuration_evidence' => json_encode(['condition_joiner' => $policy->conditionJoiner], JSON_THROW_ON_ERROR),
            'condition_evidence' => json_encode($policy->conditions, JSON_THROW_ON_ERROR),
            'stage_evidence' => json_encode($policy->stages, JSON_THROW_ON_ERROR),
            'provenance' => json_encode($policy->provenance, JSON_THROW_ON_ERROR),
            'recorded_at' => now(),
        ]);
    }

    /** @param PolicyRow $row */
    private function revisionFromRow(object $row): void
    {
        if (DB::table('approval_policy_revisions')->where('policy_id', $row->id)->where('version', $row->version)->exists()) {
            return;
        }

        /** @var list<object{condition_key:string,value_type:string,comparison:string,expected_value:string,joiner:string}> $conditionRows */
        $conditionRows = DB::table('approval_policy_conditions')->where('policy_id', $row->id)->where('policy_version', $row->version)->orderBy('condition_key')->get()->all();
        $conditions = [];
        foreach ($conditionRows as $condition) {
            $conditions[] = [
                'key' => $condition->condition_key, 'type' => $condition->value_type, 'operator' => $condition->comparison,
                'expected' => json_decode($condition->expected_value, true, flags: JSON_THROW_ON_ERROR), 'joiner' => $condition->joiner,
            ];
        }
        /** @var list<object{stage_key:string,ordinal:int,required_count:int,mode:string,reviewer_constraint:string,reviewer_selectors:string}> $stageRows */
        $stageRows = DB::table('approval_policy_stages')->where('policy_id', $row->id)->where('policy_version', $row->version)->orderBy('ordinal')->get()->all();
        $stages = [];
        foreach ($stageRows as $stage) {
            $stages[] = [
                'key' => $stage->stage_key, 'ordinal' => $stage->ordinal, 'required_count' => $stage->required_count,
                'mode' => $stage->mode, 'reviewer_constraint' => $stage->reviewer_constraint,
                'reviewer_selectors' => json_decode($stage->reviewer_selectors, true, flags: JSON_THROW_ON_ERROR),
            ];
        }
        DB::table('approval_policy_revisions')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'policy_id' => $row->id, 'version' => $row->version,
            'state' => $row->state, 'identity_evidence' => json_encode([
                'governing_entity' => $row->governing_entity, 'account_context' => $row->account_context,
                'business_context' => $row->business_context, 'source' => $row->source,
                'subject_reference' => $row->subject_reference, 'operation' => $row->operation,
                'target_boundary' => json_decode($row->target_boundary, true, flags: JSON_THROW_ON_ERROR),
            ], JSON_THROW_ON_ERROR), 'configuration_evidence' => $row->configuration,
            'condition_evidence' => json_encode($conditions, JSON_THROW_ON_ERROR),
            'stage_evidence' => json_encode($stages, JSON_THROW_ON_ERROR), 'provenance' => $row->provenance,
            'recorded_at' => $row->updated_at,
        ]);
    }

    private function invalidateAffectedRequests(string $policyId, int $policyVersion, string $actorReference, string $reason): void
    {
        /** @var list<object{id:string,state:string,execution_control:string,frozen_requirements:string}> $rows */
        $rows = DB::table('approval_requests')->whereIn('state', ['pending', 'approved'])
            ->whereJsonContains('frozen_requirements->policies', [['id' => $policyId]])
            ->orderBy('id')->lockForUpdate()->get()->all();
        foreach ($rows as $row) {
            /** @var array{policies?:list<array{id:string,version:int}>} $requirements */
            $requirements = json_decode((string) $row->frozen_requirements, true, flags: JSON_THROW_ON_ERROR);
            $affected = false;
            foreach ($requirements['policies'] ?? [] as $policy) {
                if ($policy['id'] === $policyId && $policy['version'] <= $policyVersion) {
                    $affected = true;
                    break;
                }
            }
            if (! $affected) {
                continue;
            }
            $effectiveAt = now();
            if ($row->execution_control === ApprovalExecutionControl::UNCERTAIN->value) {
                DB::table('approval_request_terminal_events')->insertOrIgnore([
                    'id' => CanonicalIdentifier::generate()->value, 'request_id' => $row->id,
                    'candidate_state' => ApprovalRequestState::INVALIDATED->value, 'actor_reference' => $actorReference,
                    'reason' => $reason, 'evidence' => json_encode(['policy_id' => $policyId, 'policy_version' => $policyVersion], JSON_THROW_ON_ERROR),
                    'effective_at' => $effectiveAt, 'recorded_at' => now(),
                ]);

                continue;
            }
            DB::table('approval_requests')->where('id', $row->id)->update(['state' => ApprovalRequestState::INVALIDATED->value, 'updated_at' => $effectiveAt]);
            DB::table('approval_request_events')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'request_id' => $row->id, 'event' => $reason,
                'from_state' => $row->state, 'to_state' => ApprovalRequestState::INVALIDATED->value,
                'actor_reference' => $actorReference, 'facts' => json_encode(['policy_id' => $policyId, 'policy_version' => $policyVersion], JSON_THROW_ON_ERROR),
                'effective_at' => $effectiveAt,
            ]);
        }
    }

    /**
     * @param  PolicyRow|null  $existing
     * @return array<string,mixed>
     */
    private function columns(ApprovalPolicy $policy, ?object $existing = null): array
    {
        return [
            'id' => $policy->id, 'governing_entity' => $policy->governingEntity, 'account_context' => $policy->accountContext,
            'business_context' => $policy->businessContext, 'source' => $policy->source->value, 'subject_reference' => $policy->subjectReference,
            'operation' => $policy->operation, 'target_boundary' => json_encode($policy->targetBoundary, JSON_THROW_ON_ERROR),
            'configuration' => json_encode(['condition_joiner' => $policy->conditionJoiner], JSON_THROW_ON_ERROR),
            'version' => $policy->version, 'state' => $policy->state->value, 'creator_reference' => $policy->creatorReference,
            'provenance' => json_encode($policy->provenance, JSON_THROW_ON_ERROR), 'created_at' => $existing === null ? now() : $existing->created_at, 'updated_at' => now(),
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
                'mode' => $stage->mode, 'reviewer_constraint' => $stage->reviewerConstraint,
                'reviewer_selectors' => json_encode($stage->reviewerSelectors, JSON_THROW_ON_ERROR),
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

    /** @param PolicyRow $row */
    private function hydrate(object $row): ApprovalPolicy
    {
        $conditions = [];
        /** @var list<ConditionRow> $conditionRows */
        $conditionRows = DB::table('approval_policy_conditions')->where('policy_id', $row->id)->where('policy_version', $row->version)->orderBy('condition_key')->get()->all();
        foreach ($conditionRows as $condition) {
            $conditions[] = new ApprovalCondition($condition->condition_key, ApprovalConditionType::from($condition->value_type), ApprovalConditionOperator::from($condition->comparison), json_decode($condition->expected_value, true, flags: JSON_THROW_ON_ERROR), $condition->joiner);
        }
        $stages = [];
        /** @var list<StageRow> $stageRows */
        $stageRows = DB::table('approval_policy_stages')->where('policy_id', $row->id)->where('policy_version', $row->version)->orderBy('ordinal')->get()->all();
        foreach ($stageRows as $stage) {
            /** @var list<array{kind:string,reference:string}> $selectors */
            $selectors = json_decode($stage->reviewer_selectors, true, flags: JSON_THROW_ON_ERROR);
            $stages[] = new ApprovalStage($stage->stage_key, (int) $stage->ordinal, (int) $stage->required_count, $selectors, $stage->mode, $stage->reviewer_constraint);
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
