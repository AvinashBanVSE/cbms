<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Communication\NotificationTimingLedger;
use App\Shared\Database\DatabaseRow;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;

/** Materializes approved resolution reminders without dispatching, closing, or changing support state. */
final readonly class SupportResolutionReminderMaterializer
{
    public function __construct(
        private SupportResolutionReminderCandidateReader $candidates,
        private NotificationTimingLedger $timing,
    ) {}

    /** @return list<array{day:int,occurrence:string,idempotency_key:string,materialized:bool}> */
    public function materialize(
        CanonicalIdentifier $ticket,
        CanonicalIdentifier $policyVersion,
        CanonicalIdentifier $actor,
        string $reason,
    ): array {
        return DB::transaction(function () use ($ticket, $policyVersion, $actor, $reason): array {
            $result = [];
            foreach ($this->candidates->scheduled($ticket) as $candidate) {
                $existing = DB::table('communication_notification_schedule_occurrences')
                    ->where('idempotency_key', $candidate['idempotency_key'])->lockForUpdate()->first(['id']);
                $occurrence = $existing === null
                    ? CanonicalIdentifier::generate()
                    : CanonicalIdentifier::fromString(DatabaseRow::string($existing, 'id'));
                $wasMaterialized = $existing !== null;

                $this->timing->materializeOccurrence(
                    $occurrence, $policyVersion, $candidate['idempotency_key'], $candidate['due_at'],
                    $candidate['valid_until'], $actor, $reason,
                );
                $result[] = [
                    'day' => $candidate['day'], 'occurrence' => $occurrence->value,
                    'idempotency_key' => $candidate['idempotency_key'], 'materialized' => $wasMaterialized,
                ];
            }

            return $result;
        }, 3);
    }
}
