<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Commercial\CommercialAccountDefinition;
use App\Application\Commercial\CommercialAccountStore;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

final class CommercialAccountLifecycleTest extends TestCase implements AuthorityChangeGuard
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $operations = [];

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        SecurityChangeFence::assertHeld();
        self::assertNotNull($actor);
        self::assertNotSame('', trim($reason));
        $this->operations[] = $operation;
    }

    public function test_registers_one_account_in_one_provider_context_with_append_only_history(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialAccountStore($this);
        $account = $store->register(new CommercialAccountDefinition(
            'commercial-account:customer-1', 'sub-portal:provider-1',
        ), $actor, 'register reviewed commercial account');

        self::assertSame([
            'account_id' => $account->value,
            'stable_reference' => 'commercial-account:customer-1',
            'provider_context_reference' => 'sub-portal:provider-1',
            'revision' => 1,
        ], $store->snapshot($account));
        self::assertSame(1, DB::table('commercial_account_history')->where('account_id', $account->value)->count());
        self::assertSame('commercial_accounts.register', $this->operations[0]);

        $sameAccount = $store->register(new CommercialAccountDefinition(
            'commercial-account:customer-1', 'sub-portal:provider-1',
        ), $actor, 'reconcile existing commercial account');
        self::assertSame($account->value, $sameAccount->value);
        self::assertSame(1, DB::table('commercial_account_history')->where('account_id', $account->value)->count());
    }

    public function test_rejects_rebinding_an_account_to_a_second_provider_context(): void
    {
        $actor = CanonicalIdentifier::generate();
        $store = new CommercialAccountStore($this);
        $store->register(new CommercialAccountDefinition(
            'commercial-account:customer-1', 'sub-portal:provider-1',
        ), $actor, 'register account context');

        $this->expectExceptionMessage('provider context conflicts');
        $store->register(new CommercialAccountDefinition(
            'commercial-account:customer-1', 'main-portal:direct',
        ), $actor, 'reject account context rebinding');
    }

    public function test_rejects_invalid_account_references_before_persistence(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CommercialAccountDefinition('commercial account with spaces', 'main-portal:direct');
    }
}
