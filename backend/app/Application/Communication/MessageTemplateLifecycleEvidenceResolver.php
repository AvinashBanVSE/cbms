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

    /**
     * @param  array{id:string,applicability:string,state:string,revision:int}  $template
     * @param  array{id:string,template_id:string,channel:string,language:string,applicability:string}  $variant
     * @param  array{id:string,variant_id:string,version:int,revision:int,state:string,contract_identity:string,contract_version:int,source:string}  $version
     * @return array{applicability:array{reference:string,template_id:string,template_revision:int,variant_id:string,version_id:string,version:int,revision:int,purpose:string,context_sha256:string},validation:array{reference:string,template_id:string,template_revision:int,variant_id:string,version_id:string,version:int,revision:int,contract_identity:string,contract_version:int,purpose:string,channel:string,language:string,source_sha256:string,result:string},impact_review:array{reference:string,template_id:string,variant_id:string,version_id:string,version:int,generation:?int,snapshot_sha256:string,dependency_count:int,scope:list<string>,limitations:list<string>}}
     */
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
                'template_revision' => $template['revision'],
                'variant_id' => $variant['id'], 'version_id' => $version['id'], 'version' => $version['version'],
                'revision' => $version['revision'], 'purpose' => $contract->purpose,
                'context_sha256' => hash('sha256', $this->canonicalJson($expectedApplicability))],
            'validation' => ['reference' => CanonicalIdentifier::generate()->value, 'template_id' => $template['id'],
                'template_revision' => $template['revision'],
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

    /**
     * @param  array{id:string,applicability:string,state:string,revision:int}  $template
     * @return array{applicability?:array{reference:string,template_id:string,revision:int,purpose:string,context_sha256:string},validation?:array{reference:string,template_id:string,revision:int,purpose:string,validated_versions:list<array{version_id:string,variant_id:string,revision:int,contract_identity:string,contract_version:int,source_sha256:string}>,result:string},impact_review:array{reference:string,template_id:string,revision:int,snapshot_sha256:string,dependency_count:int,scope:list<string>,limitations:list<string>}}
     */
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

    /**
     * @param  array<array-key,mixed>  $evidence
     */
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
            if (! $this->matchesEvidence($evidence[$kind] ?? null, $candidate)) {
                return false;
            }
        }

        return count($evidence) === count($expected);
    }

    /**
     * @param  array<array-key,mixed>  $evidence
     * @param  array{id:string,applicability:string,state:string,revision:int}  $template
     * @param  array{id:string,template_id:string,channel:string,language:string,applicability:string}  $variant
     * @param  array{id:string,variant_id:string,version:int,revision:int,state:string,contract_identity:string,contract_version:int,source:string}  $version
     */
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

        return $this->matchesEvidence($evidence['applicability'] ?? null, $expected['applicability'])
            && $this->matchesEvidence($evidence['validation'] ?? null, $expected['validation'])
            && $this->matchesEvidence($evidence['impact_review'] ?? null, $expected['impact_review']);
    }

    /** @param array<array-key,mixed> $evidence */
    public function resolveVariant(array $evidence, string $templateId, string $variantId, string $versionId,
        int $versionRevision, ?int $generation = null): bool
    {
        $templateRow = DB::table('communication_message_templates')->where('id', $templateId)
            ->first(['id', 'applicability', 'state', 'revision']);
        $variantRow = DB::table('communication_message_template_variants')->where('id', $variantId)
            ->where('template_id', $templateId)->first(['id', 'template_id', 'channel', 'language', 'applicability']);
        $versionRow = DB::table('communication_message_template_variant_versions')->where('id', $versionId)
            ->where('variant_id', $variantId)->first(['id', 'variant_id', 'version', 'revision', 'state',
                'contract_identity', 'contract_version', 'source']);
        if ($templateRow === null || $variantRow === null || $versionRow === null
            || ! is_string($templateRow->state ?? null) || ! is_numeric($templateRow->revision ?? null)
            || ! is_numeric($versionRow->revision ?? null) || (int) $versionRow->revision !== $versionRevision
            || ! is_numeric($versionRow->version ?? null) || ! is_numeric($versionRow->contract_version ?? null)
            || ! is_string($versionRow->id ?? null) || ! is_string($versionRow->variant_id ?? null)
            || ! is_string($versionRow->state ?? null) || ! is_string($versionRow->contract_identity ?? null)
            || ! is_string($versionRow->source ?? null) || ! is_string($templateRow->applicability ?? null)
            || ! is_string($variantRow->applicability ?? null) || ! is_string($variantRow->channel ?? null)
            || ! is_string($variantRow->language ?? null)) {
            return false;
        }
        $template = ['id' => $templateId, 'applicability' => $templateRow->applicability,
            'state' => $templateRow->state, 'revision' => (int) $templateRow->revision];
        $variant = ['id' => $variantId, 'template_id' => $templateId, 'channel' => $variantRow->channel,
            'language' => $variantRow->language, 'applicability' => $variantRow->applicability];
        $version = ['id' => $versionId, 'variant_id' => $variantId, 'version' => (int) $versionRow->version,
            'revision' => (int) $versionRow->revision, 'state' => $versionRow->state,
            'contract_identity' => $versionRow->contract_identity, 'contract_version' => (int) $versionRow->contract_version,
            'source' => $versionRow->source];

        return $this->assertVariant($evidence, $template, $variant, $version, $generation);
    }

    /** @return array<string,mixed> */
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
        $result = [];
        foreach ($decoded as $key => $item) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Message template applicability evidence is unavailable.');
            }
            $result[$key] = $item;
        }
        ksort($result);

        return $result;
    }

    /** @return array{sha256:string,count:int,scope:list<string>,limitations:list<string>} */
    private function impactSnapshot(string $templateId): array
    {
        $variants = [];
        foreach (DB::table('communication_message_template_variants')->where('template_id', $templateId)
            ->orderBy('id')->get(['id', 'channel', 'language', 'applicability']) as $row) {
            $id = $this->stringProperty($row, 'id');
            $channel = $this->stringProperty($row, 'channel');
            $language = $this->stringProperty($row, 'language');
            $applicability = $this->stringProperty($row, 'applicability');
            $variants[] = ['id' => $id, 'channel' => $channel, 'language' => $language,
                'applicability_sha256' => hash('sha256', $applicability)];
        }
        $versionRows = [];
        foreach (DB::table('communication_message_template_variant_versions as v')
            ->join('communication_message_template_variants as x', 'x.id', '=', 'v.variant_id')
            ->where('x.template_id', $templateId)->orderBy('v.id')
            ->get(['v.id', 'v.variant_id', 'v.version', 'v.revision', 'v.state', 'v.contract_identity',
                'v.contract_version', 'v.source']) as $row) {
            $source = $this->stringProperty($row, 'source');
            $versionRows[] = ['id' => $this->stringProperty($row, 'id'),
                'variant_id' => $this->stringProperty($row, 'variant_id'),
                'version' => $this->integerProperty($row, 'version'), 'revision' => $this->integerProperty($row, 'revision'),
                'state' => $this->stringProperty($row, 'state'),
                'contract_identity' => $this->stringProperty($row, 'contract_identity'),
                'contract_version' => $this->integerProperty($row, 'contract_version'),
                'source_sha256' => hash('sha256', $source)];
        }
        $effective = [];
        foreach (DB::table('communication_message_template_effective_versions as e')
            ->join('communication_message_template_variants as x', 'x.id', '=', 'e.variant_id')
            ->where('x.template_id', $templateId)->orderBy('e.variant_id')
            ->get(['e.variant_id', 'e.version_id', 'e.generation']) as $row) {
            $effective[] = ['variant_id' => $this->stringProperty($row, 'variant_id'),
                'version_id' => $this->stringProperty($row, 'version_id'),
                'generation' => $this->integerProperty($row, 'generation')];
        }
        $scope = ['communication_message_templates', 'communication_message_template_variants',
            'communication_message_template_variant_versions', 'communication_message_template_effective_versions'];
        $limitations = ['provider registrations are not bound to message templates in the current model',
            'Recovery Notice delivery and attempt records are not bound to message templates in the current model'];
        $snapshot = ['template_id' => $templateId, 'variants' => $variants, 'versions' => $versionRows,
            'effective_selections' => $effective, 'scope' => $scope, 'limitations' => $limitations];

        return ['sha256' => hash('sha256', $this->canonicalJson($snapshot)),
            'count' => count($variants) + count($versionRows) + count($effective),
            'scope' => $scope, 'limitations' => $limitations];
    }

    /**
     * @param  array<array-key,mixed>  $actual
     * @param  array<string,mixed>  $expected
     */
    private function sameEvidenceExceptReference(array $actual, array $expected): bool
    {
        unset($actual['reference'], $expected['reference']);
        ksort($actual);
        ksort($expected);

        return $actual === $expected;
    }

    /** @param array<string,mixed> $expected */
    private function matchesEvidence(mixed $actual, array $expected): bool
    {
        if (! is_array($actual) || ! is_string($actual['reference'] ?? null)) {
            return false;
        }
        try {
            CanonicalIdentifier::fromString($actual['reference']);
        } catch (InvalidArgumentException) {
            return false;
        }

        return $this->sameEvidenceExceptReference($actual, $expected);
    }

    private function stringProperty(object $row, string $property): string
    {
        $value = $row->{$property} ?? null;
        if (! is_string($value)) {
            throw new InvalidArgumentException('Message template impact evidence is unavailable.');
        }

        return $value;
    }

    private function integerProperty(object $row, string $property): int
    {
        $value = $row->{$property} ?? null;
        if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
            throw new InvalidArgumentException('Message template impact evidence is unavailable.');
        }

        return (int) $value;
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
