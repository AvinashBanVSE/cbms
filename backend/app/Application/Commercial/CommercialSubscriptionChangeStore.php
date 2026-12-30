<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Binds an approved subscription change to the existing Order lifecycle.
 * Execution, payment and entitlement effects remain separately governed.
 */
final readonly class CommercialSubscriptionChangeStore
{
    public function __construct(private CommercialOrderStore $orders) {}

    public function createDraft(
        CommercialSubscriptionChangeDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            SecurityChangeFence::acquire();
            $subscription = DB::table('commercial_subscriptions')
                ->where('id', $definition->currentSubscription->value)->lockForUpdate()->first();
            if ($subscription === null) {
                throw new InvalidArgumentException('Commercial subscription change source is unavailable.');
            }
            $state = $this->stringValue($this->rowValue($subscription, 'state'), 'Commercial subscription state');
            if (CommercialSubscriptionState::from($state)->isTerminal()) {
                throw new InvalidArgumentException('Terminal commercial subscription cannot be changed.');
            }
            $accountReference = $this->stringValue($this->rowValue($subscription,
                'commercial_account_reference'), 'Commercial subscription account');
            $subjectReference = $this->stringValue($this->rowValue($subscription, 'subject_reference'),
                'Commercial subscription subject');
            $account = DB::table('commercial_accounts')->where('stable_reference', $accountReference)->first();
            if ($account === null) {
                throw new InvalidArgumentException('Commercial subscription change account is unavailable.');
            }
            $effectiveUntil = $this->rowValue($subscription, 'effective_until');
            if ($definition->type === CommercialSubscriptionChangeType::Cancellation
                && is_string($effectiveUntil)
                && $definition->effectiveAt < new \DateTimeImmutable($effectiveUntil)) {
                throw new InvalidArgumentException('Commercial cancellation cannot precede the current term end.');
            }

            $terms = [
                'change_type' => $definition->type->value,
                'current_subscription_id' => $definition->currentSubscription->value,
                'accepted_terms' => $definition->acceptedTerms,
            ];
            $order = new CommercialOrderDefinition(
                $this->stringValue($this->rowValue($account, 'provider_context_reference'),
                    'Commercial subscription change context'),
                $accountReference,
                $subjectReference,
                'subscription.'.$definition->type->value,
                $terms,
                $definition->effectiveAt,
                $definition->expiresAt,
                $definition->idempotencyKey,
            );

            return $this->orders->createDraft($order, $actor, $reason);
        }, 3);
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
}
