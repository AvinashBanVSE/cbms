<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Enforces the source-owned trial uniqueness boundary without selecting a
 * product, inventing a duration or granting an entitlement.
 */
final class CommercialTrialEligibilityGuard
{
    public function assertCanActivate(
        CommercialSubscriptionFamily $family,
        string $subjectReference,
        string $currentSubscriptionId,
    ): void {
        if ($subjectReference === '' || trim($subjectReference) !== $subjectReference
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{1,149}$/D', $subjectReference) !== 1) {
            throw new InvalidArgumentException('Commercial trial subject is unavailable.');
        }

        $trialAlreadyUsed = DB::table('commercial_subscription_history as history')
            ->join('commercial_subscriptions as subscriptions', 'subscriptions.id', '=', 'history.subscription_id')
            ->where('subscriptions.family', $family->value)
            ->where('subscriptions.subject_reference', $subjectReference)
            ->where('history.to_state', CommercialSubscriptionState::Trial->value)
            ->exists();
        if ($trialAlreadyUsed) {
            throw new InvalidArgumentException('Commercial trial eligibility is unavailable.');
        }

        $anotherOpenSubscription = DB::table('commercial_subscriptions')
            ->where('family', $family->value)
            ->where('subject_reference', $subjectReference)
            ->where('id', '!=', $currentSubscriptionId)
            ->whereIn('state', [
                CommercialSubscriptionState::PendingActivation->value,
                CommercialSubscriptionState::Trial->value,
                CommercialSubscriptionState::Active->value,
                CommercialSubscriptionState::GracePeriod->value,
                CommercialSubscriptionState::Suspended->value,
            ])->exists();
        if ($anotherOpenSubscription) {
            throw new InvalidArgumentException('Commercial subject has another open subscription.');
        }
    }
}
