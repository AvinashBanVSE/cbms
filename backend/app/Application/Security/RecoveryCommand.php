<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Authorization\AuthorityScope;
use App\Application\Authorization\RoleOwner;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final readonly class RecoveryCommand
{
    public string $operation;

    public function __construct(
        public CanonicalIdentifier $subject,
        public RoleOwner $owner,
        public int $version,
        public int $generation,
        public AdministrativeRecoveryPurpose $purpose,
        public string $reason,
    ) {
        if ($version < 1 || $generation < 1 || trim($reason) !== $reason || $reason === '' || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Recovery unavailable.');
        }
        $this->operation = 'accounts.recover';
    }

    public function target(): string
    {
        return $this->subject->value;
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return ['operation' => $this->operation, 'subject' => $this->target(), 'owner' => $this->owner->id->value,
            'kind' => $this->owner->type, 'version' => $this->version, 'generation' => $this->generation,
            'purpose' => $this->purpose->value, 'reason' => $this->reason];
    }

    /** @return non-empty-list<string> */
    public function effects(): array
    {
        // Every purpose invalidates the same account-bound proofs, access and sessions.
        return [hash('sha256', 'administrative-recovery:'.$this->target())];
    }

    public function assertTarget(bool $beforeWrite): void
    {
        SecurityChangeFence::assertHeld();
        $user = SecurityAccounts::lock($this->subject);
        $generation = DB::table('credential_identities')->where('user_id', $this->target())->lockForUpdate()->value('generation');
        if ((new AuthorityScope)->accountContext($this->subject) != $this->owner || $user->version !== $this->version
            || ! is_int($generation) || ($generation !== $this->generation && ($beforeWrite || $generation !== $this->generation + 1))) {
            throw new InvalidArgumentException('Recovery unavailable.');
        }
    }
}
