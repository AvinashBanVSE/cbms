<?php

declare(strict_types=1);

namespace App\Application\Installation;

use App\Application\Execution\ExecutionOutcome;
use App\Application\Execution\ExecutionTransaction;
use App\Application\Execution\OperationRegistry;
use App\Application\Security\SecurityAccounts;
use App\Application\Security\SessionAdministrationEventCapture;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Non-serving protected-console operation; no ordinary administrator or route can invoke it. */
final readonly class ProtectedOwnerSessionRevocation
{
    public const OPERATION = 'sessions.protected_emergency_revoke';

    public function __construct(
        private ProtectedInstallationBoundary $installation,
        private ExecutionTransaction $execution,
        private OperationRegistry $operations,
        private SessionAdministrationEventCapture $events,
        private ProtectedOwnerSessionRevocationEffects $effects,
    ) {}

    /** Return the durable execution outcome key, preserving idempotent replay semantics. */
    public function revoke(CanonicalIdentifier $target, string $requestKey, string $reason): string
    {
        $requestKey = trim($requestKey);
        $reason = trim($reason);
        if ($requestKey === '' || mb_strlen($requestKey) > 150 || $reason === '' || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Protected session revocation unavailable.');
        }

        return DB::transaction(function () use ($target, $requestKey, $reason): string {
            SecurityChangeFence::acquire();
            $account = $this->installation->emergencySessionRevocationAccount($target);
            $registered = $this->operations->get(self::OPERATION, 'main');
            if ($registered->authoritySource !== 'protected-owner-console') {
                throw new InvalidArgumentException('Protected session revocation registration unavailable.');
            }
            $operator = trim($this->effects->confirm($target, $account, $reason));
            if ($operator === '' || mb_strlen($operator) > 255) {
                throw new InvalidArgumentException('Protected session revocation operator unavailable.');
            }
            $fingerprint = hash('sha256', json_encode([$target->value, $account->value, $reason], JSON_THROW_ON_ERROR));
            $binding = hash('sha256', json_encode([$target->value, $account->value, $operator], JSON_THROW_ON_ERROR));

            return $this->execution->execute(
                'security', self::OPERATION, $account->value, $requestKey, $fingerprint, $operator,
                function (string $attemptId) use ($target, $account, $reason, $operator): ExecutionOutcome {
                    SecurityAccounts::lock($account);
                    if (! SecurityAccounts::isProtected($account->value)) {
                        throw new InvalidArgumentException('Protected session revocation unavailable.');
                    }
                    /** @var list<object{session_id: string}> $rows */
                    $rows = DB::table('normal_sessions as session')
                        ->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
                        ->where('identity.user_id', $account->value)->where('session.state', 'Active')
                        ->orderBy('session.id')->lockForUpdate()->get(['session.id as session_id'])->all();
                    $at = now();
                    foreach ($rows as $row) {
                        DB::table('normal_sessions')->where('id', $row->session_id)->update([
                            'state' => 'Revoked', 'end_reason' => 'Protected owner emergency revocation', 'ended_at' => $at,
                        ]);
                    }
                    DB::table('restricted_security_flows')->where('user_id', $account->value)->whereNull('ended_at')->update([
                        'ended_at' => $at, 'secret_verifier' => str_repeat('0', 64), 'temporary_verifier' => null,
                    ]);
                    $sessions = array_map(
                        static fn (object $row): CanonicalIdentifier => CanonicalIdentifier::fromString($row->session_id),
                        $rows,
                    );
                    $this->events->recordProtected(CanonicalIdentifier::fromString($attemptId), $account, $sessions);

                    return new ExecutionOutcome($attemptId, [
                        'target' => $target->value,
                        'account' => $account->value,
                        'operator_reference' => $operator,
                        'reason' => $reason,
                        'revoked_session_count' => count($sessions),
                    ]);
                },
                $binding,
            );
        }, 3);
    }
}
