<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists purpose-bound IAR metadata and source linkage without copying customer content or authority. */
final readonly class InternalAssistanceRequestLedger
{
    public function __construct(
        private InternalAssistanceRequestLifecycle $lifecycle = new InternalAssistanceRequestLifecycle,
    ) {}

    public function materializeSubmitted(
        CanonicalIdentifier $request,
        string $requestReference,
        CanonicalIdentifier $sourceTicket,
        string $submittingDeskReference,
        string $receivingDeskReference,
        string $purpose,
        string $idempotencyKey,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->requireTransaction();
        $this->requireReference($requestReference, 80, 'Internal Assistance Request reference is unavailable.');
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{2,79}$/D', $requestReference) !== 1) {
            throw new InvalidArgumentException('Internal Assistance Request reference is unavailable.');
        }
        foreach ([$submittingDeskReference, $receivingDeskReference] as $reference) {
            $this->requireReference($reference, 150, 'Internal Assistance Request desk binding is unavailable.');
        }
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $purpose) !== 1) {
            throw new InvalidArgumentException('Internal Assistance Request purpose is unavailable.');
        }
        $this->requireIdempotencyKey($idempotencyKey);
        $this->requireReason($reason);
        if (! DB::table('support_tickets')->where('id', $sourceTicket->value)->exists()) {
            throw new InvalidArgumentException('Internal Assistance Request source ticket is unavailable.');
        }
        $existing = DB::table('support_internal_assistance_requests')->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->id !== $request->value || $existing->request_reference !== $requestReference
                || $existing->source_ticket_id !== $sourceTicket->value
                || $existing->submitting_desk_reference !== $submittingDeskReference
                || $existing->receiving_desk_reference !== $receivingDeskReference
                || $existing->purpose !== $purpose) {
                throw new InvalidArgumentException('Internal Assistance Request idempotency binding conflicts.');
            }

            return;
        }
        if (DB::table('support_internal_assistance_requests')->where('id', $request->value)->exists()
            || DB::table('support_internal_assistance_requests')->where('request_reference', $requestReference)->exists()) {
            throw new InvalidArgumentException('Internal Assistance Request identity already exists.');
        }
        $now = now();
        DB::table('support_internal_assistance_requests')->insert([
            'id' => $request->value, 'request_reference' => $requestReference,
            'source_ticket_id' => $sourceTicket->value,
            'submitting_desk_reference' => $submittingDeskReference,
            'receiving_desk_reference' => $receivingDeskReference, 'purpose' => $purpose,
            'state' => InternalAssistanceRequestState::Submitted->value, 'revision' => 1,
            'idempotency_key' => $idempotencyKey, 'actor_reference' => $actor->value,
            'reason' => $reason, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->history($request->value, 1, null, InternalAssistanceRequestState::Submitted->value,
            $actor, $reason, $this->historySnapshot($request->value, $requestReference, $sourceTicket->value,
                $submittingDeskReference, $receivingDeskReference, $purpose,
                InternalAssistanceRequestState::Submitted->value, 1));
    }

    public function transition(
        CanonicalIdentifier $request,
        int $expectedRevision,
        InternalAssistanceRequestState $next,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        $this->requireTransaction();
        $this->requireReason($reason);
        $row = DB::table('support_internal_assistance_requests')->where('id', $request->value)
            ->lockForUpdate()->first();
        if ($row === null || DatabaseRow::integer($row, 'revision') !== $expectedRevision) {
            throw new InvalidArgumentException('Internal Assistance Request is unavailable or stale.');
        }
        $rowId = DatabaseRow::string($row, 'id');
        $rowReference = DatabaseRow::string($row, 'request_reference');
        $rowSourceTicket = DatabaseRow::string($row, 'source_ticket_id');
        $rowSubmittingDesk = DatabaseRow::string($row, 'submitting_desk_reference');
        $rowReceivingDesk = DatabaseRow::string($row, 'receiving_desk_reference');
        $rowPurpose = DatabaseRow::string($row, 'purpose');
        $current = InternalAssistanceRequestState::tryFrom(DatabaseRow::string($row, 'state'));
        if ($current === null) {
            throw new InvalidArgumentException('Internal Assistance Request transition is unavailable.');
        }
        $next = $this->lifecycle->transition($current, $next);
        $revision = $expectedRevision + 1;
        $this->history($rowId, $revision, $current->value, $next->value, $actor, $reason,
            $this->historySnapshot($rowId, $rowReference, $rowSourceTicket,
                $rowSubmittingDesk, $rowReceivingDesk, $rowPurpose, $next->value, $revision));
        DB::table('support_internal_assistance_requests')->where('id', $rowId)->update([
            'state' => $next->value, 'revision' => $revision,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);

        return $revision;
    }

    /** @return array<string,string|int> */
    public function snapshot(CanonicalIdentifier $request): array
    {
        $this->requireTransaction();
        $row = DB::table('support_internal_assistance_requests')->where('id', $request->value)
            ->lockForUpdate()->first();
        if ($row === null) {
            throw new InvalidArgumentException('Internal Assistance Request is unavailable.');
        }
        $rowId = DatabaseRow::string($row, 'id');

        return [
            'record_family' => 'support', 'record_type' => 'internal_assistance_request',
            'record_id' => $rowId, 'request_reference' => DatabaseRow::string($row, 'request_reference'),
            'source_ticket_id' => DatabaseRow::string($row, 'source_ticket_id'),
            'submitting_desk_reference' => DatabaseRow::string($row, 'submitting_desk_reference'),
            'receiving_desk_reference' => DatabaseRow::string($row, 'receiving_desk_reference'),
            'purpose' => DatabaseRow::string($row, 'purpose'), 'state' => DatabaseRow::string($row, 'state'),
            'revision' => DatabaseRow::integer($row, 'revision'),
        ];
    }

    /** @return array<string,string|int> */
    private function historySnapshot(string $id, string $reference, string $sourceTicket, string $submittingDesk,
        string $receivingDesk, string $purpose, string $state, int $revision): array
    {
        return ['record_id' => $id, 'request_reference' => $reference, 'source_ticket_id' => $sourceTicket,
            'submitting_desk_reference' => $submittingDesk, 'receiving_desk_reference' => $receivingDesk,
            'purpose' => $purpose, 'state' => $state, 'revision' => $revision];
    }

    /** @param array<string,string|int> $snapshot */
    private function history(string $request, int $revision, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Internal Assistance Request history is unavailable.', previous: $exception);
        }
        DB::table('support_internal_assistance_request_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'request_id' => $request,
            'revision' => $revision, 'from_state' => $from, 'to_state' => $to,
            'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $json, 'recorded_at' => DB::raw('clock_timestamp()'),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Internal Assistance Request work requires its owning transaction.');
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
            throw new InvalidArgumentException('Internal Assistance Request idempotency key is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Internal Assistance Request operation reason is invalid.');
        }
    }
}
