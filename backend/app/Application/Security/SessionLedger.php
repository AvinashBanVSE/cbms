<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Non-serving session ledger. All mutable admission and rotation decisions share the account lock. */
final class SessionLedger
{
    public function __construct(
        private readonly SecretVerifier $verifiers,
        private readonly TotpAuthenticator $totp,
        private readonly SessionBindingProvider $bindings,
        private readonly SessionPolicy $policy = new SessionPolicy,
    ) {}

    /** @return array{id: string, secret: string, restricted?: true} */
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
            $user = SecurityAccounts::lock($account);
            $context = SecurityAccounts::binding($user->id);
            $binding = $this->bindings->current($account, $context['kind'], $context['business']);
            /** @var object{password_hash: ?string, generation: int}|null $credential */
            $credential = DB::table('credential_identities')->where('user_id', $user->id)->first();
            $matchesIdentifier = match ($identifierKind) {
                'email' => $user->email_verified && $user->email_login_enabled && strcasecmp($user->email, $identifier) === 0,
                'username' => $user->username_login_enabled && $user->username !== null && strcasecmp($user->username, $identifier) === 0,
                'mobile' => $user->mobile_verified && $user->mobile_login_enabled && $user->mobile === $identifier,
                default => false,
            };
            if ($user->state !== 'Active' || $user->user_code !== $userCode || ! $matchesIdentifier || $binding === null
                || $credential?->password_hash === null || ! password_verify($password, $credential->password_hash)
                || ! DB::table('account_session_identities')->where('id', $identity->value)->where('user_id', $user->id)
                    ->where('context_kind', $context['kind'])->where('business_id', $context['business'])->exists()) {
                return null;
            }
            $hasMfa = DB::table('totp_authenticators')->where('user_id', $user->id)->exists();
            if (($hasMfa || $this->policy->mandatoryMfa || SecurityAccounts::isProtected($user->id))
                && (! $hasMfa || $mfaCode === null || ! $this->totp->challenge($account, $mfaCode))) {
                return null;
            }
            if (! $this->hasCapacity($this->activeSessions($account), $binding)) {
                if (! $requestRestrictedAdmission) {
                    return null;
                }

                return $this->issueAdmissionFlow($account, $identity, $context, $binding, $credential->generation, $hasMfa);
            }

            return $this->issueSession($identity, $binding, $credential->generation, $hasMfa);
        }, 3);

        return $issued ?? throw new InvalidArgumentException('Normal admission rejected.');
    }

    /** @return list<array{id: string, client: string}> */
    public function restrictedSelection(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret): array
    {
        return DB::transaction(function () use ($account, $flow, $secret): array {
            $this->verifyAdmissionFlow($account, $flow, $secret);
            /** @var list<object{id: string, client: string}> $sessions */
            $sessions = $this->activeSessions($account)->select('id', 'client')->orderBy('id')->get()->all();

            return array_map(fn (object $row): array => ['id' => $row->id, 'client' => $row->client], $sessions);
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
            if (! $this->hasCapacity($active, $binding)) {
                throw new InvalidArgumentException('Admission selection rejected.');
            }
            DB::table('restricted_security_flows')->where('id', $flow->value)->update([
                'ended_at' => now(), 'secret_verifier' => str_repeat('0', 64),
            ]);

            return $this->issueSession(
                CanonicalIdentifier::fromString($row->admission_identity_id), $binding, $row->credential_generation,
                $row->admission_mfa, CarbonImmutable::parse($row->created_at),
            );
        }, 3);
    }

    /** @return array{object{admission_identity_id: string, credential_generation: int, admission_mfa: bool, created_at: string}, SessionBinding} */
    private function verifyAdmissionFlow(CanonicalIdentifier $account, CanonicalIdentifier $flow, #[SensitiveParameter] string $secret): array
    {
        $user = SecurityAccounts::lock($account);
        $context = SecurityAccounts::binding($user->id);
        $binding = $this->bindings->current($account, $context['kind'], $context['business']);
        /** @var object{admission_identity_id: string, credential_generation: int, admission_binding: string, admission_mfa: bool, created_at: string, expires_at: string, secret_verifier: string}|null $row */
        $row = DB::table('restricted_security_flows')->where('id', $flow->value)->where('user_id', $user->id)
            ->where('purpose', 'session-admission')->where('context_kind', $context['kind'])
            ->where('business_id', $context['business'])->whereNull('ended_at')->lockForUpdate()->first();
        $generation = DB::table('credential_identities')->where('user_id', $user->id)->value('generation');
        $requiresMfa = $this->requiresMfa($account);
        if ($row === null || $binding === null || $user->state !== 'Active' || $row->credential_generation !== $generation
            || ($requiresMfa && ! $row->admission_mfa) || $binding->digest() !== $row->admission_binding
            || now()->gte(CarbonImmutable::parse($row->expires_at))
            || now()->gte(CarbonImmutable::parse($row->created_at)->addMinutes($this->policy->absoluteMinutes))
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
            'created_at' => $at, 'expires_at' => $at->copy()->addMinutes(5),
        ]);

        return ['id' => $id, 'secret' => $secret, 'restricted' => true];
    }

    private function activeSessions(CanonicalIdentifier $account): Builder
    {
        $at = CarbonImmutable::now();
        $active = DB::table('normal_sessions')->whereIn('identity_id', DB::table('account_session_identities')
            ->select('id')->where('user_id', $account->value))->where('state', 'Active');
        (clone $active)->where(function (Builder $query) use ($at): void {
            $query->where('idle_deadline', '<=', $at)->orWhere('absolute_deadline', '<=', $at)
                ->orWhere('authenticated_at', '<=', $at->subMinutes($this->policy->absoluteMinutes))
                ->orWhere('last_activity_at', '<=', $at->subMinutes($this->policy->idleMinutes));
        })->update(['state' => 'Expired', 'end_reason' => 'Effective deadline', 'ended_at' => $at]);

        if ($this->requiresMfa($account)) {
            (clone $active)->where('mfa_proved', false)->update([
                'state' => 'Revoked', 'end_reason' => 'Current MFA requirement', 'ended_at' => $at,
            ]);
        }

        return $active;
    }

    private function requiresMfa(CanonicalIdentifier $account): bool
    {
        return $this->policy->mandatoryMfa || SecurityAccounts::isProtected($account->value)
            || DB::table('totp_authenticators')->where('user_id', $account->value)->exists();
    }

    private function hasCapacity(Builder $active, SessionBinding $binding): bool
    {
        $limit = match ($binding->client) {
            'web' => $this->policy->web,
            'desktop' => $this->policy->desktop,
            'mobile' => $this->policy->mobile,
            default => 0,
        };

        return (clone $active)->count() < $this->policy->overall
            && (clone $active)->where('client', $binding->client)->count() < $limit;
    }

    /** @return array{id: string, secret: string} */
    private function issueSession(
        CanonicalIdentifier $identity,
        SessionBinding $binding,
        int $credentialGeneration,
        bool $provedMfa,
        ?CarbonImmutable $authenticatedAt = null,
    ): array {
        $at = CarbonImmutable::now();
        $authenticatedAt ??= $at;
        $absolute = $authenticatedAt->addMinutes($this->policy->absoluteMinutes);
        $id = CanonicalIdentifier::generate()->value;
        $secret = bin2hex(random_bytes(32));
        DB::table('normal_sessions')->insert([
            'id' => $id, 'identity_id' => $identity->value, 'client' => $binding->client,
            'instance_key' => $binding->instance, 'instance_generation' => $binding->instanceGeneration,
            'host_key' => $binding->ingress?->host, 'host_generation' => $binding->ingress?->generation,
            'credential_generation' => $credentialGeneration, 'mfa_proved' => $provedMfa,
            'secret_verifier' => $this->verifiers->digest($id, $secret), 'state' => 'Active',
            'authenticated_at' => $authenticatedAt, 'last_activity_at' => $at,
            'idle_deadline' => min($at->addMinutes($this->policy->idleMinutes), $absolute),
            'absolute_deadline' => $absolute,
        ]);

        return ['id' => $id, 'secret' => $secret];
    }

    public function refresh(CanonicalIdentifier $account, CanonicalIdentifier $id, #[SensitiveParameter] string $secret): string
    {
        $next = DB::transaction(function () use ($account, $id, $secret): ?string {
            $row = $this->lockedSession($account, $id);
            if ($row->state !== 'Active' || $this->expire($id, $row)) {
                return null;
            }
            if (! $this->verifiers->matches($id->value, $secret, $row->secret_verifier)) {
                $digest = $this->verifiers->digest($id->value, $secret);
                if (DB::table('retired_session_verifiers')->where('session_id', $id->value)->where('verifier', $digest)->exists()) {
                    $this->end($id, 'Revoked', 'Credential replay');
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

    public function logout(CanonicalIdentifier $account, CanonicalIdentifier $id, #[SensitiveParameter] string $secret): void
    {
        DB::transaction(function () use ($account, $id, $secret): void {
            $row = $this->lockedSession($account, $id, allowIneligible: true);
            if (! $this->verifiers->matches($id->value, $secret, $row->secret_verifier)) {
                throw new InvalidArgumentException('Session credential rejected.');
            }
            if ($row->state === 'Active' && ! $this->expire($id, $row)) {
                $this->end($id, 'Logged Out', 'Holder logout');
            }
        }, 3);
    }

    /** Revalidate without extending activity. The owning application operation holds the locks. */
    public function assertCurrent(CanonicalIdentifier $account, CanonicalIdentifier $id, #[SensitiveParameter] string $secret): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Session verification requires the owning transaction.');
        }
        $row = $this->lockedSession($account, $id);
        if ($row->state !== 'Active' || now()->gte($this->effectiveDeadline($row))
            || ! $this->verifiers->matches($id->value, $secret, $row->secret_verifier)) {
            throw new InvalidArgumentException('Session credential rejected.');
        }
    }

    public function continueSession(CanonicalIdentifier $account, CanonicalIdentifier $id, #[SensitiveParameter] string $secret): void
    {
        $continued = DB::transaction(function () use ($account, $id, $secret): bool {
            $row = $this->lockedSession($account, $id);
            if ($row->state !== 'Active' || $this->expire($id, $row)
                || ! $this->verifiers->matches($id->value, $secret, $row->secret_verifier)) {
                return false;
            }
            $at = CarbonImmutable::now();
            $deadline = min($at->addMinutes($this->policy->idleMinutes), CarbonImmutable::parse($row->absolute_deadline),
                CarbonImmutable::parse($row->authenticated_at)->addMinutes($this->policy->absoluteMinutes));
            DB::table('normal_sessions')->where('id', $id->value)->update([
                'last_activity_at' => $at, 'idle_deadline' => $deadline,
            ]);

            return true;
        }, 3);
        if (! $continued) {
            throw new InvalidArgumentException('Session credential rejected.');
        }
    }

    /** @return list<array{id: string, client: string, current: bool}> */
    public function ownActive(CanonicalIdentifier $account, CanonicalIdentifier $current, #[SensitiveParameter] string $secret): array
    {
        $sessions = DB::transaction(function () use ($account, $current, $secret): ?array {
            $holder = $this->lockedSession($account, $current);
            if ($holder->state !== 'Active' || $this->expire($current, $holder)
                || ! $this->verifiers->matches($current->value, $secret, $holder->secret_verifier)) {
                return null;
            }
            /** @var list<object{id: string, client: string}> $active */
            $active = $this->activeSessions($account)->select('id', 'client')->orderBy('id')->get()->all();

            return array_map(fn (object $row): array => [
                'id' => $row->id, 'client' => $row->client, 'current' => $row->id === $current->value,
            ], $active);
        }, 3);

        return $sessions ?? throw new InvalidArgumentException('Session access rejected.');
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
            if ($holder->state === 'Logged Out') {
                return $holder->end_reason === 'Holder logout all';
            }
            if ($holder->state !== 'Active' || $this->expire($current, $holder)
                || ! $this->verifyFreshFactors($account, $password, $mfaCode)) {
                return false;
            }

            $at = now();
            $this->activeSessions($account)->update([
                'state' => 'Logged Out', 'end_reason' => 'Holder logout all', 'ended_at' => $at,
            ]);
            DB::table('restricted_security_flows')->where('user_id', $account->value)
                ->where('purpose', 'session-admission')->whereNull('ended_at')->update([
                    'ended_at' => $at, 'secret_verifier' => str_repeat('0', 64),
                ]);

            return true;
        }, 3);
        if (! $revoked) {
            throw new InvalidArgumentException('Session revocation rejected.');
        }
    }

    /** @param non-empty-list<CanonicalIdentifier> $targets Explicit own-account selection. */
    public function revokeOwn(
        CanonicalIdentifier $account,
        CanonicalIdentifier $current,
        #[SensitiveParameter] string $secret,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
        array $targets,
    ): void {
        $revoked = DB::transaction(function () use ($account, $current, $secret, $password, $mfaCode, $targets): bool {
            $holder = $this->lockedSession($account, $current);
            if ($holder->state !== 'Active' || $this->expire($current, $holder)
                || ! $this->verifiers->matches($current->value, $secret, $holder->secret_verifier)) {
                return false;
            }
            $ids = array_values(array_unique(array_map(fn (CanonicalIdentifier $id) => $id->value, $targets)));
            if (in_array($current->value, $ids, true)) {
                return false;
            }
            /** @var list<object{id: string, state: string, idle_deadline: string, absolute_deadline: string, authenticated_at: string, last_activity_at: string}> $sessions */
            $sessions = DB::table('normal_sessions')->whereIn('id', $ids)
                ->whereIn('identity_id', DB::table('account_session_identities')->select('id')->where('user_id', $account->value))
                ->orderBy('id')->lockForUpdate()->get()->all();
            if (count($sessions) !== count($ids) || ! $this->verifyFreshFactors($account, $password, $mfaCode)) {
                return false;
            }
            foreach ($sessions as $session) {
                $id = CanonicalIdentifier::fromString($session->id);
                if ($session->state === 'Active' && ! $this->expire($id, $session)) {
                    $this->end($id, 'Revoked', 'Holder selected revocation');
                }
            }

            return true;
        }, 3);
        if (! $revoked) {
            throw new InvalidArgumentException('Session revocation rejected.');
        }
    }

    private function verifyFreshFactors(
        CanonicalIdentifier $account,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $mfaCode,
    ): bool {
        $hash = DB::table('credential_identities')->where('user_id', $account->value)->value('password_hash');

        return is_string($hash) && password_verify($password, $hash)
            && (! $this->requiresMfa($account) || ($mfaCode !== null && $this->totp->challenge($account, $mfaCode)));
    }

    /**
     * @return object{state: string, end_reason: ?string, secret_verifier: string, generation: int, idle_deadline: string, absolute_deadline: string, authenticated_at: string, last_activity_at: string}
     */
    private function lockedSession(CanonicalIdentifier $account, CanonicalIdentifier $id, bool $allowIneligible = false): object
    {
        $user = SecurityAccounts::lock($account);
        $context = SecurityAccounts::binding($user->id);
        $binding = $this->bindings->current($account, $context['kind'], $context['business']);
        /** @var object{state: string, end_reason: ?string, secret_verifier: string, generation: int, idle_deadline: string, absolute_deadline: string, authenticated_at: string, last_activity_at: string, client: string, instance_key: ?string, instance_generation: ?int, host_key: ?string, host_generation: ?int, credential_generation: int, mfa_proved: bool}|null $row */
        $row = DB::table('normal_sessions')->where('id', $id->value)->whereIn('identity_id',
            DB::table('account_session_identities')->select('id')->where('user_id', $user->id)
                ->where('context_kind', $context['kind'])->where('business_id', $context['business']))
            ->lockForUpdate()->first();
        if ($row === null || $binding === null || $row->client !== $binding->client
            || $row->instance_key !== $binding->instance || $row->instance_generation !== $binding->instanceGeneration
            || $row->host_key !== $binding->ingress?->host || $row->host_generation !== $binding->ingress?->generation
            || (! $allowIneligible && ($user->state !== 'Active'
                || ($this->requiresMfa($account) && ! $row->mfa_proved)
                || $row->credential_generation !== DB::table('credential_identities')->where('user_id', $user->id)->value('generation')))) {
            throw new InvalidArgumentException('Session binding rejected.');
        }

        return $row;
    }

    /** @param object{idle_deadline: string, absolute_deadline: string, authenticated_at: string, last_activity_at: string} $row */
    private function expire(CanonicalIdentifier $id, object $row): bool
    {
        if (now()->lt($this->effectiveDeadline($row))) {
            return false;
        }
        $this->end($id, 'Expired', 'Effective deadline');

        return true;
    }

    /** @param object{idle_deadline: string, absolute_deadline: string, authenticated_at: string, last_activity_at: string} $row */
    private function effectiveDeadline(object $row): CarbonImmutable
    {
        return min(CarbonImmutable::parse($row->idle_deadline), CarbonImmutable::parse($row->absolute_deadline),
            CarbonImmutable::parse($row->authenticated_at)->addMinutes($this->policy->absoluteMinutes),
            CarbonImmutable::parse($row->last_activity_at)->addMinutes($this->policy->idleMinutes));
    }

    private function end(CanonicalIdentifier $id, string $state, string $reason): void
    {
        DB::table('normal_sessions')->where('id', $id->value)->where('state', 'Active')->update([
            'state' => $state, 'end_reason' => $reason, 'ended_at' => now(),
        ]);
    }
}
