<?php

declare(strict_types=1);

namespace App\Application\Execution;

use App\Shared\Configuration\TypedConfiguration;
use InvalidArgumentException;

/** Registered operations and exact setting prerequisites; no executable handlers or bypasses. */
final class OperationRegistry
{
    /** @var array<string, RegisteredOperation> */
    private array $operations = [];

    private readonly TypedConfiguration $configuration;

    public function __construct(TypedConfiguration $configuration)
    {
        $this->configuration = $configuration;
    }

    public function register(RegisteredOperation $operation): void
    {
        if (isset($this->operations[$operation->key])) {
            throw new InvalidArgumentException('Duplicate operation registration.');
        }

        foreach ($operation->requiredSettings as $key) {
            $definition = $this->configuration->definition($key);
            if (array_diff($operation->contexts, $definition->contexts) !== []) {
                throw new InvalidArgumentException('Inapplicable operation prerequisite.');
            }
        }

        $this->operations[$operation->key] = $operation;
    }

    public function get(string $key, string $context): RegisteredOperation
    {
        $operation = $this->operations[$key] ?? throw new InvalidArgumentException('Unregistered operation.');
        if (in_array($context, $operation->contexts, true) === false) {
            throw new InvalidArgumentException('Operation is not applicable.');
        }

        return $operation;
    }

    /**
     * Return the registered metadata applicable to one exact context.
     * Registration is descriptive only; this does not grant authority or mark an operation ready.
     *
     * @return list<RegisteredOperation>
     */
    public function forContext(string $context): array
    {
        if (! in_array($context, ['main', 'provider', 'organization', 'unit'], true)) {
            throw new InvalidArgumentException('Invalid operation context.');
        }

        return array_values(array_filter(
            $this->operations,
            static fn (RegisteredOperation $operation): bool => in_array($context, $operation->contexts, true),
        ));
    }
}
