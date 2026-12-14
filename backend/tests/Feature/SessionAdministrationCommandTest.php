<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Security\SessionAdministrationCommand;
use App\Application\Security\SessionAdministrationOperation;
use App\Application\Security\SessionAdministrationTarget;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SessionAdministrationCommandTest extends TestCase
{
    public function test_fingerprint_binds_exact_account_operation_generation_and_reason_independent_of_selection_order(): void
    {
        $account = CanonicalIdentifier::generate();
        $first = new SessionAdministrationTarget(CanonicalIdentifier::generate(), 2);
        $second = new SessionAdministrationTarget(CanonicalIdentifier::generate(), 4);
        $confirmation = CanonicalIdentifier::generate();
        $preview = CanonicalIdentifier::generate();
        $forward = new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $account, [$first, $second], 'Suspected compromise', 'request-a', $confirmation, $preview);
        $reverse = new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $account, [$second, $first], 'Suspected compromise', 'request-a', $confirmation, $preview);

        self::assertSame($forward->fingerprint(), $reverse->fingerprint());
        self::assertNotSame($forward->fingerprint(), (new SessionAdministrationCommand(
            SessionAdministrationOperation::BulkRevoke,
            $account,
            [new SessionAdministrationTarget($first->session, 3), $second],
            'Suspected compromise',
            'request-a',
            $confirmation,
            $preview,
        ))->fingerprint());
        self::assertNotSame($forward->fingerprint(), (new SessionAdministrationCommand(
            SessionAdministrationOperation::BulkRevoke,
            $account,
            [$first, $second],
            'Different approved reason',
            'request-a',
            $confirmation,
            $preview,
        ))->fingerprint());
    }

    public function test_selection_rejects_empty_duplicate_or_invalid_reason_and_single_revoke_requires_one_target(): void
    {
        $account = CanonicalIdentifier::generate();
        $target = new SessionAdministrationTarget(CanonicalIdentifier::generate(), 1);
        $confirmation = CanonicalIdentifier::generate();
        $preview = CanonicalIdentifier::generate();

        foreach ([
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $account, [], 'Reason', 'request', $confirmation, $preview),
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $account, [$target, $target], 'Reason', 'request', $confirmation, $preview),
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $account, [$target], 'Reason', 'request', $confirmation),
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::RevokeSelected, $account, [$target, new SessionAdministrationTarget(CanonicalIdentifier::generate(), 1)], 'Reason', 'request', $confirmation),
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::RevokeSelected, $account, [$target], '  ', 'request', $confirmation),
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::RevokeSelected, $account, [$target], str_repeat('x', 151), 'request', $confirmation),
        ] as $invalid) {
            try {
                $invalid();
                self::fail('Invalid session administration command was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
