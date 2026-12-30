<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists the shared incident record and evidence-linked lifecycle without ticket or provider exposure. */
final readonly class MajorIncidentLedger
{
    public function __construct(private MajorIncidentLifecycle $lifecycle = new MajorIncidentLifecycle) {}

    public function materializeReported(
        CanonicalIdentifier $incident,
        string $incidentReference,
        string $affectedScopeReference,
        string $severity,
        string $summary,
        string $sanitizedUpdate,
        CanonicalIdentifier $coordinator,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireReference($incidentReference, 80, 'Major incident reference is unavailable.');
        $this->requireReference($affectedScopeReference, 150, 'Major incident scope is unavailable.');
        if (! in_array($severity, ['P1', 'P2', 'P3', 'P4'], true)) {
            throw new InvalidArgumentException('Major incident severity is unavailable.');
        }
        $this->requireText($summary, 'Major incident summary is unavailable.');
        $this->requireText($sanitizedUpdate, 'Major incident update is unavailable.');
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);

        $existing = DB::table('support_major_incidents')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $incident->value || $existing->incident_reference !== $incidentReference
                || $existing->affected_scope_reference !== $affectedScopeReference || $existing->severity !== $severity
                || $existing->summary !== $summary || $existing->current_sanitized_update !== $sanitizedUpdate
                || $existing->coordinator_reference !== $coordinator->value) {
                throw new InvalidArgumentException('Major incident idempotency binding conflicts.');
            }

            return;
        }
        if (DB::table('support_major_incidents')->where('id', $incident->value)->exists()
            || DB::table('support_major_incidents')->where('incident_reference', $incidentReference)->exists()) {
            throw new InvalidArgumentException('Major incident identity already exists.');
        }
        $now = now();
        DB::table('support_major_incidents')->insert([
            'id' => $incident->value, 'incident_reference' => $incidentReference,
            'affected_scope_reference' => $affectedScopeReference, 'severity' => $severity,
            'summary' => $summary, 'current_sanitized_update' => $sanitizedUpdate,
            'coordinator_reference' => $coordinator->value, 'state' => MajorIncidentState::Reported->value,
            'revision' => 1, 'evidence_reference' => null, 'idempotency_key' => $idempotencyKey,
            'actor_reference' => $actor->value, 'reason' => $reason, 'reported_at' => $now, 'updated_at' => $now,
        ]);
        $this->history($incident->value, 1, null, MajorIncidentState::Reported->value, $actor, $reason,
            $this->historySnapshot($incident->value, $incidentReference, $affectedScopeReference, $severity,
                $summary, $sanitizedUpdate, $coordinator->value, MajorIncidentState::Reported->value, 1, null));
    }

    public function transition(
        CanonicalIdentifier $incident,
        int $expectedRevision,
        MajorIncidentState $next,
        string $sanitizedUpdate,
        string $evidenceReference,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireText($sanitizedUpdate, 'Major incident update is unavailable.');
        $this->requireReference($evidenceReference, 150, 'Major incident evidence is unavailable.');
        $this->requireReason($reason);
        $row = DB::table('support_major_incidents')->where('id', $incident->value)->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Major incident is unavailable or stale.');
        }
        $rowId = DatabaseRow::string($row, 'id');
        $rowReference = DatabaseRow::string($row, 'incident_reference');
        $rowScope = DatabaseRow::string($row, 'affected_scope_reference');
        $rowSeverity = DatabaseRow::string($row, 'severity');
        $rowSummary = DatabaseRow::string($row, 'summary');
        $rowCoordinator = DatabaseRow::string($row, 'coordinator_reference');
        $current = MajorIncidentState::tryFrom(DatabaseRow::string($row, 'state'));
        if ($current === null) {
            throw new InvalidArgumentException('Major incident transition is unavailable.');
        }
        $next = $this->lifecycle->transition($current, $next);
        $revision = $expectedRevision + 1;
        $this->history($rowId, $revision, $current->value, $next->value, $actor, $reason,
            $this->historySnapshot($rowId, $rowReference,
                $rowScope, $rowSeverity,
                $rowSummary, $sanitizedUpdate, $rowCoordinator,
                $next->value, $revision, $evidenceReference));
        DB::table('support_major_incidents')->where('id', $rowId)->update([
            'state' => $next->value, 'revision' => $revision, 'current_sanitized_update' => $sanitizedUpdate,
            'evidence_reference' => $evidenceReference, 'actor_reference' => $actor->value,
            'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /** @return array<string,string|int|null> */
    public function snapshot(CanonicalIdentifier $incident): array
    {
        $this->requireTransaction();
        $row = DB::table('support_major_incidents')->where('id', $incident->value)->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Major incident is unavailable.');
        }
        $rowId = DatabaseRow::string($row, 'id');

        return [
            'record_family' => 'support', 'record_type' => 'major_incident', 'record_id' => $rowId,
            'incident_reference' => DatabaseRow::string($row, 'incident_reference'),
            'affected_scope_reference' => DatabaseRow::string($row, 'affected_scope_reference'),
            'severity' => DatabaseRow::string($row, 'severity'), 'state' => DatabaseRow::string($row, 'state'),
            'coordinator_reference' => DatabaseRow::string($row, 'coordinator_reference'), 'revision' => DatabaseRow::integer($row, 'revision'),
        ];
    }

    /** @return array<string,string|int|null> */
    private function historySnapshot(string $id, string $reference, string $scope, string $severity,
        string $summary, string $update, string $coordinator, string $state, int $revision,
        ?string $evidence): array
    {
        return [
            'id' => $id, 'incident_reference' => $reference, 'affected_scope_reference' => $scope,
            'severity' => $severity, 'summary' => $summary, 'current_sanitized_update' => $update,
            'coordinator_reference' => $coordinator, 'state' => $state, 'revision' => $revision,
            'evidence_reference' => $evidence,
        ];
    }

    /** @param array<string,string|int|null> $snapshot */
    private function history(string $incident, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Major incident history is unavailable.', previous: $exception);
        }
        DB::table('support_major_incident_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'incident_id' => $incident,
            'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason, 'snapshot' => $json,
            'recorded_at' => DB::raw('clock_timestamp()'),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Major incident work requires its owning transaction.');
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
            throw new InvalidArgumentException('Major incident idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Major incident operation reason is invalid.');
        }
    }
}
