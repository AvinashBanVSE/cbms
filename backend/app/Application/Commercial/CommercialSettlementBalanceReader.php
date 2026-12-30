<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Derives settlement balances from obligations and authoritative payout states. */
final class CommercialSettlementBalanceReader
{
    public function read(string $contextReference, string $obligationReference): CommercialSettlementBalance
    {
        $this->reference($contextReference, 'Settlement balance context reference');
        $this->reference($obligationReference, 'Settlement balance obligation reference');
        $obligation = DB::table('commercial_settlement_obligations')
            ->where('context_reference', $contextReference)
            ->where('obligation_reference', $obligationReference)
            ->first();
        if ($obligation === null) {
            throw new InvalidArgumentException('Commercial settlement obligation is unavailable.');
        }
        $obligationId = $this->stringValue($obligation->id, 'Settlement obligation identity');
        $amount = $this->integerValue($obligation->amount_minor, 'Settlement obligation amount');
        $currency = $this->stringValue($obligation->currency, 'Settlement obligation currency');
        $reserved = $this->sum($obligationId, [CommercialPayoutState::Pending, CommercialPayoutState::Processing]);
        $settled = $this->sum($obligationId, [CommercialPayoutState::Successful]);
        if ($reserved > $amount || $settled > $amount || $reserved > $amount - $settled) {
            throw new InvalidArgumentException('Commercial settlement balance is inconsistent.');
        }

        return new CommercialSettlementBalance(
            $contextReference, $obligationReference, $amount, $reserved, $settled,
            $amount - $settled, $currency,
        );
    }

    /** @param list<CommercialPayoutState> $states */
    private function sum(string $obligationId, array $states): int
    {
        return $this->integerValue(DB::table('commercial_payout_allocations as allocations')
            ->join('commercial_payouts as payouts', 'payouts.id', '=', 'allocations.payout_id')
            ->where('allocations.obligation_id', $obligationId)
            ->whereIn('payouts.state', array_map(static fn (CommercialPayoutState $state): string => $state->value, $states))
            ->sum('allocations.amount_minor'), 'Settlement payout allocation');
    }

    private function reference(string $value, string $label): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $value) !== 1) {
            throw new InvalidArgumentException($label.' is unavailable.');
        }
    }

    private function stringValue(mixed $value, string $label): string
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException($label.' is unavailable.');
        }

        return $value;
    }

    private function integerValue(mixed $value, string $label): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        throw new InvalidArgumentException($label.' is unavailable.');
    }
}
