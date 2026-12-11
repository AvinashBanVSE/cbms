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
        public ?int $userActivationGeneration = null,
    ) {
        $valid = match ($client) {
            'web' => $ingress !== null && $instance === null && $instanceGeneration === null,
            'desktop', 'mobile' => $ingress === null && $instance !== null && $instance !== ''
                && strlen($instance) <= 150 && $instanceGeneration !== null && $instanceGeneration > 0,
            default => false,
        };
        $activationValid = $client === 'mobile'
            ? $userActivationGeneration !== null && $userActivationGeneration > 0
            : $userActivationGeneration === null;
        if (! $valid || ! $activationValid) {
            throw new InvalidArgumentException('Invalid client binding.');
        }
    }

    public function digest(): string
    {
        $binding = [
            $this->client, $this->instance, $this->instanceGeneration,
            $this->ingress?->host, $this->ingress?->kind, $this->ingress?->generation,
        ];
        if ($this->userActivationGeneration !== null) {
            $binding[] = $this->userActivationGeneration;
        }

        return hash('sha256', json_encode($binding, JSON_THROW_ON_ERROR));
    }
}
