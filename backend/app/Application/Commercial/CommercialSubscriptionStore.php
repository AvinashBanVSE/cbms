<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/**
 * Persists non-serving subscription terms and their bounded lifecycle.
 *
 * Payment, trial eligibility, capacity reservation and entitlement
 * resolution remain owning operations and must be verified before a caller
 * requests an operational transition.
 */
final readonly class CommercialSubscriptionStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function createPending(
        CommercialSubscriptionDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $this->lockSubject($definition);
            $this->assertCommercialAccount($definition->commercialAccountReference);
            $this->assertActivePublishedProduct($definition);

            $open = DB::table('commercial_subscriptions')
                ->where('family', $definition->family->value)
                ->where('subject_reference', $definition->subjectReference)
                ->whereIn('state', array_map(
                    static fn (CommercialSubscriptionState $state): string => $state->value,
                    [CommercialSubscriptionState::PendingActivation, CommercialSubscriptionState::Trial,
                        CommercialSubscriptionState::Active, CommercialSubscriptionState::GracePeriod,
                        CommercialSubscriptionState::Suspended],
                ))->exists();
            if ($open) {
                throw new InvalidArgumentException('An open commercial subscription already exists for this subject.');
            }

            $id = CanonicalIdentifier::generate();
            $snapshot = $this->definitionSnapshot($id->value, $definition, CommercialSubscriptionState::PendingActivation, 1);
            $this->authority->verify('commercial_subscriptions.create', $actor, [], $snapshot, $reason);
            DB::table('commercial_subscriptions')->insert([
                'id' => $id->value,
                'family' => $definition->family->value,
                'subject_reference' => $definition->subjectReference,
                'commercial_account_reference' => $definition->commercialAccountReference,
                'product_reference' => $definition->productReference,
                'product_version' => $definition->productVersion,
                'accepted_terms' => $definition->canonicalTerms(),
                'accepted_terms_fingerprint' => $definition->termsFingerprint(),
                'effective_from' => $definition->effectiveFrom,
                'effective_until' => $definition->effectiveUntil,
                'replaces_subscription_id' => null,
                'state' => CommercialSubscriptionState::PendingActivation->value,
                'revision' => 1,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->history($id->value, 1, null, CommercialSubscriptionState::PendingActivation, $actor, $reason, $snapshot);

            return $id;
        }, 3);
    }

    public function transition(
        CanonicalIdentifier $subscription,
        int $expectedRevision,
        CommercialSubscriptionState $target,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($subscription, $expectedRevision, $target, $actor, $reason): int {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $row = DB::table('commercial_subscriptions')->where('id', $subscription->value)->lockForUpdate()->first();
            if ($row === null || $this->integerValue($this->rowValue($row, 'revision')) !== $expectedRevision) {
                throw new InvalidArgumentException('Commercial subscription is unavailable for transition.');
            }
            $from = CommercialSubscriptionState::from(
                $this->stringValue($this->rowValue($row, 'state'), 'Commercial subscription state'),
            );
            if (! $from->allowsTransitionTo($target)) {
                throw new InvalidArgumentException('Commercial subscription transition is unavailable.');
            }
            $rowId = $this->stringValue($this->rowValue($row, 'id'), 'Commercial subscription identity');
            if ($target === CommercialSubscriptionState::Trial) {
                (new CommercialTrialEligibilityGuard)->assertCanActivate(
                    CommercialSubscriptionFamily::from($this->stringValue($this->rowValue($row, 'family'),
                        'Commercial subscription family')),
                    $this->stringValue($this->rowValue($row, 'subject_reference'),
                        'Commercial subscription subject'),
                    $rowId,
                );
            }
            if ($target === CommercialSubscriptionState::Expired) {
                $effectiveUntil = $this->rowValue($row, 'effective_until');
                if (! is_string($effectiveUntil) || CarbonImmutable::now()->lt(CarbonImmutable::parse($effectiveUntil))) {
                    throw new InvalidArgumentException('Commercial subscription validity has not expired.');
                }
            }
            $next = $expectedRevision + 1;
            $after = $this->rowSnapshot($row, $target, $next);
            $before = $this->rowSnapshot($row, $from, $expectedRevision);
            $this->authority->verify('commercial_subscriptions.transition', $actor, $before, $after, $reason);
            DB::table('commercial_subscriptions')->where('id', $rowId)->update([
                'state' => $target->value,
                'revision' => $next,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'updated_at' => now(),
            ]);
            $this->history($rowId, $next, $from, $target, $actor, $reason, $after);

            return $next;
        }, 3);
    }

    public function scheduleRenewal(
        CommercialSubscriptionRenewalDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $replacement = $definition->replacement;
            $this->lockSubject($replacement);
            $current = DB::table('commercial_subscriptions')->where('id', $definition->currentSubscription->value)
                ->lockForUpdate()->first();
            if ($current === null
                || $this->stringValue($this->rowValue($current, 'family'), 'Commercial subscription family')
                    !== $replacement->family->value
                || $this->stringValue($this->rowValue($current, 'subject_reference'), 'Commercial subscription subject')
                    !== $replacement->subjectReference
                || $this->stringValue($this->rowValue($current, 'commercial_account_reference'), 'Commercial account')
                    !== $replacement->commercialAccountReference
                || ! in_array($this->stringValue($this->rowValue($current, 'state'), 'Commercial subscription state'),
                    [CommercialSubscriptionState::Trial->value, CommercialSubscriptionState::Active->value,
                        CommercialSubscriptionState::GracePeriod->value, CommercialSubscriptionState::Suspended->value], true)) {
                throw new InvalidArgumentException('Commercial subscription is unavailable for renewal.');
            }
            $currentUntil = $this->rowValue($current, 'effective_until');
            if (! is_string($currentUntil)
                || $replacement->effectiveFrom < CarbonImmutable::parse($currentUntil)->toDateTimeImmutable()) {
                throw new InvalidArgumentException('Commercial subscription renewal would overlap the current term.');
            }
            $this->assertActivePublishedProduct($replacement);
            $id = CanonicalIdentifier::generate();
            $snapshot = $this->definitionSnapshot($id->value, $replacement,
                CommercialSubscriptionState::PendingActivation, 1, $definition->currentSubscription->value);
            $this->authority->verify('commercial_subscriptions.renew', $actor, [
                'subscription_id' => $definition->currentSubscription->value,
                'state' => $this->stringValue($this->rowValue($current, 'state'), 'Commercial subscription state'),
            ], $snapshot, $reason);
            DB::table('commercial_subscriptions')->insert([
                'id' => $id->value, 'family' => $replacement->family->value,
                'subject_reference' => $replacement->subjectReference,
                'commercial_account_reference' => $replacement->commercialAccountReference,
                'product_reference' => $replacement->productReference, 'product_version' => $replacement->productVersion,
                'accepted_terms' => $replacement->canonicalTerms(),
                'accepted_terms_fingerprint' => $replacement->termsFingerprint(),
                'effective_from' => $replacement->effectiveFrom, 'effective_until' => $replacement->effectiveUntil,
                'replaces_subscription_id' => $definition->currentSubscription->value,
                'state' => CommercialSubscriptionState::PendingActivation->value, 'revision' => 1,
                'actor_reference' => $actor->value, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->history($id->value, 1, null, CommercialSubscriptionState::PendingActivation, $actor, $reason, $snapshot);

            return $id;
        }, 3);
    }

    /** @return array<string,mixed> */
    public function snapshot(CanonicalIdentifier $subscription): array
    {
        $row = DB::table('commercial_subscriptions')->where('id', $subscription->value)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Commercial subscription is unavailable.');
        }

        return $this->rowSnapshot($row, CommercialSubscriptionState::from(
            $this->stringValue($this->rowValue($row, 'state'), 'Commercial subscription state'),
        ), $this->integerValue($this->rowValue($row, 'revision')));
    }

    private function lockSubject(CommercialSubscriptionDefinition $definition): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
            'commercial-subscription:'.$definition->family->value.':'.$definition->subjectReference,
        ]);
    }

    private function assertActivePublishedProduct(CommercialSubscriptionDefinition $definition): void
    {
        $eligible = DB::table('commercial_catalogues as catalogues')
            ->join('commercial_catalogue_versions as versions', 'versions.catalogue_id', '=', 'catalogues.id')
            ->where('catalogues.record_type', CommercialCatalogueRecordType::Product->value)
            ->where('catalogues.stable_reference', $definition->productReference)
            ->where('catalogues.state', CommercialCatalogueRecordState::Active->value)
            ->where('versions.version', $definition->productVersion)
            ->where('versions.state', CommercialCatalogueVersionState::Published->value)
            ->whereRaw("versions.definition->>'family' = ?", [$definition->family->value])
            ->exists();
        if (! $eligible) {
            throw new InvalidArgumentException('Commercial subscription product is not eligible.');
        }
    }

    private function assertCommercialAccount(string $reference): void
    {
        if (! DB::table('commercial_accounts')->where('stable_reference', $reference)->exists()) {
            throw new InvalidArgumentException('Commercial account is unavailable.');
        }
    }

    /** @return array<string,mixed> */
    private function definitionSnapshot(string $id, CommercialSubscriptionDefinition $definition,
        CommercialSubscriptionState $state, int $revision, ?string $replacesSubscriptionId = null): array
    {
        $snapshot = [
            'subscription_id' => $id,
            'family' => $definition->family->value,
            'subject_reference' => $definition->subjectReference,
            'commercial_account_reference' => $definition->commercialAccountReference,
            'product_reference' => $definition->productReference,
            'product_version' => $definition->productVersion,
            'accepted_terms' => $definition->acceptedTerms,
            'accepted_terms_fingerprint' => $definition->termsFingerprint(),
            'effective_from' => $definition->effectiveFrom->format(DATE_ATOM),
            'effective_until' => $definition->effectiveUntil?->format(DATE_ATOM),
            'state' => $state->value,
            'revision' => $revision,
        ];
        if ($replacesSubscriptionId !== null) {
            $snapshot['replaces_subscription_id'] = $replacesSubscriptionId;
        }

        return $snapshot;
    }

    /** @return array<string,mixed> */
    private function rowSnapshot(object $row, CommercialSubscriptionState $state, int $revision): array
    {
        return [
            'subscription_id' => $this->stringValue($this->rowValue($row, 'id'), 'Commercial subscription identity'),
            'family' => $this->stringValue($this->rowValue($row, 'family'), 'Commercial subscription family'),
            'subject_reference' => $this->stringValue($this->rowValue($row, 'subject_reference'),
                'Commercial subscription subject'),
            'commercial_account_reference' => $this->stringValue($this->rowValue($row, 'commercial_account_reference'),
                'Commercial account'),
            'product_reference' => $this->stringValue($this->rowValue($row, 'product_reference'),
                'Commercial subscription product'),
            'product_version' => $this->integerValue($this->rowValue($row, 'product_version')),
            'accepted_terms_fingerprint' => $this->stringValue($this->rowValue($row, 'accepted_terms_fingerprint'),
                'Commercial subscription terms fingerprint'),
            'replaces_subscription_id' => $this->rowValue($row, 'replaces_subscription_id'),
            'state' => $state->value,
            'revision' => $revision,
        ];
    }

    /** @param array<string,mixed> $snapshot */
    private function history(string $subscriptionId, int $revision, ?CommercialSubscriptionState $from,
        CommercialSubscriptionState $to, CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        try {
            $encoded = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Commercial subscription history is unavailable.', previous: $exception);
        }
        DB::table('commercial_subscription_history')->insert([
            'id' => CanonicalIdentifier::generate()->value,
            'subscription_id' => $subscriptionId,
            'revision' => $revision,
            'from_state' => $from?->value,
            'to_state' => $to->value,
            'actor_reference' => $actor->value,
            'reason' => $reason,
            'snapshot' => $encoded,
            'recorded_at' => now(),
        ]);
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason) === 1) {
            throw new InvalidArgumentException('Commercial subscription reason is unavailable.');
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
