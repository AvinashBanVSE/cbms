<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Emits one immutable, idempotent warning per reached threshold and SLA cycle. */
final readonly class SupportSlaWarningLedger
{
    /** @return list<CanonicalIdentifier> */
    public function emitForMeasurement(
        CanonicalIdentifier $measurement,
        CanonicalIdentifier $actor,
        string $reason,
    ): array {
        $this->requireReason($reason);

        return DB::transaction(function () use ($measurement, $actor, $reason): array {
            $row = DB::table('support_ticket_sla_measurements')->where('id', $measurement->value)
                ->lockForUpdate()->first();
            if ($row === null || ! is_string($row->ticket_id ?? null) || ! is_numeric($row->ticket_revision ?? null)
                || ! is_string($row->cycle_reference ?? null) || ! is_string($row->cycle_type ?? null)
                || ! is_string($row->outcome ?? null) || ! is_string($row->policy_reference ?? null)
                || ! is_string($row->policy_version ?? null) || ! is_string($row->calendar_reference ?? null)
                || ! is_string($row->calendar_version ?? null) || ! is_string($row->calendar_timezone ?? null)
                || ! is_string($row->event_at ?? null)) {
                throw new InvalidArgumentException('Support SLA measurement is unavailable for warning evaluation.');
            }
            if (! in_array($row->outcome, [
                SupportSlaMeasurementOutcome::Met->value,
                SupportSlaMeasurementOutcome::Breached->value,
                SupportSlaMeasurementOutcome::Unknown->value,
            ], true) || $row->elapsed_seconds === null || ! is_numeric($row->elapsed_seconds)) {
                return [];
            }
            $ticket = DB::table('support_tickets')->where('id', $row->ticket_id)->lockForUpdate()->first(['id']);
            if ($ticket === null || ! is_string($ticket->id ?? null)
                || ! DB::table('support_ticket_history')->where('ticket_id', $row->ticket_id)
                    ->where('revision', (int) $row->ticket_revision)->exists()) {
                throw new InvalidArgumentException('Support SLA measurement ticket revision is unavailable.');
            }
            $policyRow = DB::table('support_sla_policy_versions')
                ->where('policy_reference', $row->policy_reference)
                ->where('policy_version', $row->policy_version)
                ->where('cycle_type', $row->cycle_type)->lockForUpdate()->first();
            if ($policyRow === null) {
                throw new InvalidArgumentException('Support SLA policy version is unavailable for warning evaluation.');
            }
            $policy = SupportSlaThresholdPolicy::fromStoredRow($policyRow);
            if ($policy->targetSeconds === null) {
                return [];
            }
            if ($row->calendar_timezone !== 'Asia/Kolkata') {
                throw new InvalidArgumentException('Support SLA calendar timezone is unavailable.');
            }
            $reachedAt = CarbonImmutable::parse($row->event_at)->utc();
            if (! is_string($policyRow->effective_from ?? null)
                || ($policyRow->effective_until !== null && ! is_string($policyRow->effective_until))) {
                throw new InvalidArgumentException('Support SLA policy effective window is unavailable.');
            }
            $effectiveFrom = CarbonImmutable::parse($policyRow->effective_from)->utc();
            $effectiveUntil = $policyRow->effective_until === null
                ? null : CarbonImmutable::parse($policyRow->effective_until)->utc();
            if ($reachedAt->lessThan($effectiveFrom)
                || ($effectiveUntil !== null && $reachedAt->greaterThanOrEqualTo($effectiveUntil))) {
                throw new InvalidArgumentException('Support SLA policy version is not effective at measurement time.');
            }
            $elapsed = (int) $row->elapsed_seconds;
            $isBreached = $policy->isBreached($elapsed);
            if (($row->outcome === SupportSlaMeasurementOutcome::Breached->value) !== $isBreached) {
                throw new InvalidArgumentException('Support SLA measurement outcome conflicts with its policy target.');
            }
            $warnings = [];
            foreach ($policy->reachedThresholds($elapsed) as $threshold) {
                $idempotencyKey = 'support_sla_warning_'.hash('sha256', implode('|', [
                    $row->ticket_id, $row->cycle_reference, $threshold,
                ]));
                $existing = DB::table('support_ticket_sla_warnings')
                    ->where('ticket_id', $row->ticket_id)->where('cycle_reference', $row->cycle_reference)
                    ->where('threshold', $threshold)->lockForUpdate()->first([
                        'id', 'ticket_revision', 'cycle_type', 'policy_reference', 'policy_version',
                        'calendar_reference', 'calendar_version', 'calendar_timezone', 'threshold',
                        'target_seconds', 'idempotency_key',
                    ]);
                if ($existing !== null) {
                    if (! $this->sameWarningIdentity(
                        $existing, (int) $row->ticket_revision, (string) $row->cycle_type,
                        (string) $row->policy_reference, (string) $row->policy_version,
                        (string) $row->calendar_reference, (string) $row->calendar_version,
                        (string) $row->calendar_timezone, $threshold, (int) $policy->targetSeconds,
                        $idempotencyKey,
                    )) {
                        throw new InvalidArgumentException('Support SLA warning idempotency binding conflicts.');
                    }
                    $warnings[] = CanonicalIdentifier::fromString(DatabaseRow::string($existing, 'id'));

                    continue;
                }
                $warning = CanonicalIdentifier::generate();
                DB::table('support_ticket_sla_warnings')->insert([
                    'id' => $warning->value, 'ticket_id' => $row->ticket_id,
                    'ticket_revision' => (int) $row->ticket_revision, 'measurement_id' => $measurement->value,
                    'cycle_reference' => $row->cycle_reference, 'cycle_type' => $row->cycle_type,
                    'policy_reference' => $row->policy_reference, 'policy_version' => $row->policy_version,
                    'calendar_reference' => $row->calendar_reference, 'calendar_version' => $row->calendar_version,
                    'calendar_timezone' => $row->calendar_timezone, 'threshold' => $threshold,
                    'target_seconds' => $policy->targetSeconds, 'countable_elapsed_seconds' => $elapsed,
                    'reached_at' => $reachedAt, 'idempotency_key' => $idempotencyKey,
                    'actor_reference' => $actor->value, 'reason' => $reason,
                    'recorded_at' => DB::raw('clock_timestamp()'),
                ]);
                $warnings[] = $warning;
            }

            return $warnings;
        }, 3);
    }

    private function sameWarningIdentity(
        object $existing,
        int $ticketRevision,
        string $cycleType,
        string $policyReference,
        string $policyVersion,
        string $calendarReference,
        string $calendarVersion,
        string $calendarTimezone,
        string $threshold,
        int $targetSeconds,
        string $idempotencyKey,
    ): bool {
        return DatabaseRow::integer($existing, 'ticket_revision') === $ticketRevision
            && DatabaseRow::string($existing, 'cycle_type') === $cycleType
            && DatabaseRow::string($existing, 'policy_reference') === $policyReference
            && DatabaseRow::string($existing, 'policy_version') === $policyVersion
            && DatabaseRow::string($existing, 'calendar_reference') === $calendarReference
            && DatabaseRow::string($existing, 'calendar_version') === $calendarVersion
            && DatabaseRow::string($existing, 'calendar_timezone') === $calendarTimezone
            && SupportSlaThresholdPolicy::normalizeThreshold(DatabaseRow::string($existing, 'threshold')) === $threshold
            && DatabaseRow::integer($existing, 'target_seconds') === $targetSeconds
            && DatabaseRow::string($existing, 'idempotency_key') === $idempotencyKey;
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason) === 1) {
            throw new InvalidArgumentException('Support SLA warning operation reason is invalid.');
        }
    }
}
