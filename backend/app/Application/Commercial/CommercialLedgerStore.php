<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/**
 * Persists the bounded commercial double-entry foundation. Source events,
 * financial calculation and external settlement remain separate contracts.
 */
final readonly class CommercialLedgerStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function registerAccount(
        string $contextReference,
        string $accountReference,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->reference($contextReference, 'Commercial ledger context');
        $this->reference($accountReference, 'Commercial ledger account');
        $this->requireReason($reason);

        return DB::transaction(function () use ($contextReference, $accountReference, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $this->lock('commercial-ledger-account:'.$accountReference);
            $existing = DB::table('commercial_ledger_accounts')->where('stable_reference', $accountReference)->first();
            if ($existing !== null) {
                if ($this->stringValue($this->rowValue($existing, 'context_reference'), 'Commercial ledger context')
                    !== $contextReference) {
                    throw new InvalidArgumentException('Commercial ledger account context conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($existing, 'id'),
                    'Commercial ledger account identity'));
            }
            $id = CanonicalIdentifier::generate();
            $after = ['account_id' => $id->value, 'context_reference' => $contextReference,
                'account_reference' => $accountReference];
            $this->authority->verify('commercial_ledger_accounts.register', $actor, [], $after, $reason);
            DB::table('commercial_ledger_accounts')->insert([
                'id' => $id->value, 'context_reference' => $contextReference,
                'stable_reference' => $accountReference, 'actor_reference' => $actor->value,
                'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    public function openPeriod(
        string $contextReference,
        string $periodReference,
        DateTimeImmutable $startsAt,
        DateTimeImmutable $endsAt,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->reference($contextReference, 'Commercial ledger context');
        $this->reference($periodReference, 'Commercial ledger period');
        $this->requireReason($reason);
        if ($endsAt <= $startsAt) {
            throw new InvalidArgumentException('Commercial ledger period interval is unavailable.');
        }

        return DB::transaction(function () use ($contextReference, $periodReference, $startsAt, $endsAt,
            $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $this->lock('commercial-ledger-period:'.$contextReference.':'.$periodReference);
            $existing = DB::table('commercial_ledger_periods')
                ->where('context_reference', $contextReference)->where('stable_reference', $periodReference)->first();
            if ($existing !== null) {
                if ($this->stringValue($this->rowValue($existing, 'state'), 'Commercial ledger period state') !== 'open'
                    || $this->stringValue($this->rowValue($existing, 'starts_at'), 'Commercial ledger period start')
                        !== $startsAt->format('Y-m-d H:i:s.uP')
                    || $this->stringValue($this->rowValue($existing, 'ends_at'), 'Commercial ledger period end')
                        !== $endsAt->format('Y-m-d H:i:s.uP')) {
                    throw new InvalidArgumentException('Commercial ledger period conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($existing, 'id'),
                    'Commercial ledger period identity'));
            }
            $overlap = DB::table('commercial_ledger_periods')->where('context_reference', $contextReference)
                ->where('state', 'open')->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)->exists();
            if ($overlap) {
                throw new InvalidArgumentException('Commercial ledger period overlaps an open period.');
            }
            $id = CanonicalIdentifier::generate();
            $after = ['period_id' => $id->value, 'context_reference' => $contextReference,
                'period_reference' => $periodReference, 'state' => 'open'];
            $this->authority->verify('commercial_ledger_periods.open', $actor, [], $after, $reason);
            DB::table('commercial_ledger_periods')->insert([
                'id' => $id->value, 'context_reference' => $contextReference,
                'stable_reference' => $periodReference, 'starts_at' => $startsAt,
                'ends_at' => $endsAt, 'state' => 'open', 'actor_reference' => $actor->value,
                'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->periodHistory($id->value, null, 'open', 'opened', $actor, $reason, [
                'period_id' => $id->value,
                'context_reference' => $contextReference,
                'period_reference' => $periodReference,
                'state' => 'open',
            ]);

            return $id;
        }, 3);
    }

    public function post(
        CommercialLedgerPostingDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireReason($reason);

        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $this->lock('commercial-ledger-posting:'.$definition->contextReference.':'.$definition->idempotencyKey);
            $period = DB::table('commercial_ledger_periods')->where('context_reference', $definition->contextReference)
                ->where('stable_reference', $definition->periodReference)->lockForUpdate()->first();
            if ($period === null || $this->stringValue($this->rowValue($period, 'state'), 'Commercial ledger period state')
                !== 'open') {
                throw new InvalidArgumentException('Commercial ledger period is unavailable for posting.');
            }
            foreach ($definition->entries as $entry) {
                $account = DB::table('commercial_ledger_accounts')
                    ->where('context_reference', $definition->contextReference)
                    ->where('stable_reference', $entry['account_reference'])->exists();
                if (! $account) {
                    throw new InvalidArgumentException('Commercial ledger account is unavailable for posting.');
                }
            }

            $existing = DB::table('commercial_ledger_journals')
                ->where('context_reference', $definition->contextReference)
                ->where('idempotency_key', $definition->idempotencyKey)->first();
            $snapshot = $this->encode($definition->toArray());
            if ($existing !== null) {
                $existingSnapshot = $this->decode($this->stringValue($this->rowValue($existing, 'snapshot'),
                    'Commercial ledger snapshot'));
                if ($this->canonical($existingSnapshot) !== $this->canonical($definition->toArray())) {
                    throw new InvalidArgumentException('Commercial ledger idempotency key conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($existing, 'id'),
                    'Commercial ledger journal identity'));
            }
            if (DB::table('commercial_ledger_journals')->where('context_reference', $definition->contextReference)
                ->where('source_event_reference', $definition->sourceEventReference)->exists()) {
                throw new InvalidArgumentException('Commercial ledger source event is already posted.');
            }
            $id = CanonicalIdentifier::generate();
            $after = ['journal_id' => $id->value, 'state' => 'posted', 'snapshot' => $definition->toArray()];
            $this->authority->verify('commercial_ledger_journals.post', $actor, [], $after, $reason);
            DB::table('commercial_ledger_journals')->insert([
                'id' => $id->value, 'context_reference' => $definition->contextReference,
                'period_reference' => $definition->periodReference,
                'source_event_reference' => $definition->sourceEventReference,
                'idempotency_key' => $definition->idempotencyKey, 'state' => 'posted',
                'journal_kind' => 'original', 'linked_journal_id' => null,
                'snapshot' => $snapshot, 'actor_reference' => $actor->value,
                'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($definition->entries as $entry) {
                DB::table('commercial_ledger_entries')->insert([
                    'id' => CanonicalIdentifier::generate()->value, 'journal_id' => $id->value,
                    'line_reference' => $entry['line_reference'], 'account_reference' => $entry['account_reference'],
                    'side' => $entry['side'], 'amount_minor' => $entry['amount_minor'], 'created_at' => now(),
                ]);
            }
            DB::table('commercial_ledger_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'journal_id' => $id->value,
                'action' => 'posted', 'actor_reference' => $actor->value, 'reason' => $reason,
                'snapshot' => $snapshot, 'recorded_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    public function postCorrection(
        CommercialLedgerCorrectionDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireReason($reason);

        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $posting = $definition->posting;
            $this->lock('commercial-ledger-posting:'.$posting->contextReference.':'.$posting->idempotencyKey);
            $original = DB::table('commercial_ledger_journals')->where('id', $definition->originalJournal->value)
                ->lockForUpdate()->first();
            if ($original === null
                || $this->stringValue($this->rowValue($original, 'context_reference'), 'Commercial ledger context')
                    !== $posting->contextReference
                || $this->stringValue($this->rowValue($original, 'state'), 'Commercial ledger journal state')
                    !== 'posted') {
                throw new InvalidArgumentException('Commercial ledger original journal is unavailable.');
            }
            $period = DB::table('commercial_ledger_periods')->where('context_reference', $posting->contextReference)
                ->where('stable_reference', $posting->periodReference)->lockForUpdate()->first();
            if ($period === null || $this->stringValue($this->rowValue($period, 'state'), 'Commercial ledger period state')
                !== 'open') {
                throw new InvalidArgumentException('Commercial ledger period is unavailable for correction.');
            }
            foreach ($posting->entries as $entry) {
                if (! DB::table('commercial_ledger_accounts')->where('context_reference', $posting->contextReference)
                    ->where('stable_reference', $entry['account_reference'])->exists()) {
                    throw new InvalidArgumentException('Commercial ledger account is unavailable for correction.');
                }
            }
            $snapshot = $this->encode($definition->toArray());
            $existing = DB::table('commercial_ledger_journals')
                ->where('context_reference', $posting->contextReference)
                ->where('idempotency_key', $posting->idempotencyKey)->first();
            if ($existing !== null) {
                if ($this->canonical($this->decode($this->stringValue($this->rowValue($existing, 'snapshot'),
                    'Commercial ledger correction snapshot'))) !== $this->canonical($definition->toArray())) {
                    throw new InvalidArgumentException('Commercial ledger correction idempotency key conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($existing, 'id'),
                    'Commercial ledger correction identity'));
            }
            if (DB::table('commercial_ledger_journals')->where('context_reference', $posting->contextReference)
                ->where('source_event_reference', $posting->sourceEventReference)->exists()) {
                throw new InvalidArgumentException('Commercial ledger correction source event is already posted.');
            }
            $id = CanonicalIdentifier::generate();
            $after = ['journal_id' => $id->value, 'journal_kind' => $definition->journalKind,
                'linked_journal_id' => $definition->originalJournal->value, 'state' => 'posted',
                'snapshot' => $definition->toArray()];
            $this->authority->verify('commercial_ledger_journals.post_correction', $actor, [], $after, $reason);
            DB::table('commercial_ledger_journals')->insert([
                'id' => $id->value, 'context_reference' => $posting->contextReference,
                'period_reference' => $posting->periodReference,
                'source_event_reference' => $posting->sourceEventReference,
                'idempotency_key' => $posting->idempotencyKey, 'state' => 'posted',
                'journal_kind' => $definition->journalKind, 'linked_journal_id' => $definition->originalJournal->value,
                'snapshot' => $snapshot, 'actor_reference' => $actor->value, 'reason' => $reason,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($posting->entries as $entry) {
                DB::table('commercial_ledger_entries')->insert([
                    'id' => CanonicalIdentifier::generate()->value, 'journal_id' => $id->value,
                    'line_reference' => $entry['line_reference'], 'account_reference' => $entry['account_reference'],
                    'side' => $entry['side'], 'amount_minor' => $entry['amount_minor'], 'created_at' => now(),
                ]);
            }
            DB::table('commercial_ledger_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'journal_id' => $id->value,
                'action' => 'posted', 'actor_reference' => $actor->value, 'reason' => $reason,
                'snapshot' => $snapshot, 'recorded_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    public function closePeriod(
        string $contextReference,
        string $periodReference,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->reference($contextReference, 'Commercial ledger context');
        $this->reference($periodReference, 'Commercial ledger period');
        $this->requireReason($reason);
        DB::transaction(function () use ($contextReference, $periodReference, $actor, $reason): void {
            SecurityChangeFence::acquire();
            $this->lock('commercial-ledger-period:'.$contextReference.':'.$periodReference);
            $period = DB::table('commercial_ledger_periods')
                ->where('context_reference', $contextReference)->where('stable_reference', $periodReference)
                ->lockForUpdate()->first();
            if ($period === null || $this->stringValue($this->rowValue($period, 'state'),
                'Commercial ledger period state') !== 'open') {
                throw new InvalidArgumentException('Commercial ledger period is unavailable for closing.');
            }
            $periodId = $this->stringValue($this->rowValue($period, 'id'), 'Commercial ledger period identity');
            $this->authority->verify('commercial_ledger_periods.close', $actor, [
                'period_id' => $periodId, 'state' => 'open',
            ], [
                'period_id' => $periodId, 'state' => 'closed',
            ], $reason);
            DB::table('commercial_ledger_periods')->where('id', $periodId)->update([
                'state' => 'closed', 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->periodHistory($periodId, 'open', 'closed', 'closed', $actor, $reason, [
                'period_id' => $periodId, 'state' => 'closed',
            ]);
        }, 3);
    }

    public function reopenPeriod(
        string $contextReference,
        string $periodReference,
        CanonicalIdentifier $actor,
        string $reason,
    ): void {
        $this->reference($contextReference, 'Commercial ledger context');
        $this->reference($periodReference, 'Commercial ledger period');
        $this->requireReason($reason);
        DB::transaction(function () use ($contextReference, $periodReference, $actor, $reason): void {
            SecurityChangeFence::acquire();
            $this->lock('commercial-ledger-period:'.$contextReference.':'.$periodReference);
            $period = DB::table('commercial_ledger_periods')
                ->where('context_reference', $contextReference)->where('stable_reference', $periodReference)
                ->lockForUpdate()->first();
            if ($period === null || $this->stringValue($this->rowValue($period, 'state'),
                'Commercial ledger period state') !== 'closed') {
                throw new InvalidArgumentException('Commercial ledger period is unavailable for reopening.');
            }
            $periodId = $this->stringValue($this->rowValue($period, 'id'), 'Commercial ledger period identity');
            $this->authority->verify('commercial_ledger_periods.reopen', $actor, [
                'period_id' => $periodId, 'state' => 'closed',
            ], [
                'period_id' => $periodId, 'state' => 'open',
            ], $reason);
            DB::table('commercial_ledger_periods')->where('id', $periodId)->update([
                'state' => 'open', 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);
            $this->periodHistory($periodId, 'closed', 'open', 'reopened', $actor, $reason, [
                'period_id' => $periodId, 'state' => 'open',
            ]);
        }, 3);
    }

    private function lock(string $key): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
    }

    /** @param array<string,mixed> $snapshot */
    private function periodHistory(string $periodId, ?string $fromState, string $toState, string $action,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('commercial_ledger_period_history')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'period_id' => $periodId,
            'from_state' => $fromState,
            'to_state' => $toState,
            'action' => $action,
            'actor_reference' => $actor->value,
            'reason' => $reason,
            'snapshot' => $this->encode($snapshot),
            'recorded_at' => now(),
        ]);
    }

    private function reference(string $value, string $label): void
    {
        if ($value === '' || trim($value) !== $value || mb_strlen($value) > 150
            || preg_match('/[\r\n\x00]/', $value) === 1
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason) === 1) {
            throw new InvalidArgumentException('Commercial ledger reason is unavailable.');
        }
    }

    /** @param array<string,mixed> $value */
    private function encode(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial ledger snapshot is unavailable.', previous: $exception);
        }
    }

    /** @return array<string,mixed> */
    private function decode(string $value): array
    {
        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial ledger snapshot is unavailable.', previous: $exception);
        }
        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException('Commercial ledger snapshot is unavailable.');
        }

        $result = [];
        foreach ($decoded as $key => $item) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Commercial ledger snapshot is unavailable.');
            }
            $result[$key] = $item;
        }

        return $result;
    }

    /** @param array<array-key,mixed> $value
     * @return array<array-key,mixed>
     */
    private function canonical(array $value): array
    {
        foreach ($value as &$item) {
            if (is_array($item) && ! array_is_list($item)) {
                $item = $this->canonical($item);
            } elseif (is_array($item)) {
                foreach ($item as &$listItem) {
                    if (is_array($listItem) && ! array_is_list($listItem)) {
                        $listItem = $this->canonical($listItem);
                    }
                }
                unset($listItem);
            }
        }
        unset($item);
        ksort($value);

        return $value;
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
}
