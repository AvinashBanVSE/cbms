<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Business payload only. Password/MFA, confirmation, preview and request keys are independent execution evidence. */
final readonly class SessionAdministrationIntent
{
    /** @var non-empty-list<SessionAdministrationTarget> */
    public array $targets;

    public string $reason;

    /** @param list<SessionAdministrationTarget> $targets */
    public function __construct(public SessionAdministrationOperation $operation, public CanonicalIdentifier $account,
        array $targets, string $reason)
    {
        $operation->conditionFacts(count($targets));
        $ids = array_map(static fn (SessionAdministrationTarget $target): string => $target->session->value, $targets);
        if (count($ids) !== count(array_unique($ids)) || trim($reason) === '' || strlen($reason) > 150
            || preg_match('//u', $reason) !== 1) {
            throw new InvalidArgumentException('Invalid session administration intent.');
        }
        usort($targets, static fn (SessionAdministrationTarget $left, SessionAdministrationTarget $right): int => strcmp($left->session->value, $right->session->value));
        /** @var non-empty-list<SessionAdministrationTarget> $targets */
        $this->targets = $targets;
        $this->reason = trim($reason);
    }

    public function activeUntil(SessionLedger $sessions): CarbonImmutable
    {
        $expected = [];
        foreach ($this->targets as $target) {
            $expected[$target->session->value] = $target->generation;
        }
        /** @var list<object{id:string,generation:int|string,state:string,idle_deadline:string,absolute_deadline:string,policy_absolute_deadline:?string,authenticated_at:string,last_activity_at:string}> $rows */
        $rows = DB::table('normal_sessions as session')
            ->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
            ->where('identity.user_id', $this->account->value)->whereIn('session.id', array_keys($expected))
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
            $deadline = $sessions->administrativeEffectiveDeadline($this->account, $row);
            if ((int) $row->generation !== $expected[$row->id] || $row->state !== 'Active' || $now->greaterThanOrEqualTo($deadline)) {
                throw new InvalidArgumentException('Session administration selection unavailable.');
            }
            $effectiveExpiry = $effectiveExpiry === null || $deadline->lessThan($effectiveExpiry) ? $deadline : $effectiveExpiry;
        }

        return $effectiveExpiry;
    }

    /** @param array<string,mixed> $payload */
    public static function fromPayload(SessionAdministrationOperation $operation, array $payload): self
    {
        $keys = array_keys($payload);
        sort($keys, SORT_STRING);
        if ($keys !== ['account', 'reason', 'targets'] || ! is_string($payload['account']) || ! is_string($payload['reason'])
            || ! is_array($payload['targets']) || ! array_is_list($payload['targets'])) {
            throw new InvalidArgumentException('Invalid session administration payload.');
        }
        $targets = [];
        foreach ($payload['targets'] as $target) {
            if (! is_array($target)) {
                throw new InvalidArgumentException('Invalid session administration payload.');
            }
            $targetKeys = array_keys($target);
            sort($targetKeys, SORT_STRING);
            if ($targetKeys !== ['generation', 'session'] || ! is_string($target['session']) || ! is_int($target['generation'])) {
                throw new InvalidArgumentException('Invalid session administration payload.');
            }
            $targets[] = new SessionAdministrationTarget(CanonicalIdentifier::fromString($target['session']), $target['generation']);
        }

        return new self($operation, CanonicalIdentifier::fromString($payload['account']), $targets, $payload['reason']);
    }

    /** @return array{account: string, targets: non-empty-list<array{session: string, generation: int}>, reason: string} */
    public function payload(): array
    {
        return ['account' => $this->account->value, 'targets' => array_map(static fn (SessionAdministrationTarget $target): array => [
            'session' => $target->session->value, 'generation' => $target->generation,
        ], $this->targets), 'reason' => $this->reason];
    }

    /** Stable revocation effect identity; a changed reason does not create a different effect on the same generations. */
    public function effectFingerprint(): string
    {
        $payload = $this->payload();

        return hash('sha256', json_encode(['session-revocation', $payload['account'], $payload['targets']], JSON_THROW_ON_ERROR));
    }

    /**
     * Each exact Session generation is one effect, independent of selection, actor, reason and single/bulk operation.
     *
     * @return non-empty-list<string>
     */
    public function effectKeys(): array
    {
        return array_map(fn (SessionAdministrationTarget $target): string => hash('sha256',
            json_encode(['session-revocation', $this->account->value, $target->session->value, $target->generation], JSON_THROW_ON_ERROR)), $this->targets);
    }

    public function overlaps(self $other): bool
    {
        return array_intersect($this->effectKeys(), $other->effectKeys()) !== [];
    }

    /**
     * Exact immutable request evidence still includes the reason, independently of the effect identity.
     *
     * @param  array<string,mixed>  $payload
     */
    public function assertPayloadMatches(array $payload): void
    {
        if (self::fromPayload($this->operation, $payload)->payload() !== $this->payload()) {
            throw new InvalidArgumentException('Session administration payload changed.');
        }
    }
}
