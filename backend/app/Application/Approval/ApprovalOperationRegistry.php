<?php

declare(strict_types=1);

namespace App\Application\Approval;

use InvalidArgumentException;

/** Development-owned integration inventory; registration does not create Permission or approval requirements. */
final class ApprovalOperationRegistry
{
    /** @var array<string,ApprovalOperationContract> */
    private array $operations = [];

    public function register(ApprovalOperationContract $operation): void
    {
        if (isset($this->operations[$operation->identity()]) || $operation->identity() === '' || $operation->permissionReference() === '') {
            throw new InvalidArgumentException('Duplicate or incomplete approval operation.');
        }
        if ($operation->version() < 1) {
            throw new InvalidArgumentException('Invalid approval operation version.');
        }
        $this->operations[$operation->identity()] = $operation;
    }

    public function get(string $identity): ApprovalOperationContract
    {
        return $this->operations[$identity] ?? throw new InvalidArgumentException('Unregistered approval operation.');
    }
}
