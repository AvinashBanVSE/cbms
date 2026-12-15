<?php

declare(strict_types=1);

namespace App\Application\Communication;

/** Ephemeral rendering result. Callers must not persist or log message values or protected fields. */
final readonly class RenderedMessage
{
    public function __construct(
        public string $templateIdentity,
        public int $templateVersion,
        public string $channel,
        public string $purpose,
        public string $language,
        public string $contentFormat,
        public string $content,
    ) {}
}
