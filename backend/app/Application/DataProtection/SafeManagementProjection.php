<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\DataGovernance\DataProtection;
use App\Shared\DataGovernance\EffectiveClassificationResolver;
use InvalidArgumentException;

/** Only explicitly defined, independently classified safe management summaries may leave a writer. */
final readonly class SafeManagementProjection
{
    public function __construct(private DataElementRegistry $elements) {}

    /** @param list<string> $fields */
    public function requireFields(string $resource, string $record, array $fields): void
    {
        $resolver = new EffectiveClassificationResolver;
        foreach ($fields as $field) {
            $element = $this->elements->get($resource, $field);
            $effective = $resolver->resolve($element, $this->elements->boundaries($resource, $record));
            if (! DataProtection::canDiscloseElement($element, $effective, true, false)) {
                throw new InvalidArgumentException('Management projection is unavailable.');
            }
        }
    }
}
