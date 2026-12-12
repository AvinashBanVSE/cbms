<?php

declare(strict_types=1);

namespace App\Application\Authorization;

use App\Shared\DataGovernance\DataProtection;
use App\Shared\DataGovernance\EffectiveClassificationResolver;
use App\Shared\DataGovernance\FoundationDataElements;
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

    /**
     * @param  array<string, mixed>  $boundary
     * @return list<object> Safe summary after the owning guard.
     */
    public static function history(CanonicalIdentifier $id, AuthorityChangeGuard $guard,
        CanonicalIdentifier $actor, string $operation, array $boundary): array
    {
        self::requireTransaction();
        $guard->verify($operation, $actor, $boundary, $boundary, 'Authority history');
        $elements = FoundationDataElements::registry();
        $resolver = new EffectiveClassificationResolver;
        foreach (['version', 'action', 'effective_at'] as $field) {
            $element = $elements->get('authority_history_projection', $field);
            $classification = $resolver->resolve($element, $elements->boundaries('authority_history_projection', $id->value));
            if (! DataProtection::canDiscloseElement($element, $classification, true, false)) {
                throw new InvalidArgumentException('Authority history projection is unavailable.');
            }
        }
        /** @var list<object> $rows */
        $rows = DB::table('authorization_authority_history')->where('authority_id', $id->value)
            ->orderBy('version')->get(['version', 'action', 'effective_at'])->all();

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
