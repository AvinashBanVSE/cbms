<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\RoleOwner;
use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Exact domain change; snapshots are evidence, never Permission identifiers. */
final readonly class DataProtectionChange
{
    /** @param list<string> $before
     * @param  list<string>  $after
     * @param  list<string>  $affectedAccounts
     */
    public function __construct(
        public string $operation,
        public RoleOwner $owner,
        public CanonicalIdentifier $record,
        public array $before,
        public array $after,
        public array $affectedAccounts,
        public ?CanonicalIdentifier $actor = null,
        public string $reason = 'Data protection management',
        public ?CanonicalIdentifier $targetBusiness = null,
    ) {
        if (! in_array($operation, ['clearances.grant', 'clearances.modify', 'clearances.expand',
            'clearances.suspend', 'clearances.restore', 'clearances.revoke', 'clearances.review', 'clearances.view', 'classifications.customize', 'classifications.view'], true)) {
            throw new InvalidArgumentException('Invalid data protection management operation.');
        }
    }
}
