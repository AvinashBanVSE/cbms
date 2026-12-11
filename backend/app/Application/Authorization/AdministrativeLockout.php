<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Effective post-write guard for owning operations that can remove an independent administrative recovery path. */
final readonly class AdministrativeLockout implements AuthorityChangeGuard
{
    public function __construct(
        private CentralAuthorization $authorization,
        private AdministrativePathReadiness $readiness,
        private AuthorityChangeGuard $operationSafeguards,
    ) {}

    /** Take this before account, business, role or scope locks in every participating writer. */
    public static function serializeChange(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Administrative path check requires the owning transaction.');
        }
        DB::select("SELECT pg_advisory_xact_lock(hashtextextended('cbms-independent-administrative-paths', 0))");
    }

    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        $this->operationSafeguards->verify($operation, $actor, $before, $after, $reason);
        $this->assertPreserved();
    }

    public function assertPreserved(): void
    {
        self::serializeChange();
        $owner = DB::table('protected_root_identity')->value('account_id');
        if (is_string($owner) && ! $this->readiness->protectedConsoleAvailable(CanonicalIdentifier::fromString($owner))) {
            throw new InvalidArgumentException('Independent administrative recovery would be unavailable.');
        }

        /** @var list<string> $subjects */
        $subjects = DB::table('administrative_designations as designation')
            ->join('business_entities as business', 'business.id', '=', 'designation.business_id')
            ->where('business.state', 'Active')->orderBy('designation.account_id')->pluck('designation.account_id')->all();
        if ($subjects === []) {
            return;
        }
        /** @var list<string> $actors */
        $actors = DB::table('main_account_bindings')->orderBy('user_id')->pluck('user_id')->all();
        $candidates = array_map(CanonicalIdentifier::fromString(...), $actors);
        foreach ($subjects as $id) {
            if (! $this->hasIndependentPath(CanonicalIdentifier::fromString($id), $candidates)) {
                throw new InvalidArgumentException('Independent administrative recovery would be unavailable.');
            }
        }
    }

    /** @param list<CanonicalIdentifier> $candidates */
    private function hasIndependentPath(CanonicalIdentifier $subject, array $candidates): bool
    {
        foreach ($candidates as $actor) {
            if ($this->authorization->independentRecoveryCandidate($actor, $subject, $this->readiness->mandatoryMfa($actor))
                && $this->readiness->ordinaryRecoveryAvailable($actor, $subject)) {
                return true;
            }
        }

        return false;
    }
}
