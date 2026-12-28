<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Communication\NotificationEventCatalogueStore;
use App\Shared\Identity\CanonicalIdentifier;

/** Registers Group 04 security event contracts as Draft definitions; it never activates delivery. */
final readonly class SecurityNotificationEventRegistry
{
    /** @return array<string,CanonicalIdentifier> */
    public function registerDrafts(
        NotificationEventCatalogueStore $catalogue,
        CanonicalIdentifier $actor,
        string $reason,
    ): array {
        $ids = [];
        foreach (SecurityNotificationEventCatalog::definitions() as $code => $definition) {
            $ids[$code] = $catalogue->register(
                $code, $definition['friendly_name'], $definition['description'],
                $definition['contract'], $actor, $reason,
            );
        }

        return $ids;
    }
}
