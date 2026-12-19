<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Persists non-serving Draft/Discarded variant versions under a stable channel/language identity. */
final readonly class MessageTemplateVariantCatalogueStore
{
    private MessageTemplateLifecycleEvidenceResolver $evidence;

    public function __construct(
        private AuthorityChangeGuard $authority,
        private MessageTemplateContractRegistry $contracts,
    ) {
        $this->evidence = new MessageTemplateLifecycleEvidenceResolver($contracts);
    }

    /** @param array<string,mixed> $applicability */
    public function createDraft(
        CanonicalIdentifier $template,
        string $channel,
        string $language,
        array $applicability,
        string $contractIdentity,
        int $contractVersion,
        string $source,
        CanonicalIdentifier $actor,
        string $reason,
    ): CanonicalIdentifier {
        return DB::transaction(function () use ($template, $channel, $language, $applicability, $contractIdentity,
            $contractVersion, $source, $actor, $reason): CanonicalIdentifier {
            $this->requireReason($reason);
            $contextJson = $this->object($applicability);
            $this->validateSource($channel, $language, $contractIdentity, $contractVersion, $source);
            SecurityChangeFence::acquire();
            $this->lockParent($template);
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                'message-template-variant:'.$template->value.':'.$channel.':'.$language.':'.hash('sha256', $contextJson),
            ]);
            $variantRow = DB::table('communication_message_template_variants')->where('template_id', $template->value)
                ->where('channel', $channel)->where('language', $language)->where('applicability', $contextJson)
                ->lockForUpdate()->first();
            if ($variantRow !== null && (! is_string($variantRow->id ?? null)
                || DB::table('communication_message_template_variant_versions')->where('variant_id', $variantRow->id)
                    ->where('state', MessageTemplateVariantVersionState::Draft->value)->exists())) {
                throw new InvalidArgumentException('Message template variant identity is unavailable.');
            }
            $variant = $variantRow === null ? CanonicalIdentifier::generate() : CanonicalIdentifier::fromString($variantRow->id);
            $versionNumber = 1;
            if ($variantRow !== null) {
                $latestVersion = DB::table('communication_message_template_variant_versions')
                    ->where('variant_id', $variant->value)->max('version');
                if (! is_numeric($latestVersion)) {
                    throw new InvalidArgumentException('Message template variant version sequence is corrupt.');
                }
                $versionNumber = (int) $latestVersion + 1;
            }
            $version = CanonicalIdentifier::generate();
            $after = ['template_id' => $template->value, 'variant_id' => $variant->value,
                'version_id' => $version->value, 'version' => $versionNumber, 'revision' => 1,
                'channel' => $channel, 'language' => $language, 'applicability' => $applicability,
                'contract_identity' => $contractIdentity, 'contract_version' => $contractVersion,
                'source' => $source, 'state' => MessageTemplateVariantVersionState::Draft->value];
            $this->authority->verify('message_template_variants.create_draft', $actor, [], $after, $reason);
            if ($variantRow === null) {
                DB::table('communication_message_template_variants')->insert([
                    'id' => $variant->value, 'template_id' => $template->value, 'channel' => $channel,
                    'language' => $language, 'applicability' => $contextJson, 'actor_reference' => $actor->value,
                    'reason' => $reason, 'created_at' => now(),
                ]);
            }
            DB::table('communication_message_template_variant_versions')->insert([
                'id' => $version->value, 'variant_id' => $variant->value, 'version' => $versionNumber,
                'revision' => 1, 'state' => MessageTemplateVariantVersionState::Draft->value,
                'contract_identity' => $contractIdentity, 'contract_version' => $contractVersion,
                'source' => $source, 'actor_reference' => $actor->value, 'reason' => $reason,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->appendHistory($version->value, 1, 'created', null, MessageTemplateVariantVersionState::Draft->value,
                $actor, $reason, $after);

            return $version;
        }, 3);
    }

    public function editDraft(
        CanonicalIdentifier $version,
        int $expectedRevision,
        string $contractIdentity,
        int $contractVersion,
        string $source,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($version, $expectedRevision, $contractIdentity, $contractVersion,
            $source, $actor, $reason): int {
            $this->requireReason($reason);
            $initial = $this->identity($version);
            SecurityChangeFence::acquire();
            $this->lockParent(CanonicalIdentifier::fromString($initial['template_id']));
            $variant = $this->lockVariant($initial['variant_id']);
            $row = $this->lockVersion($version);
            if ($row['variant_id'] !== $variant['id'] || $row['revision'] !== $expectedRevision
                || MessageTemplateVariantVersionState::from($row['state']) !== MessageTemplateVariantVersionState::Draft) {
                throw new InvalidArgumentException('Message template variant version is unavailable or stale.');
            }
            $this->validateSource($variant['channel'], $variant['language'], $contractIdentity, $contractVersion, $source);
            $revision = $expectedRevision + 1;
            $after = [...$this->snapshot($variant, $row), 'revision' => $revision,
                'contract_identity' => $contractIdentity, 'contract_version' => $contractVersion, 'source' => $source];
            $this->authority->verify('message_template_variants.edit_draft', $actor,
                $this->snapshot($variant, $row), $after, $reason);
            $this->appendHistory($row['id'], $revision, 'edited', $row['state'], $row['state'], $actor, $reason, $after);
            DB::table('communication_message_template_variant_versions')->where('id', $row['id'])->update([
                'revision' => $revision, 'contract_identity' => $contractIdentity,
                'contract_version' => $contractVersion, 'source' => $source,
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);

            return $revision;
        }, 3);
    }

    public function discardDraft(
        CanonicalIdentifier $version,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($version, $expectedRevision, $actor, $reason): int {
            $this->requireReason($reason);
            $initial = $this->identity($version);
            SecurityChangeFence::acquire();
            $parent = $this->lockParent(CanonicalIdentifier::fromString($initial['template_id']));
            $variant = $this->lockVariant($initial['variant_id']);
            $row = $this->lockVersion($version);
            if ($row['variant_id'] !== $variant['id'] || $row['revision'] !== $expectedRevision
                || ! MessageTemplateVariantVersionState::from($row['state'])->allowsTransitionTo(
                    MessageTemplateVariantVersionState::Discarded, LogicalMessageTemplateState::from($parent['state']))) {
                throw new InvalidArgumentException('Message template variant transition is unavailable or stale.');
            }
            $revision = $expectedRevision + 1;
            $nextState = MessageTemplateVariantVersionState::Discarded->value;
            $after = [...$this->snapshot($variant, $row), 'revision' => $revision, 'state' => $nextState];
            $this->authority->verify('message_template_variants.discard_draft', $actor,
                $this->snapshot($variant, $row), $after, $reason);
            $this->appendHistory($row['id'], $revision, 'discarded', $row['state'], $nextState, $actor, $reason, $after);
            DB::table('communication_message_template_variant_versions')->where('id', $row['id'])->update([
                'revision' => $revision, 'state' => $nextState, 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now(),
            ]);

            return $revision;
        }, 3);
    }

    public function publishDraft(
        CanonicalIdentifier $version,
        int $expectedRevision,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($version, $expectedRevision, $actor, $reason): int {
            $this->requireReason($reason);
            $initial = $this->identity($version);
            SecurityChangeFence::acquire();
            $parent = $this->lockParent(CanonicalIdentifier::fromString($initial['template_id']));
            $variant = $this->lockVariant($initial['variant_id']);
            $row = $this->lockVersion($version);
            if ($row['variant_id'] !== $variant['id'] || $row['revision'] !== $expectedRevision
                || ! MessageTemplateVariantVersionState::from($row['state'])->allowsTransitionTo(
                    MessageTemplateVariantVersionState::Published, LogicalMessageTemplateState::from($parent['state']))) {
                throw new InvalidArgumentException('Message template variant transition is unavailable or stale.');
            }
            $this->validateSource($variant['channel'], $variant['language'], $row['contract_identity'],
                $row['contract_version'], $row['source']);
            $revision = $expectedRevision + 1;
            $before = $this->snapshot($variant, $row);
            $evidence = $this->evidence->forVariant($parent, $variant, $row);
            $after = [...$before, 'revision' => $revision, 'state' => MessageTemplateVariantVersionState::Published->value,
                'applicability_reference' => $evidence['applicability']['reference'],
                'validation_reference' => $evidence['validation']['reference'],
                'impact_review_reference' => $evidence['impact_review']['reference'], 'lifecycle_evidence' => $evidence];
            $this->authority->verify('message_template_variants.publish', $actor, $before, $after, $reason);
            $this->appendHistory($row['id'], $revision, 'published', $row['state'],
                MessageTemplateVariantVersionState::Published->value, $actor, $reason, $after);
            DB::table('communication_message_template_variant_versions')->where('id', $row['id'])->update([
                'revision' => $revision, 'state' => MessageTemplateVariantVersionState::Published->value,
                'actor_reference' => $actor->value, 'reason' => $reason, 'updated_at' => now(),
            ]);

            return $revision;
        }, 3);
    }

    public function selectEffectiveVersion(
        CanonicalIdentifier $version,
        int $expectedRevision,
        int $expectedGeneration,
        CanonicalIdentifier $actor,
        string $reason,
    ): int {
        return DB::transaction(function () use ($version, $expectedRevision, $expectedGeneration, $actor, $reason): int {
            $this->requireReason($reason);
            $initial = $this->identity($version);
            SecurityChangeFence::acquire();
            $parent = $this->lockParent(CanonicalIdentifier::fromString($initial['template_id']));
            $variant = $this->lockVariant($initial['variant_id']);
            $row = $this->lockVersion($version);
            if ($row['variant_id'] !== $variant['id'] || $row['revision'] !== $expectedRevision
                || ! MessageTemplateVariantVersionState::from($row['state'])->allowsEffectiveSelection(
                    LogicalMessageTemplateState::from($parent['state']))) {
                throw new InvalidArgumentException('Published message template version is unavailable or stale.');
            }
            $this->validateSource($variant['channel'], $variant['language'], $row['contract_identity'],
                $row['contract_version'], $row['source']);
            $current = DB::table('communication_message_template_effective_versions')->where('variant_id', $variant['id'])
                ->lockForUpdate()->first();
            if ($current !== null && ! is_numeric($current->generation ?? null)) {
                throw new InvalidArgumentException('Effective message template selection is corrupt.');
            }
            $generation = $current === null ? 0 : (int) $current->generation;
            if ($generation !== $expectedGeneration) {
                throw new InvalidArgumentException('Effective message template version selection is stale.');
            }
            $nextGeneration = $generation + 1;
            $evidence = $this->evidence->forVariant($parent, $variant, $row, $nextGeneration);
            $before = ['template_id' => $variant['template_id'], 'variant_id' => $variant['id'],
                'generation' => $generation, 'version_id' => $current?->version_id];
            $after = ['template_id' => $variant['template_id'], 'variant_id' => $variant['id'],
                'generation' => $nextGeneration, 'version_id' => $row['id'], 'version_revision' => $row['revision'],
                'version_state' => $row['state'], 'applicability_reference' => $evidence['applicability']['reference'],
                'validation_reference' => $evidence['validation']['reference'],
                'impact_review_reference' => $evidence['impact_review']['reference'], 'lifecycle_evidence' => $evidence];
            $this->authority->verify('message_template_variants.select_effective', $actor, $before, $after, $reason);
            $snapshot = [...$after, 'previous_version_id' => $current?->version_id];
            DB::table('communication_message_template_effective_version_history')->insert([
                'id' => CanonicalIdentifier::generate()->value, 'variant_id' => $variant['id'],
                'generation' => $nextGeneration, 'previous_version_id' => $current?->version_id,
                'version_id' => $row['id'], 'applicability_reference' => $evidence['applicability']['reference'],
                'validation_reference' => $evidence['validation']['reference'],
                'impact_review_reference' => $evidence['impact_review']['reference'],
                'actor_reference' => $actor->value, 'reason' => $reason,
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_at' => now(),
            ]);
            $selection = ['version_id' => $row['id'], 'generation' => $nextGeneration,
                'applicability_reference' => $evidence['applicability']['reference'],
                'validation_reference' => $evidence['validation']['reference'],
                'impact_review_reference' => $evidence['impact_review']['reference'], 'actor_reference' => $actor->value,
                'reason' => $reason, 'updated_at' => now()];
            if ($current === null) {
                DB::table('communication_message_template_effective_versions')->insert([
                    'variant_id' => $variant['id'], ...$selection,
                ]);
            } else {
                DB::table('communication_message_template_effective_versions')->where('variant_id', $variant['id'])
                    ->update($selection);
            }

            return $nextGeneration;
        }, 3);
    }

    /** @return list<array<string,mixed>> */
    public function history(CanonicalIdentifier $version, CanonicalIdentifier $actor, string $reason): array
    {
        return DB::transaction(function () use ($version, $actor, $reason): array {
            $this->requireReason($reason);
            $initial = $this->identity($version);
            SecurityChangeFence::acquire();
            $this->lockParent(CanonicalIdentifier::fromString($initial['template_id']), allowArchived: true);
            $this->authority->verify('message_template_variants.view_history', $actor, [],
                ['template_id' => $initial['template_id'], 'version_id' => $version->value], $reason);
            $rows = DB::table('communication_message_template_variant_history')->where('version_id', $version->value)
                ->orderBy('revision')->get()->map(function (object $row): array {
                    if (! is_numeric($row->revision ?? null) || ! is_string($row->action ?? null)
                        || ! is_string($row->to_state ?? null) || ! is_string($row->actor_reference ?? null)
                        || ! is_string($row->reason ?? null) || ! is_string($row->snapshot ?? null)
                        || ! is_string($row->recorded_at ?? null)) {
                        throw new InvalidArgumentException('Message template variant history is corrupt.');
                    }
                    $from = $row->from_state ?? null;
                    if ($from !== null && ! is_string($from)) {
                        throw new InvalidArgumentException('Message template variant history is corrupt.');
                    }

                    return ['revision' => (int) $row->revision, 'action' => $row->action,
                        'from_state' => $from, 'to_state' => $row->to_state,
                        'actor_reference' => $row->actor_reference, 'reason' => $row->reason,
                        'snapshot' => $this->decode($row->snapshot), 'recorded_at' => $row->recorded_at];
                })->all();

            $selections = DB::table('communication_message_template_effective_version_history')
                ->where('version_id', $version->value)->orWhere('previous_version_id', $version->value)
                ->orderBy('generation')->get();
            foreach ($selections as $selection) {
                if (! is_numeric($selection->generation ?? null) || ! is_string($selection->version_id ?? null)
                    || ! is_string($selection->actor_reference ?? null)
                    || ! is_string($selection->reason ?? null) || ! is_string($selection->snapshot ?? null)
                    || ! is_string($selection->recorded_at ?? null)) {
                    throw new InvalidArgumentException('Message template effective-version history is corrupt.');
                }
                $snapshot = $this->decode($selection->snapshot);
                $rows[] = ['revision' => (int) $selection->generation,
                    'action' => $selection->version_id === $version->value ? 'selected' : 'replaced',
                    'from_state' => $selection->previous_version_id === $version->value
                        ? MessageTemplateVariantVersionState::Published->value : null,
                    'to_state' => MessageTemplateVariantVersionState::Published->value,
                    'actor_reference' => $selection->actor_reference, 'reason' => $selection->reason,
                    'snapshot' => $snapshot, 'recorded_at' => $selection->recorded_at];
            }
            usort($rows, static fn (array $left, array $right): int => strcmp($left['recorded_at'], $right['recorded_at']));

            return $rows;
        }, 3);
    }

    /** @return array{template_id:string,variant_id:string} */
    private function identity(CanonicalIdentifier $version): array
    {
        $row = DB::table('communication_message_template_variant_versions as v')
            ->join('communication_message_template_variants as x', 'x.id', '=', 'v.variant_id')
            ->join('communication_message_templates as t', 't.id', '=', 'x.template_id')
            ->where('v.id', $version->value)->first(['x.template_id', 'x.id as variant_id']);
        if ($row === null || ! is_string($row->template_id ?? null) || ! is_string($row->variant_id ?? null)) {
            throw new InvalidArgumentException('Message template variant version is unavailable.');
        }

        return ['template_id' => $row->template_id, 'variant_id' => $row->variant_id];
    }

    /** @return array{id:string,state:string,applicability:string,revision:int} */
    private function lockParent(CanonicalIdentifier $template, bool $allowArchived = false): array
    {
        $row = DB::table('communication_message_templates')->where('id', $template->value)
            ->lockForUpdate()->first(['id', 'state', 'applicability', 'revision']);
        if ($row === null || ! is_string($row->id ?? null) || ! is_string($row->state ?? null)
            || ! is_string($row->applicability ?? null)
            || ! is_numeric($row->revision ?? null)
            || (! $allowArchived && LogicalMessageTemplateState::from($row->state) === LogicalMessageTemplateState::Archived)) {
            throw new InvalidArgumentException('Message template is unavailable for variant changes.');
        }

        return ['id' => $row->id, 'state' => $row->state, 'applicability' => $row->applicability,
            'revision' => (int) $row->revision];
    }

    /** @return array{id:string,template_id:string,channel:string,language:string,applicability:string} */
    private function lockVariant(string $id): array
    {
        $row = DB::table('communication_message_template_variants')->where('id', $id)->lockForUpdate()->first();
        if ($row === null || ! is_string($row->id ?? null) || ! is_string($row->template_id ?? null)
            || ! is_string($row->channel ?? null) || ! is_string($row->language ?? null)
            || ! is_string($row->applicability ?? null)) {
            throw new InvalidArgumentException('Message template variant is unavailable.');
        }

        return ['id' => $row->id, 'template_id' => $row->template_id,
            'channel' => $row->channel, 'language' => $row->language, 'applicability' => $row->applicability];
    }

    /** @return array{id:string,variant_id:string,version:int,revision:int,state:string,contract_identity:string,contract_version:int,source:string} */
    private function lockVersion(CanonicalIdentifier $id): array
    {
        $row = DB::table('communication_message_template_variant_versions')->where('id', $id->value)->lockForUpdate()->first();
        if ($row === null || ! is_string($row->id ?? null) || ! is_string($row->variant_id ?? null)
            || ! is_string($row->state ?? null) || ! is_string($row->contract_identity ?? null)
            || ! is_string($row->source ?? null) || ! is_numeric($row->version ?? null)
            || ! is_numeric($row->revision ?? null) || ! is_numeric($row->contract_version ?? null)) {
            throw new InvalidArgumentException('Message template variant version is corrupt.');
        }

        return ['id' => $row->id, 'variant_id' => $row->variant_id, 'version' => (int) $row->version,
            'revision' => (int) $row->revision, 'state' => $row->state, 'contract_identity' => $row->contract_identity,
            'contract_version' => (int) $row->contract_version, 'source' => $row->source];
    }

    /** @param array{id:string,template_id:string,channel:string,language:string,applicability:string} $variant
     * @param  array{id:string,variant_id:string,version:int,revision:int,state:string,contract_identity:string,contract_version:int,source:string}  $version
     * @return array<string,mixed>
     */
    private function snapshot(array $variant, array $version): array
    {
        return ['template_id' => $variant['template_id'], 'variant_id' => $variant['id'],
            'version_id' => $version['id'], 'version' => $version['version'], 'revision' => $version['revision'],
            'channel' => $variant['channel'], 'language' => $variant['language'],
            'applicability' => $this->decode($variant['applicability']), 'state' => $version['state'],
            'contract_identity' => $version['contract_identity'], 'contract_version' => $version['contract_version'],
            'source' => $version['source']];
    }

    /** @param array<string,mixed> $snapshot */
    private function appendHistory(string $version, int $revision, string $action, ?string $from, string $to,
        CanonicalIdentifier $actor, string $reason, array $snapshot): void
    {
        DB::table('communication_message_template_variant_history')->insert([
            'id' => CanonicalIdentifier::generate()->value, 'version_id' => $version, 'revision' => $revision,
            'action' => $action, 'from_state' => $from, 'to_state' => $to, 'actor_reference' => $actor->value,
            'reason' => $reason, 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_at' => now(),
        ]);
    }

    private function validateSource(string $channel, string $language, string $identity, int $version, string $source): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,49}$/D', $channel) !== 1
            || preg_match('/^[a-z]{2,3}(?:-[A-Z]{2})?$/D', $language) !== 1 || $version < 1) {
            throw new InvalidArgumentException('Message template variant is invalid.');
        }
        $contract = $this->contracts->require($identity, $version);
        if ($contract->channel !== $channel || $contract->language !== $language) {
            throw new InvalidArgumentException('Message template variant contract is incompatible.');
        }
        (new MessageTemplateRenderer($this->contracts))->validateSource($identity, $version, $source);
    }

    /** @param array<string,mixed> $value */
    private function object(array $value): string
    {
        try {
            $normalized = json_decode(json_encode($value, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Message template variant applicability is invalid.', previous: $exception);
        }
        if (! is_array($normalized) || array_is_list($normalized) || $this->containsProtectedKey($normalized)) {
            throw new InvalidArgumentException('Message template variant applicability is invalid.');
        }
        ksort($normalized);

        return json_encode($normalized, JSON_THROW_ON_ERROR);
    }

    /** @param array<array-key,mixed> $value */
    private function containsProtectedKey(array $value): bool
    {
        foreach ($value as $key => $nested) {
            if (is_string($key) && in_array(strtolower($key), ['access_key', 'api_key', 'authorization', 'bearer',
                'client_secret', 'credential', 'endpoint', 'password', 'private_key', 'secret', 'token', 'webhook'], true)) {
                return true;
            }
            if (is_array($nested) && $this->containsProtectedKey($nested)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string,mixed> */
    private function decode(string $json): array
    {
        try {
            $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Message template variant data is corrupt.', previous: $exception);
        }
        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException('Message template variant data is corrupt.');
        }
        $result = [];
        foreach ($decoded as $key => $value) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Message template variant data is corrupt.');
            }
            $result[$key] = $value;
        }

        return $result;
    }

    private function requireReason(string $reason): void
    {
        if ($reason === '' || trim($reason) !== $reason || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Message template variant reason is invalid.');
        }
    }
}
