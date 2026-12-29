<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Records immutable SLA/OLA observations without calculating or granting a service promise. */
final readonly class SupportSlaMeasurementLedger
{
    public function record(
        CanonicalIdentifier $measurement,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        string $cycleReference,
        SupportSlaCycleType $cycleType,
        SupportSlaMeasurementOutcome $outcome,
        string $policyReference,
        string $policyVersion,
        string $calendarReference,
        string $calendarVersion,
        string $calendarTimezone,
        DateTimeInterface $eventAt,
        ?int $elapsedSeconds,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireTransaction();
        if ($ticketRevision < 1) {
            throw new InvalidArgumentException('Support SLA ticket revision is unavailable.');
        }
        $this->requireReference($cycleReference, 150, 'Support SLA cycle reference is unavailable.');
        $this->requireReference($policyReference, 150, 'Support SLA policy reference is unavailable.');
        $this->requireReference($policyVersion, 80, 'Support SLA policy version is unavailable.');
        $this->requireReference($calendarReference, 150, 'Support SLA calendar reference is unavailable.');
        $this->requireReference($calendarVersion, 80, 'Support SLA calendar version is unavailable.');
        if ($calendarTimezone !== 'Asia/Kolkata') {
            throw new InvalidArgumentException('Support SLA calendar timezone is unavailable.');
        }
        if ($elapsedSeconds !== null && $elapsedSeconds < 0) {
            throw new InvalidArgumentException('Support SLA elapsed interval is unavailable.');
        }
        if (in_array($outcome, [SupportSlaMeasurementOutcome::Met, SupportSlaMeasurementOutcome::Breached], true)
            && $elapsedSeconds === null) {
            throw new InvalidArgumentException('Support SLA completed measurement requires an elapsed interval.');
        }
        if ($outcome === SupportSlaMeasurementOutcome::Started && $elapsedSeconds !== null) {
            throw new InvalidArgumentException('Support SLA started measurement cannot contain an elapsed interval.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);

        $ticketRow = DB::table('support_tickets')->where('id', $ticket->value)->lockForUpdate()->first();
        if ($ticketRow === null || ! DB::table('support_ticket_history')->where('ticket_id', $ticket->value)
            ->where('revision', $ticketRevision)->exists()) {
            throw new InvalidArgumentException('Support SLA measurement requires an exact ticket revision.');
        }

        $existing = DB::table('support_ticket_sla_measurements')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if (! $this->sameMeasurement(
                $existing, $measurement, $ticket, $ticketRevision, $cycleReference, $cycleType,
                $outcome, $policyReference, $policyVersion, $calendarReference, $calendarVersion,
                $calendarTimezone, $eventAt, $elapsedSeconds, $actor, $reason,
            )) {
                throw new InvalidArgumentException('Support SLA measurement idempotency binding conflicts.');
            }

            return $measurement;
        }
        if (DB::table('support_ticket_sla_measurements')->where('id', $measurement->value)->exists()) {
            throw new InvalidArgumentException('Support SLA measurement identity already exists.');
        }

        DB::table('support_ticket_sla_measurements')->insert([
            'id' => $measurement->value, 'ticket_id' => $ticket->value, 'ticket_revision' => $ticketRevision,
            'cycle_reference' => $cycleReference, 'cycle_type' => $cycleType->value, 'outcome' => $outcome->value,
            'policy_reference' => $policyReference, 'policy_version' => $policyVersion,
            'calendar_reference' => $calendarReference, 'calendar_version' => $calendarVersion,
            'calendar_timezone' => $calendarTimezone, 'event_at' => $eventAt,
            'elapsed_seconds' => $elapsedSeconds, 'idempotency_key' => $idempotencyKey,
            'actor_reference' => $actor->value, 'reason' => $reason,
        ]);

        return $measurement;
    }

    private function sameMeasurement(
        object $existing,
        CanonicalIdentifier $measurement,
        CanonicalIdentifier $ticket,
        int $ticketRevision,
        string $cycleReference,
        SupportSlaCycleType $cycleType,
        SupportSlaMeasurementOutcome $outcome,
        string $policyReference,
        string $policyVersion,
        string $calendarReference,
        string $calendarVersion,
        string $calendarTimezone,
        DateTimeInterface $eventAt,
        ?int $elapsedSeconds,
        CanonicalIdentifier $actor,
        string $reason,
    ): bool {
        $existingElapsed = DatabaseRow::nullableInteger($existing, 'elapsed_seconds');

        return DatabaseRow::string($existing, 'id') === $measurement->value
            && DatabaseRow::string($existing, 'ticket_id') === $ticket->value
            && DatabaseRow::integer($existing, 'ticket_revision') === $ticketRevision
            && DatabaseRow::string($existing, 'cycle_reference') === $cycleReference
            && DatabaseRow::string($existing, 'cycle_type') === $cycleType->value
            && DatabaseRow::string($existing, 'outcome') === $outcome->value
            && DatabaseRow::string($existing, 'policy_reference') === $policyReference
            && DatabaseRow::string($existing, 'policy_version') === $policyVersion
            && DatabaseRow::string($existing, 'calendar_reference') === $calendarReference
            && DatabaseRow::string($existing, 'calendar_version') === $calendarVersion
            && DatabaseRow::string($existing, 'calendar_timezone') === $calendarTimezone
            && CarbonImmutable::parse(DatabaseRow::string($existing, 'event_at'))->equalTo(CarbonImmutable::instance($eventAt))
            && $existingElapsed === $elapsedSeconds
            && DatabaseRow::string($existing, 'actor_reference') === $actor->value
            && DatabaseRow::string($existing, 'reason') === $reason;
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Support SLA measurement work requires its owning transaction.');
        }
    }

    private function requireReference(string $value, int $max, string $message): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > $max
            || preg_match('/[\r\n\x00]/', $value)) {
            throw new InvalidArgumentException($message);
        }
    }

    private function requireIdempotencyKey(string $value): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,199}$/D', $value) !== 1) {
            throw new InvalidArgumentException('Support SLA measurement idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason)) {
            throw new InvalidArgumentException('Support SLA measurement operation reason is invalid.');
        }
    }
}
