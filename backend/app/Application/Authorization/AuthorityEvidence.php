<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Shared\Identity\CanonicalIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class AuthorityEvidence
{
    public static function requireTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Authority operation requires its owning transaction.');
        }
    }

    /** @param array<string, mixed> $snapshot */
    public static function append(string $id, int $version, ?CanonicalIdentifier $actor, string $action, string $reason, array $snapshot, CarbonImmutable $at): void
    {
        DB::table('authorization_authority_history')->insert([
            'authority_id' => $id, 'version' => $version, 'actor_id' => $actor?->value,
            'action' => $action, 'reason' => $reason,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'effective_at' => $at,
        ]);
    }

    /** @return list<object> Immutable evidence, projected by the owning disclosure guard. */
    public static function history(CanonicalIdentifier $id): array
    {
        /** @var list<object> $rows */
        $rows = DB::table('authorization_authority_history')->where('authority_id', $id->value)->orderBy('version')->get()->all();

        return $rows;
    }

    /** @return list<string> */
    public static function targets(string $encoded): array
    {
        $decoded = json_decode($encoded, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($decoded) || ! array_is_list($decoded)) {
            throw new InvalidArgumentException('Invalid authority target set.');
        }
        $ids = [];
        foreach ($decoded as $target) {
            if (! is_string($target)) {
                throw new InvalidArgumentException('Invalid authority target.');
            }
            $ids[] = CanonicalIdentifier::fromString($target)->value;
        }
        sort($ids);

        return $ids;
    }
}
