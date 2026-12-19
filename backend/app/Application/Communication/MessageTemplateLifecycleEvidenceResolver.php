<?php

declare(strict_types=1);

namespace App\Application\Communication;

use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Produces and resolves non-serving evidence for the currently registered purpose-scoped template subset. */
final readonly class MessageTemplateLifecycleEvidenceResolver
{
    public function __construct(private MessageTemplateContractRegistry $contracts) {}

    /** @param array<string,mixed> $template @param array<string,mixed> $variant @param array<string,mixed> $version */
    public function forVariant(array $template, array $variant, array $version, ?int $generation = null): array
    {
        $contract = $this->contracts->require($version['contract_identity'], $version['contract_version']);
        $templateApplicability = $this->decodeObject($template['applicability']);
        $variantApplicability = $this->decodeObject($variant['applicability']);
        $expectedApplicability = ['purpose' => $contract->purpose];
        if ($templateApplicability !== $expectedApplicability || $variantApplicability !== $expectedApplicability
            || $variant['template_id'] !== $template['id'] || $variant['channel'] !== $contract->channel
            || $variant['language'] !== $contract->language) {
            throw new InvalidArgumentException('Message template applicability evidence is unavailable.');
        }
        (new MessageTemplateRenderer($this->contracts))->validateSource(
            $version['contract_identity'], $version['contract_version'], $version['source']);

        $snapshot = $this->impactSnapshot($template['id']);

        return [
            'applicability' => ['reference' => CanonicalIdentifier::generate()->value, 'template_id' => $template['id'],
                'variant_id' => $variant['id'], 'version_id' => $version['id'], 'version' => $version['version'],
                'revision' => $version['revision'], 'purpose' => $contract->purpose,
                'context_sha256' => hash('sha256', $this->canonicalJson($expectedApplicability))],
            'validation' => ['reference' => CanonicalIdentifier::generate()->value, 'template_id' => $template['id'],
                'variant_id' => $variant['id'], 'version_id' => $version['id'], 'version' => $version['version'],
                'revision' => $version['revision'], 'contract_identity' => $contract->identity,
                'contract_version' => $contract->version, 'purpose' => $contract->purpose,
                'channel' => $contract->channel, 'language' => $contract->language,
                'source_sha256' => hash('sha256', $version['source']), 'result' => 'valid'],
            'impact_review' => ['reference' => CanonicalIdentifier::generate()->value, 'template_id' => $template['id'],
                'variant_id' => $variant['id'], 'version_id' => $version['id'], 'version' => $version['version'],
                'generation' => $generation, 'snapshot_sha256' => $snapshot['sha256'],
                'dependency_count' => $snapshot['count'], 'scope' => $snapshot['scope'],
                'limitations' => $snapshot['limitations']],
        ];
    }

    /** @param array{id:string,applicability:string,state:string,revision:int} $template */
    public function forTemplate(array $template, bool $includeApplicabilityAndValidation): array
    {
        $applicability = $this->decodeObject($template['applicability']);
        $purpose = $applicability['purpose'] ?? null;
        if (count($applicability) !== 1 || ! is_string($purpose) || ! $this->contracts->supportsPurpose($purpose)) {
            throw new InvalidArgumentException('Message template applicability evidence is unavailable.');
        }
        $evidence = [];
        if ($includeApplicabilityAndValidation) {
            $applicabilityEvidence = ['reference' => CanonicalIdentifier::generate()->value,
                'template_id' => $template['id'], 'revision' => $template['revision'], 'purpose' => $purpose,
                'context_sha256' => hash('sha256', $this->canonicalJson(['purpose' => $purpose]))];
            $validated = [];
            $published = DB::table('communication_message_template_variant_versions as v')
                ->join('communication_message_template_variants as x', 'x.id', '=', 'v.variant_id')
                ->where('x.template_id', $template['id'])->where('v.state', MessageTemplateVariantVersionState::Published->value)
                ->orderBy('v.id')->get(['v.id', 'v.revision', 'v.contract_identity', 'v.contract_version',
                    'v.source', 'x.id as variant_id', 'x.channel', 'x.language', 'x.applicability']);
            foreach ($published as $row) {
                if (! is_string($row->id ?? null) || ! is_numeric($row->revision ?? null)
                    || ! is_string($row->contract_identity ?? null) || ! is_numeric($row->contract_version ?? null)
                    || ! is_string($row->source ?? null) || ! is_string($row->variant_id ?? null)
                    || ! is_string($row->channel ?? null) || ! is_string($row->language ?? null)
                    || ! is_string($row->applicability ?? null)) {
                    throw new InvalidArgumentException('Message template validation evidence is unavailable.');
                }
                $contract = $this->contracts->require($row->contract_identity, (int) $row->contract_version);
                $variantApplicability = $this->decodeObject($row->applicability);
                if ($contract->purpose !== $purpose || $contract->channel !== $row->channel
                    || $contract->language !== $row->language || $variantApplicability !== ['purpose' => $purpose]) {
                    throw new InvalidArgumentException('Message template validation evidence is unavailable.');
                }
                (new MessageTemplateRenderer($this->contracts))->validateSource($contract->identity, $contract->version, $row->source);
                $validated[] = ['version_id' => $row->id, 'variant_id' => $row->variant_id,
                    'revision' => (int) $row->revision, 'contract_identity' => $contract->identity,
                    'contract_version' => $contract->version, 'source_sha256' => hash('sha256', $row->source)];
            }
            $evidence['applicability'] = $applicabilityEvidence;
            $evidence['validation'] = ['reference' => CanonicalIdentifier::generate()->value,
                'template_id' => $template['id'], 'revision' => $template['revision'], 'purpose' => $purpose,
                'validated_versions' => $validated, 'result' => 'valid'];
        }
        $snapshot = $this->impactSnapshot($template['id']);
        $evidence['impact_review'] = ['reference' => CanonicalIdentifier::generate()->value,
            'template_id' => $template['id'], 'revision' => $template['revision'],
            'snapshot_sha256' => $snapshot['sha256'], 'dependency_count' => $snapshot['count'],
            'scope' => $snapshot['scope'], 'limitations' => $snapshot['limitations']];

        return $evidence;
    }

    public function resolveTemplate(array $evidence, string $templateId, bool $includeApplicabilityAndValidation,
        int $expectedRevision): bool
    {
        $row = DB::table('communication_message_templates')->where('id', $templateId)
            ->first(['id', 'applicability', 'state', 'revision']);
        if ($row === null || ! is_string($row->id ?? null) || ! is_string($row->applicability ?? null)
            || ! is_string($row->state ?? null) || ! is_numeric($row->revision ?? null)
            || (int) $row->revision !== $expectedRevision) {
            return false;
        }
        try {
            $expected = $this->forTemplate(['id' => $row->id, 'applicability' => $row->applicability,
                'state' => $row->state, 'revision' => (int) $row->revision], $includeApplicabilityAndValidation);
        } catch (InvalidArgumentException) {
            return false;
        }
        foreach ($expected as $kind => $candidate) {
            $actual = $evidence[$kind] ?? null;
            if (! is_array($actual) || ! is_string($actual['reference'] ?? null)
                || ! $this->sameEvidenceExceptReference($actual, $candidate)) {
                return false;
            }
            try {
                CanonicalIdentifier::fromString($actual['reference']);
            } catch (InvalidArgumentException) {
                return false;
            }
        }

        return count($evidence) === count($expected);
    }

    /** @param array<string,mixed> $evidence @param array<string,mixed> $template @param array<string,mixed> $variant @param array<string,mixed> $version */
    public function assertVariant(array $evidence, array $template, array $variant, array $version,
        ?int $generation = null): bool
    {
        if (count($evidence) !== 3) {
            return false;
        }
        try {
            $expected = $this->forVariant($template, $variant, $version, $generation);
        } catch (InvalidArgumentException) {
            return false;
        }
        foreach (['applicability', 'validation', 'impact_review'] as $kind) {
            $actual = $evidence[$kind] ?? null;
            $candidate = $expected[$kind];
            if (! is_array($actual) || ! is_string($actual['reference'] ?? null)
                || ! $this->sameEvidenceExceptReference($actual, $candidate)) {
                return false;
            }
            try {
                CanonicalIdentifier::fromString($actual['reference']);
            } catch (InvalidArgumentException) {
                return false;
            }
        }

        return true;
    }

    public function resolveVariant(array $evidence, string $templateId, string $variantId, string $versionId,
        int $versionRevision, ?int $generation = null): bool
    {
        $templateRow = DB::table('communication_message_templates')->where('id', $templateId)->first(['id', 'applicability']);
        $variantRow = DB::table('communication_message_template_variants')->where('id', $variantId)
            ->where('template_id', $templateId)->first(['id', 'template_id', 'channel', 'language', 'applicability']);
        $versionRow = DB::table('communication_message_template_variant_versions')->where('id', $versionId)
            ->where('variant_id', $variantId)->first(['id', 'variant_id', 'version', 'revision', 'state',
                'contract_identity', 'contract_version', 'source']);
        if ($templateRow === null || $variantRow === null || $versionRow === null
            || ! is_numeric($versionRow->revision ?? null) || (int) $versionRow->revision !== $versionRevision
            || ! is_numeric($versionRow->version ?? null) || ! is_numeric($versionRow->contract_version ?? null)
            || ! is_string($versionRow->id ?? null) || ! is_string($versionRow->variant_id ?? null)
            || ! is_string($versionRow->state ?? null) || ! is_string($versionRow->contract_identity ?? null)
            || ! is_string($versionRow->source ?? null) || ! is_string($templateRow->applicability ?? null)
            || ! is_string($variantRow->applicability ?? null) || ! is_string($variantRow->channel ?? null)
            || ! is_string($variantRow->language ?? null)) {
            return false;
        }
        $template = ['id' => $templateId, 'applicability' => $templateRow->applicability];
        $variant = ['id' => $variantId, 'template_id' => $templateId, 'channel' => $variantRow->channel,
            'language' => $variantRow->language, 'applicability' => $variantRow->applicability];
        $version = ['id' => $versionId, 'variant_id' => $variantId, 'version' => (int) $versionRow->version,
            'revision' => (int) $versionRow->revision, 'state' => $versionRow->state,
            'contract_identity' => $versionRow->contract_identity, 'contract_version' => (int) $versionRow->contract_version,
            'source' => $versionRow->source];

        return $this->assertVariant($evidence, $template, $variant, $version, $generation);
    }

    /** @param array<string,mixed> $value */
    private function decodeObject(mixed $value): array
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Message template applicability evidence is unavailable.');
        }
        try {
            $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Message template applicability evidence is unavailable.', previous: $exception);
        }
        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new InvalidArgumentException('Message template applicability evidence is unavailable.');
        }
        ksort($decoded);

        return $decoded;
    }

    /** @return array{sha256:string,count:int,scope:list<string>,limitations:list<string>} */
    private function impactSnapshot(string $templateId): array
    {
        $variants = DB::table('communication_message_template_variants')->where('template_id', $templateId)
            ->orderBy('id')->get(['id', 'channel', 'language', 'applicability'])->map(static fn (object $row): array => [
                'id' => $row->id, 'channel' => $row->channel, 'language' => $row->language,
                'applicability_sha256' => hash('sha256', (string) $row->applicability),
            ])->all();
        $versionRows = DB::table('communication_message_template_variant_versions as v')
            ->join('communication_message_template_variants as x', 'x.id', '=', 'v.variant_id')
            ->where('x.template_id', $templateId)->orderBy('v.id')
            ->get(['v.id', 'v.variant_id', 'v.version', 'v.revision', 'v.state', 'v.contract_identity',
                'v.contract_version', 'v.source'])->map(static fn (object $row): array => [
                'id' => $row->id, 'variant_id' => $row->variant_id, 'version' => (int) $row->version,
                'revision' => (int) $row->revision, 'state' => $row->state,
                'contract_identity' => $row->contract_identity, 'contract_version' => (int) $row->contract_version,
                'source_sha256' => hash('sha256', $row->source),
            ])->all();
        $effective = DB::table('communication_message_template_effective_versions as e')
            ->join('communication_message_template_variants as x', 'x.id', '=', 'e.variant_id')
            ->where('x.template_id', $templateId)->orderBy('e.variant_id')
            ->get(['e.variant_id', 'e.version_id', 'e.generation'])->map(static fn (object $row): array => [
                'variant_id' => $row->variant_id, 'version_id' => $row->version_id,
                'generation' => (int) $row->generation,
            ])->all();
        $scope = ['communication_message_templates', 'communication_message_template_variants',
            'communication_message_template_variant_versions', 'communication_message_template_effective_versions'];
        $limitations = ['provider registrations are not bound to message templates in the current model',
            'message and pending-delivery records are not implemented'];
        $snapshot = ['template_id' => $templateId, 'variants' => $variants, 'versions' => $versionRows,
            'effective_selections' => $effective, 'scope' => $scope, 'limitations' => $limitations];

        return ['sha256' => hash('sha256', $this->canonicalJson($snapshot)),
            'count' => count($variants) + count($versionRows) + count($effective),
            'scope' => $scope, 'limitations' => $limitations];
    }

    /** @param array<string,mixed> $actual @param array<string,mixed> $expected */
    private function sameEvidenceExceptReference(array $actual, array $expected): bool
    {
        unset($actual['reference'], $expected['reference']);
        ksort($actual);
        ksort($expected);

        return $actual === $expected;
    }

    /** @param array<string,mixed> $value */
    private function canonicalJson(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Message template lifecycle evidence is unavailable.', previous: $exception);
        }
    }
}
