<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Security\SecurityAccounts;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Rechecks the exact completed recovery, recipient, disclosure purpose and qualified route at admission. */
final readonly class DatabaseRecoveryNoticeDispatchAdmission implements RecoveryNoticeDispatchAdmission
{
    public function __construct(private ProviderAdapterRegistry $adapters) {}

    public function assertCurrent(RecoveryNoticeIntent $intent, ProviderRouteSelectionCandidate $route): void
    {
        // Resolve governance from the submitted purpose at runtime. Unknown purpose fails closed. The registered
        // Recovery Notice is required, uses the approved independent basis, and is outside optional preference scope.
        $governance = match ($intent->message->purpose) {
            RecoveryNoticePurposeContract::PURPOSE => [
                'basis' => RecoveryNoticePurposeContract::BASIS_IDENTITY,
                'consent_required' => RecoveryNoticePurposeContract::CONSENT_REQUIRED,
                'ordinary_preferences_may_suppress' => RecoveryNoticePurposeContract::ORDINARY_PREFERENCES_MAY_SUPPRESS,
                'recipient' => RecoveryNoticePurposeContract::RECIPIENT_BINDING,
            ],
            default => null,
        };
        if ($governance === null) {
            throw new InvalidArgumentException('Recovery Notice purpose governance is unavailable.');
        }

        if (DB::transactionLevel() < 1
            || ! $intent->principal->allowsDispatch()
            || $intent->principal->intentId->value !== $intent->intentId
            || $intent->principal->recipientAccount->value !== $intent->accountId
            || $intent->deliveryId === ''
            || $intent->idempotencyKey !== $intent->intentId
            || $intent->message->templateIdentity !== RecoveryNoticePurposeContract::IDENTITY
            || $intent->message->templateVersion !== RecoveryNoticePurposeContract::VERSION
            || $intent->message->purpose !== RecoveryNoticePurposeContract::PURPOSE
            || $intent->message->channel !== RecoveryNoticePurposeContract::CHANNEL
            || $intent->message->language !== RecoveryNoticePurposeContract::LANGUAGE
            || $intent->message->contentFormat !== 'plain_text'
            || $intent->message->content !== RecoveryNoticePurposeContract::CONTENT
            || $route->purpose !== RecoveryNoticePurposeContract::PURPOSE
            || $route->channel !== ProviderChannel::Email
            || $route->contextKind !== $intent->principal->contextKind
            || $route->contextId->value !== $intent->principal->contextId->value) {
            throw new InvalidArgumentException('Recovery Notice current dispatch admission is unavailable.');
        }

        // Security-change fencing serializes current Account binding and verified destination with dispatch admission.
        $account = SecurityAccounts::lock(CanonicalIdentifier::fromString($intent->accountId));
        $binding = SecurityAccounts::binding($intent->accountId);
        if ($binding['kind'] !== $intent->principal->contextKind
            || $binding['business'] !== $intent->principal->contextId->value
            || ! RecoveryNoticeEmailEligibility::accepts($account->email_verified ?? null, $account->email ?? null)) {
            throw new InvalidArgumentException('Recovery Notice recipient authorization or disclosure is no longer current.');
        }

        // Re-resolve persisted completion/audit/outbox and provider qualification evidence now, then require the exact
        // candidate generation already bound to the Attempt. Stale, substituted or newly ineligible routes fail closed.
        $current = (new RecoveryNoticeIntentResolver($this->adapters))->resolve(
            CanonicalIdentifier::fromString($intent->intentId),
            CanonicalIdentifier::fromString($intent->accountId),
        );
        if ($current->deliveryId !== $intent->deliveryId
            || $current->message->content !== $intent->message->content
            || $current->principal->contextKind !== $intent->principal->contextKind
            || $current->principal->contextId->value !== $intent->principal->contextId->value) {
            throw new InvalidArgumentException('Recovery Notice intent or disclosure binding changed.');
        }

        $matchingRoutes = array_values(array_filter(
            (new RecoveryNoticeRouteAdmissionResolver($this->adapters))->resolve($intent->principal),
            static fn (ProviderRouteSelectionCandidate $candidate): bool => self::sameRoute($candidate, $route),
        ));
        if (count($matchingRoutes) !== 1) {
            throw new InvalidArgumentException('Recovery Notice qualified route binding is stale or unavailable.');
        }
    }

    private static function sameRoute(ProviderRouteSelectionCandidate $left, ProviderRouteSelectionCandidate $right): bool
    {
        return $left->route->value === $right->route->value
            && $left->channel === $right->channel
            && $left->purpose === $right->purpose
            && $left->contextKind === $right->contextKind
            && $left->contextId->value === $right->contextId->value
            && $left->routeVersion === $right->routeVersion
            && $left->connectionId?->value === $right->connectionId?->value
            && $left->connectionVersion === $right->connectionVersion
            && $left->credentialReference === $right->credentialReference
            && $left->credentialGeneration === $right->credentialGeneration
            && $left->senderIdentityReference === $right->senderIdentityReference;
    }
}
