<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** The purpose permits only a current, non-empty, verified account Email destination. */
final class RecoveryNoticeEmailEligibility
{
    public static function accepts(mixed $verified, mixed $email): bool
    {
        return $verified === true && EmailEndpointValidator::accepts($email);
    }
}
