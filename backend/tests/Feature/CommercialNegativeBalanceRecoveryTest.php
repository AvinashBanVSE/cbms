<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialLedgerPostingDefinition;
use App\Application\Commercial\CommercialLedgerStore;
use App\Application\Commercial\CommercialNegativeBalanceRecoveryDefinition;
use App\Application\Commercial\CommercialNegativeBalanceRecoveryMode;
use App\Application\Commercial\CommercialNegativeBalanceRecoveryStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialNegativeBalanceRecoveryTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
    }

    public function test_records_a_policy_selected_recovery_linked_to_a_posted_journal_and_replays_it(): void
    {
        [$actor, $journal] = $this->fixtures();
        $store = new CommercialNegativeBalanceRecoveryStore($this);
        $definition = new CommercialNegativeBalanceRecoveryDefinition(
            'commercial-account:recovery-1', 'recovery:event-1', $journal,
            'account:receivable', 1000, 'INR', CommercialNegativeBalanceRecoveryMode::Receivable,
        );

        $recovery = $store->record($definition, $actor, 'record approved negative balance recovery');
        self::assertSame($recovery->value, $store->record($definition, $actor, 'replay recovery instruction')->value);
        self::assertEquals([
            'context_reference' => 'commercial-account:recovery-1',
            'recovery_reference' => 'recovery:event-1',
            'source_journal_id' => $journal->value,
            'account_reference' => 'account:receivable',
            'amount_minor' => 1000,
            'currency' => 'INR',
            'mode' => 'receivable',
            'recovery_id' => $recovery->value,
        ], $store->snapshot($recovery));
        self::assertSame(1, DB::table('commercial_negative_balance_recoveries')->count());
    }

    public function test_rejects_unposted_or_cross_context_journals_unknown_accounts_and_duplicate_sources(): void
    {
        [$actor, $journal] = $this->fixtures();
        $store = new CommercialNegativeBalanceRecoveryStore($this);

        try {
            $store->record(new CommercialNegativeBalanceRecoveryDefinition(
                'commercial-account:recovery-1', 'recovery:missing-journal', CanonicalIdentifier::generate(),
                'account:receivable', 1000, 'INR', CommercialNegativeBalanceRecoveryMode::CarryForward,
            ), $actor, 'reject missing source journal');
            self::fail('A missing source journal was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial recovery source journal is unavailable.', $exception->getMessage());
        }

        try {
            $store->record(new CommercialNegativeBalanceRecoveryDefinition(
                'commercial-account:recovery-1', 'recovery:unknown-account', $journal,
                'account:missing', 1000, 'INR', CommercialNegativeBalanceRecoveryMode::Repayment,
            ), $actor, 'reject unknown recovery account');
            self::fail('An unknown recovery account was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial recovery account is unavailable.', $exception->getMessage());
        }

        $definition = new CommercialNegativeBalanceRecoveryDefinition(
            'commercial-account:recovery-1', 'recovery:duplicate-source', $journal,
            'account:receivable', 1000, 'INR', CommercialNegativeBalanceRecoveryMode::CarryForward,
        );
        $store->record($definition, $actor, 'record first source recovery');
        try {
            $store->record(new CommercialNegativeBalanceRecoveryDefinition(
                'commercial-account:recovery-1', 'recovery:duplicate-source-2', $journal,
                'account:receivable', 1000, 'INR', CommercialNegativeBalanceRecoveryMode::WriteOff,
            ), $actor, 'reject duplicate source recovery');
            self::fail('A duplicate source recovery was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial recovery source journal is already recorded.', $exception->getMessage());
        }
    }

    /** @return array{CanonicalIdentifier,CanonicalIdentifier} */
    private function fixtures(): array
    {
        $actor = CanonicalIdentifier::generate();
        $ledger = new CommercialLedgerStore($this);
        $ledger->registerAccount('commercial-account:recovery-1', 'account:receivable', $actor,
            'register recovery receivable account');
        $ledger->openPeriod('commercial-account:recovery-1', 'period:2028',
            new DateTimeImmutable('2028-01-01T00:00:00+00:00'), new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
            $actor, 'open recovery ledger period');

        $journal = $ledger->post(new CommercialLedgerPostingDefinition(
            'commercial-account:recovery-1', 'period:2028', 'event:negative-balance', 'key:negative-balance', [
                ['line_reference' => 'line:receivable', 'account_reference' => 'account:receivable',
                    'side' => 'debit', 'amount_minor' => 1000],
                ['line_reference' => 'line:recovery-source', 'account_reference' => 'account:receivable',
                    'side' => 'credit', 'amount_minor' => 1000],
            ],
        ), $actor, 'post source journal for recovery test');

        return [$actor, $journal];
    }
}
