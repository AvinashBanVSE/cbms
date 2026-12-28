<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Application\Configuration\SecuritySettings;
use App\Application\Configuration\SessionSettings;
use App\Application\DataProtection\DatabaseEffectiveClassificationResolver;
use App\Application\Execution\EventRegistry;
use App\Application\Execution\ExecutionTransaction;
use App\Shared\DataGovernance\DataProtection;
use App\Shared\DataGovernance\FoundationDataElements;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * Non-serving ledger. Admission and rotation share the account lock.
 *
 * @phpstan-import-type SecurityAccount from SecurityAccounts
 */
final class SessionLedger implements MainPortalSessionOperations
{
    private readonly ?SessionPolicy $policy;

    private readonly PasswordPolicyResolver $passwordPolicies;

    private readonly RestrictedProofs $restrictedProofs;

    /** @param object|null $policy Explicit SessionPolicy test override; production passes null and resolves canonical password settings. */
    public function __construct(
        private readonly SecretVerifier $verifiers,
        private readonly TotpAuthenticator $totp,
        private readonly SessionBindingProvider $bindings,
        ?object $policy = null,
        ?PasswordPolicyResolver $passwordPolicies = null,
        ?RestrictedProofs $restrictedProofs = null,
    ) {
        if ($policy !== null && ! $policy instanceof SessionPolicy) {
            throw new InvalidArgumentException('Invalid session policy override.');
        }
        $this->policy = $policy;
        $this->passwordPolicies = $passwordPolicies ?? ($policy === null
            ? app(PasswordPolicyResolver::class)
            : new class implements PasswordPolicyResolver
            {
                public function passwordPolicy(CanonicalIdentifier $scope, bool $protectedOwner = false): PasswordPolicy
                {
                    return new PasswordPolicy(minimum: $protectedOwner ? 15 : 8, protectedOwner: $protectedOwner);
                }
            });
        $this->restrictedProofs = $restrictedProofs ?? app(RestrictedProofs::class);
    }

    /** @return array{id: string, secret: string, restricted?: true, purpose?: 'password-change'} */
    public function admit(
        CanonicalIdentifier $account,
        CanonicalIdentifier $identity,
        string $userCode,
        string $identifierKind,
        string $identifier,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode = null,
        bool $requestRestrictedAdmission = false,
    ): array {
        $issued = DB::transaction(function () use ($account, $identity, $userCode, $identifierKind, $identifier, $password, $mfaCode, $requestRestrictedAdmission): ?array {
            $user = $this->lockAccount($account);
            $context = SecurityAccounts::binding($user->id);
            $security = $this->securityPolicy($context['business']);
            $binding = $this->bindings->current($account, $context['kind'], $context['business']);
            /** @var object{password_hash: ?string, generation: int}|null $credential */
            $credential = DB::table('credential_identities')->where('user_id', $user->id)->first();
            if ($user->state !== 'Active' || $user->user_code !== $userCode
                || ! $this->identifierEnabled($security, $identifierKind)
                || ! SecurityAccounts::matchesIdentifier($user, $identifierKind, $identifier) || $binding === null
                || ! SecurityAccounts::activationCurrent($user->id, $binding)
                || $credential?->password_hash === null || ! password_verify($password, $credential->password_hash)
                || ! DB::table('account_session_identities')->where('id', $identity->value)->where('user_id', $user->id)
                    ->where('context_kind', $context['kind'])->where('business_id', $context['business'])->exists()) {
                return null;
            }
            $protectedOwner = SecurityAccounts::isProtected($account->value);
            try {
                $passwordPolicy = $this->passwordPolicies->passwordPolicy(CanonicalIdentifier::fromString($context['business']), $protectedOwner);
            } catch (InvalidArgumentException) {
                return null;
            }
            try {
                $passwordPolicy->validate($password);
            } catch (InvalidArgumentException) {
                $flow = $this->restrictedProofs->beginPasswordChange($account, $password, $mfaCode, $this->totp);

                return ['id' => $flow['id']->value, 'secret' => $flow['secret'], 'restricted' => true, 'purpose' => 'password-change'];
            }
            $hasMfa = DB::table('totp_authenticators')->where('user_id', $user->id)->exists();
            if ($this->requiresMfa($account, $security)
                && (! $hasMfa || $mfaCode === null || ! $this->totp->challenge($account, $mfaCode))) {
                return null;
            }
            if (! $this->hasCapacity($this->activeSessions($account), $binding, $this->limits($account))) {
                if (! $requestRestrictedAdmission) {
                    return null;
                }

                return $this->issueAdmissionFlow($account, $identity, $context, $binding, $credential->generation, $hasMfa);
            }

            return $this->issueSession($account, $identity, $binding, $credential->generation, $hasMfa, $this->limits($account));
        }, 3);

        return $issued ?? throw new InvalidArgumentException('Normal admission rejected.');
    }

    /** @return list<array{id: string, client?: string}> */
    public function restrictedSelection(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret): array
    {
        return DB::transaction(function () use ($account, $flow, $secret): array {
            $this->verifyAdmissionFlow($account, $flow, $secret);
            /** @var list<object{id: string, client: string}> $sessions */
            $sessions = $this->activeSessions($account)->select('id', 'client')->orderBy('id')->get()->all();

            return $this->ownSessionProjection($account, $sessions);
        }, 3);
    }

    /** @return array{id: string, secret: string} */
    public function admitAfterSelection(
        CanonicalIdentifier $account,
        CanonicalIdentifier $flow,
        #[SensitiveParameter] string $secret,
        CanonicalIdentifier $selected,
    ): array {
        return DB::transaction(function () use ($account, $flow, $secret, $selected): array {
            [$row, $binding] = $this->verifyAdmissionFlow($account, $flow, $secret);
            $active = $this->activeSessions($account);
            if (! (clone $active)->where('id', $selected->value)->exists()) {
                throw new InvalidArgumentException('Admission selection rejected.');
            }
            $this->end($selected, 'Revoked', 'Holder admission selection');
            if (! $this->hasCapacity($active, $binding, $this->limits($account))) {
                throw new InvalidArgumentException('Admission selection rejected.');
            }
            DB::table('restricted_security_flows')->where('id', $flow->value)->update([
                'ended_at' => now(), 'secret_verifier' => str_repeat('0', 64),
            ]);

            return $this->issueSession(
                $account, CanonicalIdentifier::fromString($row->admission_identity_id), $binding, $row->credential_generation,
                $row->admission_mfa, $this->limits($account), CarbonImmutable::parse($row->created_at),
            );
        }, 3);
    }

    /** @return array{object{admission_identity_id: string, credential_generation: int, admission_mfa: bool, created_at: string}, SessionBinding} */
    private function verifyAdmissionFlow(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret): array
    {
        $user = $this->lockAccount($account);
        $context = SecurityAccounts::binding($user->id);
        $binding = $this->bindings->current($account, $context['kind'], $context['business']);
        /** @var object{admission_identity_id: string, credential_generation: int, admission_binding: string, admission_mfa: bool, created_at: string, expires_at: string, secret_verifier: string}|null $row */
        $row = DB::table('restricted_security_flows')->where('id', $flow->value)->where('user_id', $user->id)
            ->where('purpose', 'session-admission')->where('context_kind', $context['kind'])
            ->where('business_id', $context['business'])->whereNull('ended_at')->lockForUpdate()->first();
        $generation = DB::table('credential_identities')->where('user_id', $user->id)->value('generation');
        $requiresMfa = $this->requiresMfa($account, $this->securityPolicy($context['business']));
        $limits = $this->limits($account);
        if ($row === null || $binding === null || $user->state !== 'Active' || $row->credential_generation !== $generation
            || ! SecurityAccounts::activationCurrent($user->id, $binding)
            || ($requiresMfa && ! $row->admission_mfa) || $binding->digest() !== $row->admission_binding
            || now()->gte(CarbonImmutable::parse($row->expires_at))
            || now()->gte(CarbonImmutable::parse($row->created_at)->addMinutes($limits->absoluteMinutes))
            || ! DB::table('account_session_identities')->where('id', $row->admission_identity_id)->where('user_id', $user->id)
                ->where('context_kind', $context['kind'])->where('business_id', $context['business'])->exists()
            || ! $this->verifiers->matches('session-admission:'.$flow->value, $secret, $row->secret_verifier)) {
            throw new InvalidArgumentException('Restricted admission rejected.');
        }

        return [$row, $binding];
    }

    /** @param array{kind: string, business: string} $context
     * @return array{id: string, secret: string, restricted: true}
     */
    private function issueAdmissionFlow(
        CanonicalIdentifier $account,
        CanonicalIdentifier $identity,
        array $context,
        SessionBinding $binding,
        int $credentialGeneration,
        bool $provedMfa,
    ): array {
        $at = now();
        $limits = $this->limits($account);
        DB::table('restricted_security_flows')->where('user_id', $account->value)
            ->where('purpose', 'session-admission')->whereNull('ended_at')->update([
                'ended_at' => $at, 'secret_verifier' => str_repeat('0', 64),
            ]);
        $id = CanonicalIdentifier::generate()->value;
        $secret = bin2hex(random_bytes(32));
        DB::table('restricted_security_flows')->insert([
            'id' => $id, 'user_id' => $account->value, 'purpose' => 'session-admission',
            'context_kind' => $context['kind'], 'business_id' => $context['business'],
            'admission_identity_id' => $identity->value, 'admission_binding' => $binding->digest(),
            'admission_mfa' => $provedMfa, 'credential_generation' => $credentialGeneration,
            'secret_verifier' => $this->verifiers->digest('session-admission:'.$id, $secret),
            'created_at' => $at, 'expires_at' => $at->copy()->addMinutes(min(5, $limits->absoluteMinutes)),
        ]);

        return ['id' => $id, 'secret' => $secret, 'restricted' => true];
    }

    private function activeSessions(CanonicalIdentifier $account): Builder
    {
        $at = CarbonImmutable::now();
        $limits = $this->limits($account);
        $active = DB::table('normal_sessions')->whereIn('identity_id', DB::table('account_session_identities')
            ->select('id')->where('user_id', $account->value))->where('state', 'Active');
        (clone $active)->where(function (Builder $query) use ($at, $limits): void {
            $query->where('idle_deadline', '<=', $at)->orWhere('absolute_deadline', '<=', $at)->orWhere('policy_absolute_deadline', '<=', $at)
                ->orWhere('authenticated_at', '<=', $at->subMinutes($limits->absoluteMinutes))
                ->orWhere('last_activity_at', '<=', $at->subMinutes($limits->idleMinutes));
        })->update(['state' => 'Expired', 'end_reason' => 'Effective deadline', 'ended_at' => $at]);

        $context = SecurityAccounts::binding($account->value);
        if ($this->requiresMfa($account, $this->securityPolicy($context['business']))) {
            (clone $active)->where('mfa_proved', false)->update([
                'state' => 'Revoked', 'end_reason' => 'Current MFA requirement', 'ended_at' => $at,
            ]);
        }

        return $active;
    }

    /** @param array<string, bool|int|string>|null $security */
    private function requiresMfa(CanonicalIdentifier $account, ?array $security = null): bool
    {
        return (($security['mfa.mandatory'] ?? false) === true) || ($this->policy->mandatoryMfa ?? false) || SecurityAccounts::isProtected($account->value)
            || DB::table('credential_identities')->where('user_id', $account->value)->where('mfa_reenrollment_required', true)->exists()
            || DB::table('totp_authenticators')->where('user_id', $account->value)->exists();
    }

    /** @return array<string, bool|int|string>|null */
    private function securityPolicy(string $business): ?array
    {
        if ($this->policy !== null) {
            return null;
        }

        return app(SecuritySettings::class)->readPolicy(CanonicalIdentifier::fromString($business));
    }

    /** @param array<string, bool|int|string>|null $security */
    private function identifierEnabled(?array $security, string $kind): bool
    {
        return $security === null || ($security['login.'.$kind.'_enabled'] ?? false) === true;
    }

    private function hasCapacity(Builder $active, SessionBinding $binding, SessionPolicy $limits): bool
    {
        $limit = match ($binding->client) {
            'web' => $limits->web,
            'desktop' => $limits->desktop,
            'mobile' => $limits->mobile,
            default => 0,
        };

        return (clone $active)->count() < $limits->overall
            && (clone $active)->where('client', $binding->client)->count() < $limit;
    }

    /** @return array{id: string, secret: string} */
    private function issueSession(
        CanonicalIdentifier $account,
        CanonicalIdentifier $identity,
        SessionBinding $binding,
        int $credentialGeneration,
        bool $provedMfa,
        SessionPolicy $limits,
        ?CarbonImmutable $authenticatedAt = null,
    ): array {
        $at = CarbonImmutable::now();
        $authenticatedAt ??= $at;
        $absolute = $authenticatedAt->addMinutes($limits->absoluteMinutes);
        $id = CanonicalIdentifier::generate()->value;
        $secret = bin2hex(random_bytes(32));
        $events = app(EventRegistry::class);
        SecurityEventContracts::register($events);
        $execution = new ExecutionTransaction($events);
        $fingerprint = hash('sha256', json_encode([
            'account' => $account->value, 'identity' => $identity->value, 'session' => $id,
            'client' => $binding->client,
        ], JSON_THROW_ON_ERROR));
        $execution->execute('security', SecurityEventContracts::LOGIN_SUCCEEDED, $account->value, $id, $fingerprint,
            $account->value, function (string $attempt) use ($execution, $account, $identity, $binding, $credentialGeneration,
                $provedMfa, $id, $secret, $authenticatedAt, $at, $absolute, $limits): string {
                DB::table('normal_sessions')->insert([
                    'id' => $id, 'identity_id' => $identity->value, 'client' => $binding->client,
                    'instance_key' => $binding->instance, 'instance_generation' => $binding->instanceGeneration,
                    'host_key' => $binding->ingress?->host, 'host_generation' => $binding->ingress?->generation,
                    'credential_generation' => $credentialGeneration, 'mfa_proved' => $provedMfa,
                    'secret_verifier' => $this->verifiers->digest($id, $secret), 'state' => 'Active',
                    'authenticated_at' => $authenticatedAt, 'last_activity_at' => $at,
                    'idle_deadline' => min($at->addMinutes($limits->idleMinutes), $absolute),
                    'absolute_deadline' => $absolute,
                ]);
                $execution->recordEvent($attempt, SecurityEventContracts::LOGIN_SUCCEEDED, 'security', [
                    'account' => $account->value,
                    'session' => $id,
                    'client' => $binding->client,
                ]);

                return $id;
            });

        return ['id' => $id, 'secret' => $secret];
    }

    public function refresh(CanonicalIdentifier $account, CanonicalIdentifier $id, #[SensitiveParameter] string $secret): string
    {
        $next = DB::transaction(function () use ($account, $id, $secret): ?string {
            $row = $this->lockedSession($account, $id);
            if ($row->state !== 'Active' || $this->expire($id, $row, $this->limits($account))) {
                return null;
            }
            if (! $this->verifiers->matches($id->value, $secret, $row->secret_verifier)) {
                $digest = $this->verifiers->digest($id->value, $secret);
                if (DB::table('retired_session_verifiers')->where('session_id', $id->value)->where('verifier', $digest)->exists()) {
                    $this->end($id, 'Revoked', 'Credential replay');
                    $this->recordTokenReplay($account, $id);
                }

                return null;
            }
            $next = bin2hex(random_bytes(32));
            DB::table('retired_session_verifiers')->insert([
                'session_id' => $id->value, 'verifier' => $row->secret_verifier, 'retired_at' => now(),
            ]);
            DB::table('normal_sessions')->where('id', $id->value)->update([
                'secret_verifier' => $this->verifiers->digest($id->value, $next), 'generation' => $row->generation + 1,
            ]);

            return $next;
        }, 3);

        return $next ?? throw new InvalidArgumentException('Session credential rejected.');
    }

    private function recordTokenReplay(CanonicalIdentifier $account, CanonicalIdentifier $session): void
    {
        $events = app(EventRegistry::class);
        SecurityEventContracts::register($events);
        $execution = new ExecutionTransaction($events);
        $fingerprint = hash('sha256', json_encode([
            'account' => $account->value,
            'session' => $session->value,
        ], JSON_THROW_ON_ERROR));
        $execution->execute('security', SecurityEventContracts::TOKEN_REPLAY, $account->value, $session->value,
            $fingerprint, 'system:session-replay-detector', function (string $attempt) use ($execution, $account, $session): string {
                $execution->recordEvent($attempt, SecurityEventContracts::TOKEN_REPLAY, 'security', [
                    'account' => $account->value,
                    'session' => $session->value,
                ]);

                return $session->value;
            });
    }

    private function recordSessionRevocation(CanonicalIdentifier $account, CanonicalIdentifier $session, string $operation): void
    {
        $events = app(EventRegistry::class);
        SecurityEventContracts::register($events);
        $execution = new ExecutionTransaction($events);
        $fingerprint = hash('sha256', json_encode([
            'account' => $account->value,
            'session' => $session->value,
            'operation' => $operation,
        ], JSON_THROW_ON_ERROR));
        $execution->execute('security', SecurityEventContracts::SESSION_REVOKED, $account->value,
            $session->value.':'.$operation, $fingerprint, $account->value,
            function (string $attempt) use ($execution, $account, $session, $operation): string {
                $execution->recordEvent($attempt, SecurityEventContracts::SESSION_REVOKED, 'security', [
                    'account' => $account->value,
                    'session' => $session->value,
                    'operation' => $operation,
                ]);

                return $session->value;
            });
    }

    /** @param non-empty-list<string> $targets */
    private function recordAllSessionsLogout(CanonicalIdentifier $account, CanonicalIdentifier $session, array $targets): void
    {
        $events = app(EventRegistry::class);
        SecurityEventContracts::register($events);
        $execution = new ExecutionTransaction($events);
        $fingerprint = hash('sha256', json_encode([
            'account' => $account->value,
            'session' => $session->value,
            'targets' => $targets,
        ], JSON_THROW_ON_ERROR));
        $execution->execute('security', SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL, $account->value,
            $session->value, $fingerprint, $account->value,
            function (string $attempt) use ($execution, $account, $session, $targets): string {
                $execution->recordEvent($attempt, SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL, 'security', [
                    'account' => $account->value,
                    'session' => $session->value,
                    'targets' => $targets,
                ]);

                return $session->value;
            });
    }

    private function recordSuspiciousSession(CanonicalIdentifier $account, CanonicalIdentifier $session): void
    {
        $events = app(EventRegistry::class);
        SecurityEventContracts::register($events);
        $execution = new ExecutionTransaction($events);
        $fingerprint = hash('sha256', json_encode([
            'account' => $account->value,
            'session' => $session->value,
        ], JSON_THROW_ON_ERROR));
        $execution->execute('security', SecurityEventContracts::SUSPICIOUS_SESSION_REPORTED, $account->value,
            $session->value, $fingerprint, $account->value,
            function (string $attempt) use ($execution, $account, $session): string {
                $execution->recordEvent($attempt, SecurityEventContracts::SUSPICIOUS_SESSION_REPORTED, 'security', [
                    'account' => $account->value,
                    'session' => $session->value,
                ]);

                return $session->value;
            });
    }

    /** @param list<string> $targets */
    private function recordOthersSessionsLogout(CanonicalIdentifier $account, CanonicalIdentifier $session, array $targets): void
    {
        $events = app(EventRegistry::class);
        SecurityEventContracts::register($events);
        $execution = new ExecutionTransaction($events);
        sort($targets, SORT_STRING);
        $fingerprint = hash('sha256', json_encode([
            'account' => $account->value,
            'session' => $session->value,
            'targets' => $targets,
        ], JSON_THROW_ON_ERROR));
        $requestKey = hash('sha256', json_encode([
            'session' => $session->value,
            'targets' => $targets,
        ], JSON_THROW_ON_ERROR));
        $execution->execute('security', SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS, $account->value,
            $requestKey, $fingerprint, $account->value,
            function (string $attempt) use ($execution, $account, $session, $targets): string {
                $execution->recordEvent($attempt, SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS, 'security', [
                    'account' => $account->value,
                    'session' => $session->value,
                    'targets' => $targets,
                ]);

                return $session->value;
            });
    }

    private function recordCurrentSessionLogout(CanonicalIdentifier $account, CanonicalIdentifier $session): void
    {
        $events = app(EventRegistry::class);
        SecurityEventContracts::register($events);
        $execution = new ExecutionTransaction($events);
        $fingerprint = hash('sha256', json_encode([
            'account' => $account->value,
            'session' => $session->value,
        ], JSON_THROW_ON_ERROR));
        $execution->execute('security', SecurityEventContracts::SESSION_LOGGED_OUT, $account->value,
            $session->value, $fingerprint, $account->value,
            function (string $attempt) use ($execution, $account, $session): string {
                $execution->recordEvent($attempt, SecurityEventContracts::SESSION_LOGGED_OUT, 'security', [
                    'account' => $account->value,
                    'session' => $session->value,
                ]);

                return $session->value;
            });
    }

    /** @return 'logged_out'|'revoked'|'expired' The actual current terminal outcome. */
    public function logout(CanonicalIdentifier $account, CanonicalIdentifier $id, #[SensitiveParameter] string $secret): string
    {
        return DB::transaction(function () use ($account, $id, $secret): string {
            $row = $this->lockedSession($account, $id, allowIneligible: true);
            if (! $this->verifiers->matches($id->value, $secret, $row->secret_verifier)) {
                throw new InvalidArgumentException('Session credential rejected.');
            }

            if ($row->state === 'Active') {
                if ($this->expire($id, $row, $this->limits($account))) {
                    return 'expired';
                }

                $this->end($id, 'Logged Out', 'Holder logout');
                $this->recordCurrentSessionLogout($account, $id);

                return 'logged_out';
            }

            return match ($row->state) {
                'Logged Out' => 'logged_out',
                'Revoked' => 'revoked',
                'Expired' => 'expired',
                default => throw new InvalidArgumentException('Session terminal state is unavailable.'),
            };
        }, 3);
    }

    /** Revalidate without extending activity. The owning application operation holds the locks. */
    public function assertCurrent(CanonicalIdentifier $account, CanonicalIdentifier $id, #[SensitiveParameter] string $secret): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Session verification requires the owning transaction.');
        }
        $row = $this->lockedSession($account, $id);
        if ($row->state !== 'Active' || now()->gte($this->effectiveDeadline($row, $this->limits($account)))
            || ! $this->verifiers->matches($id->value, $secret, $row->secret_verifier)) {
            throw new InvalidArgumentException('Session credential rejected.');
        }
    }

    /** A caller-owned rollback must never erase a challenge or make a consumed step reusable. */
    public function verifyOwningFactors(CanonicalIdentifier $account, CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret, #[SensitiveParameter] SessionAdministrationProof $proof): bool
    {
        if ($proof->mfaCode !== null && DB::transactionLevel() !== 1) {
            return false;
        }

        return $this->verifyCurrentFactors($account, $session, $secret, $proof->password, $proof->mfaCode);
    }

    /** Verify current factors for the exact session in the owning operation's transaction. */
    public function verifyCurrentFactors(
        CanonicalIdentifier $account,
        CanonicalIdentifier $session,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
    ): bool {
        $this->assertCurrent($account, $session, $secret);

        return $this->verifyFreshFactors($account, $password, $mfaCode);
    }

    /** Upper deadline for a qualified token issuer operating in this same transaction. */
    public function accessTokenDeadline(CanonicalIdentifier $account, CanonicalIdentifier $id, #[SensitiveParameter] string $secret): CarbonImmutable
    {
        $this->assertCurrent($account, $id, $secret);
        $session = $this->lockedSession($account, $id);
        $limits = $this->limits($account);

        return min(CarbonImmutable::now()->addMinutes($limits->accessTokenMinutes), $this->effectiveDeadline($session, $limits));
    }

    public function continueSession(CanonicalIdentifier $account, CanonicalIdentifier $id, #[SensitiveParameter] string $secret): void
    {
        $continued = DB::transaction(function () use ($account, $id, $secret): bool {
            $row = $this->lockedSession($account, $id);
            if ($row->state !== 'Active' || $this->expire($id, $row, $this->limits($account))
                || ! $this->verifiers->matches($id->value, $secret, $row->secret_verifier)) {
                return false;
            }
            $at = CarbonImmutable::now();
            $limits = $this->limits($account);
            $deadline = min($at->addMinutes($limits->idleMinutes), CarbonImmutable::parse($row->policy_absolute_deadline ?? $row->absolute_deadline), CarbonImmutable::parse($row->absolute_deadline),
                CarbonImmutable::parse($row->authenticated_at)->addMinutes($limits->absoluteMinutes));
            DB::table('normal_sessions')->where('id', $id->value)->update([
                'last_activity_at' => $at, 'idle_deadline' => $deadline,
            ]);

            return true;
        }, 3);
        if (! $continued) {
            throw new InvalidArgumentException('Session credential rejected.');
        }
    }

    /** @return list<array{id: string, client?: string, current: bool}> */
    public function ownActive(CanonicalIdentifier $account, CanonicalIdentifier $current, #[SensitiveParameter] string $secret): array
    {
        $sessions = DB::transaction(function () use ($account, $current, $secret): ?array {
            $holder = $this->lockedSession($account, $current);
            if ($holder->state !== 'Active' || $this->expire($current, $holder, $this->limits($account))
                || ! $this->verifiers->matches($current->value, $secret, $holder->secret_verifier)) {
                return null;
            }
            /** @var list<object{id: string, client: string}> $active */
            $active = $this->activeSessions($account)->select('id', 'client')->orderBy('id')->get()->all();

            $projected = $this->ownSessionProjection($account, $active, $current);

            return array_map(static fn (array $row): array => [...$row, 'current' => $row['id'] === $current->value], $projected);
        }, 3);

        return $sessions ?? throw new InvalidArgumentException('Session access rejected.');
    }

    /** @return list<array{id: string, event: string, session: string, recorded_at: string}> */
    public function ownSecurityActivity(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        int $limit = 50,
    ): array {
        if ($limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('Invalid security activity limit.');
        }

        return DB::transaction(function () use ($account, $current, $secret, $limit): array {
            $holder = $this->lockedSession($account, $current);
            if ($holder->state !== 'Active' || $this->expire($current, $holder, $this->limits($account))
                || ! $this->verifiers->matches($current->value, $secret, $holder->secret_verifier)) {
                throw new InvalidArgumentException('Session access rejected.');
            }

            $elements = FoundationDataElements::registry();
            foreach (['id', 'event', 'session', 'recorded_at'] as $field) {
                if (! DataProtection::canDiscloseElement(
                    $elements->get('own_security_activity_projection', $field), 'normal', true, false,
                )) {
                    throw new InvalidArgumentException('Session access rejected.');
                }
            }

            /** @var list<object{id: string, event: string, session: string, created_at: string}> $rows */
            $rows = DB::table('durable_outbox')
                ->where('owner', 'security')
                ->whereIn('event', [
                    SecurityEventContracts::LOGIN_SUCCEEDED,
                    SecurityEventContracts::TOKEN_REPLAY,
                    SecurityEventContracts::SESSION_REVOKED,
                    SecurityEventContracts::SESSIONS_LOGGED_OUT_ALL,
                    SecurityEventContracts::SESSIONS_LOGGED_OUT_OTHERS,
                    SecurityEventContracts::SESSION_LOGGED_OUT,
                    SecurityEventContracts::SUSPICIOUS_SESSION_REPORTED,
                ])
                ->whereRaw("payload ->> 'account' = ?", [$account->value])
                ->select(['id', 'event', 'created_at'])
                ->selectRaw("payload ->> 'session' as session")
                ->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get()->all();

            return array_map(static function (object $row): array {
                if ($row->session === '') {
                    throw new InvalidArgumentException('Session activity is unavailable.');
                }
                CanonicalIdentifier::fromString($row->session);

                return [
                    'id' => (string) $row->id,
                    'event' => (string) $row->event,
                    'session' => $row->session,
                    'recorded_at' => CarbonImmutable::parse($row->created_at)->utc()->toIso8601String(),
                ];
            }, $rows);
        }, 3);
    }

    /**
     * The caller has already verified the holder's exact live session or restricted proof.
     * The ID/current marker is a development-defined safe own-account projection. Client
     * remains optional and respects stronger current Organization protection on its source.
     *
     * @param  list<object{id: string, client: string}>  $rows
     * @return list<array{id: string, client?: string}>
     */
    private function ownSessionProjection(CanonicalIdentifier $account, array $rows, ?CanonicalIdentifier $current = null): array
    {
        $elements = FoundationDataElements::registry();
        $classification = new DatabaseEffectiveClassificationResolver($elements);
        $business = SecurityAccounts::binding($account->value)['business'];
        $id = $elements->get('own_session_projection', 'id');
        $client = $elements->get('own_session_projection', 'client');
        $marker = $elements->get('own_session_projection', 'current');
        $output = [];
        foreach ($rows as $row) {
            if (! DataProtection::canDiscloseElement($id, $classification->resolve($business,
                'own_session_projection', 'id', $row->id), true, false)) {
                throw new InvalidArgumentException('Session access rejected.');
            }
            $projected = ['id' => $row->id];
            if ($classification->resolve($business, 'normal_sessions', 'client', $row->id) === 'normal'
                && DataProtection::canDiscloseElement($client, $classification->resolve($business,
                    'own_session_projection', 'client', $row->id), true, false)) {
                $projected['client'] = $row->client;
            }
            if ($current !== null) {
                if (! DataProtection::canDiscloseElement($marker, $classification->resolve($business,
                    'own_session_projection', 'current', $row->id), true, false)) {
                    throw new InvalidArgumentException('Session access rejected.');
                }
            }
            $output[] = $projected;
        }

        return $output;
    }

    /** Own account-wide logout requires fresh authentication and abandons outstanding admission only. */
    public function logoutAll(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
    ): void {
        $revoked = DB::transaction(function () use ($account, $current, $secret, $password, $mfaCode): bool {
            $holder = $this->lockedSession($account, $current);
            if (! $this->verifiers->matches($current->value, $secret, $holder->secret_verifier)) {
                return false;
            }
            if ($holder->state === 'Logged Out' && $holder->end_reason === 'Holder logout all') {
                return $this->verifyFreshFactors($account, $password, $mfaCode);
            }
            if ($holder->state !== 'Active' || $this->expire($current, $holder, $this->limits($account))
                || ! $this->verifyFreshFactors($account, $password, $mfaCode)) {
                return false;
            }

            /** @var list<mixed> $activeTargetIds */
            $activeTargetIds = $this->activeSessions($account)->pluck('id')->all();
            if ($activeTargetIds === []) {
                return false;
            }
            /** @var non-empty-list<string> $targets */
            $targets = [];
            foreach ($activeTargetIds as $target) {
                if (! is_string($target)) {
                    return false;
                }
                $targets[] = $target;
            }
            $at = now();
            $this->activeSessions($account)->update([
                'state' => 'Logged Out', 'end_reason' => 'Holder logout all', 'ended_at' => $at,
            ]);
            DB::table('restricted_security_flows')->where('user_id', $account->value)
                ->where('purpose', 'session-admission')->whereNull('ended_at')->update([
                    'ended_at' => $at, 'secret_verifier' => str_repeat('0', 64),
                ]);
            $this->recordAllSessionsLogout($account, $current, $targets);

            return true;
        }, 3);
        if (! $revoked) {
            throw new InvalidArgumentException('Session revocation rejected.');
        }
    }

    /** Own-account logout of every other normal session while preserving the current session. */
    public function logoutOthers(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
    ): void {
        $loggedOut = DB::transaction(function () use ($account, $current, $secret, $password, $mfaCode): bool {
            $holder = $this->lockedSession($account, $current);
            if ($holder->state !== 'Active' || $this->expire($current, $holder, $this->limits($account))
                || ! $this->verifiers->matches($current->value, $secret, $holder->secret_verifier)
                || ! $this->verifyFreshFactors($account, $password, $mfaCode)) {
                return false;
            }

            $targets = [];
            foreach ($this->activeSessions($account)->where('id', '<>', $current->value)->pluck('id')->all() as $target) {
                if (! is_string($target)) {
                    throw new InvalidArgumentException('Session target rejected.');
                }
                $targets[] = $target;
            }
            if ($targets !== []) {
                $at = now();
                $this->activeSessions($account)->whereIn('id', $targets)->update([
                    'state' => 'Revoked', 'end_reason' => 'Holder logout others', 'ended_at' => $at,
                ]);
                $this->recordOthersSessionsLogout($account, $current, $targets);
            }

            return true;
        }, 3);
        if (! $loggedOut) {
            throw new InvalidArgumentException('Session revocation rejected.');
        }
    }

    /**
     * @param  non-empty-list<CanonicalIdentifier>  $targets  Explicit own-account selection.
     * @return list<array{session:string,outcome:'logged_out'|'revoked'|'expired'}>
     */
    public function revokeOwn(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
        array $targets,
    ): array {
        $outcomes = DB::transaction(function () use ($account, $current, $secret, $password, $mfaCode, $targets): ?array {
            $holder = $this->lockedSession($account, $current);
            if ($holder->state !== 'Active' || $this->expire($current, $holder, $this->limits($account))
                || ! $this->verifiers->matches($current->value, $secret, $holder->secret_verifier)) {
                return null;
            }
            $ids = array_values(array_unique(array_map(fn (CanonicalIdentifier $id) => $id->value, $targets)));
            if (in_array($current->value, $ids, true)) {
                return null;
            }
            /** @var list<object{id: string, state: string, idle_deadline: string, absolute_deadline: string, policy_absolute_deadline: ?string, authenticated_at: string, last_activity_at: string}> $sessions */
            $sessions = DB::table('normal_sessions')->whereIn('id', $ids)
                ->whereIn('identity_id', DB::table('account_session_identities')->select('id')->where('user_id', $account->value))
                ->orderBy('id')->lockForUpdate()->get()->all();
            if (count($sessions) !== count($ids) || ! $this->verifyFreshFactors($account, $password, $mfaCode)) {
                return null;
            }
            $byId = [];
            foreach ($sessions as $session) {
                $id = CanonicalIdentifier::fromString($session->id);
                $outcome = match ($session->state) {
                    'Logged Out' => 'logged_out',
                    'Revoked' => 'revoked',
                    'Expired' => 'expired',
                    'Active' => null,
                    default => null,
                };
                if ($session->state === 'Active') {
                    $outcome = $this->expire($id, $session, $this->limits($account)) ? 'expired' : 'revoked';
                }
                if ($outcome === null) {
                    throw new InvalidArgumentException('Session revocation rejected.');
                }
                if ($session->state === 'Active' && $outcome === 'revoked') {
                    $this->end($id, 'Revoked', 'Holder selected revocation');
                    $this->recordSessionRevocation($account, $id, 'sessions.revoke_own');
                }
                $byId[$id->value] = $outcome;
            }

            return array_map(static fn (string $id): array => [
                'session' => $id,
                'outcome' => $byId[$id],
            ], $ids);
        }, 3);
        if ($outcomes === null) {
            throw new InvalidArgumentException('Session revocation rejected.');
        }

        return $outcomes;
    }

    /**
     * Report one exact own-account session and safely terminate it when still active.
     * Fresh account-bound factors are required; no credential or account state is changed.
     *
     * @return 'revoked'|'expired'|'already_terminal'
     */
    public function reportSuspicious(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
        CanonicalIdentifier $target,
    ): string {
        if ($target->value === $current->value) {
            throw new InvalidArgumentException('Suspicious session must differ from the current session.');
        }

        $outcome = DB::transaction(function () use ($account, $current, $secret, $password, $mfaCode, $target): ?string {
            $holder = $this->lockedSession($account, $current);
            if ($holder->state !== 'Active' || $this->expire($current, $holder, $this->limits($account))
                || ! $this->verifiers->matches($current->value, $secret, $holder->secret_verifier)
                || ! $this->verifyFreshFactors($account, $password, $mfaCode)) {
                return null;
            }

            /** @var object{id: string, state: string, idle_deadline: string, absolute_deadline: string, policy_absolute_deadline: ?string, authenticated_at: string, last_activity_at: string}|null $session */
            $session = DB::table('normal_sessions')->where('id', $target->value)
                ->whereIn('identity_id', DB::table('account_session_identities')->select('id')->where('user_id', $account->value))
                ->lockForUpdate()->first();
            if ($session === null) {
                return null;
            }

            $outcome = 'already_terminal';
            if ($session->state === 'Active') {
                if ($this->expire($target, $session, $this->limits($account))) {
                    $outcome = 'expired';
                } else {
                    $this->end($target, 'Revoked', 'Holder suspicious-session report');
                    $this->recordSessionRevocation($account, $target, 'sessions.report_suspicious');
                    $outcome = 'revoked';
                }
            }

            $this->recordSuspiciousSession($account, $target);

            return $outcome;
        }, 3);

        return $outcome ?? throw new InvalidArgumentException('Suspicious session report rejected.');
    }

    private function verifyFreshFactors(
        CanonicalIdentifier $account,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
    ): bool {
        $hash = DB::table('credential_identities')->where('user_id', $account->value)->value('password_hash');

        $context = SecurityAccounts::binding($account->value);

        return is_string($hash) && password_verify($password, $hash)
            && (! $this->requiresMfa($account, $this->securityPolicy($context['business']))
                || ($mfaCode !== null && $this->totp->challenge($account, $mfaCode)));
    }

    /**
     * @return object{state: string, end_reason: ?string, secret_verifier: string, generation: int, idle_deadline: string, absolute_deadline: string, policy_absolute_deadline: ?string, authenticated_at: string, last_activity_at: string}
     */
    private function lockedSession(CanonicalIdentifier $account, CanonicalIdentifier $id, bool $allowIneligible = false): object
    {
        $user = $this->lockAccount($account);
        $context = SecurityAccounts::binding($user->id);
        $binding = $this->bindings->current($account, $context['kind'], $context['business']);
        /** @var object{state: string, end_reason: ?string, secret_verifier: string, generation: int, idle_deadline: string, absolute_deadline: string, policy_absolute_deadline: ?string, authenticated_at: string, last_activity_at: string, client: string, instance_key: ?string, instance_generation: ?int, host_key: ?string, host_generation: ?int, credential_generation: int, mfa_proved: bool}|null $row */
        $row = DB::table('normal_sessions')->where('id', $id->value)->whereIn('identity_id',
            DB::table('account_session_identities')->select('id')->where('user_id', $user->id)
                ->where('context_kind', $context['kind'])->where('business_id', $context['business']))
            ->lockForUpdate()->first();
        if ($row === null || $binding === null || $row->client !== $binding->client
            || ! SecurityAccounts::activationCurrent($user->id, $binding)
            || $row->instance_key !== $binding->instance || $row->instance_generation !== $binding->instanceGeneration
            || $row->host_key !== $binding->ingress?->host || $row->host_generation !== $binding->ingress?->generation
            || (! $allowIneligible && ($user->state !== 'Active'
                || ($this->requiresMfa($account, $this->securityPolicy($context['business'])) && ! $row->mfa_proved)
                || $row->credential_generation !== DB::table('credential_identities')->where('user_id', $user->id)->value('generation')))) {
            throw new InvalidArgumentException('Session binding rejected.');
        }

        return $row;
    }

    /** @param object{idle_deadline: string, absolute_deadline: string, policy_absolute_deadline: ?string, authenticated_at: string, last_activity_at: string} $row */
    private function expire(CanonicalIdentifier $id, object $row, SessionPolicy $limits): bool
    {
        if (now()->lt($this->effectiveDeadline($row, $limits))) {
            return false;
        }
        $this->end($id, 'Expired', 'Effective deadline');

        return true;
    }

    /** @param object{idle_deadline: string, absolute_deadline: string, policy_absolute_deadline: ?string, authenticated_at: string, last_activity_at: string} $row */
    private function effectiveDeadline(object $row, SessionPolicy $limits): CarbonImmutable
    {
        return min(CarbonImmutable::parse($row->idle_deadline), CarbonImmutable::parse($row->policy_absolute_deadline ?? $row->absolute_deadline), CarbonImmutable::parse($row->absolute_deadline),
            CarbonImmutable::parse($row->authenticated_at)->addMinutes($limits->absoluteMinutes),
            CarbonImmutable::parse($row->last_activity_at)->addMinutes($limits->idleMinutes));
    }

    /**
     * @param  object{idle_deadline: string, absolute_deadline: string, policy_absolute_deadline: ?string, authenticated_at: string, last_activity_at: string}  $row
     *
     * Canonical deadline for a locked administrative target; no alternate expiry may be inferred by callers.
     */
    public function administrativeEffectiveDeadline(CanonicalIdentifier $account, object $row): CarbonImmutable
    {
        return $this->effectiveDeadline($row, $this->limits($account));
    }

    /** @return SecurityAccount */
    private function lockAccount(CanonicalIdentifier $account): object
    {
        if ($this->policy === null) {
            SessionSettings::serializePolicy();
        }

        return SecurityAccounts::lock($account);
    }

    private function limits(CanonicalIdentifier $account): SessionPolicy
    {
        if ($this->policy !== null) {
            return $this->policy;
        }
        $context = SecurityAccounts::binding($account->value);
        $values = app(SessionSettings::class)->readPolicy(CanonicalIdentifier::fromString($context['business']));

        return new SessionPolicy(
            web: $values['session.web_limit'], desktop: $values['session.desktop_limit'],
            mobile: $values['session.mobile_limit'], overall: $values['session.overall_limit'],
            idleMinutes: $values['session.idle_minutes'], absoluteMinutes: $values['session.absolute_minutes'],
            accessTokenMinutes: $values['session.access_token_minutes'],
        );
    }

    /**
     * Preserve tighter deadlines even if the policy is relaxed before the holder returns.
     * Called for each affected exact scope before the policy writer commits.
     *
     * @param  array<string, int>  $limits
     */
    public static function applyPolicyDeadlines(CanonicalIdentifier $scope, array $limits): void
    {
        SessionSettings::serializePolicy();
        DB::update(<<<'SQL'
UPDATE normal_sessions AS session
SET idle_deadline = LEAST(idle_deadline, last_activity_at + (? * interval '1 minute')),
    policy_absolute_deadline = LEAST(absolute_deadline, policy_absolute_deadline, authenticated_at + (? * interval '1 minute'))
WHERE state = 'Active' AND identity_id IN (
    SELECT id FROM account_session_identities WHERE business_id = ?
)
AND (
    idle_deadline > last_activity_at + (? * interval '1 minute')
    OR LEAST(absolute_deadline, policy_absolute_deadline) > authenticated_at + (? * interval '1 minute')
)
SQL, [$limits['session.idle_minutes'], $limits['session.absolute_minutes'], $scope->value,
            $limits['session.idle_minutes'], $limits['session.absolute_minutes']]);
        DB::update(<<<'SQL'
UPDATE restricted_security_flows
SET expires_at = created_at + (? * interval '1 minute')
WHERE purpose = 'session-admission' AND business_id = ? AND ended_at IS NULL
AND expires_at > created_at + (? * interval '1 minute')
SQL, [$limits['session.absolute_minutes'], $scope->value, $limits['session.absolute_minutes']]);
    }

    /** Owning internal mutation only; the administrative coordinator must establish authority, proof and safeguards first.
     * @return array{session: CanonicalIdentifier, outcome: string, expected_generation: int, actual_generation: int}
     */
    public function revokeAdministrativeTarget(CanonicalIdentifier $account, SessionAdministrationTarget $target, string $reason): array
    {
        SecurityChangeFence::assertHeld();
        $this->lockAccount($account);
        /** @var object{generation:int|string,state:string,idle_deadline:string,absolute_deadline:string,policy_absolute_deadline:?string,authenticated_at:string,last_activity_at:string}|null $row */
        $row = DB::table('normal_sessions as session')->join('account_session_identities as identity', 'identity.id', '=', 'session.identity_id')
            ->where('identity.user_id', $account->value)->where('session.id', $target->session->value)
            ->lockForUpdate()->first(['session.*']);
        if ($row === null || ! is_numeric($row->generation)) {
            throw new InvalidArgumentException('Session target unavailable.');
        }
        $outcome = 'denied_ineligible';
        if ((int) $row->generation === $target->generation) {
            if ($row->state !== 'Active') {
                $outcome = 'already_terminal';
            } elseif ($this->expire($target->session, $row, $this->limits($account))) {
                $outcome = 'expired';
            } else {
                $this->end($target->session, 'Revoked', $reason);
                $outcome = 'revoked';
            }
        }

        return ['session' => $target->session, 'outcome' => $outcome,
            'expected_generation' => $target->generation, 'actual_generation' => (int) $row->generation];
    }

    private function end(CanonicalIdentifier $id, string $state, string $reason): void
    {
        DB::table('normal_sessions')->where('id', $id->value)->where('state', 'Active')->update([
            'state' => $state, 'end_reason' => $reason, 'ended_at' => now(),
        ]);
    }
}
