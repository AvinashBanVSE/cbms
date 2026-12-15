<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Development-controlled registry; runtime data cannot add executable disclosure fields. */
final class MessageTemplateContractRegistry
{
    /** @var array<string,MessageTemplateContract> */
    private array $contracts = [];

    public function register(MessageTemplateContract $contract): void
    {
        $key = $contract->identity.':'.$contract->version;
        if (isset($this->contracts[$key])) {
            throw new InvalidArgumentException('Duplicate message template contract.');
        }
        $this->contracts[$key] = $contract;
    }

    public function require(string $identity, int $version): MessageTemplateContract
    {
        return $this->contracts[$identity.':'.$version]
            ?? throw new InvalidArgumentException('Message template contract is unavailable.');
    }
}
