<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Authorization\CentralAuthorization;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Internal exact-target administrative revocation; a qualified safeguards binding is required. */
final readonly class AdministrativeSessionOperations
{
    public function __construct(
        private CentralAuthorization $authorization,
        private DataProtectionAccess $dataProtection,
        private SessionAdministrationSafeguards $safeguards,
        private SessionLedger $sessions,
        private ExecutionTransaction $execution,
        private OperationRegistry $operations,
        private SessionAdministrationHistory $history,
        private SessionAdministrationEventCapture $eventCapture,
    ) {}

    /** @param Closure():string $work */
    public function authenticated(SessionAdministrationExecutionBinding $binding, SessionAdministrationIntent $intent, Closure $work): string
    {
        return $binding->authenticated($this->sessions, $intent, $work);
    }

    public function revoke(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        SessionAdministrationCommand $command,
        ?SessionAdministrationExecutionBinding $verified = null,
    ): SessionAdministrationResult {
        if ($actor->account->value === $command->account->value) {
            throw new InvalidArgumentException('Session administration unavailable.');
        }
        $operation = $this->operations->get($command->operation->value, $actor->kind);
        if ($operation->recordFamily !== 'session' || $operation->authoritySource !== 'central-evaluator') {
            throw new InvalidArgumentException('Session administration registration unavailable.');
        }

        $ids = array_map(static fn (SessionAdministrationTarget $target): CanonicalIdentifier => $target->session, $command->targets);
        $fingerprint = $command->fingerprint();
        $binding = hash('sha256', json_encode([$actor->account->value, $actor->context->value, $session->value], JSON_THROW_ON_ERROR));

        $result = DB::transaction(function () use ($actor, $session, $secret, $command, $ids, $fingerprint, $binding, $verified): ?SessionAdministrationResult {
            SecurityChangeFence::acquire();
            $this->authorization->sessionRecords($actor, $session, $secret, $command->operation->value, $command->account, $ids);
            $this->dataProtection->assertSessionWrite($actor, $session, $secret, $command->operation->value, $command->account, $ids);
            if ($verified !== null) {
                $verifiedAt = $verified->consume($this->sessions, $actor, $session, $secret, $command);
            } elseif (! $this->sessions->verifyOwningFactors($actor->account, $session, $secret, $command->freshProof)) {
                return null;
            } else {
                $verifiedAt = CarbonImmutable::now();
            }

            $attempt = $this->execution->execute(
                'security', $command->operation->value, $command->account->value, $command->requestKey,
                $fingerprint, $actor->account->value,
                function (string $attemptId) use ($actor, $session, $secret, $command, $ids, $fingerprint, $verifiedAt): ExecutionOutcome {
                    $attempt = CanonicalIdentifier::fromString($attemptId);
                    $this->authorization->sessionRecords($actor, $session, $secret, $command->operation->value, $command->account, $ids);
                    $this->dataProtection->assertSessionWrite($actor, $session, $secret, $command->operation->value, $command->account, $ids);
                    /** @var Collection<int, object{id: string, generation: int|string, state: string, idle_deadline: string, absolute_deadline: string, policy_absolute_deadline: ?string}> $rows */
                    $rows = DB::table('normal_sessions as session')
                        ->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
                        ->whereIn('session.id', array_map(static fn (CanonicalIdentifier $id): string => $id->value, $ids))
                        ->where('identity.user_id', $command->account->value)
                        ->orderBy('session.id')->lockForUpdate()
                        ->get(['session.id', 'session.generation', 'session.state', 'session.idle_deadline', 'session.absolute_deadline', 'session.policy_absolute_deadline']);
                    if ($rows->count() !== count($ids)) {
                        throw new InvalidArgumentException('Session administration unavailable.');
                    }

                    $evidence = $this->safeguards->verifyAndConsume(
                        $actor, $session, $secret, $command->operation, $command->account, $command->targets,
                        $command->confirmation, $command->preview, trim($command->reason), $fingerprint, $attempt,
                        $command->operation->conditionFacts($rows->count()),
                    );
                    if ($command->operation->bulk() && $evidence['riskConfirmation'] === null) {
                        throw new InvalidArgumentException('Session administration safeguards unavailable.');
                    }

                    $this->authorization->sessionRecords($actor, $session, $secret, $command->operation->value, $command->account, $ids);
                    /** @var Collection<int, object{id: string, generation: int|string, state: string, idle_deadline: string, absolute_deadline: string, policy_absolute_deadline: ?string}> $rows */
                    $rows = DB::table('normal_sessions as session')
                        ->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
                        ->whereIn('session.id', array_map(static fn (CanonicalIdentifier $id): string => $id->value, $ids))
                        ->where('identity.user_id', $command->account->value)
                        ->orderBy('session.id')->lockForUpdate()
                        ->get(['session.id', 'session.generation', 'session.state', 'session.idle_deadline', 'session.absolute_deadline', 'session.policy_absolute_deadline']);
                    if ($rows->count() !== count($ids)) {
                        throw new InvalidArgumentException('Session administration unavailable.');
                    }

                    $outcomes = [];
                    foreach ($command->targets as $target) {
                        $this->assertFresh($verifiedAt);
                        $outcomes[] = $this->sessions->revokeAdministrativeTarget($command->account, $target, trim($command->reason));
                    }

                    $this->assertFresh($verifiedAt);
                    $this->authorization->sessionRecords($actor, $session, $secret, $command->operation->value, $command->account, $ids);
                    $this->dataProtection->assertSessionWrite($actor, $session, $secret, $command->operation->value, $command->account, $ids);
                    $this->safeguards->validateOutcomes($actor, $command->account, $command->operation, $attempt, $evidence,
                        array_map(static fn (array $outcome): array => [
                            'session' => $outcome['session']->value,
                            'outcome' => $outcome['outcome'],
                            'expected_generation' => $outcome['expected_generation'],
                            'actual_generation' => $outcome['actual_generation'],
                        ], $outcomes),
                        trim($command->reason));
                    $this->history->record($command->account, $command->operation, $attempt,
                        array_map(static fn (array $outcome): array => [
                            'session' => $outcome['session']->value,
                            'outcome' => $outcome['outcome'],
                            'expected_generation' => $outcome['expected_generation'],
                            'actual_generation' => $outcome['actual_generation'],
                        ], $outcomes), trim($command->reason));
                    $this->eventCapture->record($attempt, $command->account, $command->operation,
                        array_map(static fn (array $outcome): array => [
                            'session' => $outcome['session']->value,
                            'outcome' => $outcome['outcome'],
                            'expected_generation' => $outcome['expected_generation'],
                            'actual_generation' => $outcome['actual_generation'],
                        ], $outcomes));

                    return new ExecutionOutcome($attemptId, [
                        'account' => $command->account->value,
                        'reason' => trim($command->reason),
                        'proof' => $evidence['proof']->value,
                        'approval' => $evidence['approval']?->value,
                        'subscription_entitlement_applicability' => $command->operation->subscriptionEntitlement()->value,
                        'risk_confirmation' => $evidence['riskConfirmation']?->value,
                        'targets' => array_map(static fn (array $outcome): array => [
                            'session' => $outcome['session']->value,
                            'outcome' => $outcome['outcome'],
                            'expected_generation' => $outcome['expected_generation'],
                            'actual_generation' => $outcome['actual_generation'],
                        ], $outcomes),
                    ]);
                },
                $binding,
            );
            $audits = DB::table('mandatory_audit')->where('attempt_id', $attempt)->where('owner', 'security')
                ->where('event', $command->operation->value)->where('actor_key', $actor->account->value)
                ->where('context_key', $command->account->value)->get(['facts']);
            if ($audits->count() !== 1) {
                throw new InvalidArgumentException('Session administration outcome unavailable.');
            }
            $audit = $audits->first();
            if ($audit === null) {
                throw new InvalidArgumentException('Session administration outcome unavailable.');
            }
            $outcome = $audit->facts;
            $decoded = is_string($outcome) ? json_decode($outcome, true) : null;
            if (! is_array($decoded) || ! isset($decoded['targets']) || ! is_array($decoded['targets'])) {
                throw new InvalidArgumentException('Session administration outcome unavailable.');
            }

            /** @var list<array{session: CanonicalIdentifier, outcome: string, expectedGeneration: int, actualGeneration: int}> $outcomes */
            $outcomes = [];
            foreach ($decoded['targets'] as $target) {
                if (! is_array($target) || ! is_string($target['session'] ?? null) || ! is_string($target['outcome'] ?? null)
                    || ! is_int($target['expected_generation'] ?? null) || ! is_int($target['actual_generation'] ?? null)) {
                    throw new InvalidArgumentException('Session administration outcome unavailable.');
                }
                $outcomes[] = [
                    'session' => CanonicalIdentifier::fromString($target['session']),
                    'outcome' => $target['outcome'],
                    'expectedGeneration' => $target['expected_generation'],
                    'actualGeneration' => $target['actual_generation'],
                ];
            }

            $this->assertFresh($verifiedAt);

            return new SessionAdministrationResult(CanonicalIdentifier::fromString($attempt), $outcomes);
        }, 3);

        return $result ?? throw new InvalidArgumentException('Session administration proof rejected.');
    }

    private function assertFresh(CarbonImmutable $verifiedAt): void
    {
        $now = CarbonImmutable::now();
        if ($now->lt($verifiedAt) || $now->gt($verifiedAt->addMinutes(5))) {
            throw new InvalidArgumentException('Session administration proof rejected.');
        }
    }
}
