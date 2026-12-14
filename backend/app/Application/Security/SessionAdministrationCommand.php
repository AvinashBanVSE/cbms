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
        $ids = array_map(static fn (SessionAdministrationTarget $target): string => $target->session->value, $targets);
        if ($targets === [] || count($ids) !== count(array_unique($ids))
            || ($operation === SessionAdministrationOperation::RevokeSelected && count($targets) !== 1)
            || ($operation->bulk() && $preview === null)
            || trim($reason) === '' || strlen($reason) > 150 || $requestKey === '') {
            throw new InvalidArgumentException('Invalid session administration command.');
        }
        $this->targets = $targets;
    }

    public function fingerprint(): string
    {
        $targets = $this->targets;
        usort($targets, static fn (SessionAdministrationTarget $left, SessionAdministrationTarget $right): int => strcmp($left->session->value, $right->session->value));

        return hash('sha256', json_encode([
            $this->operation->value,
            $this->account->value,
            array_map(static fn (SessionAdministrationTarget $target): array => [$target->session->value, $target->generation], $targets),
            trim($this->reason),
            $this->confirmation->value,
            $this->preview?->value,
        ], JSON_THROW_ON_ERROR));
    }
}
