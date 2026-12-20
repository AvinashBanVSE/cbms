<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Writes safe provider outcomes through the central mandatory audit and durable outbox in the owning transaction. */
final class RecoveryNoticeProviderOutcomeAuditor
{
    private readonly ExecutionTransaction $execution;

    public function __construct(EventRegistry $events)
    {
        $this->execution = new ExecutionTransaction($events);
    }

    public function record(CanonicalIdentifier $attempt, string $outcome): void
    {
        if (DB::transactionLevel() < 1 || RecoveryNoticeAttemptOutcome::tryFrom($outcome) === null) {
            throw new InvalidArgumentException('Recovery Notice provider outcome audit is unavailable.');
        }
        $row = DB::table('recovery_notice_delivery_attempts as a')
            ->join('recovery_notice_deliveries as d', 'd.id', '=', 'a.delivery_id')
            ->where('a.id', $attempt->value)->lockForUpdate()
            ->first(['d.account_id', 'd.intent_id']);
        if (! is_object($row) || ! is_string($row->account_id ?? null) || ! is_string($row->intent_id ?? null)) {
            throw new InvalidArgumentException('Recovery Notice provider outcome audit is unavailable.');
        }
        $account = CanonicalIdentifier::fromString($row->account_id);
        $intent = CanonicalIdentifier::fromString($row->intent_id);
        $event = RecoveryNoticePurposeContract::PROVIDER_OUTCOME_EVENT;
        $payload = ['account' => $account->value, 'intent' => $intent->value,
            'attempt' => $attempt->value, 'outcome' => $outcome];
        $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        $key = CanonicalIdentifier::generate()->value;
        $this->execution->execute('security', $event, $account->value, $key, $fingerprint,
            RecoveryNoticeSystemPrincipal::IDENTITY,
            function (string $executionAttempt) use ($event, $payload, $intent, $outcome): ExecutionOutcome {
                $this->execution->recordEvent($executionAttempt, $event, 'security', $payload);

                return new ExecutionOutcome($intent->value, [
                    'account' => $payload['account'],
                    'intent' => $intent->value,
                    'attempt' => $payload['attempt'],
                    'purpose' => RecoveryNoticePurposeContract::PURPOSE,
                    'channel' => RecoveryNoticePurposeContract::CHANNEL,
                    'result' => $outcome,
                ]);
            });
    }
}
