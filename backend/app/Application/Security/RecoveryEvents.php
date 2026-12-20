<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Communication\RecoveryNoticeDeliveryLedger;
use App\Application\Communication\RecoveryNoticePurposeContract;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Transactional security history and notification intent. Delivery is a separate protected-purpose operation. */
final readonly class RecoveryEvents implements AdministrativeRecoveryCompletion
{
    private const START = SecurityEventContracts::RECOVERY_INITIATED;

    private const END = SecurityEventContracts::RECOVERY_COMPLETED;

    private ExecutionTransaction $execution;

    public function __construct(EventRegistry $events)
    {
        SecurityEventContracts::register($events);
        $this->execution = new ExecutionTransaction($events);
    }

    public function initiated(RecoveryCommand $command, CanonicalIdentifier $actor, CanonicalIdentifier $flow, string $attempt): void
    {
        SecurityChangeFence::assertHeld();
        if (! DB::table('restricted_security_flows')->where('id', $flow->value)->where('user_id', $command->target())
            ->where('mode', $command->purpose->value)->where('credential_generation', $command->generation + 1)
            ->where('business_id', $command->owner->id->value)->where('purpose', 'credential-recovery')
            ->whereNull('ended_at')->where('expires_at', '>', now())->exists()
            || ! DB::table('execution_attempts')->where('id', $attempt)->where('operation', $command->operation)
                ->where('owner', 'Approval')->where('status', 'pending')->exists()) {
            throw new InvalidArgumentException('Recovery evidence unavailable.');
        }
        $this->record(self::START, $actor, $command->subject, $flow, $command->purpose, $attempt);
    }

    public function completed(CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose): void
    {
        SecurityChangeFence::assertHeld();
        if (! $this->exists($account, $flow, $purpose)
            || ! DB::table('restricted_security_flows')->where('id', $flow->value)->where('user_id', $account->value)
                ->where('purpose', 'credential-recovery')->where('mode', $purpose->value)->where('temporary_verified', true)
                ->whereNotNull('ended_at')->exists()
            || ! DB::table('credential_identities')->where('user_id', $account->value)->whereNotNull('password_hash')
                ->where('mfa_reenrollment_required', false)->exists()
            || ($purpose->replacesAuthenticator() && ! DB::table('authenticator_history')->where('flow_id', $flow->value)
                ->where('event', 'Authenticator recovered')->exists())) {
            throw new InvalidArgumentException('Recovery completion unavailable.');
        }
        $this->record(self::END, $account, $account, $flow, $purpose, null, true);
    }

    public function exists(CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose): bool
    {
        $attempts = DB::table('execution_attempts')->where('owner', 'security')->where('context_key', $account->value)
            ->where('operation', self::START)->where('request_key', $flow->value)->where('outcome_key', $flow->value)
            ->where('status', 'committed')->get();
        if ($attempts->count() !== 1) {
            return false;
        }
        $attempt = $attempts->first();
        if ($attempt === null) {
            return false;
        }

        $audits = DB::table('mandatory_audit')->where('attempt_id', $attempt->id)->get();
        $events = DB::table('durable_outbox')->where('attempt_id', $attempt->id)->get();
        if ($audits->count() !== 1 || $events->count() !== 1) {
            return false;
        }
        $audit = $audits->first();
        $event = $events->first();
        if ($audit === null || $event === null || $audit->owner !== 'security' || $audit->event !== self::START
            || $audit->context_key !== $account->value || $event->owner !== 'security' || $event->event !== self::START) {
            return false;
        }
        $facts = is_string($audit->facts) ? json_decode($audit->facts, true) : null;
        $payload = is_string($event->payload) ? json_decode($event->payload, true) : null;
        if (! is_array($facts) || ! is_array($payload) || ($facts['account'] ?? null) !== $account->value
            || ($facts['flow'] ?? null) !== $flow->value || ($facts['purpose'] ?? null) !== $purpose->value
            || ! is_string($facts['approval_attempt'] ?? null) || ($payload['account'] ?? null) !== $account->value
            || ($payload['flow'] ?? null) !== $flow->value || ($payload['purpose'] ?? null) !== $purpose->value) {
            return false;
        }

        return DB::table('execution_attempts')->where('id', $facts['approval_attempt'])->where('owner', 'Approval')
            ->where('status', 'committed')->where('operation', 'accounts.recover')->where('outcome_key', $flow->value)->exists();
    }

    private function record(string $event, CanonicalIdentifier $actor, CanonicalIdentifier $account,
        CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose, ?string $attempt, bool $requiredCommunication = false): void
    {
        $facts = ['account' => $account->value, 'flow' => $flow->value, 'purpose' => $purpose->value];
        $this->execution->execute('security', $event, $account->value, $flow->value,
            hash('sha256', json_encode([$facts, $attempt], JSON_THROW_ON_ERROR)), $actor->value,
            function (string $id) use ($event, $account, $flow, $purpose, $facts, $attempt, $requiredCommunication): ExecutionOutcome {
                $this->execution->recordEvent($id, $event, 'security', $facts);
                if ($requiredCommunication) {
                    $outboxEvent = DB::table('durable_outbox')->where('attempt_id', $id)->where('event', $event)->sole();
                    $intentId = CanonicalIdentifier::generate();
                    DB::table('required_recovery_communication_intents')->insert([
                        'id' => $intentId->value,
                        'outbox_event_id' => $outboxEvent->id,
                        'account_id' => $account->value,
                        'recovery_flow_id' => $flow->value,
                        'recovery_purpose' => $purpose->value,
                        'message_purpose' => RecoveryNoticePurposeContract::PURPOSE,
                        'recorded_at' => now(),
                    ]);
                    (new RecoveryNoticeDeliveryLedger)->materializePending(
                        $intentId,
                        $account,
                    );
                }

                return new ExecutionOutcome($flow->value, [...$facts, 'approval_attempt' => $attempt]);
            }, onCommittedReplay: $requiredCommunication
                ? function () use ($account, $flow, $purpose): void {
                    $this->assertRequiredCommunication($account, $flow, $purpose);
                }
            : null);
    }

    private function assertRequiredCommunication(CanonicalIdentifier $account, CanonicalIdentifier $flow,
        AdministrativeRecoveryPurpose $purpose): void
    {
        $count = DB::table('required_recovery_communication_intents as i')
            ->join('durable_outbox as o', 'o.id', '=', 'i.outbox_event_id')
            ->where('o.owner', 'security')->where('o.event', self::END)
            ->where('i.account_id', $account->value)->where('i.recovery_flow_id', $flow->value)
            ->where('i.recovery_purpose', $purpose->value)
            ->where('i.message_purpose', RecoveryNoticePurposeContract::PURPOSE)->count();
        if ($count !== 1) {
            throw new InvalidArgumentException('Required recovery communication intent unavailable.');
        }
        if (DB::table('recovery_notice_deliveries as d')
            ->join('required_recovery_communication_intents as i', 'i.id', '=', 'd.intent_id')
            ->where('i.account_id', $account->value)->where('i.recovery_flow_id', $flow->value)
            ->where('i.message_purpose', RecoveryNoticePurposeContract::PURPOSE)
            ->where('d.purpose', RecoveryNoticePurposeContract::PURPOSE)
            ->where('d.channel', RecoveryNoticePurposeContract::CHANNEL)->count() !== 1) {
            throw new InvalidArgumentException('Required recovery communication Delivery unavailable.');
        }
    }
}
