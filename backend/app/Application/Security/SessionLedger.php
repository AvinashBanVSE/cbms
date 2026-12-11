<?php

declare(strict_types=1);

namespace App\Application\Security;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Non-serving central ledger; admission proof and device/host eligibility must be supplied by owning operations. */
final class SessionLedger
{
    public function __construct(private readonly SecretVerifier $verifiers) {}

    /**
     * @param callable(): bool $assertFullyAuthenticatedAndEligible
     * @return array{id: string, secret: string}
     */
    public function admit(CanonicalIdentifier $account, CanonicalIdentifier $identity, string $client,
        ?string $instance, ?string $host, ?int $hostGeneration, SessionPolicy $policy,
        callable $assertFullyAuthenticatedAndEligible): array
    {
        if (! in_array($client, ['web', 'desktop', 'mobile'], true) ||
            ($client === 'web' ? ($host === null || $hostGeneration === null || $instance !== null) :
                ($instance === null || $host !== null || $hostGeneration !== null))) {
            throw new InvalidArgumentException('Invalid exact client binding.');
        }
        return DB::transaction(function () use ($account, $identity, $client, $instance, $host, $hostGeneration, $policy, $assertFullyAuthenticatedAndEligible): array {
            $user = DB::table('user_masters')->where('id', $account->value)->lockForUpdate()->first();
            if ($user === null || $user->state !== 'Active' ||
                ! DB::table('account_session_identities')->where('id', $identity->value)
                    ->where('user_id', $account->value)->exists() || $assertFullyAuthenticatedAndEligible() !== true) {
                throw new InvalidArgumentException('Normal admission ineligible.');
            }
            $this->expire($account);
            $active = DB::table('normal_sessions')->whereIn('identity_id', DB::table('account_session_identities')
                ->select('id')->where('user_id', $account->value))->where('state', 'Active');
            if ((clone $active)->count() >= $policy->overall ||
                (clone $active)->where('client', $client)->count() >= $policy->{$client}) {
                throw new InvalidArgumentException('Session capacity exhausted.');
            }
            $id = CanonicalIdentifier::generate()->value;
            $secret = bin2hex(random_bytes(32));
            DB::table('normal_sessions')->insert([
                'id' => $id, 'identity_id' => $identity->value, 'client' => $client,
                'instance_key' => $instance, 'host_key' => $host, 'host_generation' => $hostGeneration,
                'secret_verifier' => $this->verifiers->digest($id, $secret), 'state' => 'Active',
                'authenticated_at' => now(), 'last_activity_at' => now(),
                'idle_deadline' => now()->addMinutes($policy->idleMinutes),
                'absolute_deadline' => now()->addMinutes($policy->absoluteMinutes),
            ]);

            return ['id' => $id, 'secret' => $secret];
        }, 3);
    }

    public function refresh(CanonicalIdentifier $account, CanonicalIdentifier $id, string $secret,
        string $client, ?string $instance, ?string $host, ?int $hostGeneration): string
    {
        $successor = DB::transaction(function () use ($account, $id, $secret, $client, $instance, $host, $hostGeneration): ?string {
            $user = DB::table('user_masters')->where('id', $account->value)->lockForUpdate()->first();
            $row = DB::table('normal_sessions')->where('id', $id->value)->lockForUpdate()->first();
            if ($row === null || ! DB::table('account_session_identities')->where('id', $row->identity_id)
                ->where('user_id', $account->value)->exists() || $row->client !== $client ||
                $row->instance_key !== $instance || $row->host_key !== $host ||
                $row->host_generation !== $hostGeneration || $row->state !== 'Active' || $user?->state !== 'Active') {
                throw new InvalidArgumentException('Invalid exact session.');
            }
            if (now()->gte($row->idle_deadline) || now()->gte($row->absolute_deadline)) {
                $this->end($id, 'Expired', 'Effective deadline');
                return null;
            }
            if (! $this->verifiers->matches($id->value, $secret, $row->secret_verifier)) {
                $this->end($id, 'Revoked', 'Credential replay');
                return null;
            }
            $successor = bin2hex(random_bytes(32));
            DB::table('normal_sessions')->where('id', $id->value)->update([
                'secret_verifier' => $this->verifiers->digest($id->value, $successor),
                'generation' => $row->generation + 1,
            ]);

            return $successor;
        }, 3);
        if ($successor === null) {
            throw new InvalidArgumentException('Session credential rejected.');
        }

        return $successor;
    }

    public function end(CanonicalIdentifier $id, string $state, string $reason): void
    {
        if (! in_array($state, ['Logged Out', 'Revoked', 'Expired'], true) || $reason === '') {
            throw new InvalidArgumentException('Invalid terminal outcome.');
        }
        DB::table('normal_sessions')->where('id', $id->value)->where('state', 'Active')->update([
            'state' => $state, 'end_reason' => $reason, 'ended_at' => now(),
        ]);
    }

    public function expire(CanonicalIdentifier $account): void
    {
        DB::table('normal_sessions')->whereIn('identity_id', DB::table('account_session_identities')
            ->select('id')->where('user_id', $account->value))->where('state', 'Active')
            ->where(function ($query): void {
                $query->where('idle_deadline', '<=', now())->orWhere('absolute_deadline', '<=', now());
            })->update(['state' => 'Expired', 'end_reason' => 'Effective deadline', 'ended_at' => now()]);
    }
}
