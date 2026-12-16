<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalPolicyResolver;
use App\Application\Approval\ApprovalPolicyStore;
use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\CentralAuthorization;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Database-bound proof, explicit confirmation and applicable Approval for exact Session revocation.
 *
 * @phpstan-type ConfirmationRow object{id:string,confirmation_id:string,actor_id:string,actor_session_id:string,account_id:string,operation:string,frozen_payload:string,payload_hash:string,session_binding_hash:string,expires_at:string,confirmed_at:?string,consumed_by_attempt:?string,proof_id:?string}
 */
final readonly class DatabaseSessionAdministrationSafeguards implements SessionAdministrationSafeguards
{
    private const MAX_BULK_TARGETS = 16;

    public function __construct(
        private CentralAuthorization $authorization,
        private DataProtectionAccess $protection,
        private SessionAdministrationApprovalContext $contexts,
        private ApprovalPolicyResolver $policies,
        private ?SessionLedger $sessions = null,
        private AuthorityScope $scopes = new AuthorityScope,
    ) {}

    public function prepare(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationIntent $intent): SessionAdministrationPreparedConfirmation
    {
        return DB::transaction(function () use ($actor, $session, $secret, $intent): SessionAdministrationPreparedConfirmation {
            SecurityChangeFence::acquire();
            $this->assertBounded($intent->operation, count($intent->targets));
            $selection = $this->selection($intent->targets);
            $this->authorization->sessionRecords($actor, $session, $secret, $intent->operation->value, $intent->account, $selection);
            $this->protection->assertSessionWrite($actor, $session, $secret, $intent->operation->value, $intent->account, $selection);
            $this->contexts->current($actor->account, $this->scopes->resolve($actor->context), $intent->operation, $intent->account, $intent->targets);
            $effectiveExpiry = $this->assertActiveSelection($intent);
            $binding = $this->sessionBinding($actor, $session);
            $id = CanonicalIdentifier::generate();
            $confirmation = CanonicalIdentifier::generate();
            $now = CarbonImmutable::now();
            $expiresAt = $now->addMinutes(5)->lessThan($effectiveExpiry) ? $now->addMinutes(5) : $effectiveExpiry;
            if (! $expiresAt->greaterThan($now)) {
                throw new InvalidArgumentException('Session administration selection unavailable.');
            }
            DB::table('session_administration_confirmations')->insert([
                'id' => $id->value, 'confirmation_id' => $confirmation->value, 'actor_id' => $actor->account->value,
                'actor_session_id' => $session->value, 'account_id' => $intent->account->value,
                'operation' => $intent->operation->value,
                'frozen_payload' => json_encode($intent->payload(), JSON_THROW_ON_ERROR),
                'payload_hash' => $this->payloadHash($intent), 'session_binding_hash' => $binding,
                'prepared_at' => $now, 'expires_at' => $expiresAt,
            ]);

            return new SessionAdministrationPreparedConfirmation($confirmation, $intent->operation->bulk() ? $id : null);
        }, 3);
    }

    public function confirm(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        CanonicalIdentifier $confirmation, bool $acknowledged): void
    {
        if (! $acknowledged) {
            throw new InvalidArgumentException('Session administration confirmation rejected.');
        }
        DB::transaction(function () use ($actor, $session, $secret, $confirmation): void {
            SecurityChangeFence::acquire();
            /** @var ConfirmationRow|null $row */
            $row = DB::table('session_administration_confirmations')->where('confirmation_id', $confirmation->value)->lockForUpdate()->first();
            if ($row === null) {
                throw new InvalidArgumentException('Session administration confirmation unavailable.');
            }
            $operation = SessionAdministrationOperation::from($row->operation);
            /** @var array<string,mixed> $payload */
            $payload = json_decode($row->frozen_payload, true, flags: JSON_THROW_ON_ERROR);
            $intent = SessionAdministrationIntent::fromPayload($operation, $payload);
            $this->assertPrepared($row, $actor, $session, $intent, $confirmation, $operation->bulk()
                ? CanonicalIdentifier::fromString($row->id) : null);
            if ($row->confirmed_at !== null) {
                throw new InvalidArgumentException('Session administration confirmation already recorded.');
            }
            $selection = $this->selection($intent->targets);
            $this->authorization->sessionRecords($actor, $session, $secret, $operation->value, $intent->account, $selection);
            $this->protection->assertSessionWrite($actor, $session, $secret, $operation->value, $intent->account, $selection);
            $this->contexts->current($actor->account, $this->scopes->resolve($actor->context), $operation, $intent->account, $intent->targets);
            $this->assertActiveSelection($intent);
            DB::table('session_administration_confirmations')->where('id', $row->id)->update(['confirmed_at' => now()]);
        }, 3);
    }

    public function verifyAndConsume(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationOperation $operation, CanonicalIdentifier $account, array $targets,
        CanonicalIdentifier $confirmation, ?CanonicalIdentifier $preview, string $reason,
        string $fingerprint, CanonicalIdentifier $attempt, array $conditionFacts): array
    {
        SecurityChangeFence::assertHeld();
        $intent = new SessionAdministrationIntent($operation, $account, $targets, $reason);
        $this->assertBounded($operation, count($intent->targets));
        if ($conditionFacts !== $operation->conditionFacts(count($intent->targets))) {
            throw new InvalidArgumentException('Session administration facts changed.');
        }
        $current = $this->contexts->current($actor->account, $this->scopes->resolve($actor->context),
            $operation, $account, $intent->targets);
        $inner = DB::table('execution_attempts')->where('id', $attempt->value)->where('owner', 'security')
            ->where('operation', $operation->value)->where('context_key', $account->value)->where('fingerprint', $fingerprint)
            ->where('status', 'pending')->first(['request_key']);
        if ($inner === null || ! is_string($inner->request_key) || ! str_starts_with($inner->request_key, 'approval:')) {
            throw new InvalidArgumentException('Session administration Approval envelope unavailable.');
        }
        $outerId = substr($inner->request_key, strlen('approval:'));
        CanonicalIdentifier::fromString($outerId);
        $outer = DB::table('execution_attempts')->where('id', $outerId)->where('owner', 'Approval')
            ->where('operation', $operation->value)->where('context_key', $current->businessContext)
            ->where('status', 'pending')->first(['request_key']);
        if ($outer === null || ! is_string($outer->request_key)) {
            throw new InvalidArgumentException('Session administration Approval envelope unavailable.');
        }
        ApprovalPolicyStore::lockApplicability($current->accountContext, $current->businessContext, $operation->value);
        $resolution = $this->policies->resolve($current, (new ApprovalPolicyStore)->currentForContext($current), $operation->conditionParameters());
        $request = DB::table('approval_requests')->where('operation', $operation->value)
            ->where('request_key', $outer->request_key)->lockForUpdate()->first();
        $approval = null;
        if ($resolution->required && ! $current->protectedOwner) {
            if ($request === null || $request->state !== 'approved' || $request->requester_reference !== $actor->account->value
                || $request->target_reference !== $account->value || $request->business_context !== $current->businessContext
                || $request->account_context !== $current->accountContext || $request->execution_control !== 'ready'
                || ! is_string($request->id) || ! is_string($request->frozen_payload)
                || ! is_string($request->valid_from) || ! is_string($request->valid_until)
                || CarbonImmutable::now()->lessThan(CarbonImmutable::parse($request->valid_from))
                || CarbonImmutable::now()->greaterThanOrEqualTo(CarbonImmutable::parse($request->valid_until))) {
                throw new InvalidArgumentException('Session administration Approval unavailable.');
            }
            /** @var array<string,mixed> $frozen */
            $frozen = json_decode($request->frozen_payload, true, flags: JSON_THROW_ON_ERROR);
            $intent->assertPayloadMatches($frozen);
            if (! DB::table('approval_request_stages')->where('request_id', $request->id)->exists()
                || DB::table('approval_request_stages')->where('request_id', $request->id)->where('status', '!=', 'approved')->exists()) {
                throw new InvalidArgumentException('Session administration Approval unavailable.');
            }
            $approval = CanonicalIdentifier::fromString($request->id);
        } elseif ($request !== null) {
            throw new InvalidArgumentException('Session administration Approval mode changed.');
        }
        /** @var ConfirmationRow|null $row */
        $row = DB::table('session_administration_confirmations')->where('confirmation_id', $confirmation->value)->lockForUpdate()->first();
        $row = $this->assertPrepared($row, $actor, $session, $intent, $confirmation, $preview);
        if ($row->confirmed_at === null) {
            throw new InvalidArgumentException('Session administration confirmation missing.');
        }
        $proof = CanonicalIdentifier::generate();
        DB::table('session_administration_confirmations')->where('id', $row->id)->update([
            'consumed_by_attempt' => $attempt->value, 'proof_id' => $proof->value,
        ]);

        return ['proof' => $proof, 'approval' => $approval,
            'riskConfirmation' => $operation->bulk() ? $confirmation : null];
    }

    public function validateOutcomes(TrustedContext $actor, CanonicalIdentifier $account,
        SessionAdministrationOperation $operation, CanonicalIdentifier $attempt, array $evidence,
        array $outcomes, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        $row = DB::table('session_administration_confirmations')->where('consumed_by_attempt', $attempt->value)
            ->where('proof_id', $evidence['proof']->value)->where('actor_id', $actor->account->value)
            ->where('account_id', $account->value)->where('operation', $operation->value)
            ->where('expires_at', '>', CarbonImmutable::now())->first(['frozen_payload']);
        if ($row === null || ! is_string($row->frozen_payload)) {
            throw new InvalidArgumentException('Session administration proof unavailable.');
        }
        /** @var array<string,mixed> $payload */
        $payload = json_decode($row->frozen_payload, true, flags: JSON_THROW_ON_ERROR);
        $intent = SessionAdministrationIntent::fromPayload($operation, $payload);
        if ($intent->reason !== trim($reason) || count($intent->targets) !== count($outcomes)) {
            throw new InvalidArgumentException('Session administration outcomes changed.');
        }
        foreach ($intent->targets as $index => $target) {
            if ($outcomes[$index]['session'] !== $target->session->value
                || $outcomes[$index]['expected_generation'] !== $target->generation) {
                throw new InvalidArgumentException('Session administration outcomes changed.');
            }
        }
    }

    private function assertBounded(SessionAdministrationOperation $operation, int $count): void
    {
        $operation->conditionFacts($count);
        if ($operation->bulk() && $count > self::MAX_BULK_TARGETS) {
            throw new InvalidArgumentException('Session administration batch exceeds its registered bound.');
        }
    }

    /** @param non-empty-list<SessionAdministrationTarget> $targets
     * @return list<CanonicalIdentifier>
     */
    private function selection(array $targets): array
    {
        return array_map(static fn (SessionAdministrationTarget $target): CanonicalIdentifier => $target->session, $targets);
    }

    private function payloadHash(SessionAdministrationIntent $intent): string
    {
        return hash('sha256', json_encode($intent->payload(), JSON_THROW_ON_ERROR));
    }

    private function sessionBinding(TrustedContext $actor, CanonicalIdentifier $session): string
    {
        $row = DB::table('normal_sessions as session')
            ->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
            ->where('session.id', $session->value)->where('identity.user_id', $actor->account->value)
            ->where('session.state', 'Active')->sharedLock()->first([
                'session.client', 'session.host_key', 'session.host_generation', 'session.instance_key', 'session.instance_generation', 'session.generation',
            ]);
        if ($row === null) {
            throw new InvalidArgumentException('Session administration actor Session unavailable.');
        }

        return hash('sha256', json_encode([$row->client, $row->host_key, $row->host_generation,
            $row->instance_key, $row->instance_generation, $row->generation], JSON_THROW_ON_ERROR));
    }

    private function assertActiveSelection(SessionAdministrationIntent $intent): CarbonImmutable
    {
        $expected = [];
        foreach ($intent->targets as $target) {
            $expected[$target->session->value] = $target->generation;
        }
        /** @var list<object{id:string,generation:int|string,state:string,idle_deadline:string,absolute_deadline:string,policy_absolute_deadline:?string,authenticated_at:string,last_activity_at:string}> $rows */
        $rows = DB::table('normal_sessions as session')
            ->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
            ->where('identity.user_id', $intent->account->value)->whereIn('session.id', array_keys($expected))
            ->orderBy('session.id')->sharedLock()->get([
                'session.id', 'session.generation', 'session.state', 'session.idle_deadline',
                'session.absolute_deadline', 'session.policy_absolute_deadline', 'session.authenticated_at',
                'session.last_activity_at',
            ])->all();
        if (count($rows) !== count($expected)) {
            throw new InvalidArgumentException('Session administration selection unavailable.');
        }
        $now = CarbonImmutable::now();
        $effectiveExpiry = null;
        foreach ($rows as $row) {
            $deadline = ($this->sessions ?? app(SessionLedger::class))->administrativeEffectiveDeadline($intent->account, $row);
            if ((int) $row->generation !== $expected[$row->id] || $row->state !== 'Active' || $now->greaterThanOrEqualTo($deadline)) {
                throw new InvalidArgumentException('Session administration selection unavailable.');
            }
            $effectiveExpiry = $effectiveExpiry === null || $deadline->lessThan($effectiveExpiry) ? $deadline : $effectiveExpiry;
        }

        return $effectiveExpiry;
    }

    /** @param ConfirmationRow|null $row
     * @return ConfirmationRow
     */
    private function assertPrepared(?object $row, TrustedContext $actor, CanonicalIdentifier $session,
        SessionAdministrationIntent $intent, CanonicalIdentifier $confirmation, ?CanonicalIdentifier $preview): object
    {
        if ($row === null || $row->confirmation_id !== $confirmation->value || $row->actor_id !== $actor->account->value
            || $row->actor_session_id !== $session->value || $row->account_id !== $intent->account->value
            || $row->operation !== $intent->operation->value || $row->payload_hash !== $this->payloadHash($intent)
            || $row->session_binding_hash !== $this->sessionBinding($actor, $session)
            || ($intent->operation->bulk() ? $row->id !== $preview?->value : $preview !== null)
            || $row->consumed_by_attempt !== null || $row->proof_id !== null
            || CarbonImmutable::now()->greaterThanOrEqualTo(CarbonImmutable::parse($row->expires_at))) {
            throw new InvalidArgumentException('Session administration confirmation unavailable.');
        }

        return $row;
    }
}
