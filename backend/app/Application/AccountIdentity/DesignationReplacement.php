<?php

declare(strict_types=1);

namespace App\Application\AccountIdentity;

use App\Application\Authorization\AdministrativeLockout;
use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Atomic non-serving writer. Its guard must bind fresh proof, approval, successor MFA and an effective administrative path. */
final readonly class DesignationReplacement
{
    public function __construct(private CentralAuthorization $authorization, private AuthorityChangeGuard $safeguards) {}

    public function replace(
        TrustedContext $actor,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $business,
        CanonicalIdentifier $incumbent,
        CanonicalIdentifier $successor,
        int $version,
        string $reason,
    ): int {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Designation replacement unavailable.');
        }

        return DB::transaction(function () use ($actor, $session, $secret, $business, $incumbent, $successor, $version, $reason): int {
            AdministrativeLockout::serializeChange();
            $designation = $this->authorization->designationReplacement($actor, $session, $secret, $business, $incumbent, $successor, $version);
            $before = ['designation_id' => $designation->value, 'business_id' => $business->value, 'account_id' => $incumbent->value, 'version' => $version];
            $after = [...$before, 'account_id' => $successor->value, 'version' => $version + 1];
            DB::table('administrative_designations')->where('id', $designation->value)
                ->update(['account_id' => $successor->value, 'version' => $version + 1]);

            // The guard sees the proposed committed state under the same locks. Rejection rolls it back.
            $this->safeguards->verify('designations.replace', $actor->account, $before, $after, $reason);
            DB::table('administrative_designation_history')->insert([
                'designation_id' => $designation->value, 'version' => $version + 1,
                'previous_account_id' => $incumbent->value, 'successor_account_id' => $successor->value,
                'actor_id' => $actor->account->value, 'actor_context_id' => $actor->context->value,
                'reason' => $reason, 'recorded_at' => now(),
            ]);

            return $version + 1;
        }, 3);
    }
}
