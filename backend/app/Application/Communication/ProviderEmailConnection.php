<?php

declare(strict_types=1);

namespace App\Application\Communication;

use Illuminate\Support\Str;

/** Non-secret exact connection snapshot; actual secrets are resolved separately. */
final readonly class ProviderEmailConnection
{
    public function __construct(
        public string $adapterIdentity,
        public int $adapterVersion,
        public string $connectionId,
        public int $configurationVersion,
        public string $credentialReference,
        public int $credentialGeneration,
        public SmtpEmailConnectionSettings|ZohoCpaasEmailConnectionSettings|MailjetEmailConnectionSettings $settings,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{1,149}$/D', $adapterIdentity) !== 1
            || $adapterVersion < 1 || ! Str::isUuid($connectionId)
            || $configurationVersion < 1 || preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:@-]{0,149}$/D', $credentialReference) !== 1
            || $credentialGeneration < 1) {
            throw new \InvalidArgumentException('Provider Email connection is unavailable.');
        }
    }
}
