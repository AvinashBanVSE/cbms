<?php

declare(strict_types=1);

namespace App\Application\Communication;

enum ProviderEmailEvidenceState: string
{
    case ConfirmedDelivered = 'confirmed_delivered';
    case ConfirmedNonDelivery = 'confirmed_non_delivery';
    case OutcomeUnknown = 'outcome_unknown';
    case ConflictingEvidence = 'conflicting_evidence';
}
