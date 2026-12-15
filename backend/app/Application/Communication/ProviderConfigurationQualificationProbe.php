<?php

declare(strict_types=1);

namespace App\Application\Communication;

/**
 * Code-owned provider check. A qualified result must attest current external rights for the exact request.
 * Implementations must use approved transport and protected credential access, enforce bounded time/payloads,
 * and must not send a customer-facing message, incur cost, retry, or fabricate evidence. If real qualification
 * requires an effectful or billable test, keep the operation non-serving until an authorized test scope exists.
 */
interface ProviderConfigurationQualificationProbe
{
    public function inspect(ProviderConfigurationQualificationRequest $request): ChannelQualificationObservation;
}
