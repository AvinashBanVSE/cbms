<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** An adapter reports transport evidence only; Accepted never means Delivered. */
enum ProviderEmailSubmissionState: string
{
    case AcceptedWithoutDeliveryConfirmation = 'accepted_without_delivery_confirmation';
    case Rejected = 'confirmed_rejected';
    case OutcomeUnknown = 'outcome_unknown';
}
