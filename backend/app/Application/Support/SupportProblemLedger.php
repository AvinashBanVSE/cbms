<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists root-cause and known-error evidence without authorizing change or deployment. */
final readonly class SupportProblemLedger
{
    public function __construct(private SupportProblemLifecycle $lifecycle = new SupportProblemLifecycle) {}

    public function materializeIdentified(
        CanonicalIdentifier $problem,
        string $problemReference,
        string $affectedScopeReference,
        string $summary,
        string $currentUpdate,
        CanonicalIdentifier $coordinator,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireReference($problemReference, 80, 'Support problem reference is unavailable.');
        $this->requireReference($affectedScopeReference, 150, 'Support problem scope is unavailable.');
        $this->requireText($summary, 'Support problem summary is unavailable.');
        $this->requireText($currentUpdate, 'Support problem update is unavailable.');
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);

        $existing = DB::table('support_problems')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $problem->value || $existing->problem_reference !== $problemReference
                || $existing->affected_scope_reference !== $affectedScopeReference || $existing->summary !== $summary
                || $existing->current_update !== $currentUpdate || $existing->coordinator_reference !== $coordinator->value) {
                throw new InvalidArgumentException('Support problem idempotency binding conflicts.');
            }

            return;
        }
        if (DB::table('support_problems')->where('id', $problem->value)->exists()
            || DB::table('support_problems')->where('problem_reference', $problemReference)->exists()) {
            throw new InvalidArgumentException('Support problem identity already exists.');
        }
        $now = now();
        DB::table('support_problems')->insert([
            'id' => $problem->value, 'problem_reference' => $problemReference,
            'affected_scope_reference' => $affectedScopeReference, 'summary' => $summary,
            'root_cause' => null, 'current_update' => $currentUpdate,
            'coordinator_reference' => $coordinator->value, 'state' => SupportProblemState::Identified->value,
            'revision' => 1, 'evidence_reference' => null, 'idempotency_key' => $idempotencyKey,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'identified_at' => $now, 'updated_at' => $now,
        ]);
        $this->history($problem->value, 1, null, SupportProblemState::Identified->value, $actor, $reason,
            $this->historySnapshot($problem->value, $problemReference, $affectedScopeReference, $summary,
                null, $currentUpdate, $coordinator->value, SupportProblemState::Identified->value, 1, null));
    }

    public function transition(
        CanonicalIdentifier $problem,
        int $expectedRevision,
        SupportProblemState $next,
        string $currentUpdate,
        ?string $rootCause,
        string $evidenceReference,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireText($currentUpdate, 'Support problem update is unavailable.');
        if ($rootCause !== null) {
            $this->requireText($rootCause, 'Support problem root cause is unavailable.');
        }
        $this->requireReference($evidenceReference, 150, 'Support problem evidence is unavailable.');
        $this->requireReason($reason);
        $row = DB::table('support_problems')->where('id', $problem->value)->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Support problem is unavailable or stale.');
        }
        $rowId = DatabaseRow::string($row, 'id');
        $rowReference = DatabaseRow::string($row, 'problem_reference');
        $rowScope = DatabaseRow::string($row, 'affected_scope_reference');
        $rowSummary = DatabaseRow::string($row, 'summary');
        $rowCoordinator = DatabaseRow::string($row, 'coordinator_reference');
        $rowRootCause = DatabaseRow::nullableString($row, 'root_cause');
        $current = SupportProblemState::tryFrom(DatabaseRow::string($row, 'state'));
        if ($current === null) {
            throw new InvalidArgumentException('Support problem transition is unavailable.');
        }
        $next = $this->lifecycle->transition($current, $next);
        $effectiveRootCause = $rootCause ?? $rowRootCause;
        if (in_array($next, [SupportProblemState::KnownError, SupportProblemState::Resolved, SupportProblemState::Closed], true)
            && ($effectiveRootCause === null || trim((string) $effectiveRootCause) === '')) {
            throw new InvalidArgumentException('Support problem root cause evidence is unavailable.');
        }
        $revision = $expectedRevision + 1;
        $this->history($rowId, $revision, $current->value, $next->value, $actor, $reason,
            $this->historySnapshot($rowId, $rowReference,
                $rowScope, $rowSummary, $effectiveRootCause,
                $currentUpdate, $rowCoordinator, $next->value, $revision, $evidenceReference));
        DB::table('support_problems')->where('id', $rowId)->update([
            'state' => $next->value, 'revision' => $revision, 'root_cause' => $effectiveRootCause,
            'current_update' => $currentUpdate, 'evidence_reference' => $evidenceReference,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /** @return array<string,string|int|null> */
    public function snapshot(CanonicalIdentifier $problem): array
    {
        $this->requireTransaction();
        $row = DB::table('support_problems')->where('id', $problem->value)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Support problem is unavailable.');
        }
        $rowId = DatabaseRow::string($row, 'id');

        return [
            'record_family' => 'support', 'record_type' => 'support_problem', 'record_id' => $rowId,
            'problem_reference' => DatabaseRow::string($row, 'problem_reference'),
            'affected_scope_reference' => DatabaseRow::string($row, 'affected_scope_reference'),
            'coordinator_reference' => DatabaseRow::string($row, 'coordinator_reference'),
            'state' => DatabaseRow::string($row, 'state'), 'revision' => DatabaseRow::integer($row, 'revision'),
        ];
    }

    /** @return array<string,string|int|null> */
    private function historySnapshot(string $id, string $reference, string $scope, string $summary,
        ?string $rootCause, string $update, string $coordinator, string $state, int $revision,
        ?string $evidence): array
    {
        return [
            'id' => $id, 'problem_reference' => $reference, 'affected_scope_reference' => $scope,
            'summary' => $summary, 'root_cause' => $rootCause, 'current_update' => $update,
            'coordinator_reference' => $coordinator, 'state' => $state, 'revision' => $revision,
            'evidence_reference' => $evidence,
        ];
    }

    /** @param array<string,string|int|null> $snapshot */
    private function history(string $problem, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Support problem history is unavailable.', previous: $exception);
        }
        DB::table('support_problem_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'problem_id' => $problem,
            'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason, 'snapshot' => $json, 'recorded_at' => now(),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support problem work requires its owning transaction.');
        }
    }

    private function requireReference(string $value, int $max, string $message): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > $max
            || preg_match('/[\r\n\x00]/', $value)) {
            throw new InvalidArgumentException($message);
        }
    }

    private function requireText(string $value, string $message): void
    {
        if ($value === '' || trim($value) !== $value || str_contains($value, "\0")) {
            throw new InvalidArgumentException($message);
        }
    }

    private function requireIdempotencyKey(string $value): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,199}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Support problem idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Support problem operation reason is invalid.');
        }
    }
}
