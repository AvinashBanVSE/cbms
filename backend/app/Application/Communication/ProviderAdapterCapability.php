<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Explicit adapter capabilities; no capability implies qualification or live dispatch authority. */
enum ProviderAdapterCapability: string
{
    case Dispatch = 'dispatch';
    case DeliveryEvidence = 'delivery_evidence';
    case NonDeliveryEvidence = 'non_delivery_evidence';
    case StatusInquiry = 'status_inquiry';
    case AuthenticatedCallback = 'authenticated_callback';
    case IdempotentSubmission = 'idempotent_submission';
}
