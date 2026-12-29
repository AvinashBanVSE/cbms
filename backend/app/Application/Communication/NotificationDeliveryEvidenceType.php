<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum NotificationDeliveryEvidenceType: string
{
    case DispatchSubmitted = 'dispatch_submitted';
    case SubmissionRejected = 'submission_rejected';
    case ProviderAccepted = 'provider_accepted';
    case ProviderRejected = 'provider_rejected';
    case ConfirmedDelivered = 'confirmed_delivered';
    case ConfirmedNonDelivery = 'confirmed_non_delivery';
    case InternalPersistenceConfirmed = 'internal_persistence_confirmed';
    case OutcomeUnknown = 'outcome_unknown';
    case Conflicting = 'conflicting';
}
