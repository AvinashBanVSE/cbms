<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists the independent Commercial Order / Scheduled Change lifecycle. */
final readonly class CommercialOrderStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function createDraft(CommercialOrderDefinition $definition, CanonicalIdentifier $actor,
        string $reason): CanonicalIdentifier
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $account = DB::table('commercial_accounts')->where('stable_reference', $definition->commercialAccountReference)
                ->first();
            if ($account === null || $this->stringValue($this->rowValue($account, 'provider_context_reference'),
                'Commercial order account context') !== $definition->contextReference) {
                throw new InvalidArgumentException('Commercial order account is unavailable.');
            }
            $this->lock('commercial-order:'.$definition->contextReference.':'.$definition->idempotencyKey);
            $existing = DB::table('commercial_orders')->where('context_reference', $definition->contextReference)
                ->where('idempotency_key', $definition->idempotencyKey)->first();
            if ($existing !== null) {
                if ($this->stringValue($this->rowValue($existing, 'commercial_account_reference'), 'Commercial order account')
                        !== $definition->commercialAccountReference
                    || $this->stringValue($this->rowValue($existing, 'subject_reference'), 'Commercial order subject')
                        !== $definition->subjectReference
                    || $this->stringValue($this->rowValue($existing, 'operation_reference'), 'Commercial order operation')
                        !== $definition->operationReference
                    || $this->stringValue($this->rowValue($existing, 'accepted_terms_fingerprint'), 'Commercial order terms')
                        !== $definition->termsFingerprint) {
                    throw new InvalidArgumentException('Commercial order idempotency key conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($existing, 'id'),
                    'Commercial order identity'));
            }
            $id = CanonicalIdentifier::generate();
            $snapshot = $this->snapshotFromDefinition($id->value, $definition, CommercialOrderState::Draft, 1);
            $this->authority->verify('commercial_orders.create', $actor, [], $snapshot, $reason);
            DB::table('commercial_orders')->insert([
                'id' => $id->value, 'context_reference' => $definition->contextReference,
                'commercial_account_reference' => $definition->commercialAccountReference,
                'subject_reference' => $definition->subjectReference, 'operation_reference' => $definition->operationReference,
                'accepted_terms' => $this->encode($definition->acceptedTerms),
                'accepted_terms_fingerprint' => $definition->termsFingerprint,
                'effective_at' => $definition->effectiveAt, 'expires_at' => $definition->expiresAt,
                'idempotency_key' => $definition->idempotencyKey, 'state' => CommercialOrderState::Draft->value,
                'revision' => 1, 'actor_reference' => $actor->value, 'reason' => $reason,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->history($id->value, 1, CommercialOrderState::Draft, $actor, $reason, $snapshot);

            return $id;
        }, 3);
    }

    public function submit(CanonicalIdentifier $order, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        return $this->transition($order, $expectedRevision, CommercialOrderState::Pending, $actor, $reason);
    }

    public function cancel(CanonicalIdentifier $order, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        return $this->transition($order, $expectedRevision, CommercialOrderState::Cancelled, $actor, $reason);
    }

    public function expire(CanonicalIdentifier $order, int $expectedRevision,
        CanonicalIdentifier $actor, string $reason): int
    {
        return DB::transaction(function () use ($order, $expectedRevision, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = $this->lockOrder($order, $expectedRevision);
            $expiresAt = $this->rowValue($row, 'expires_at');
            if ($this->stringValue($this->rowValue($row, 'state'), 'Commercial order state')
                !== CommercialOrderState::Pending->value || ! is_string($expiresAt)
                || CarbonImmutable::now()->lt(CarbonImmutable::parse($expiresAt))) {
                throw new InvalidArgumentException('Commercial order is not eligible for expiry.');
            }

            return $this->applyTransition($row, $expectedRevision, CommercialOrderState::Expired, $actor, $reason);
        }, 3);
    }

    public function fail(CanonicalIdentifier $order, int $expectedRevision,
        CommercialOrderFailureEvidence $evidence, CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($order, $expectedRevision, $evidence, $actor, $reason): int {
            SecurityChangeFence::acquire();
            $row = $this->lockOrder($order, $expectedRevision);
            if ($this->stringValue($this->rowValue($row, 'state'), 'Commercial order state')
                !== CommercialOrderState::Pending->value) {
                throw new InvalidArgumentException('Commercial order is not eligible to fail.');
            }
            $snapshot = ['order_id' => $this->stringValue($this->rowValue($row, 'id'), 'Commercial order identity'),
                'failure_reference' => $evidence->failureReference, 'state' => CommercialOrderState::Failed->value,
                'revision' => $expectedRevision + 1];

            return $this->applyTransition($row, $expectedRevision, CommercialOrderState::Failed, $actor, $reason,
                $evidence->failureReference, $snapshot);
        }, 3);
    }

    public function complete(CanonicalIdentifier $order, int $expectedRevision,
        CommercialOrderExecutionEvidence $evidence, CanonicalIdentifier $actor, string $reason): int
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($order, $expectedRevision, $evidence, $actor, $reason): int {
            SecurityChangeFence::acquire();
            $row = $this->lockOrder($order, $expectedRevision);
            if ($this->stringValue($this->rowValue($row, 'state'), 'Commercial order state')
                    !== CommercialOrderState::Pending->value
                || $this->stringValue($this->rowValue($row, 'operation_reference'), 'Commercial order operation')
                    !== $evidence->operationReference
                || $this->stringValue($this->rowValue($row, 'accepted_terms_fingerprint'), 'Commercial order terms')
                    !== $evidence->termsFingerprint) {
                throw new InvalidArgumentException('Commercial order execution evidence is unavailable.');
            }
            $snapshot = ['order_id' => $this->stringValue($this->rowValue($row, 'id'), 'Commercial order identity'),
                'operation_reference' => $evidence->operationReference, 'result_reference' => $evidence->resultReference,
                'state' => CommercialOrderState::Completed->value, 'revision' => $expectedRevision + 1];

            return $this->applyTransition($row, $expectedRevision, CommercialOrderState::Completed, $actor, $reason,
                $evidence->resultReference, $snapshot);
        }, 3);
    }

    /** @return array<string,mixed> */
    public function snapshot(CanonicalIdentifier $order): array
    {
        $row = DB::table('commercial_orders')->where('id', $order->value)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Commercial order is unavailable.');
        }

        return $this->snapshotFromRow($row);
    }

    private function transition(CanonicalIdentifier $order, int $expectedRevision,
        CommercialOrderState $target, CanonicalIdentifier $actor, string $reason): int
    {
        return DB::transaction(function () use ($order, $expectedRevision, $target, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = $this->lockOrder($order, $expectedRevision);
            $from = CommercialOrderState::from($this->stringValue($this->rowValue($row, 'state'), 'Commercial order state'));
            if (! (($from === CommercialOrderState::Draft && $target === CommercialOrderState::Pending)
                || ($from === CommercialOrderState::Pending && $target === CommercialOrderState::Cancelled))) {
                throw new InvalidArgumentException('Commercial order transition is unavailable.');
            }

            return $this->applyTransition($row, $expectedRevision, $target, $actor, $reason);
        }, 3);
    }

    /** @param array<string,mixed>|null $providedSnapshot */
    private function applyTransition(object $row, int $expectedRevision, CommercialOrderState $target,
        CanonicalIdentifier $actor, string $reason, ?string $terminalReference = null,
        ?array $providedSnapshot = null): int
    {
        $id = $this->stringValue($this->rowValue($row, 'id'), 'Commercial order identity');
        $next = $expectedRevision + 1;
        $snapshot = $providedSnapshot ?? ['order_id' => $id,
            'from_state' => $this->stringValue($this->rowValue($row, 'state'), 'Commercial order state'),
            'to_state' => $target->value, 'revision' => $next];
        $this->authority->verify('commercial_orders.transition', $actor,
            ['order_id' => $id, 'state' => $this->stringValue($this->rowValue($row, 'state'), 'Commercial order state'),
                'revision' => $expectedRevision], $snapshot, $reason);
        DB::table('commercial_orders')->where('id', $id)->update([
            'state' => $target->value, 'revision' => $next, 'terminal_evidence_reference' => $terminalReference,
            'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
        ]);
        $this->history($id, $next, $target, $actor, $reason, $snapshot);

        return $next;
    }

    private function lockOrder(CanonicalIdentifier $order, int $expectedRevision): object
    {
        $row = DB::table('commercial_orders')->where('id', $order->value)->lockForUpdate()->first();
        if ($row === null || $this->integerValue($this->rowValue($row, 'revision')) !== $expectedRevision) {
            throw new InvalidArgumentException('Commercial order is unavailable for transition.');
        }

        return $row;
    }

    /** @return array<string,mixed> */
    private function snapshotFromDefinition(string $id, CommercialOrderDefinition $definition,
        CommercialOrderState $state, int $revision): array
    {
        return ['order_id' => $id, 'context_reference' => $definition->contextReference,
            'commercial_account_reference' => $definition->commercialAccountReference,
            'subject_reference' => $definition->subjectReference, 'operation_reference' => $definition->operationReference,
            'accepted_terms_fingerprint' => $definition->termsFingerprint, 'effective_at' => $definition->effectiveAt?->format(DATE_ATOM),
            'expires_at' => $definition->expiresAt?->format(DATE_ATOM), 'state' => $state->value, 'revision' => $revision];
    }

    /** @return array<string,mixed> */
    private function snapshotFromRow(object $row): array
    {
        return ['order_id' => $this->stringValue($this->rowValue($row, 'id'), 'Commercial order identity'),
            'context_reference' => $this->stringValue($this->rowValue($row, 'context_reference'), 'Commercial order context'),
            'commercial_account_reference' => $this->stringValue($this->rowValue($row, 'commercial_account_reference'),
                'Commercial order account'), 'subject_reference' => $this->stringValue($this->rowValue($row, 'subject_reference'),
                    'Commercial order subject'), 'operation_reference' => $this->stringValue(
                        $this->rowValue($row, 'operation_reference'), 'Commercial order operation'),
            'accepted_terms_fingerprint' => $this->stringValue($this->rowValue($row, 'accepted_terms_fingerprint'),
                'Commercial order terms'), 'state' => $this->stringValue($this->rowValue($row, 'state'), 'Commercial order state'),
            'revision' => $this->integerValue($this->rowValue($row, 'revision'))];
    }

    /** @param array<string,mixed> $snapshot */
    private function history(string $id, int $revision, CommercialOrderState $state,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('commercial_order_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'order_id' => $id, 'revision' => $revision,
            'state' => $state->value, 'actor_reference' => $actor->value, 'reason' => $reason,
            'snapshot' => $this->encode($snapshot), 'recorded_at' => now(),
        ]);
    }

    /** @param array<string,mixed> $value */
    private function encode(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial order snapshot is unavailable.', previous: $exception);
        }
    }

    private function lock(string $key): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason) === 1) {
            throw new InvalidArgumentException('Commercial order reason is unavailable.');
        }
    }

    private function rowValue(object $row, string $field): mixed
    {
        return get_object_vars($row)[$field] ?? null;
    }

    private function stringValue(mixed $value, string $label): string
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException($label.' is unavailable.');
        }

        return $value;
    }

    private function integerValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return 0;
    }
}
