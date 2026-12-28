<?php

declare(strict_types=1);

namespace App\Application\Support;

use App\Application\Communication\NotificationEventCatalogueStore;
use App\Shared\Identity\CanonicalIdentifier;

/** Registers the canonical Support event contracts as Draft definitions without activating delivery. */
final readonly class SupportNotificationEventRegistry
{
    /** @return array<string,CanonicalIdentifier> */
    public function registerDrafts(
        NotificationEventCatalogueStore $catalogue,
        CanonicalIdentifier $actor,
        string $reason,
    ): array {
        $ids = [];
        foreach (SupportNotificationEventCatalog::definitions() as $code => $definition) {
            $ids[$code] = $catalogue->register(
                $code, $definition['friendly_name'], $definition['description'],
                $definition['contract'], $actor, $reason,
            );
        }

        return $ids;
    }
}
