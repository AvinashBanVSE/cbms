<?php

declare(strict_types=1);

namespace App\Application\Communication;

/**
 * Code-owned adapter probe for exact external configuration qualification.
 * Implementations must use only the exact registered adapter endpoint and
 * approved transport, with bounded time and payloads. They must be
 * side-effect-free and no-cost: no customer-facing send, provider charge,
 * billable delivery, provider configuration mutation, automatic retry or
 * fabricated success. If a provider requires an effectful or billable test,
 * it remains unqualified until a separate authorized test scope is available.
 */
interface ChannelQualificationProbe
{
    public function inspect(ChannelQualificationRequest $request): ChannelQualificationObservation;
}
