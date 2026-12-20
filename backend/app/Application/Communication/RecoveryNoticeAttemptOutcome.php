<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum RecoveryNoticeAttemptOutcome: string
{
    case NotDispatched = 'not_dispatched';
    case ConfirmedRejected = 'confirmed_rejected';
    case ConfirmedNonDelivery = 'confirmed_non_delivery';
    case ConfirmedDelivered = 'confirmed_delivered';
    case AcceptedWithoutConfirmation = 'accepted_without_confirmation';
    case OutcomeUnknown = 'outcome_unknown';
    case ConflictingEvidence = 'conflicting_evidence';
}
