<?php

declare(strict_types=1);

namespace App\Application\Security;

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
    private const START = 'security.recovery_initiated';

    private const END = 'security.recovery_completed';

    private ExecutionTransaction $execution;

    public function __construct(EventRegistry $events)
    {
        $events->register(self::START, 'security');
        $events->register(self::END, 'security');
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
        $this->record(self::END, $account, $account, $flow, $purpose, null);
    }

    public function exists(CanonicalIdentifier $account, CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose): bool
    {
        return DB::table('execution_attempts as attempt')
            ->join('mandatory_audit as audit', 'audit.attempt_id', '=', 'attempt.id')
            ->join('durable_outbox as event', 'event.attempt_id', '=', 'attempt.id')
            ->join('execution_attempts as coordinator', 'coordinator.outcome_key', '=', 'attempt.outcome_key')
            ->whereRaw("coordinator.id::text = audit.facts->>'approval_attempt'")
            ->where('coordinator.owner', 'Approval')->where('coordinator.status', 'committed')
            ->where('coordinator.operation', 'accounts.recover')->where('coordinator.outcome_key', $flow->value)
            ->where('attempt.owner', 'security')->where('attempt.context_key', $account->value)
            ->where('attempt.operation', self::START)->where('attempt.request_key', $flow->value)
            ->where('attempt.outcome_key', $flow->value)->where('attempt.status', 'committed')
            ->where('audit.event', self::START)->where('audit.facts->purpose', $purpose->value)
            ->where('event.event', self::START)->where('event.payload->flow', $flow->value)
            ->where('event.payload->account', $account->value)->where('event.payload->purpose', $purpose->value)->exists();
    }

    private function record(string $event, CanonicalIdentifier $actor, CanonicalIdentifier $account,
        CanonicalIdentifier $flow, AdministrativeRecoveryPurpose $purpose, ?string $attempt): void
    {
        $facts = ['account' => $account->value, 'flow' => $flow->value, 'purpose' => $purpose->value];
        $this->execution->execute('security', $event, $account->value, $flow->value,
            hash('sha256', json_encode([$facts, $attempt], JSON_THROW_ON_ERROR)), $actor->value,
            function (string $id) use ($event, $flow, $facts, $attempt): ExecutionOutcome {
                $this->execution->recordEvent($id, $event, 'security', $facts);

                return new ExecutionOutcome($flow->value, [...$facts, 'approval_attempt' => $attempt]);
            });
    }
}
