<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\AuthorizationCatalogue;
use App\Application\Authorization\CentralAuthorization;
use App\Application\DataProtection\DataProtectionAccess;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\OperationRegistry;
use App\Application\Execution\RegisteredOperation;
use App\Application\Execution\TrustedContext;
use App\Application\Security\AdministrativeSessionOperations;
use App\Application\Security\SessionAdministrationCommand;
use App\Application\Security\SessionAdministrationEventCapture;
use App\Application\Security\SessionAdministrationHistory;
use App\Application\Security\SessionAdministrationIntent;
use App\Application\Security\SessionAdministrationOperation;
use App\Application\Security\SessionAdministrationProof;
use App\Application\Security\SessionAdministrationSafeguards;
use App\Application\Security\SessionAdministrationSubscriptionEntitlement;
use App\Application\Security\SessionAdministrationTarget;
use App\Application\Security\SessionLedger;
use App\Shared\Configuration\TypedConfiguration;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SessionAdministrationCommandTest extends TestCase
{
    public function test_missing_or_expired_commercial_subscription_cannot_gate_session_security_operations(): void
    {
        foreach (SessionAdministrationOperation::cases() as $operation) {
            // The fixed operation contract takes no subscription state or decision as input.
            self::assertSame(SessionAdministrationSubscriptionEntitlement::NotApplicable,
                $operation->subscriptionEntitlement());
        }
    }

    public function test_business_payload_excludes_fresh_and_mutable_execution_evidence_and_preserves_exact_request(): void
    {
        $account = CanonicalIdentifier::generate();
        $target = new SessionAdministrationTarget(CanonicalIdentifier::generate(), 1);
        $command = new SessionAdministrationCommand(SessionAdministrationOperation::RevokeSelected, $account, [$target],
            'Suspected compromise', 'request-one', CanonicalIdentifier::generate(), new SessionAdministrationProof('transient-password', '123456'));
        $replacement = new SessionAdministrationCommand(SessionAdministrationOperation::RevokeSelected, $account, [$target],
            'Another recorded reason', 'request-two', CanonicalIdentifier::generate(), new SessionAdministrationProof('another-password', '654321'));
        $intent = $command->intent();
        self::assertSame(['account', 'targets', 'reason'], array_keys($intent->payload()));
        self::assertSame($intent->payload(), SessionAdministrationIntent::fromPayload($command->operation, $intent->payload())->payload());
        self::assertSame($intent->effectFingerprint(), $replacement->intent()->effectFingerprint());
        self::assertNotSame($intent->payload(), $replacement->intent()->payload());
        self::assertNotSame($command->fingerprint(), $replacement->fingerprint());
        $changed = new SessionAdministrationIntent($command->operation, $account,
            [new SessionAdministrationTarget($target->session, 2)], $command->reason);
        self::assertNotSame($intent->effectFingerprint(), $changed->effectFingerprint());
        $intent->assertPayloadMatches($intent->payload());
        $this->expectException(InvalidArgumentException::class);
        $intent->assertPayloadMatches($replacement->intent()->payload());
    }

    public function test_command_fingerprint_remains_compatible_with_the_published_execution_contract(): void
    {
        $ids = array_map(static fn (string $id): CanonicalIdentifier => CanonicalIdentifier::fromString($id), [
            '019bd7bd-0000-7000-8000-000000000001', '019bd7bd-0000-7000-8000-000000000002', '019bd7bd-0000-7000-8000-000000000003', '019bd7bd-0000-7000-8000-000000000004', '019bd7bd-0000-7000-8000-000000000005',
        ]);
        $command = new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $ids[2], [
            new SessionAdministrationTarget($ids[1], 4), new SessionAdministrationTarget($ids[0], 2),
        ], ' Exact reason ', 'fixed-key', $ids[3], new SessionAdministrationProof('transient-password', null), $ids[4]);
        self::assertSame('dbdd34e3e53f4d468e47efafaaa755fb9677da6651c9dbc6694100cee0393d5b', $command->fingerprint());
    }

    public function test_payload_parser_rejects_unknown_evidence_fields_and_invalid_exact_targets(): void
    {
        $intent = new SessionAdministrationIntent(SessionAdministrationOperation::RevokeSelected, CanonicalIdentifier::generate(),
            [new SessionAdministrationTarget(CanonicalIdentifier::generate(), 1)], 'Exact security reason');
        $payload = $intent->payload();
        foreach ([
            array_replace($payload, ['password' => 'must-never-freeze']),
            array_replace($payload, ['approval' => 'untrusted']),
            array_replace($payload, ['confirmation' => CanonicalIdentifier::generate()->value]),
            array_replace($payload, ['account' => 'invalid']),
            array_replace($payload, ['reason' => "\xFF"]),
            array_replace($payload, ['targets' => []]),
            array_replace($payload, ['targets' => ['named' => $payload['targets'][0]]]),
            array_replace($payload, ['targets' => [array_replace($payload['targets'][0], ['generation' => '1'])]]),
            array_replace($payload, ['targets' => [array_replace($payload['targets'][0], ['generation' => 0])]]),
            array_replace($payload, ['targets' => [array_replace($payload['targets'][0], ['actor' => 'untrusted'])]]),
        ] as $invalid) {
            try {
                SessionAdministrationIntent::fromPayload($intent->operation, $invalid);
                self::fail('Invalid or evidence-bearing business payload was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_invalid_resolved_target_counts_cannot_supply_approval_facts(): void
    {
        self::assertSame(['target_count' => 16], SessionAdministrationOperation::BulkRevoke->conditionFacts(16));
        foreach ([[SessionAdministrationOperation::RevokeSelected, 0], [SessionAdministrationOperation::RevokeSelected, 2],
            [SessionAdministrationOperation::BulkRevoke, 0], [SessionAdministrationOperation::BulkRevoke, -1], [SessionAdministrationOperation::BulkRevoke, 17]] as [$operation, $count]) {
            try {
                $operation->conditionFacts($count);
                self::fail('Invalid resolved selection count was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_fingerprint_binds_exact_account_operation_generation_and_reason_independent_of_selection_order(): void
    {
        $account = CanonicalIdentifier::generate();
        $first = new SessionAdministrationTarget(CanonicalIdentifier::generate(), 2);
        $second = new SessionAdministrationTarget(CanonicalIdentifier::generate(), 4);
        $confirmation = CanonicalIdentifier::generate();
        $preview = CanonicalIdentifier::generate();
        $proof = new SessionAdministrationProof('fresh-password', null);
        $forward = new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $account, [$first, $second], 'Suspected compromise', 'request-a', $confirmation, $proof, $preview);
        $reverse = new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $account, [$second, $first], 'Suspected compromise', 'request-a', $confirmation, $proof, $preview);

        self::assertSame($forward->fingerprint(), $reverse->fingerprint());
        self::assertNotSame($forward->fingerprint(), (new SessionAdministrationCommand(
            SessionAdministrationOperation::BulkRevoke,
            $account,
            [new SessionAdministrationTarget($first->session, 3), $second],
            'Suspected compromise',
            'request-a',
            $confirmation,
            $proof,
            $preview,
        ))->fingerprint());
        self::assertNotSame($forward->fingerprint(), (new SessionAdministrationCommand(
            SessionAdministrationOperation::BulkRevoke,
            $account,
            [$first, $second],
            'Suspected compromise',
            'request-a',
            CanonicalIdentifier::generate(),
            $proof,
            $preview,
        ))->fingerprint());
        self::assertNotSame($forward->fingerprint(), (new SessionAdministrationCommand(
            SessionAdministrationOperation::BulkRevoke,
            $account,
            [$first, $second],
            'Suspected compromise',
            'request-a',
            $confirmation,
            $proof,
            CanonicalIdentifier::generate(),
        ))->fingerprint());
        self::assertNotSame($forward->fingerprint(), (new SessionAdministrationCommand(
            SessionAdministrationOperation::BulkRevoke,
            $account,
            [$first, $second],
            'Different approved reason',
            'request-a',
            $confirmation,
            $proof,
            $preview,
        ))->fingerprint());
        self::assertSame($forward->fingerprint(), (new SessionAdministrationCommand(
            SessionAdministrationOperation::BulkRevoke,
            $account,
            [$first, $second],
            'Suspected compromise',
            'request-a',
            $confirmation,
            new SessionAdministrationProof('another-current-password', '123456'),
            $preview,
        ))->fingerprint());
    }

    public function test_selection_rejects_empty_duplicate_or_invalid_reason_and_single_revoke_requires_one_target(): void
    {
        $account = CanonicalIdentifier::generate();
        $target = new SessionAdministrationTarget(CanonicalIdentifier::generate(), 1);
        $confirmation = CanonicalIdentifier::generate();
        $preview = CanonicalIdentifier::generate();
        $proof = new SessionAdministrationProof('fresh-password', null);

        foreach ([
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $account, [], 'Reason', 'request', $confirmation, $proof, $preview),
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $account, [$target, $target], 'Reason', 'request', $confirmation, $proof, $preview),
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::BulkRevoke, $account, [$target], 'Reason', 'request', $confirmation, $proof),
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::RevokeSelected, $account, [$target, new SessionAdministrationTarget(CanonicalIdentifier::generate(), 1)], 'Reason', 'request', $confirmation, $proof),
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::RevokeSelected, $account, [$target], '  ', 'request', $confirmation, $proof),
            fn () => new SessionAdministrationCommand(SessionAdministrationOperation::RevokeSelected, $account, [$target], str_repeat('x', 151), 'request', $confirmation, $proof),
            fn () => new SessionAdministrationProof('', null),
            fn () => new SessionAdministrationProof('fresh-password', '12345'),
        ] as $invalid) {
            try {
                $invalid();
                self::fail('Invalid session administration command was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_event_registration_is_idempotent_for_the_same_owner_and_rejects_owner_conflicts(): void
    {
        $events = new EventRegistry;
        $events->register('security.login_attempt', 'security');
        $events->register('security.login_attempt', 'security');

        self::assertSame('security', $events->owner('security.login_attempt'));

        try {
            $events->register('security.login_attempt', 'other');
            self::fail('An event ownership conflict was accepted.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
    }

    public function test_administrative_revoke_rejects_the_actor_own_account_before_looking_up_operations(): void
    {
        $registry = new OperationRegistry(new TypedConfiguration);
        $subject = $this->administrativeOperations($registry);
        $account = CanonicalIdentifier::generate();
        $actor = TrustedContext::fromVerifiedFacts($account, $account, 'main', CanonicalIdentifier::generate(), 'security');
        $command = new SessionAdministrationCommand(
            SessionAdministrationOperation::RevokeSelected,
            $account,
            [new SessionAdministrationTarget(CanonicalIdentifier::generate(), 1)],
            'Owner requested revocation',
            'request',
            CanonicalIdentifier::generate(),
            new SessionAdministrationProof('fresh-password', null),
        );

        $this->expectException(InvalidArgumentException::class);
        $subject->revoke($actor, CanonicalIdentifier::generate(), 'unobserved-secret', $command);
    }

    public function test_administrative_revoke_rejects_unregistered_or_non_session_operations(): void
    {
        $registry = new OperationRegistry(new TypedConfiguration);
        $subject = $this->administrativeOperations($registry);
        $actor = TrustedContext::fromVerifiedFacts(CanonicalIdentifier::generate(), CanonicalIdentifier::generate(), 'main', CanonicalIdentifier::generate(), 'security');
        $account = CanonicalIdentifier::generate();
        $command = new SessionAdministrationCommand(
            SessionAdministrationOperation::RevokeSelected,
            $account,
            [new SessionAdministrationTarget(CanonicalIdentifier::generate(), 1)],
            'Owner requested revocation',
            'request',
            CanonicalIdentifier::generate(),
            new SessionAdministrationProof('fresh-password', null),
        );
        try {
            $subject->revoke($actor, CanonicalIdentifier::generate(), 'unobserved-secret', $command);
            self::fail('An unregistered operation was accepted.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }

        $registry->register(new RegisteredOperation('sessions.revoke_other', 'security', 'test', ['main'], authoritySource: 'central-evaluator', recordFamily: null));
        $this->expectException(InvalidArgumentException::class);
        $subject->revoke($actor, CanonicalIdentifier::generate(), 'unobserved-secret', $command);
    }

    private function administrativeOperations(OperationRegistry $registry): AdministrativeSessionOperations
    {
        $ledger = (new \ReflectionClass(SessionLedger::class))->newInstanceWithoutConstructor();
        $authorization = new CentralAuthorization($registry, new AuthorizationCatalogue, new AuthorityScope, $ledger);
        $protection = (new \ReflectionClass(DataProtectionAccess::class))->newInstanceWithoutConstructor();
        $events = new EventRegistry;
        $execution = new ExecutionTransaction($events);
        $eventCapture = new SessionAdministrationEventCapture($execution, $events);
        $safeguards = new class implements SessionAdministrationSafeguards
        {
            public function verifyAndConsume(TrustedContext $actor, CanonicalIdentifier $session, string $secret, SessionAdministrationOperation $operation, CanonicalIdentifier $account, array $targets, CanonicalIdentifier $confirmation, ?CanonicalIdentifier $preview, string $reason, string $fingerprint, CanonicalIdentifier $attempt, array $conditionFacts): array
            {
                throw new \LogicException('Safeguards should not be reached by a rejected operation.');
            }

            public function validateOutcomes(TrustedContext $actor, CanonicalIdentifier $account, SessionAdministrationOperation $operation, CanonicalIdentifier $attempt, array $evidence, array $outcomes, string $reason): void
            {
                throw new \LogicException('Outcome recording should not be reached by a rejected operation.');
            }
        };

        return new AdministrativeSessionOperations($authorization, $protection, $safeguards, $ledger, $execution, $registry,
            new SessionAdministrationHistory, $eventCapture);
    }
}
