<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Closure;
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
            SecurityChangeFence::acquire();
            $issue = $this->issuer($actor, $session, $secret, $password, $mfaCode, $target, $purpose, $reason);

            return $issue === null ? null : $issue();
        }, 3);

        return $handover ?? throw new InvalidArgumentException('Recovery unavailable.');
    }

    /** @return (Closure():array{id:CanonicalIdentifier,temporary:string})|null */
    public function issuer(TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password, #[SensitiveParameter] ?string $mfaCode, CanonicalIdentifier $target,
        AdministrativeRecoveryPurpose $purpose, string $reason): ?Closure
    {
        SecurityChangeFence::assertHeld();
        $this->authorization->accountRecovery($actor, $session, $secret, $target);
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || ! $this->sessions->verifyOwningFactors($actor->account, $session, $secret, new SessionAdministrationProof($password, $mfaCode))) {
            return null;
        }
        $transaction = DB::scalar('SELECT txid_current()');
        $used = false;

        return function () use ($actor, $session, $secret, $target, $purpose, $reason, $transaction, &$used): array {
            SecurityChangeFence::assertHeld();
            if ($used || ! is_numeric($transaction) || $transaction !== DB::scalar('SELECT txid_current()')) {
                throw new InvalidArgumentException('Recovery unavailable.');
            }
            $used = true;
            $this->authorization->accountRecovery($actor, $session, $secret, $target);
            $this->effects->verify($actor, $session, $target, $purpose, $reason);
            $flow = $this->proofs->issueAdministrativeRecovery($target, $purpose);
            $this->effects->initiated($actor, $target, $flow['id'], $purpose, $reason);

            return ['id' => $flow['id'], 'temporary' => $flow['secret']];
        };
    }
}
