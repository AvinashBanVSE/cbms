<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Approval\ApprovalSecureError;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Closure;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/** Transient authenticated evidence; never persisted with an approval request. */
final class SessionAdministrationExecutionBinding
{
    private ?SessionAdministrationIntent $verified = null;

    private ?SessionLedger $ledger = null;

    private ?int $transaction = null;

    private function __clone() {}

    public function __construct(
        public readonly TrustedContext $actor,
        public readonly CanonicalIdentifier $session,
        #[SensitiveParameter] public readonly string $secret,
        public readonly SessionAdministrationProof $freshProof,
        public readonly CanonicalIdentifier $confirmation,
        public readonly ?CanonicalIdentifier $preview,
    ) {}

    /** @param Closure():string $work */
    public function authenticated(SessionLedger $sessions, SessionAdministrationIntent $intent, Closure $work): string
    {
        SecurityChangeFence::assertHeld();
        if ($this->verified !== null || ! $sessions->verifyCurrentFactors($this->actor->account, $this->session,
            $this->secret, $this->freshProof->password, $this->freshProof->mfaCode)) {
            throw new ApprovalSecureError;
        }
        $transaction = DB::scalar('SELECT txid_current()');
        $this->transaction = is_numeric($transaction) ? (int) $transaction : throw new ApprovalSecureError;
        $this->ledger = $sessions;
        $this->verified = $intent;
        try {
            return $work();
        } finally {
            $this->verified = null;
            $this->ledger = null;
            $this->transaction = null;
        }
    }

    /** Only the matching writer call inside authenticated() may consume the factor check. */
    public function consume(SessionLedger $sessions, TrustedContext $actor, CanonicalIdentifier $session, #[SensitiveParameter] string $secret,
        SessionAdministrationCommand $command): void
    {
        SecurityChangeFence::assertHeld();
        $intent = $this->verified;
        $this->verified = null;
        $transaction = DB::scalar('SELECT txid_current()');
        if (! is_numeric($transaction) || $this->transaction !== (int) $transaction || $sessions !== $this->ledger
            || $intent === null || $intent != $command->intent() || $actor != $this->actor || $session != $this->session
            || ! hash_equals($this->secret, $secret) || $this->freshProof !== $command->freshProof
            || $this->confirmation != $command->confirmation || $this->preview != $command->preview) {
            throw new ApprovalSecureError;
        }
    }
}
