<?php

declare(strict_types=1);

namespace App\Application\DataProtection;

use App\Application\Authorization\AuthorityScope;
use App\Shared\DataGovernance\DataElementRegistry;
use App\Shared\DataGovernance\EffectiveClassificationResolver;
use App\Shared\DataGovernance\OrganizationDataClassification;
use App\Shared\Identity\CanonicalIdentifier;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Resolves exact-target Organization strengthening without child inheritance or weakening. */
final class DatabaseEffectiveClassificationResolver
{
    public function __construct(
        private readonly DataElementRegistry $elements,
        private readonly EffectiveClassificationResolver $resolver = new EffectiveClassificationResolver,
    ) {}

    public function resolve(string $business, string $resource, string $field, ?string $record = null): string
    {
        if (DB::transactionLevel() < 1) {
            throw new InvalidArgumentException('Classification resolution requires the owning transaction.');
        }
        DB::select("SELECT pg_advisory_xact_lock_shared(hashtextextended('cbms-independent-administrative-paths', 0))");

        $element = $this->elements->get($resource, $field);
        $boundaries = $this->elements->boundaries($resource, $record);
        $row = DB::table('business_entities')->where('id', $business)->sharedLock()
            ->first(['id', 'kind', 'state', 'parent_organization_id']);
        if ($row === null && (new AuthorityScope)->resolve(CanonicalIdentifier::fromString($business))->type === 'main') {
            return $this->resolver->resolve($element, $boundaries);
        }
        // Business eligibility belongs to the owning operation. Classification must
        // continue to protect already-held records during suspension or closure.
        if ($row === null) {
            throw new InvalidArgumentException('Classification context is unavailable.');
        }

        $organization = $row->kind === 'organization' ? $row->id : $row->parent_organization_id;
        if (is_string($organization) && $organization !== '') {
            /** @var object{organization_id: string, element_identity: string, target_business_id: string,
             * classification: string, version: int, state: string}|null $configurationRow
             */
            $configurationRow = DB::table('organization_data_classifications')
                ->where('organization_id', $organization)->where('target_business_id', $business)
                ->where('element_identity', $element->identity)->sharedLock()
                ->first(['organization_id', 'element_identity', 'target_business_id', 'classification', 'version', 'state']);
            if ($configurationRow !== null) {
                $configuration = new OrganizationDataClassification($configurationRow->organization_id, $configurationRow->element_identity,
                    $configurationRow->target_business_id, $configurationRow->classification, $configurationRow->version, $configurationRow->state);
                if ($configuration->state === 'Active' && ! $element->customerCustomizable) {
                    throw new InvalidArgumentException('Classification configuration is invalid for this element.');
                }
                if ($configuration->state === 'Active') {
                    $boundaries[] = $configuration->classification;
                }
            }
        }

        return $this->resolver->resolve($element, $boundaries);
    }
}
