<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Application\Authorization\AuthorityChangeGuard;
use App\Application\Authorization\CentralAuthorization;
use App\Application\Execution\TrustedContext;
use App\Shared\Identity\CanonicalIdentifier;
use App\Shared\Security\SecurityChangeFence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SensitiveParameter;

/** Authenticates Main Portal governance before delegating mandatory safeguards. */
final readonly class AuthenticatedMessageTemplateChange implements AuthorityChangeGuard
{
    /** @var list<string> */
    private const OPERATIONS = [
        'message_templates.register', 'message_templates.edit_draft', 'message_templates.activate',
        'message_templates.deactivate', 'message_templates.archive', 'message_templates.view_history',
        'message_template_variants.create_draft', 'message_template_variants.edit_draft',
        'message_template_variants.discard_draft', 'message_template_variants.publish',
        'message_template_variants.select_effective', 'message_template_variants.view_history',
    ];

    public function __construct(
        private CentralAuthorization $authorization,
        private TrustedContext $actor,
        private CanonicalIdentifier $session,
        #[SensitiveParameter] private string $secret,
        private AuthorityChangeGuard $safeguards,
        private MessageTemplateLifecycleEvidenceResolver $evidence,
    ) {}

    /** @param array<string,mixed> $before
     * @param  array<string,mixed>  $after
     */
    public function verify(string $operation, ?CanonicalIdentifier $actor, array $before, array $after, string $reason): void
    {
        if (! in_array($operation, self::OPERATIONS, true) || $actor?->value !== $this->actor->account->value
            || $reason === '' || trim($reason) !== $reason || strlen($reason) > 500) {
            throw new InvalidArgumentException('Message template operation is unavailable.');
        }
        if ($operation !== 'message_templates.view_history') {
            SecurityChangeFence::assertHeld();
        }
        $mainId = DB::table('main_portal_identity')->where('slot', 1)->value('id');
        if (! is_string($mainId) || $this->actor->kind !== 'main' || $this->actor->context->value !== $mainId) {
            throw new InvalidArgumentException('Main Portal message template authority is unavailable.');
        }
        $variantOperation = str_starts_with($operation, 'message_template_variants.');
        $templateId = match ($operation) {
            'message_templates.register' => $after['id'] ?? null,
            'message_templates.view_history' => $after['template_id'] ?? null,
            'message_template_variants.create_draft' => $after['template_id'] ?? null,
            'message_template_variants.view_history' => $this->variantTemplate($after['version_id'] ?? null),
            default => $variantOperation ? ($before['template_id'] ?? null) : ($after['id'] ?? $before['id'] ?? null),
        };
        if (! is_string($templateId)) {
            throw new InvalidArgumentException('Message template operation is unavailable.');
        }
        try {
            CanonicalIdentifier::fromString($templateId);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('Message template operation is unavailable.', previous: $exception);
        }
        if ($operation !== 'message_templates.register' && $operation !== 'message_template_variants.create_draft'
            && ! DB::table('communication_message_templates')->where('id', $templateId)->exists()) {
            throw new InvalidArgumentException('Message template operation is unavailable.');
        }
        $this->assertSnapshot($operation, $before, $after, $templateId);
        $this->authorization->businessGrant($this->actor, $this->session, $this->secret, $operation,
            CanonicalIdentifier::fromString($mainId));
        $this->safeguards->verify($operation, $actor, $before, $after, $reason);
    }

    /**
     * @param  array<string,mixed>  $before
     * @param  array<string,mixed>  $after
     */
    private function assertSnapshot(string $operation, array $before, array $after, string $id): void
    {
        $valid = match ($operation) {
            'message_templates.register' => $before === [] && ($after['id'] ?? null) === $id
                && ($after['state'] ?? null) === LogicalMessageTemplateState::Draft->value
                && ($after['revision'] ?? null) === 1,
            'message_templates.edit_draft' => ($before['id'] ?? null) === $id && ($after['id'] ?? null) === $id
                && ($before['namespace'] ?? null) === ($after['namespace'] ?? null)
                && ($before['code'] ?? null) === ($after['code'] ?? null)
                && ($before['state'] ?? null) === LogicalMessageTemplateState::Draft->value
                && ($after['state'] ?? null) === LogicalMessageTemplateState::Draft->value
                && is_int($before['revision'] ?? null) && ($after['revision'] ?? null) === $before['revision'] + 1,
            'message_templates.activate' => $this->transition($before, $after, $id,
                [LogicalMessageTemplateState::Draft->value, LogicalMessageTemplateState::Inactive->value],
                LogicalMessageTemplateState::Active->value)
                && $this->templateEvidence($after, $id, $before['revision'], true),
            'message_templates.deactivate' => $this->transition($before, $after, $id,
                [LogicalMessageTemplateState::Active->value], LogicalMessageTemplateState::Inactive->value)
                && $this->templateEvidence($after, $id, $before['revision'] ?? null, false),
            'message_templates.archive' => $this->transition($before, $after, $id,
                [LogicalMessageTemplateState::Draft->value, LogicalMessageTemplateState::Active->value,
                    LogicalMessageTemplateState::Inactive->value], LogicalMessageTemplateState::Archived->value)
                && $this->templateEvidence($after, $id, $before['revision'] ?? null, false),
            'message_templates.view_history' => $before === [] && $after === ['template_id' => $id],
            'message_template_variants.create_draft' => $before === [] && ($after['template_id'] ?? null) === $id
                && $this->reference($after['variant_id'] ?? null) && $this->reference($after['version_id'] ?? null)
                && $this->validNewVariantVersion($after, $id) && ($after['revision'] ?? null) === 1
                && ($after['state'] ?? null) === MessageTemplateVariantVersionState::Draft->value,
            'message_template_variants.edit_draft' => ($before['template_id'] ?? null) === $id
                && ($after['template_id'] ?? null) === $id && ($before['variant_id'] ?? null) === ($after['variant_id'] ?? null)
                && ($before['version_id'] ?? null) === ($after['version_id'] ?? null)
                && ($before['state'] ?? null) === MessageTemplateVariantVersionState::Draft->value
                && ($after['state'] ?? null) === MessageTemplateVariantVersionState::Draft->value
                && is_int($before['revision'] ?? null) && ($after['revision'] ?? null) === $before['revision'] + 1,
            'message_template_variants.discard_draft' => ($before['template_id'] ?? null) === $id
                && ($after['template_id'] ?? null) === $id && ($before['variant_id'] ?? null) === ($after['variant_id'] ?? null)
                && ($before['version_id'] ?? null) === ($after['version_id'] ?? null)
                && ($before['state'] ?? null) === MessageTemplateVariantVersionState::Draft->value
                && ($after['state'] ?? null) === MessageTemplateVariantVersionState::Discarded->value
                && is_int($before['revision'] ?? null) && ($after['revision'] ?? null) === $before['revision'] + 1,
            'message_template_variants.publish' => ($before['template_id'] ?? null) === $id
                && ($after['template_id'] ?? null) === $id && ($before['variant_id'] ?? null) === ($after['variant_id'] ?? null)
                && ($before['version_id'] ?? null) === ($after['version_id'] ?? null)
                && ($before['state'] ?? null) === MessageTemplateVariantVersionState::Draft->value
                && ($after['state'] ?? null) === MessageTemplateVariantVersionState::Published->value
                && is_int($before['revision'] ?? null) && ($after['revision'] ?? null) === $before['revision'] + 1
                && $this->variantEvidence($after, $id, $before['variant_id'] ?? null,
                    $before['version_id'] ?? null, $before['revision']),
            'message_template_variants.select_effective' => ($before['template_id'] ?? null) === $id
                && ($after['template_id'] ?? null) === $id && ($before['variant_id'] ?? null) === ($after['variant_id'] ?? null)
                && is_int($before['generation'] ?? null) && ($after['generation'] ?? null) === $before['generation'] + 1
                && $this->reference($after['version_id'] ?? null)
                && ($after['version_state'] ?? null) === MessageTemplateVariantVersionState::Published->value
                && $this->variantEvidence($after, $id, $after['variant_id'] ?? null,
                    $after['version_id'] ?? null, $after['version_revision'] ?? null, $after['generation']),
            'message_template_variants.view_history' => $before === []
                && ($after['version_id'] ?? null) !== null && ($after['template_id'] ?? null) === $id
                && $this->reference($after['version_id']),
            default => false,
        };
        if (! $valid) {
            throw new InvalidArgumentException('Message template operation evidence is unavailable.');
        }
    }

    /** @param array<string,mixed> $after */
    private function validNewVariantVersion(array $after, string $templateId): bool
    {
        $variantId = $after['variant_id'] ?? null;
        $versionId = $after['version_id'] ?? null;
        $version = $after['version'] ?? null;
        $channel = $after['channel'] ?? null;
        $language = $after['language'] ?? null;
        $applicability = $after['applicability'] ?? null;
        if (! is_string($variantId) || ! is_string($versionId) || ! $this->reference($variantId)
            || ! is_int($version) || $version < 1
            || ! is_string($channel) || ! is_string($language) || ! is_array($applicability)
            || ! $this->reference($versionId) || DB::table('communication_message_template_variant_versions')
                ->where('id', $versionId)->exists()) {
            return false;
        }

        $applicabilityJson = $this->applicabilityJson($applicability);
        if ($applicabilityJson === null) {
            return false;
        }

        $variant = DB::table('communication_message_template_variants')->where('id', $variantId)->first();
        if ($variant === null) {
            return $version === 1 && ! DB::table('communication_message_template_variants')->where('template_id', $templateId)
                ->where('channel', $channel)->where('language', $language)->where('applicability', $applicabilityJson)->exists();
        }

        if (! is_string($variant->applicability)) {
            return false;
        }
        try {
            $storedApplicability = json_decode($variant->applicability, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }
        if (! is_array($storedApplicability) || $this->applicabilityJson($storedApplicability) !== $applicabilityJson
            || $variant->template_id !== $templateId || $variant->channel !== $channel || $variant->language !== $language
            || DB::table('communication_message_template_variant_versions')->where('variant_id', $variantId)
                ->where('state', MessageTemplateVariantVersionState::Draft->value)->exists()) {
            return false;
        }

        $latestVersion = DB::table('communication_message_template_variant_versions')->where('variant_id', $variantId)->max('version');

        return is_numeric($latestVersion) && $version === (int) $latestVersion + 1;
    }

    /** @param array<string,mixed> $after */
    private function variantEvidence(array $after, string $templateId, mixed $variantId, mixed $versionId,
        mixed $revision, ?int $generation = null): bool
    {
        if (! is_string($variantId) || ! is_string($versionId) || ! is_int($revision)
            || ! is_array($after['lifecycle_evidence'] ?? null)
            || ! $this->reference($after['applicability_reference'] ?? null)
            || ! $this->reference($after['validation_reference'] ?? null)
            || ! $this->reference($after['impact_review_reference'] ?? null)) {
            return false;
        }
        $evidence = $after['lifecycle_evidence'];
        foreach ([
            'applicability' => $after['applicability_reference'],
            'validation' => $after['validation_reference'],
            'impact_review' => $after['impact_review_reference'],
        ] as $kind => $reference) {
            $item = $evidence[$kind] ?? null;
            if (! is_array($item) || ($item['reference'] ?? null) !== $reference) {
                return false;
            }
        }

        return $this->evidence->resolveVariant($evidence, $templateId, $variantId, $versionId, $revision, $generation);
    }

    /** @param array<string,mixed> $after */
    private function templateEvidence(array $after, string $templateId, mixed $revision,
        bool $includeApplicabilityAndValidation): bool
    {
        if (! is_int($revision) || ! is_array($after['lifecycle_evidence'] ?? null)
            || ! $this->reference($after['impact_review_reference'] ?? null)) {
            return false;
        }
        $evidence = $after['lifecycle_evidence'];
        $impact = $evidence['impact_review'] ?? null;
        if (! is_array($impact) || ($impact['reference'] ?? null) !== $after['impact_review_reference']) {
            return false;
        }
        foreach (['applicability', 'validation'] as $kind) {
            $reference = $after[$kind.'_reference'] ?? null;
            if ($includeApplicabilityAndValidation) {
                $item = $evidence[$kind] ?? null;
                if (! $this->reference($reference) || ! is_array($item) || ($item['reference'] ?? null) !== $reference) {
                    return false;
                }
            } elseif ($reference !== null || array_key_exists($kind, $evidence)) {
                return false;
            }
        }

        return $this->evidence->resolveTemplate($evidence, $templateId, $includeApplicabilityAndValidation, $revision);
    }

    /** @param array<array-key,mixed> $applicability */
    private function applicabilityJson(array $applicability): ?string
    {
        if ($applicability === [] || array_is_list($applicability)) {
            return null;
        }
        foreach (array_keys($applicability) as $key) {
            if (! is_string($key)) {
                return null;
            }
        }
        ksort($applicability);

        try {
            return json_encode($applicability, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    /** @param array<string,mixed> $before
     * @param  array<string,mixed>  $after
     * @param  list<string>  $from
     */
    private function transition(array $before, array $after, string $id, array $from, string $to): bool
    {
        return ($before['id'] ?? null) === $id && ($after['id'] ?? null) === $id
            && in_array($before['state'] ?? null, $from, true) && ($after['state'] ?? null) === $to
            && is_int($before['revision'] ?? null) && ($after['revision'] ?? null) === $before['revision'] + 1;
    }

    private function reference(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }
        try {
            CanonicalIdentifier::fromString($value);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private function variantTemplate(mixed $versionId): ?string
    {
        if (! is_string($versionId)) {
            return null;
        }
        try {
            CanonicalIdentifier::fromString($versionId);
        } catch (InvalidArgumentException) {
            return null;
        }
        $templateId = DB::table('communication_message_template_variant_versions as v')
            ->join('communication_message_template_variants as x', 'x.id', '=', 'v.variant_id')
            ->where('v.id', $versionId)->value('x.template_id');

        return is_string($templateId) ? $templateId : null;
    }
}
