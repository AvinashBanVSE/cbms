<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

final readonly class CommercialSettlementObligationStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function register(
        CommercialSettlementObligationDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        $this->requireReason($reason);

        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $this->lock($definition->contextReference.':'.$definition->obligationReference);
            $existing = DB::table('commercial_settlement_obligations')
                ->where('context_reference', $definition->contextReference)
                ->where('obligation_reference', $definition->obligationReference)->first();
            if ($existing !== null) {
                if ($this->stringValue($this->rowValue($existing, 'beneficiary_reference'), 'Settlement beneficiary')
                        !== $definition->beneficiaryReference
                    || $this->integerValue($this->rowValue($existing, 'amount_minor')) !== $definition->amountMinor
                    || $this->stringValue($this->rowValue($existing, 'currency'), 'Settlement currency')
                        !== $definition->currency) {
                    throw new InvalidArgumentException('Commercial settlement obligation conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue($this->rowValue($existing, 'id'),
                    'Settlement obligation identity'));
            }
            $id = CanonicalIdentifier::generate();
            $snapshot = [
                'obligation_id' => $id->value,
                'context_reference' => $definition->contextReference,
                'obligation_reference' => $definition->obligationReference,
                'beneficiary_reference' => $definition->beneficiaryReference,
                'amount_minor' => $definition->amountMinor,
                'currency' => $definition->currency,
            ];
            $this->authority->verify('commercial_settlement_obligations.register', $actor, [], $snapshot, $reason);
            DB::table('commercial_settlement_obligations')->insert([
                'id' => $id->value,
                'context_reference' => $definition->contextReference,
                'obligation_reference' => $definition->obligationReference,
                'beneficiary_reference' => $definition->beneficiaryReference,
                'amount_minor' => $definition->amountMinor,
                'currency' => $definition->currency,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'snapshot' => $this->encode($snapshot),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    /** @return array<string,mixed> */
    public function snapshot(CanonicalIdentifier $obligation): array
    {
        $row = DB::table('commercial_settlement_obligations')->where('id', $obligation->value)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Commercial settlement obligation is unavailable.');
        }

        return [
            'obligation_id' => $this->stringValue($this->rowValue($row, 'id'), 'Settlement obligation identity'),
            'context_reference' => $this->stringValue($this->rowValue($row, 'context_reference'), 'Settlement context'),
            'obligation_reference' => $this->stringValue($this->rowValue($row, 'obligation_reference'),
                'Settlement obligation'),
            'beneficiary_reference' => $this->stringValue($this->rowValue($row, 'beneficiary_reference'),
                'Settlement beneficiary'),
            'amount_minor' => $this->integerValue($this->rowValue($row, 'amount_minor')),
            'currency' => $this->stringValue($this->rowValue($row, 'currency'), 'Settlement currency'),
        ];
    }

    private function lock(string $key): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['commercial-settlement:'.$key]);
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason) === 1) {
            throw new InvalidArgumentException('Commercial settlement reason is unavailable.');
        }
    }

    /** @param array<string,mixed> $value */
    private function encode(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial settlement snapshot is unavailable.', previous: $exception);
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
