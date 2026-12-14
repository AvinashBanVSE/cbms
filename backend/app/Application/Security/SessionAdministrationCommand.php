<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use InvalidArgumentException;

/** Immutable explicit selection; no queue or writer may expand it. */
final readonly class SessionAdministrationCommand
{
    /** @var non-empty-list<SessionAdministrationTarget> */
    public array $targets;

    /**
     * @param  list<SessionAdministrationTarget>  $targets
     */
    public function __construct(
        public SessionAdministrationOperation $operation,
        public CanonicalIdentifier $account,
        array $targets,
        public string $reason,
        public string $requestKey,
        public CanonicalIdentifier $confirmation,
        public SessionAdministrationProof $freshProof,
        public ?CanonicalIdentifier $preview = null,
    ) {
        new SessionAdministrationIntent($operation, $account, $targets, $reason);
        if ($targets === [] || ($operation->bulk() && $preview === null) || $requestKey === '') {
            throw new InvalidArgumentException('Invalid session administration command.');
        }
        $this->targets = $targets;
    }

    public function intent(): SessionAdministrationIntent
    {
        return new SessionAdministrationIntent($this->operation, $this->account, $this->targets, $this->reason);
    }

    public function fingerprint(): string
    {
        $intent = $this->intent();

        return hash('sha256', json_encode([
            $this->operation->value,
            $this->account->value,
            array_map(static fn (SessionAdministrationTarget $target): array => [$target->session->value, $target->generation], $intent->targets),
            $intent->reason,
            $this->confirmation->value,
            $this->preview?->value,
        ], JSON_THROW_ON_ERROR));
    }
}
