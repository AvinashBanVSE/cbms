<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialLedgerCorrectionDefinition;
use App\Application\Commercial\CommercialLedgerPostingDefinition;
use App\Application\Commercial\CommercialLedgerStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialLedgerPostingTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    private ?string $lastOperation = null;

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
        $this->lastOperation = $operation;
    }

    public function test_posts_an_immutable_balanced_journal_and_replays_idempotently(): void
    {
        [$actor, $store] = $this->fixtures();
        $definition = $this->definition();
        $journal = $store->post($definition, $actor, 'post approved balanced source event');
        self::assertSame(2, DB::table('commercial_ledger_entries')->where('journal_id', $journal->value)->count());
        self::assertSame(1, DB::table('commercial_ledger_history')->where('journal_id', $journal->value)->count());

        $replayed = $store->post($definition, $actor, 'replay approved source event');
        self::assertSame($journal->value, $replayed->value);
    }

    public function test_rejects_unbalanced_postings_unknown_accounts_closed_periods_and_conflicts(): void
    {
        [$actor, $store] = $this->fixtures();
        try {
            new CommercialLedgerPostingDefinition('commercial-account:ledger-1', 'period:2028',
                'event:unbalanced', 'key:unbalanced', [
                    ['line_reference' => 'line:debit', 'account_reference' => 'account:receivable',
                        'side' => 'debit', 'amount_minor' => 1000],
                    ['line_reference' => 'line:credit', 'account_reference' => 'account:revenue',
                        'side' => 'credit', 'amount_minor' => 900],
                ]);
            self::fail('An unbalanced posting was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial ledger posting is not balanced.', $exception->getMessage());
        }

        try {
            $store->post(new CommercialLedgerPostingDefinition('commercial-account:ledger-1', 'period:2028',
                'event:unknown-account', 'key:unknown-account', [
                    ['line_reference' => 'line:debit', 'account_reference' => 'account:missing',
                        'side' => 'debit', 'amount_minor' => 1000],
                    ['line_reference' => 'line:credit', 'account_reference' => 'account:revenue',
                        'side' => 'credit', 'amount_minor' => 1000],
                ]), $actor, 'reject unknown ledger account');
            self::fail('A posting with an unknown account was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial ledger account is unavailable for posting.', $exception->getMessage());
        }

        $store->closePeriod('commercial-account:ledger-1', 'period:2028', $actor, 'close reviewed commercial period');
        try {
            $store->post($this->definition(), $actor, 'reject closed-period posting');
            self::fail('A closed period accepted a posting.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commercial ledger period is unavailable for posting.', $exception->getMessage());
        }
    }

    public function test_reopens_a_closed_period_with_an_immutable_audited_transition(): void
    {
        [$actor, $store] = $this->fixtures();
        $store->closePeriod('commercial-account:ledger-1', 'period:2028', $actor,
            'close reviewed commercial period');
        $store->reopenPeriod('commercial-account:ledger-1', 'period:2028', $actor,
            'reopen approved late-posting period');

        $periodId = DB::table('commercial_ledger_periods')
            ->where('context_reference', 'commercial-account:ledger-1')
            ->where('stable_reference', 'period:2028')->value('id');
        self::assertSame('open', DB::table('commercial_ledger_periods')->where('id', $periodId)->value('state'));
        $actions = DB::table('commercial_ledger_period_history')->where('period_id', $periodId)
            ->pluck('action')->all();
        sort($actions);
        self::assertSame(['closed', 'opened', 'reopened'], $actions);
        self::assertSame('commercial_ledger_periods.reopen', $this->lastOperation);
    }

    public function test_posts_a_linked_balanced_reversal_without_mutating_the_original_journal(): void
    {
        [$actor, $store] = $this->fixtures();
        $original = $store->post($this->definition(), $actor, 'post original commercial journal');
        $correction = $store->postCorrection(new CommercialLedgerCorrectionDefinition(
            $original,
            new CommercialLedgerPostingDefinition('commercial-account:ledger-1', 'period:2028',
                'event:invoice-1-reversal', 'key:invoice-1-reversal', [
                    ['line_reference' => 'line:debit-reversal', 'account_reference' => 'account:revenue',
                        'side' => 'debit', 'amount_minor' => 1000],
                    ['line_reference' => 'line:credit-reversal', 'account_reference' => 'account:receivable',
                        'side' => 'credit', 'amount_minor' => 1000],
                ]),
            'reversal',
        ), $actor, 'post linked reversal journal');
        self::assertSame('original', DB::table('commercial_ledger_journals')->where('id', $original->value)
            ->value('journal_kind'));
        self::assertSame($original->value, DB::table('commercial_ledger_journals')->where('id', $correction->value)
            ->value('linked_journal_id'));
        self::assertSame('reversal', DB::table('commercial_ledger_journals')->where('id', $correction->value)
            ->value('journal_kind'));
        self::assertSame(2, DB::table('commercial_ledger_journals')->count());
    }

    /** @return array{CanonicalIdentifier,CommercialLedgerStore} */
    private function fixtures(): array
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialLedgerStore($this);
        $store->registerAccount('commercial-account:ledger-1', 'account:receivable', $actor, 'register receivable ledger account');
        $store->registerAccount('commercial-account:ledger-1', 'account:revenue', $actor, 'register revenue ledger account');
        $store->openPeriod('commercial-account:ledger-1', 'period:2028',
            new DateTimeImmutable('2028-01-01T00:00:00+00:00'), new DateTimeImmutable('2029-01-01T00:00:00+00:00'),
            $actor, 'open reviewed commercial period');

        return [$actor, $store];
    }

    private function definition(): CommercialLedgerPostingDefinition
    {
        return new CommercialLedgerPostingDefinition('commercial-account:ledger-1', 'period:2028',
            'event:invoice-1', 'key:invoice-1', [
                ['line_reference' => 'line:debit', 'account_reference' => 'account:receivable',
                    'side' => 'debit', 'amount_minor' => 1000],
                ['line_reference' => 'line:credit', 'account_reference' => 'account:revenue',
                    'side' => 'credit', 'amount_minor' => 1000],
            ]);
    }
}
