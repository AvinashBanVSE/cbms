<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Execution\CanonicalIngress;
use InvalidArgumentException;

/** Current host or device binding resolved by the owning qualification adapter. */
final readonly class SessionBinding
{
    public function __construct(
        public string $client,
        public ?string $instance,
        public ?int $instanceGeneration,
        public ?CanonicalIngress $ingress,
    ) {
        $valid = match ($client) {
            'web' => $ingress !== null && $instance === null && $instanceGeneration === null,
            'desktop', 'mobile' => $ingress === null && $instance !== null && $instance !== ''
                && strlen($instance) <= 150 && $instanceGeneration !== null && $instanceGeneration > 0,
            default => false,
        };
        if (! $valid) {
            throw new InvalidArgumentException('Invalid client binding.');
        }
    }

    public function digest(): string
    {
        return hash('sha256', json_encode([
            $this->client, $this->instance, $this->instanceGeneration,
            $this->ingress?->host, $this->ingress?->kind, $this->ingress?->generation,
        ], JSON_THROW_ON_ERROR));
    }
}
