<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Provider-specific transport behind the common authorized communication boundary. */
interface ProviderEmailAdapter
{
    public function identity(): string;

    public function version(): int;

    public function submit(
        ProviderEmailSubmission $submission,
        ProviderEmailConnection $connection,
        ProviderEmailCredential $credential,
    ): ProviderEmailSubmissionResult;
}
