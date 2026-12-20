<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Read-only provider evidence inquiry; it cannot submit or retry a message. */
interface ProviderEmailEvidenceAdapter
{
    public function identity(): string;

    public function version(): int;

    public function inquire(
        ProviderEmailEvidenceInquiry $inquiry,
        ProviderEmailEvidenceConnection $connection,
        ProviderEmailEvidenceCredential $credential,
    ): ProviderEmailEvidenceResult;
}
