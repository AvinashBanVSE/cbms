<?php

declare(strict_types=1);

namespace App\Application\Communication;

use InvalidArgumentException;

/** Exact immutable channel contract context supplied to a registered adapter probe. */
final readonly class ChannelQualificationRequest
{
    public function __construct(
        public ProviderChannel $channel,
        public string $externalEnvironment,
        public string $purpose,
        public int $contractRevision,
        public int $selectionGeneration,
        public string $destination,
        public string $content,
    ) {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $externalEnvironment) !== 1
            || preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $purpose) !== 1
            || $contractRevision < 1 || $selectionGeneration < 1
            || preg_match('/^[a-z][a-z0-9_.-]{1,149}$/D', $destination) !== 1
            || preg_match('/^[a-z][a-z0-9_.-]{1,149}$/D', $content) !== 1) {
            throw new InvalidArgumentException('Invalid channel qualification request.');
        }
    }
}
