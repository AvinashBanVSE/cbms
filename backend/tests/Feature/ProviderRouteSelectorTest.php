<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Communication\ProviderChannel;
use App\Application\Communication\ProviderRouteSelectionCandidate;
use App\Application\Communication\ProviderRouteSelector;
use App\Application\Communication\RecoveryNoticeRouteAdmissionResolver;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ProviderRouteSelectorTest extends TestCase
{
    public function test_recovery_route_admission_maps_only_exact_account_business_contexts(): void
    {
        self::assertSame('main', RecoveryNoticeRouteAdmissionResolver::configurationContextKind('main'));
        self::assertSame('provider', RecoveryNoticeRouteAdmissionResolver::configurationContextKind('provider'));
        self::assertSame('organization', RecoveryNoticeRouteAdmissionResolver::configurationContextKind('customer'));

        try {
            RecoveryNoticeRouteAdmissionResolver::configurationContextKind('shop');
            self::fail('An unsupported account context was admitted as a provider configuration scope.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    public function test_selects_lowest_priority_for_exact_channel_purpose_and_context(): void
    {
        $context = CanonicalIdentifier::generate();
        $selected = $this->candidate('security.recovery_notice', 'customer', $context, 2);
        $higherPriorityNumber = $this->candidate('security.recovery_notice', 'customer', $context, 8);
        $unrelatedPurpose = $this->candidate('ordinary.notification', 'customer', $context, 1);
        $unrelatedContext = $this->candidate('security.recovery_notice', 'customer', CanonicalIdentifier::generate(), 1);
        $unrelatedChannel = $this->candidate('security.recovery_notice', 'customer', $context, 1, ProviderChannel::Sms);

        $actual = (new ProviderRouteSelector)->select([$higherPriorityNumber, $unrelatedPurpose,
            $unrelatedContext, $unrelatedChannel, $selected], ProviderChannel::Email,
            'security.recovery_notice', 'customer', $context);

        self::assertSame($selected, $actual);
    }

    public function test_rejects_missing_or_ambiguous_exact_context_route(): void
    {
        $context = CanonicalIdentifier::generate();
        $route = $this->candidate('security.recovery_notice', 'customer', $context, 1);
        $samePriority = $this->candidate('security.recovery_notice', 'customer', $context, 1);
        $selector = new ProviderRouteSelector;

        try {
            $selector->select([$route, $samePriority], ProviderChannel::Email,
                'security.recovery_notice', 'customer', $context);
            self::fail('Ambiguous equal-priority routes were selected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Eligible provider route priority is ambiguous.', $exception->getMessage());
        }

        try {
            $selector->select([$route], ProviderChannel::Email,
                'security.recovery_notice', 'customer', CanonicalIdentifier::generate());
            self::fail('A route for another context was selected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Eligible provider route is unavailable.', $exception->getMessage());
        }
    }

    public function test_rejects_malformed_selection_inputs_and_candidate_state(): void
    {
        $context = CanonicalIdentifier::generate();

        try {
            new ProviderRouteSelectionCandidate(CanonicalIdentifier::generate(), ProviderChannel::Email,
                'SECURITY', 'customer', $context, 1);
            self::fail('Invalid route purpose was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        try {
            new ProviderRouteSelectionCandidate(CanonicalIdentifier::generate(), ProviderChannel::Email,
                'security.recovery_notice', 'unit', $context, 1);
            self::fail('Unknown route context was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        try {
            new ProviderRouteSelectionCandidate(
                CanonicalIdentifier::generate(), ProviderChannel::Email,
                'security.recovery_notice', 'customer', $context, 1,
                senderIdentityReference: "sender\nidentity",
            );
            self::fail('Malformed sender identity reference was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        try {
            (new ProviderRouteSelector)->select([new \stdClass], ProviderChannel::Email,
                'security.recovery_notice', 'customer', $context);
            self::fail('Unvalidated route candidate was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        try {
            (new ProviderRouteSelector)->select([], ProviderChannel::Email,
                'security.recovery_notice', 'unit', $context);
            self::fail('Unknown route selection context was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        try {
            (new ProviderRouteSelector)->select([], ProviderChannel::Email,
                'SECURITY', 'customer', $context);
            self::fail('Invalid route selection purpose was accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    public function test_rejects_an_exact_context_candidate_without_complete_dispatch_binding(): void
    {
        $context = CanonicalIdentifier::generate();
        $incomplete = new ProviderRouteSelectionCandidate(
            CanonicalIdentifier::generate(), ProviderChannel::Email,
            'security.recovery_notice', 'customer', $context, 1,
        );

        try {
            (new ProviderRouteSelector)->select([$incomplete], ProviderChannel::Email,
                'security.recovery_notice', 'customer', $context);
            self::fail('An incomplete provider route binding was selected for dispatch.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Eligible provider route is unavailable.', $exception->getMessage());
        }
    }

    private function candidate(
        string $purpose,
        string $contextKind,
        CanonicalIdentifier $context,
        int $priority,
        ProviderChannel $channel = ProviderChannel::Email,
    ): ProviderRouteSelectionCandidate {
        return new ProviderRouteSelectionCandidate(
            CanonicalIdentifier::generate(), $channel, $purpose, $contextKind, $context, $priority,
            1, CanonicalIdentifier::generate(), 1, 'credential.reference', 1, 'sender.reference',
        );
    }
}
