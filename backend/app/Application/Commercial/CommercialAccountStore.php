<?php

declare(strict_types=1);

namespace App\Application\Commercial;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Persists the stable Commercial Account boundary used by commercial terms.
 *
 * Account registration is deliberately separate from User, Owner, Business
 * Entity, Subscription Subject, purchaser, payer and beneficiary identity.
 */
final readonly class CommercialAccountStore
{
    public function __construct(private AuthorityChangeGuard $authority) {}

    public function register(
        CommercialAccountDefinition $definition,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($definition, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            SecurityChangeFence::acquire();
            $this->lockIdentity($definition->accountReference);
            $existing = DB::table('commercial_accounts')
                ->where('stable_reference', $definition->accountReference)
                ->first();
            if ($existing !== null) {
                if ($this->stringValue($this->rowValue($existing, 'provider_context_reference'),
                    'Commercial account provider context') !== $definition->providerContextReference) {
                    throw new InvalidArgumentException('Commercial account provider context conflicts.');
                }

                return CanonicalIdentifier::fromString($this->stringValue(
                    $this->rowValue($existing, 'id'), 'Commercial account identity',
                ));
            }

            $id = CanonicalIdentifier::generate();
            $snapshot = [
                'account_id' => $id->value,
                'stable_reference' => $definition->accountReference,
                'provider_context_reference' => $definition->providerContextReference,
                'revision' => 1,
            ];
            $this->authority->verify('commercial_accounts.register', $actor, [], $snapshot, $reason);
            DB::table('commercial_accounts')->insert([
                'id' => $id->value,
                'stable_reference' => $definition->accountReference,
                'provider_context_reference' => $definition->providerContextReference,
                'revision' => 1,
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('commercial_account_history')->insert([
                'id' => CanonicalIdentifier::generate()->value,
                'account_id' => $id->value,
                'revision' => 1,
                'action' => 'registered',
                'actor_reference' => $actor->value,
                'reason' => $reason,
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                'recorded_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    /** @return array{account_id:string,stable_reference:string,provider_context_reference:string,revision:int} */
    public function snapshot(CanonicalIdentifier $account): array
    {
        $row = DB::table('commercial_accounts')->where('id', $account->value)->first();
        if ($row === null) {
            throw new InvalidArgumentException('Commercial account is unavailable.');
        }

        return [
            'account_id' => $this->stringValue($this->rowValue($row, 'id'), 'Commercial account identity'),
            'stable_reference' => $this->stringValue($this->rowValue($row, 'stable_reference'),
                'Commercial account reference'),
            'provider_context_reference' => $this->stringValue($this->rowValue($row,
                'provider_context_reference'), 'Commercial account provider context'),
            'revision' => $this->integerValue($this->rowValue($row, 'revision')),
        ];
    }

    private function lockIdentity(string $reference): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['commercial-account:'.$reference]);
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500
            || preg_match('/[\r\n\x00]/', $reason) === 1) {
            throw new InvalidArgumentException('Commercial account reason is unavailable.');
        }
    }

    private function rowValue(object $row, string $field): mixed
    {
        return get_object_vars($row)[$field] ?? null;
    }

    private function stringValue(mixed $value, string $label): string
    {
        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException($label.' is unavailable.');
        }

        return $value;
    }

    private function integerValue(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return 0;
    }
}
