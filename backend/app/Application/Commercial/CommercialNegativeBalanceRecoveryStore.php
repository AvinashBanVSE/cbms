<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists a governed recovery instruction without executing external recovery. */
final readonly class CommercialNegativeBalanceRecoveryStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function record(
        CommercialNegativeBalanceRecoveryDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireReason($reason);

        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $this->lock($definition->contextReference.':'.$definition->recoveryReference);

            $journal = DB::table('commercial_ledger_journals')
                ->where('id', $definition->sourceJournal->value)->lockForUpdate()->first();
            if ($journal === null
                || $this->stringValue($this->rowValue($journal, 'context_reference'), 'Commercial journal context')
                    !== $definition->contextReference
                || $this->stringValue($this->rowValue($journal, 'state'), 'Commercial journal state') !== 'posted') {
                throw new InvalidArgumentException('Commercial recovery source journal is unavailable.');
            }
            if (! DB::table('commercial_ledger_accounts')
                ->where('context_reference', $definition->contextReference)
                ->where('stable_reference', $definition->accountReference)->exists()) {
                throw new InvalidArgumentException('Commercial recovery account is unavailable.');
            }

            $existing = DB::table('commercial_negative_balance_recoveries')
                ->where('context_reference', $definition->contextReference)
                ->where('recovery_reference', $definition->recoveryReference)->first();
            if ($existing !== null) {
                if (! $this->matches($existing, $definition)) {
                    throw new InvalidArgumentException('Commercial recovery reference conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($existing, 'id'),
                    'Commercial recovery identity'));
            }

            $duplicate = DB::table('commercial_negative_balance_recoveries')
                ->where('context_reference', $definition->contextReference)
                ->where('source_journal_id', $definition->sourceJournal->value)
                ->where('account_reference', $definition->accountReference)->exists();
            if ($duplicate) {
                throw new InvalidArgumentException('Commercial recovery source journal is already recorded.');
            }

            $id = CanonicalIdentifier::generate();
            $snapshot = $definition->toArray();
            $snapshot['recovery_id'] = $id->value;
            $this->authority->verify('commercial_negative_balance_recoveries.record', $actor, [], $snapshot, $reason);
            DB::table('commercial_negative_balance_recoveries')->insert([
                'id' => $id->value,
                'context_reference' => $definition->contextReference,
                'recovery_reference' => $definition->recoveryReference,
                'source_journal_id' => $definition->sourceJournal->value,
                'account_reference' => $definition->accountReference,
                'amount_minor' => $definition->amountMinor,
                'currency' => $definition->currency,
                'mode' => $definition->mode->value,
                'snapshot' => $this->encode($snapshot),
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'created_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    /** @return array<string,mixed> */
    public function snapshot(CanonicalIdentifier $recovery): array
    {
        $row = DB::table('commercial_negative_balance_recoveries')->where('id', $recovery->value)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Commercial recovery is unavailable.');
        }
        $snapshot = $this->rowValue($row, 'snapshot');
        if (! is_string($snapshot)) {
            throw new InvalidArgumentException('Commercial recovery snapshot is unavailable.');
        }

        try {
            $decoded = json_decode($snapshot, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial recovery snapshot is unavailable.', previous: $exception);
        }
        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Commercial recovery snapshot is unavailable.');
        }

        $result = [];
        foreach ($decoded as $key => $value) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Commercial recovery snapshot is unavailable.');
            }
            $result[$key] = $value;
        }

        return $result;
    }

    private function matches(object $row, CommercialNegativeBalanceRecoveryDefinition $definition): bool
    {
        return $this->stringValue($this->rowValue($row, 'source_journal_id'), 'Commercial recovery journal')
                === $definition->sourceJournal->value
            && $this->stringValue($this->rowValue($row, 'account_reference'), 'Commercial recovery account')
                === $definition->accountReference
            && $this->integerValue($this->rowValue($row, 'amount_minor')) === $definition->amountMinor
            && $this->stringValue($this->rowValue($row, 'currency'), 'Commercial recovery currency')
                === $definition->currency
            && $this->stringValue($this->rowValue($row, 'mode'), 'Commercial recovery mode')
                === $definition->mode->value;
    }

    private function lock(string $key): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['commercial-recovery:'.$key]);
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason) === 1) {
            throw new InvalidArgumentException('Commercial recovery reason is unavailable.');
        }
    }

    /** @param array<string,mixed> $value */
    private function encode(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial recovery snapshot is unavailable.', previous: $exception);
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
