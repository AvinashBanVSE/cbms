<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Append one exact session outcome per target within the owning execution transaction. */
final class SessionAdministrationHistory
{
    /**
     * @param  list<array{session: string, outcome: string, expected_generation: int, actual_generation: int}>  $outcomes
     */
    public function record(
        CanonicalIdentifier $account,
        SessionAdministrationOperation $operation,
        CanonicalIdentifier $attempt,
        array $outcomes,
        string $reason,
    ): void {
        if (DB::transactionLevel() < 1 || $outcomes === [] || trim($reason) === '' || strlen($reason) > 150) {
            throw new InvalidArgumentException('Session administration history boundary is unavailable.');
        }

        foreach ($outcomes as $outcome) {
            if (! in_array($outcome['outcome'], ['revoked', 'expired', 'already_terminal', 'denied_ineligible'], true)
                || $outcome['expected_generation'] < 1 || $outcome['actual_generation'] < 1) {
                throw new InvalidArgumentException('Session administration history outcome is invalid.');
            }
            $identity = DB::table('normal_sessions as session')
                ->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
                ->where('session.id', $outcome['session'])
                ->where('identity.user_id', $account->value)
                ->value('identity.id');
            if (! is_string($identity)) {
                throw new InvalidArgumentException('Session administration history target is unavailable.');
            }
            DB::table('session_security_history')->insert([
                'id' => CanonicalIdentifier::generate()->value,
                'attempt_id' => $attempt->value,
                'account_id' => $account->value,
                'session_id' => CanonicalIdentifier::fromString($outcome['session'])->value,
                'identity_id' => $identity,
                'operation' => $operation->value,
                'outcome' => $outcome['outcome'],
                'expected_generation' => $outcome['expected_generation'],
                'actual_generation' => $outcome['actual_generation'],
                'reason' => trim($reason),
                'recorded_at' => now(),
            ]);
        }
    }
}
