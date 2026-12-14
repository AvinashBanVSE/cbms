<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Non-serving ordinary administration. The protected Owner uses independent console authority. */
final readonly class AdministrativeRecovery
{
    public function __construct(
        private CentralAuthorization $authorization,
        private SessionLedger $sessions,
        private RestrictedProofs $proofs,
        private AdministrativeRecoveryEffects $effects,
    ) {}

    /** @return array{id: CanonicalIdentifier, temporary: string} One-time handover to the authorized administrator. */
    public function initiate(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
        CanonicalIdentifier $target,
        AdministrativeRecoveryPurpose $purpose,
        string $reason,
    ): array {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Recovery unavailable.');
        }

        $handover = DB::transaction(function () use ($actor, $session, $secret, $password, $mfaCode, $target, $purpose, $reason): ?array {
            AdministrativeLockout::serializeChange();
            $this->authorization->accountRecovery($actor, $session, $secret, $target);
            if (! $this->sessions->verifyCurrentFactors($actor->account, $session, $secret, $password, $mfaCode)) {
                return null;
            }
            $this->effects->verify($actor, $session, $target, $purpose, $reason);
            $flow = $this->proofs->issueAdministrativeRecovery($target, $purpose);
            $this->effects->initiated($actor, $target, $flow['id'], $purpose, $reason);

            return ['id' => $flow['id'], 'temporary' => $flow['secret']];
        }, 3);

        return $handover ?? throw new InvalidArgumentException('Recovery unavailable.');
    }
}
