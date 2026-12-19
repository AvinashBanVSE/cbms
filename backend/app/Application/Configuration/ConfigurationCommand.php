<?php

declare(strict_types=1);

namespace App\Application\Configuration;

use App\Application\Approval\ApprovalConditionOperator;
use App\Application\Approval\ApprovalConditionParameter;
use App\Application\Approval\ApprovalConditionType;
use App\Application\Approval\ApprovalSecureError;
use App\Application\Approval\ApprovalService;
use App\Application\Approval\UncertainExecution;
use App\Application\Authorization\RoleOwner;
use App\Application\Execution\AttemptReconciler;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** One canonical change across policy resolution, approval, mutation and committed evidence. */
final readonly class ConfigurationCommand
{
    public string $resource;

    public string $fingerprint;

    public function __construct(public RoleOwner $target, public SessionPolicyChange|SecurityPolicyChange $change)
    {
        $this->resource = $change instanceof SessionPolicyChange ? 'session_setting_revisions' : 'security_setting_revisions';
        $this->fingerprint = $change->fingerprint($target->id->value);
    }

    /** @return array<string,ApprovalConditionParameter> */
    public static function parameters(): array
    {
        return ['setting_count' => new ApprovalConditionParameter(ApprovalConditionType::INTEGER, [
            ApprovalConditionOperator::EQUALS, ApprovalConditionOperator::NOT_EQUALS,
            ApprovalConditionOperator::IN, ApprovalConditionOperator::NOT_IN,
            ApprovalConditionOperator::GREATER_THAN, ApprovalConditionOperator::GREATER_THAN_OR_EQUAL,
            ApprovalConditionOperator::LESS_THAN, ApprovalConditionOperator::LESS_THAN_OR_EQUAL,
        ])];
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return ['fingerprint' => $this->fingerprint, 'kind' => $this->target->type,
            'values' => $this->change->values, 'revisions' => $this->change->expectedRevisions];
    }

    /** @return non-empty-list<string> */
    public function effects(): array
    {
        $keys = [];
        foreach ($this->change->values as $key => $value) {
            $keys[] = hash('sha256', $this->resource.':'.$this->target->id->value.':'.$key);
        }

        return $keys ?: throw new InvalidArgumentException('Missing configuration effects.');
    }

    public static function writerBinding(TrustedContext $actor, CanonicalIdentifier $session): string
    {
        return hash('sha256', json_encode([$actor->account->value, $actor->context->value, $session->value], JSON_THROW_ON_ERROR));
    }

    /**
     * Direct writers roll back their savepoint before recording an unresolved effect.
     * Reviewed executions use the Approval attempt and coordinator instead.
     *
     * @param  callable(string, bool):string  $write
     */
    public function executeDirect(TrustedContext $actor, CanonicalIdentifier $session, string $key, callable $write, bool $controlledRetry = false): string
    {
        SecurityChangeFence::assertHeld();
        $reconciler = new AttemptReconciler;
        $binding = self::writerBinding($actor, $session);
        try {
            return DB::transaction(function () use ($key, $write, $controlledRetry, $reconciler, $binding): string {
                if ($controlledRetry) {
                    $reconciler->authorizeAtomicRetry('security', $this->change->operation->value, $this->target->id->value,
                        $key, $this->fingerprint, $binding, fn (string $attempt): bool => DB::table($this->resource)->where('attempt_id', $attempt)->exists());
                    $this->assertCurrent();
                }
                app(ApprovalService::class)->assertEffectsAvailable($this->effects());

                return $write($key, $controlledRetry);
            });
        } catch (ApprovalSecureError) {
            throw new InvalidArgumentException('Configuration outcome unresolved.');
        } catch (UncertainExecution) {
            $attempt = $reconciler->fence('security', $this->change->operation->value, $this->target->id->value,
                $key, $this->fingerprint, $binding, $this->effects());
            if ($controlledRetry) {
                $reconciler->retainAtomicRetryFence($attempt);
            }
            throw new InvalidArgumentException('Configuration outcome unresolved.');
        }
    }

    public function assertCurrent(): void
    {
        SecurityChangeFence::assertHeld();
        foreach ($this->change->expectedRevisions as $key => $revision) {
            $latest = DB::table($this->resource)->where('scope_id', $this->target->id->value)
                ->where('setting_key', $key)->orderByDesc('revision')->sharedLock()->value('revision');
            if (($latest !== null && ! is_numeric($latest)) || (int) ($latest ?? 0) !== $revision) {
                throw new InvalidArgumentException('Stale configuration revision.');
            }
        }
    }

    /** Reconstruct all committed revisions, including unchanged synchronization entries. */
    public function assertCommitted(string $attempt, string $actor, string $working, ?string $approval): void
    {
        SecurityChangeFence::assertHeld();
        if (DB::table('mandatory_audit')->where('attempt_id', $attempt)->count() !== 1) {
            throw new InvalidArgumentException('Configuration audit unavailable.');
        }
        $audits = DB::table('mandatory_audit')->where('attempt_id', $attempt)->where('owner', 'security')
            ->where('event', $this->change->operation->value)->where('actor_key', $actor)
            ->where('context_key', $this->target->id->value)->where('facts->working_context', $working)
            ->whereNotNull('facts->configuration_proof')->get(['facts']);
        if ($audits->count() !== 1) {
            throw new InvalidArgumentException('Configuration audit unavailable.');
        }
        $audit = $audits->first();
        $facts = is_string($audit?->facts) ? json_decode($audit->facts, true, flags: JSON_THROW_ON_ERROR) : null;
        if (! is_array($facts)) {
            throw new InvalidArgumentException('Configuration audit unavailable.');
        }
        $revisions = $facts['setting_revisions'] ?? null;
        if (! is_array($revisions) || ! array_key_exists('configuration_approval', $facts)
            || $facts['configuration_approval'] !== $approval || count($revisions) !== count($this->change->values)) {
            throw new InvalidArgumentException('Configuration evidence unavailable.');
        }
        foreach ($this->change->values as $key => $value) {
            $revision = $revisions[$key] ?? null;
            if (! is_int($revision) || $revision < 1) {
                throw new InvalidArgumentException('Invalid configuration revision.');
            }
            $row = DB::table($this->resource)->where('scope_id', $this->target->id->value)
                ->where('scope_kind', $this->target->type)->where('setting_key', $key)->where('revision', $revision);
            if ($this->change->expectedRevisions !== []) {
                $row->where('attempt_id', $attempt)->where('revision', $this->change->expectedRevisions[$key] + 1);
            }
            $history = $row->first();
            if ($history === null) {
                throw new InvalidArgumentException('Configuration history unavailable.');
            }
            // Synchronization can cite an existing revision without applying the proposed default.
            if ($this->change->expectedRevisions === [] && $history->attempt_id !== $attempt) {
                continue;
            }
            $actual = match ($this->change->operation) {
                SessionPolicyOperation::SetLockedMaximum, SessionPolicyOperation::Synchronize => $history->locked_maximum,
                SessionPolicyOperation::SetOverrideEligibility, SecurityPolicyOperation::SetOverrideEligibility => $history->override_eligible,
                SecurityPolicyOperation::Configure, SecurityPolicyOperation::Synchronize => is_string($history->local_value)
                    ? json_decode($history->local_value, true, flags: JSON_THROW_ON_ERROR) : null,
                default => $history->local_value,
            };
            if ($actual !== $value) {
                throw new InvalidArgumentException('Configuration history does not match the command.');
            }
        }
    }
}
